# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

This is a fork of [catalyst/moodle-tool_dynamic_cohorts](https://github.com/catalyst/moodle-tool_dynamic_cohorts).
Entries below cover the fork only; upstream history lives in that repository.

## [Unreleased]

$plugin->version = 2026100514: a clearer refusal when a broken rule is enabled.

$plugin->version = 2026100513: the fixes of an audit of 2026-12-23 (DC1-DC16) and the upgrade step
that repairs what failed rule deletions left behind. Four of them change which users existing rules match, so
**cohorts change on the first cron run after the upgrade**, and cohort enrolment sync follows them:

- _User enrolment_: users whose enrolment has ended, or has not started, leave the cohorts of "enrolled"
  rules and join those of "not enrolled" rules (DC12). A rule meant to keep people after their
  enrolment ends needs another condition, such as course completion.
- Dates in profile and cohort fields: users, or the members of cohorts, whose date was left off leave the
  cohorts of "is before" and "in the past" rules, unless the condition includes missing data (DC10).
- Every rule: the guest account and accounts that never confirmed their email address leave (DC13).
- _User interests_: a rule naming a tag that no longer exists is marked broken and disabled, and its
  managers notified; its cohort keeps its members (DC4).

A rule already marked broken by one of the defects below stays broken until it is saved and enabled again.

$plugin->version = 2026100511: registers the broken-rule notification and its task, re-reads the
web service declarations, and stores every condition class name without a leading backslash.
Fixes from an external security report of 2026-12-07 (SEC-01..SEC-09), from its review of those
fixes, and from a full re-sweep of the result.

### Added

- Rule managers are notified when a rule becomes broken (message provider `rulebroken`): the site
  administrators and every holder of both capabilities in the rule's context. `rule::mark_broken()`
  takes a reason and queues one ad-hoc task (`notify_rule_broken`) only on the change from working
  to broken; the task re-reads the rule and sends nothing for a rule since repaired or deleted. The
  message never carries the matching error, which stays in the log.

### Security

- Rules that feed each other no longer loop forever (SEC-01). Two real-time rules whose conditions
  read each other's cohorts (X = not in Y, Y = in X) undid each other's changes on every cohort
  event, without end on cron, since core drains its event buffer with no limit. A rule save is now
  refused when its cohort membership conditions close a loop through other rules' cohorts
  (`local\rule_graph`), and processing allows at most eight membership writes per rule and user in
  one process (`local\membership_write_guard`, reset at the start of each processing task); the
  rule that reaches the limit is marked broken and its managers notified. Every rule save now runs
  under one site-wide core lock, so two concurrent saves can neither bind two rules to one cohort
  (SEC-09) nor close a loop between them unseen.
- Condition descriptions escape the ids a missing tag or cohort falls back to, and the tag and
  cohort lists accept only positive integer ids, at most 50 (SEC-02, SEC-06).
- The condition preview service no longer loads the stored condition named by the posted id, which
  told whether a condition of another rule existed and whether it named that rule's cohort or
  template (SEC-03).
- A category-level user matches user attributes only under core's rules for showing them to that
  user: last access and other hidden fields need `moodle/user:viewhiddendetails` in the system
  context, department, institution, city and country follow _Show user identity_ in the category as
  username, email and ID number already did, and the authentication method (profile field and
  condition) needs `moodle/user:viewalldetails` in the system context (SEC-04). The rule form, the
  condition modal and the save decide alike. The setting _Conditions available in course
  categories_ says so.
- A cohort field condition on a hidden category is no longer marked broken when an event fires in
  the session of a user who cannot see that category; existence and the category's name are read
  from the database (SEC-05).
- The role condition's "include subcategories and courses" is a subquery instead of one bound
  parameter per descendant context, which failed above 65,535 contexts on PostgreSQL (SEC-06).
- The matching-users report decides who may view it before reading the rule or building its SQL,
  and a rule whose conditions throw reads as one the viewer cannot see. Deleting rules refuses an
  empty list and deletes a repeated id once. The rules page asks for the capability before setting
  up the category page (SEC-07).
- Operators, role ids (never the guest role), period values (1 to 1000) and the shape of posted form
  data are validated; a stored value outside them makes the condition broken rather than inverting
  it. New competency and learning plan conditions are refused while competencies are disabled, and
  the competency search returns nothing then (SEC-08).
- The rules report and the warnings on the rules page list only the rules the viewer may manage, so
  a capability prohibited in a subcategory hides its rules from the parent category's page. Course
  lists in conditions offer a hidden course only to a viewer who may see it. The web services
  declare both capabilities they require. The privacy provider returns early on an empty user list
  and exports only for the system context (SEC-09).

- The cohort and tag caps count every posted id, repeats included: one id repeated 70,000 times
  passed the cap of 50 and was stored, then bound 70,000 parameters into one `IN (...)` (more than
  PostgreSQL accepts) and repeated the name as often in the description. A stored list is read
  without its repeats. The competency, learning plan template and plan status lists count their
  repeats the same way; their readers already dropped them.
- The rules report reads no rule for a viewer it will refuse; core builds it before it asks
  `can_view()`, so a refused call still listed every rule of the subtree first.
- A rule save refuses its conditions before the loop check: a category manager naming a cohort
  outside the category got "would close a loop" when that cohort's rule read back their own,
  which told them so; now they get the out-of-scope refusal, as for any other cohort.
- The broken-rule alert reads the rule's name in each recipient's language, as the rest of the
  message: a multilang name was resolved once, in the language the task ran in.
- With competencies disabled the learning plan condition form names no template and says why;
  saving it was already refused.
- A rule save that waited for the save lock decides again, on the rule and the cohort as they are
  when it gets the lock, whether the user may make it: a manager's save that waited while an
  administrator moved the rule to another category's cohort, or while core's cohort form moved the
  cohort, used to go on and point the rule back, releasing the other cohort. Enabling, disabling
  and deleting rules take the same lock and decide again under it: the toggle saved the whole rule
  it had read before, so it could put back a cohort a save had just changed. Marking a rule broken
  or working writes only those fields, for the same reason: processing marks rules from copies it
  read earlier and takes no save lock.
- A field operator of a user profile or cohort field condition must be an integer the form
  offers, as every other condition's operator already was: one PHP reads only in part (`1abc`)
  passed validation as the operator it starts with, and the save then failed with a `TypeError`
  and rolled back. A stored operator the condition cannot read breaks it instead of throwing.
- The competency condition form says when competencies are disabled, as the learning plan form
  does.

### Fixed

- Enabling a broken rule says that a broken rule cannot be enabled. With debugging off it said only "Invalid parameter
  value detected".
- A rule whose users cannot be found keeps its cohort's members, as the README and the alert promise. A
  condition that threw or a database error read as "matches nobody" and removed every member, and so
  did a condition that broke between the check and the query. The two reads a run needs are now made, and
  the conditions checked again, before the first write (DC1).
- Deleting a course a rule names breaks the rule when core marks the course, not when its row goes at the
  end: in between core removes its enrolments, roles and completions, and real-time processing or a cron
  run rewrote the cohort from what was left (DC3).
- On PostgreSQL a profile or cohort date before 14 December 1901 or after 19 January 2038 no longer makes
  every rule on that field fail: dates are compared as 64-bit numbers (DC2).
- A user interests condition breaks when one of its tags is deleted or merged into another; it matched
  nobody, or everybody when negated. Core's nightly task deletes a non-standard tag nobody carries any
  more, which breaks the rule as well: the same word typed later is another tag (DC4).
- Processing, saving, deleting and enabling a rule read the rule and its conditions from the database. A
  cron worker kept its own copy of the conditions and went on applying the old ones after an edit on
  another node (DC5), and an event could act on a rule another request had cached during a save (DC9);
  the caches are also cleared again after a save or a deletion commits.
- Disabling, editing, moving or deleting a rule stops the run in progress at its next group of writes. It went on
  to the end, filling a cohort the rule had been moved off (DC6). What such a run found about the old rule no longer
  marks the edited one broken, and the number it counted, or the rules page counted, is not shown for the edited one.
- A processing run lets the database work out who joins and who leaves, instead of loading every matching user
  and every member: a rule with several hundred thousand users ran out of memory and never completed (DC7).
- A cohort membership condition reads only the cohorts it names. It read and formatted every cohort of the site
  each time it was checked, twice per rule for every cohort change (DC8).
- The date operators "is before" and "in the past" no longer match a date left off, which core stores as
  0, nor does "is after" with a date before 1970. "Include missing data" takes such dates as missing (DC10).
- A rule with no conditions cannot be enabled, and an enabled one changes nobody: it removed every member,
  which is where following the page's advice on a broken rule led (DC11).
- An event that finds a rule broken no longer records its user as the person who last updated the rule, which
  put the rule in that user's data export and took it out of the author's (DC14). Rows already
  changed cannot be repaired.
- Deleting rules is one transaction: one that failed half way left the cohort claimed by a rule that no longer
  exists, out of reach of every page. A condition whose description throws no longer stops the deletion.
  The upgrade releases such cohorts, with their members, and deletes the conditions left behind (DC15).
- The number of matching users on the rules page is at most five minutes old, also for a disabled rule, where it
  stayed at the first number shown (DC16). A count that fails no longer marks the rule broken and disables it.
- A category-level user can add a cohort field condition through the condition modal: it recorded
  no scope before checking it and was always refused.
- Cohorts managed by another plugin are no longer offered to a category-level user's cohort
  membership condition, where they broke the rule as soon as it was saved.

### Upstream

Synced with upstream `MOODLE_404_STABLE` at 0357211 (catalyst#198, upstream `v2026112601`).
$plugin->version = 2026100512 re-reads the capability's risks. Every other upstream hunk was
already here or is superseded on this branch.

- `tool/dynamic_cohorts:manage` now carries `RISK_CONFIG` and `RISK_XSS` beside `RISK_PERSONAL`,
  as upstream's does: a cohort can carry enrolments and roles, so a rule decides who receives them.
- The capability check upstream adds to both fragment callbacks was already here, in the context
  of the rule's cohort rather than the system context only (upstream's check would refuse a
  category manager). Upstream's `lib_test` is not taken: `rule_access_test` covers both callbacks
  for system and category managers.
- Upstream turns condition descriptions into plain text (category name unescaped, tag names
  joined by commas, a newline in the broken cohort membership description, a `pre-line` cell).
  This fork keeps them as HTML cleaned by `condition_manager::description_html()`, with the
  category name escaped and tags as badges, so those hunks and their test assertions do not apply.
- The coding style fixes (`db/tasks.php`, `user_custom_profile_test`, `rule_manager_test`) were
  already here. The `$plugin->requires` raise only concerns upstream's multi-version branch.

Synced with upstream `MOODLE_404_STABLE` at 52885e9 (catalyst#192, catalyst#193, upstream
`v2026112600`). Nothing in the tree changes: every upstream hunk was already here or is
superseded on this branch.

- catalyst#193 (Moodle 5.3 support) converges on fixes this fork made on 2026-10-18.
  `cohort_field_test` already sets an admin user before building the category list.
  `user_role_test` stays without one on purpose: upstream sets an admin user because its
  category description still calls the capability-aware `core_course_category::get()`, which
  throws `cannotviewcategory` on 5.3; this fork reads the name from the table, and the test run
  without a user is what holds that (with upstream's lookup restored it errors). The
  `method_exists()` helper in `observer_test` serves upstream's single multi-version branch;
  each branch here calls the API of its own Moodle version.
- catalyst#192 (Catalyst workflow releasing to the plugins directory) is not taken: this fork
  runs the MAH workflow and publishes its own GitHub releases, never the moodle.org entry.
- Upstream's open pull requests are unchanged since the 2026-10-18 review.

## [v5.3-r5] - 2026-11-04

Fifth release of this fork for Moodle 5.3 ($plugin->version = 2026100510). Security fixes from an external
report: condition descriptions can no longer carry markup a category manager stored, the
matching-users report of a category rule shows only the identity fields core shows there, and
malformed conditions fail closed. The version bump makes the upgrade purge the caches.

### Security

- Condition descriptions no longer carry markup a rule's author stored. The conditions table prints
  a description as HTML, and four producers interpolated stored values raw: a profile or cohort
  field value, the last-login and user-created period type, an unknown enrolment method, and the
  stored JSON of a broken condition or of one whose class is gone. A category manager could store
  a script that ran in the browser of an administrator opening the rule. Each value is escaped
  where it is interpolated, and every description is cleaned (`condition_manager::description_html()`,
  `clean_text()`) before the template, which also covers conditions of other plugins and the
  descriptions the rule form posts back.
- Cohort names, and custom profile field names and menu options, are formatted before they reach
  a description or a form option list (core's option templates print labels raw, and core's cohort
  web service stores a name as `PARAM_RAW`). Rule names and descriptions are formatted in the rules
  report.
- The matching-users report of a rule in a course category shows, filters and downloads only the
  identity fields core shows the viewer in that category (`showuseridentity`,
  `moodle/site:viewuseridentity`, profile field visibility); it showed username, email and
  idnumber of every matching user of the site. The system level keeps its columns. Stage S4 of
  `docs/category-context/PLAN.md`.

### Fixed

- Conditions submitted with the rule form are checked against what their form offers: the
  operator of a profile or cohort field (an unknown one built no filter, so the condition matched
  everyone), the last-login and user-created operator and period type, and the user role's context
  level. A stored role condition with any other context level is broken instead of matching the
  role held anywhere on the site.
- A `\TypeError` from a condition's SQL while listing or counting a rule's users breaks the rule
  and logs `matching_failed`, as an exception already did; one from `is_relevant_event()` counts
  the event as relevant. Neither escapes into the request that fired an event (core catches only
  `\Exception` from observers).
- A field condition submitted without a field is refused without reading the missing keys.
- The user role condition's descendant-context query uses `sql_like()`.

## [v5.3-r4] - 2026-10-28

Fourth release of this fork for Moodle 5.3 ($plugin->version = 2026100509). Two new conditions,
"Competency proficiency" and "Learning plan", available site-wide and in course categories; the
rules report says where each rule was written; real-time processing evaluates a rule once per event
and skips events that cannot change it. Plan and audit: `docs/competency-conditions/`.

### Added

- Condition "Competency proficiency": users who are, or are not, proficient in at least one or all
  of up to 50 competencies, by their site-wide rating, their rating in one course, or their rating
  in any course. It reads core's rating tables directly, never the competency API, whose getters
  check the current user's capabilities and throw while competencies are disabled; a rating keeps
  counting after its competency is unlinked from a course, and the condition is not offered while
  competencies are disabled. "All" is a correlated count rather than a grouped derived table, which
  MariaDB materialises whole for every one-user evaluation when negated or under OR. Real-time
  processing listens to `competency_evidence_created` and skips evidence that cannot change a
  proficiency (a log action) or that concerns another competency. A deleted competency breaks the
  condition, and its description says which ids are gone and how to resume the rule. Competencies
  are picked through a search (`tool_dynamic_cohorts_search_competencies`). Stage S2 of
  `docs/competency-conditions/PLAN.md`.
- Condition "Learning plan": users who have, or have not, a learning plan created from given
  templates (up to 50), in given statuses, optionally counting plans since unlinked from the
  template. Only template plans count. A template whose cohort sync fills the rule's own cohort
  breaks the condition, since core never removes a plan when a member leaves: the rule would
  never take a member out again. Its description says so and how to resume. Processed in real
  time on the plan events that create, delete, unlink or change the status of a plan of a
  configured template; core names the plan owner as their related user. Stage S3 of
  `docs/competency-conditions/PLAN.md`.
- Both conditions are available to category-level users, held to their category (owner decisions
  Q1 and Q2 of the plan). Competencies come from the category's frameworks and the visible
  frameworks above it, and the search offers only those; the site-wide rating is offered only for
  the category's own frameworks, since it is earned anywhere on the site; the one-course source
  takes a course of the category; and "any course" counts only the ratings given in the
  category's courses. Templates come from the category's and the visible ones above it. Both are
  checked again while the rule is processed: a framework or template hidden, or its category
  moved, breaks the rule. A site that saved the "Conditions available in course categories"
  setting before has to tick the two new conditions there. A competency condition stored with a
  rating source the form never offers is broken rather than read unrestricted. Stage S4.
- `$plugin->version` 2026100505: the release adds a web service, an AMD module and language
  strings; 2026100506 adds the learning plan condition's strings; 2026100507 the strings for the
  category scope.

### Changed

- The rules report has a Context column naming where each rule was written: the system, or the
  category its cohort lives in. At the system level it also has a Context filter; not on a
  category page, where core's filter would list every category on the site that holds a cohort.
  `$plugin->version` 2026100508 (a new string).
- Real-time processing evaluates a rule once per event. A rule holding two conditions that
  subscribe to the same event, such as a profile field and interests (both on `user_updated`),
  was evaluated twice for every such event.
- For condition authors: `condition_base::is_relevant_event()` lets a configured condition tell
  the observer that an event cannot change its result, so its rules are not evaluated for it. It
  defaults to true, which keeps every existing condition as it was. `scoped_contexts_sql()`
  generalises `scoped_cohorts_sql()` to any table with a context and a visibility column, for the
  competency frameworks and plan templates of the competency and learning plan conditions. Stage S1 of
  `docs/competency-conditions/PLAN.md`.

### Fixed

- Real-time processing no longer rewrites a whole cohort inside the request of an event that names
  no user. Such an event (one fired by a script with no user set, with no related user) gave the
  observer a user id of 0, which `rule_manager::process_rule()` reads as "every user": the rule
  was matched and applied site-wide in the triggering request. It is now left to the scheduled
  run. Stage S0 of `docs/competency-conditions/PLAN.md`.
- Performance, measured: a competency or learning plan condition answers "is it broken" once per
  rule and config data instead of three times per processed event; the rules report's Context
  filter lists only the contexts whose cohorts have a rule, read in one query instead of one per
  category holding a cohort. Numbers in the audit report.
- A category-level user could read the names and ID numbers of competencies outside their
  category through the condition form, whose fragment labels every selected id it is given. Ids
  outside the category now get a neutral label, the same whether the competency exists or not.
- The condition modal described a category-level user's "any course" source as every course; it
  now says the category's courses, as the saved condition does.
- The "Rating" help said a course rating always reaches the site-wide rating; core pushes it only
  when the course pushes ratings to learning plans (the default).
- A one-course competency condition no longer reprocesses its rules for evidence given in other
  courses.
- Stale comments and documentation corrected (the plan, this plugin's CLAUDE.md, the README); the
  report of the audit is `docs/competency-conditions/AUDIT-2026-10-28.md`. `$plugin->version`
  2026100509 (strings).

## [v5.3-r3] - 2026-10-22

Third release of this fork for Moodle 5.3 ($plugin->version = 2026100504). A category-level user's
conditions now stay inside their category while the rule is processed, not only when it is saved.

### Changed

- `$plugin->version` 2026100504: the release adds a language string (`brokenoutofscope`), and
  the upgrade refreshes the string cache.
- A condition written by a category-level user records the category it was written in, every
  condition and not only the cohort field one (`scopecontextid`). Course, enrolment, role and
  cohort membership conditions check their course, category or cohort against it again whenever
  the rule is processed. If an administrator has since moved the course or category out, or hidden
  the cohort, the condition is broken: the rule is marked broken and stops, keeping its members,
  and the condition says why. A condition written site-wide records nothing and is not affected.
  Profile-field conditions are checked on save only, since a field's visibility depends on the
  capabilities of whoever wrote the rule. A category-level user who saves a rule, moved to
  another cohort or not, records the rule's current category on every condition it keeps,
  including one an administrator wrote; a refused save records nothing.

## [v5.3-r2] - 2026-10-22

Second release of this fork for Moodle 5.3 ($plugin->version = 2026100503). Rules can now be managed
in a course category: see "Managing rules in a course category" in the README.

Stages S0 to S3 of `docs/category-context/PLAN.md`. S0 fixed three defects that were harmless
while the capability could only be granted site-wide and that become privilege-boundary breaches
once rules are managed per category. S1 decides every rule in its cohort's context. S2 makes the
rules page reachable from a course category. S3 keeps the conditions a category-level user writes
inside that category.

### Added

- Conditions written by a user who manages rules in a course category, rather than site-wide,
  stay inside that category. A condition opts in (`condition_base::supports_category_scope()`)
  and checks its referents (`validate_scope()`): the modal offers only what lies in the category,
  and saving the rule checks again against the cohort the rule fills. That check includes the
  stored conditions sent back unchanged and the conditions of a rule saved without touching them,
  so a condition an administrator wrote outside the category blocks a category manager's save
  until it is removed. Per condition:
    - course completed, not completed and user enrolment take only courses of the category;
    - user role takes a category or a course of the category, never the system level (a role held
      higher up still counts, as for any role condition);
    - cohort membership takes the cohorts usable from the category: its own and its
      subcategories', and the visible ones of the contexts above it;
    - cohort field records the category on save (`scopecontextid`) and, while the rule is
      processed, matches only the cohorts usable from it;
    - user profile offers username, email and idnumber only where core would show that identity
      field to the user in the category, and a field the site hides (`hiddenuserfields`) only with
      `moodle/user:viewhiddendetails` site-wide; custom profile fields follow their visibility;
    - auth method, last login, account creation and interests refer to nothing outside the user.
  An administrator, and any rule of a system cohort, writes conditions as before.
- Setting "Conditions available in course categories" (`categoryconditions`): the conditions a
  category-level user may use. Every built-in condition by default; conditions from other plugins
  stay off until they support a category scope and are ticked. A condition switched off keeps
  working in existing rules, but a category-level user can no longer save a rule that uses it.

- The rules page in a course category: `index.php?contextid=<category context>`, offered as
  "Dynamic cohort rules" in the category's navigation to whoever may manage rules there. It lists
  the rules whose cohort lives in the category or below it; each row's actions are decided in that
  rule's own cohort context, so a subcategory where the capability is prohibited is listed without
  them. The page set-up and the listed scope live in `local\rules_page`. The rules report opens
  only in the system or a course category context and, below the system level, lists that
  context's subtree whatever context core's report services are asked for.
- Test data generators (`tests/generator/`), with a Behat entity for rules.
- README: managing rules in a course category.
- `mutations/gates.conf`: the mutation spec for these guards (`mdl mutate`), gates A-Z, AA-AZ and BA.

### Changed

- `tool/dynamic_cohorts:manage` is a course category capability now, and every rule is decided
  in its cohort's context by the new `local\rule_access`, which requires both that capability
  and `moodle/cohort:assign` there. This covers the rule form (its cohort list keeps the cohorts
  at or below the page that the user may attach a rule to), saving a rule (the cohort it fills
  and the cohort it is pointed at are both checked), the four web services (a rule id that does
  not exist is decided in the system context), both fragments, and the matching-users report,
  which is decided on its rule rather than on the context it was created in.
- Rule and condition events are raised in the rule's cohort context instead of the system
  context, also when the rule is being deleted.
- `tool_dynamic_cohorts_submit_condition_form` takes an optional `contextid`, the page the rule
  is edited from (system or course category).
- `cohort_manager::get_cohorts()` reads `{cohort}` directly. It used to go through
  `cohort_get_all_cohorts()`, which drops the cohorts of every context where the current user
  lacks `moodle/cohort:view` or `:manage`: a category manager holding `moodle/cohort:assign`
  would have got an empty list, and claiming or releasing a cohort would silently have done
  nothing.

### Fixed

- A rule whose cohort was deleted is now listed on the system rules page: the report joined the cohort
  with an INNER JOIN, so such a rule was listed nowhere and could not be deleted.
- Saving a rule rewrote any condition whose id the form sent, including another rule's: the
  submitted record has its `ruleid` stripped, so the stored row kept its own rule and was
  updated in place. A submitted condition id must now belong to the rule being saved, and the
  persistent is built from that checked integer id, not from the raw submitted value.
- The rule form stored its `conditionjson` field without checking it; only the condition modal
  validated. Each new or changed condition is now validated on save: its class must be a
  discovered condition, its config data must pass the condition's own validation, and a
  condition that is not broken must build its SQL without throwing (a `TypeError` there would
  escape the `'*'` observer on every event). A stored condition sent back unchanged is not
  revalidated, so a rule whose condition class was uninstalled can still be saved and is
  marked broken as before. A refused condition rolls the whole save back.
- `tool_dynamic_cohorts_delete_rules` checked the capability once, in the system context. Each
  rule is now also checked in its cohort's context (`rule::get_context()`, the system context
  for a rule whose cohort is gone), before anything is deleted.

## [v5.3-r1] - 2026-10-18

First release of this fork for Moodle 5.3 ($plugin->version = 2026100500). The 5.1, 5.2 and 5.3
branches share the entries below; each carries only its own version.

Synced with upstream `MOODLE_404_STABLE` at 5e01837 (catalyst#185). Upstream's open pull
requests were reviewed on 2026-10-18: #175 is adopted below; #178 (observer tests) and #180
(eslint) were already covered by this fork; #183 (count cache invalidation), #176 (new course
completion condition, which deletes the two conditions existing rules reference) and the
`sql-perf` branch were not taken.

### Added

- Moodle 5.3 support, in the fleet's branch-per-version layout: `main` (same commit as
  `MOODLE_503_STABLE`) for 5.3, `MOODLE_502_STABLE` for 5.2 and `MOODLE_501_STABLE` for 5.1,
  each declaring only its own version in `$plugin->supported` and numbering its releases in
  that version's range (`2026100500`, `2026042000`, `2025100600`). The 5.2 and 5.1 numbers are
  below the `2026082801` this fork shipped before; the README gives the upgrade steps.
  `observer_test` calls `\core\user::update_user()` on this branch: 5.3 deprecates
  `user_update_user()` (MDL-82650), whose debugging notice PHPUnit counted against the run.
- Site setting _Trigger events during bulk processing_ (`bulkprocessingevents`, off by
  default), ported from upstream catalyst#185: bulk processing then triggers
  `cohort_member_added` / `cohort_member_removed` for every row it writes or deletes, so
  cohort enrolment sync and other observers see bulk changes. Unlike upstream, a chunk whose
  batch insert failed is replayed through `cohort_add_member()` (which triggers its own
  events) and is not announced twice; rows a failed chunk had already committed still get
  theirs.
- `lang/pt_br` language pack, kept in lockstep with `lang/en`.
- Behat smoke coverage: the rules page loads from site administration, and a rule can be
  created through the modal.
- `CHANGELOG.md`, `CLAUDE.md`, `phpcs.xml`, `.gitignore`, `.moodle-plugin-ci.yml`,
  `.phpcsignore` and `.github/PULL_REQUEST_TEMPLATE.md`, matching the fleet scaffolding.
- `templates/condition_count.mustache`, so the rules table's condition-count control is
  rendered from a template rather than assembled with `html_writer`.
- `task_process_rule` and `missingtag` strings (both language packs).

### Changed

- No `moodle-release.yml` workflow: `tool_dynamic_cohorts` on moodle.org belongs to Catalyst, so
  this fork never publishes there. It tags its own releases instead (`v5.3-r1`, `v5.2-r1`,
  `v5.1-r1`, ...), each a GitHub release carrying a `git archive` zip of the tagged commit.
- Target Moodle 5.1 and 5.2 (`$plugin->supported = [501, 502]`,
  `$plugin->requires = 2025100600`). Support for 4.4/4.5 is dropped.
- CI moved from the Catalyst reusable workflow to the moodle-an-hochschulen one, with a
  job per supported branch. The Catalyst workflow gates every job behind a `pre_job` step
  requiring a protected ref on push, so pushes to this fork ran **no jobs at all** and
  still reported success.
- PHPUnit metadata moved from doc-comment annotations to PHP attributes
  (`#[CoversClass]`, `#[DataProvider]`). PHPUnit 11.5 raises a deprecation per
  doc-comment annotation and PHPUnit 12 drops them; the moodle-cs constraint that forced
  doc-comments applied only to the 4.05 leg, now out of range.
- The wildcard event observer is registered `'internal' => false`, so rule processing runs
  after the triggering transaction commits instead of inside it. Core's own wildcard
  observer (`tool_log`) does the same, for the same reason.
- `condition_manager::get_all_conditions()` memoises per request and no longer builds each
  condition twice. It is called for every event the site fires, so it reflected and
  instantiated all thirteen condition classes on each one.
- The bulk-processing insert replays a failed chunk member by member through
  `cohort_add_member()`, re-checking membership per row — the fleet's chunk-then-replay
  rule for mass membership writes.
- `tool/dynamic_cohorts:manage` declares `RISK_PERSONAL`. It is the only gate on a
  downloadable report of every matching user's username, email and idnumber.
- `styles.css` reads the theme's own link colour instead of a hardcoded `#0036ae`, so a
  site's configured palette and dark mode both apply.
- The interests condition renders its badges with the Bootstrap 5 spelling
  (`badge bg-secondary text-dark`); `badge-secondary` resolved only through
  `bs4-compat.scss`, which flags it deprecated and which Moodle 6.0 removes.
- Condition edit/delete/view controls are `<button>` elements with accessible names. They
  were `<span>`s with click handlers: unreachable by keyboard, announced as nothing.
- `conditionchnagesnotapplied` renamed to `conditionchangesnotapplied`.

### Fixed

- `course_completed` stored the hidden completion date (today's midnight) when the operator
  was "any" (upstream issue #174, PR #175). The SQL already ignored it, so no rule matched
  differently; the saved configuration now carries 0.
- **Deleting a rule never worked.** `amd/src/manage_rules.js` called the web service
  `tool_dynamic_cohorts_delete_rules` with a stray backtick inside the string literal, so
  every delete failed with an "invalid parameter" exception. The typo shipped in
  `amd/build` too.
- **`course_completed` used an INNER JOIN**, which filters the whole result set regardless
  of the rule's logical operator. Under OR, a user matching a different condition was
  dropped for having no `{course_completions}` row at all. Now a LEFT JOIN with the course
  predicate in the ON clause, matching `course_not_completed`.
- **The cohort_field self-exclusion guard was defeated by SQL operator precedence.** `AND
  c.id <> :own` was appended to a WHERE that can carry a top-level `OR`, so the rule's own
  managed cohort was excluded from only one disjunct and the rule re-affirmed the members
  it had added itself. Both WHERE bodies are now parenthesised.
- **Date "is not empty" compared the field against the configured date instead of 0**, so
  users whose date field was empty were included and users whose date matched that
  timestamp were excluded.
- **`user_role` "include children" matched fewer users, not more.** It replaced the
  ancestor contexts with the descendants, so a user holding the role by a system-level
  assignment matched with the box clear and stopped matching once it was ticked — and
  `process_rule()` then removed them from the cohort. The set is now ancestors + self +
  descendants.
- **The multiselect "is equal to" pattern was an unanchored prefix match**: with options
  "Option 1" and "Option 10", selecting "Option 1" matched a user storing "Option 10".
- **A deleted rule wedged the ad-hoc task queue.** `process_rule::execute()` caught
  `\Exception` around `rule::get_record()`, which returns `false` rather than throwing.
  The `false` reached `rule_manager::process_rule()` and raised a `TypeError` — an
  `\Error`, which that catch could not have seen either — so the task failed and was
  requeued forever over a rule that no longer exists.
- **The privacy export dropped the rules.** `export_user_data()` called `export_data()`
  twice on the same subcontext, and the writer overwrites rather than merges, so a user
  with both a rule and a condition got an export containing only the conditions.
- **`rule_form::get_default_cohort()` fatalled the rule edit modal** when a rule outlived
  its cohort: `get_record()` returns `false`, which does not satisfy the `?stdClass`
  return type. The modal was the one screen that could have repointed the rule.
- `tool_dynamic_cohorts_output_fragment_condition_form()` performed no capability check.
  `core_get_fragment` does none of its own beyond `validate_context()`, so any
  authenticated user could render a condition form and read the cohort, role, course,
  enrolment-method and profile-field values it lists.
- `rule_created` and `condition_created` logged `crud = 'u'`, and `rule_deleted` logged
  `'u'` too, so creations and deletions were indistinguishable from updates in the log.
- Tag names reached two raw HTML sinks unescaped (`html_writer::tag()` does not escape its
  contents, and select option labels render through a triple stash). Escaped in the getter.
- Course and category names were formatted with `'escape' => false` but rendered through a
  triple stash, which needs the escaped spelling.
- `user_role`'s category description used the capability-aware `core_course_category::get()`,
  which throws for a category the viewer cannot see; it now reads the name from the table,
  as the sibling course branch already did.
- A tag removed after a condition was saved produced an undefined-array-key warning and a
  blank badge. Same class of bug in the shared menu/select description helper.
- `rule_manager::build_edit_url()` and `build_delete_url()` returned URLs to `edit.php` and
  `delete.php`, deleted upstream when those flows moved into modals. Both removed; the "add
  a rule" button's no-JS fallback no longer 404s.
- `rule_form` called `setDefault('isstepschanged', …)` for an element named
  `isconditionschanged`, so the default was never applied.
- `index.php` broke out of its warning loop on the first hit, so a site with broken rules
  never saw the realtime warning.
- `process_form()` re-threw a freshly constructed, argument-less copy of the exception
  after a rollback that already re-throws the original; it now catches `\Throwable`.
- 30 eslint warnings across both AMD modules. CI runs `grunt --max-lint-warnings 0`, so
  each of them would have failed the build; a plain local `grunt` prints them and exits 0.
- Dynamic lang-string ids in `manage_rules.js` and in two condition classes, which hid
  eleven live keys from every static sweep and from translators.
- The ad-hoc task had no `get_name()`, so its admin-visible name was untranslated English.
- Transposed `coding_exception` messages in three event classes named the wrong key.
- The "a broken rule can't be enabled" message the delete/enable modal shows was a
  hardcoded English literal while its lang string sat unused; the string is now used.
- Four lang strings superseded by the `completed:*` family (`ruledeleted`, `ruledisabled`,
  `ruleenabled`, `usersforrule`) removed from both packs.
