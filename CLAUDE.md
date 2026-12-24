# Claude instructions for `tool_dynamic_cohorts`

This file is auto-loaded as context whenever Claude works in this plugin's directory
tree. **Fleet-wide standards live in `~/dev/CLAUDE.md`** (coding style, CI gates,
lang-string rules, the `mdl` environment, git rules) — do not repeat them here. This
file keeps only what is true for this plugin.

Plugin context: a Moodle **admin tool** ("Dynamic cohorts") that keeps cohort
membership in step with user data. A *rule* names one cohort, a logical operator and a
set of *conditions*; every user matching the conditions is added to the cohort and every
non-matching member is removed. It owns two tables, `tool_dynamic_cohorts` (rules) and
`tool_dynamic_cohorts_c` (conditions), both `core\persistent` models, and it takes
ownership of the cohorts it manages by stamping `{cohort}.component`.

**One branch per Moodle version** (fleet rule): `main` = `MOODLE_503_STABLE` (5.3,
`supported = [503, 503]`, versions `20261005XX`), `MOODLE_502_STABLE` (5.2, `20260420XX`) and
`MOODLE_501_STABLE` (5.1, `20251006XX`). Each branch keeps its own `version.php`, `ci.yml`
(one MAH job naming its own core branch) and README requirements line; resolve merges and
cherry-picks in favour of the branch's values, then bump that branch's counter. A fix lands
on `main` first and is cherry-picked down. Checkouts: `~/dev/moodle-tool_dynamic_cohorts-503`
(`main`, m503/m503b), `~/dev/moodle-tool_dynamic_cohorts` (`MOODLE_502_STABLE`, m502/m502b) and
`-501` (m501), kept apart by explicit lists in `~/dev/moodle-dev/plugins.conf`.
The 5.2 and 5.1 branches number below the date-numbered `2026082801` the fork shipped
before the split, so a site upgrading from it needs `admin/cli/cfg.php
--component=tool_dynamic_cohorts --name=version --set=<branch requires - 1>` AFTER the new
files are in place (README, "Upgrading from the single-branch fork").

**This is a fork of `catalyst/moodle-tool_dynamic_cohorts`.** Upstream's default branch
is `MOODLE_404_STABLE`; ours is `main`. Upstream copyright headers
(`2024 Catalyst IT`) stay on the files they were written for — only files first authored
here carry `2026 Anderson Blaine`. `upstream` is configured as a remote, so
`git log upstream/MOODLE_404_STABLE` is how you check whether a defect is ours.
Releases are this fork's own: an annotated tag `v<moodle>-r<N>` per branch (`$plugin->release`
names it) and a GitHub release with the `git archive` zip. There is no `moodle-release.yml` on
purpose — the moodle.org entry is Catalyst's — so never restore one from the fleet template.

## Agent orchestration budget (fleet rule, repeated here on purpose)

Section 6 of `~/dev/CLAUDE.md` (`moodle-dev/CLAUDE.fleet.md`) is the authority and says why.
This short copy reaches sessions that do not load that file: cloud sessions and checkouts
outside `~/dev`. Every subagent gets the model and effort of its role from its agent
definition, and none runs on the session model.

| Role | model | effort | agent |
|---|---|---|---|
| Mechanical sweeps, greps, renames, counts, log reading | `haiku` | `medium` | `fleet-sweeper` |
| Checklists against evidence (handoff counts, spec lines against a sweep log, lang lockstep) | `haiku` | `high` | `fleet-checker` |
| Readers, measurers, graders | `sonnet` | `medium` | `fleet-reader` |
| Refuters and verifiers of a blocking finding | `sonnet` | `high` | `fleet-verifier` |
| Well-scoped implementation (established cause, settled design, written recipe) | `sonnet` | `medium` | `fleet-fixer` |
| Non-trivial implementation (open design, several files, long tasks) | `opus` | `medium`, `high` for tier 3 | `fleet-implementer` |
| Consolidators, critics, estimators, ADR and documentation drafters | `opus` | `medium` | `fleet-synthesist` |

- Launch the `Agent` tool with `subagent_type: "fleet-*"`; the definition carries the role's
  model and effort (`mdl claude-setup` installs them). Where they are not installed, pass
  `model` and `effort`. Aliases only; never `fable`; raise an implementer to `high` for a tier-3
  change (SQL, upgrade steps, privacy, web services, authentication, capabilities, file serving),
  to `xhigh` only for a long-horizon task whose prompt says why; never `xhigh`/`max` on Sonnet or
  Haiku.
- No long command inside a subagent: `mdl ci --matrix`, `mdl mutate` and Behat run from the
  main session in a background Bash command; a subagent runs the fast gate its prompt names and
  reports the command with its counts.
- Workflows only on the user's opt-in, every `agent()` with `agentType: 'fleet-*'`, under 10
  agents. Advisor off by default.
- Check once, in proportion: the tests of what you changed once, the tier's gate once on the
  final head, no benchmark or re-run of a passing test unless asked. Checks a rule requires
  (refusal tests, mutation sweep) stay, and a tier-3 change or a bug that is hard to reproduce
  gets as much checking as it needs.
- Do what was asked; list other work worth doing at the end and leave it alone. The same defect
  at a sibling is part of the fix.
- Think independently: another agent's finding or objection is a claim to check against the
  source, not an order, and only the owner authorises a commit, a push or a merge.

## Commands

```sh
mdl ci moodle-tool_dynamic_cohorts-503 --matrix   # main (5.3): every leg GitHub runs, before any push
mdl ci moodle-tool_dynamic_cohorts --matrix       # the same for 5.2 (-501 for 5.1)
mdl phpunit m503 tool_dynamic_cohorts         # targeted tests
mdl behat m503 @tool_dynamic_cohorts          # Behat smoke tests
mdl grunt m503 admin/tool/dynamic_cohorts     # rebuild amd/build (commit with src)
mdl purge m503                                # after PHP changes that affect output
```

## Code layout

```
classes/
  rule.php, condition.php          persistents; their after_* hooks are the ONLY
                                   cache invalidation points
  rule_manager.php                 rule CRUD, matching, and process_rule() — the
                                   add/remove engine, bulk and non-bulk
  condition_manager.php            condition CRUD + build_sql_data(), which fuses
                                   every condition into ONE statement and leaves out
                                   deleted, guest and unconfirmed users
  condition_base.php               abstract base every condition extends
  condition_sql.php                the (join, where, params) triple + the alias
                                   generators that keep params from colliding
  cohort_manager.php               claims/releases {cohort}.component
  local/tool_dynamic_cohorts/condition/    the fourteen built-in conditions
  external/                        six AJAX web services; each decides its context from
                                   the rule or the page (system or course category)
  reportbuilder/                   the rules table and the matching-users table
  task/process_rules.php           scheduled: queues one ad-hoc task per enabled rule
  task/process_rule.php            ad-hoc: processes one rule
  observer.php                     registered for '*' — every event on the site
amd/src/manage_rules.js            the whole rules UI; every action is a modal
amd/src/condition_form.js          the condition sub-form inside the rule modal
amd/src/competency_selector.js     AJAX transport of the competency condition's search
```

## Architecture gotchas

- **There are no page scripts other than `index.php`.** Upstream deleted `edit.php`,
  `delete.php`, `toggle.php` and `users.php` in 94e7a8e when those flows became modals.
  Anything that looks like it wants a URL to one of them is wrong: editing and deleting
  go through the report builder actions in `systemreports\rules::add_actions()`, which
  all point at `index.php` and carry the rule id in a `data-ruleid` attribute for the JS.

- **`observer::process_event` is registered for `'*'`.** It runs on *every* event the
  site fires, so anything it does is on the hot path of everything. It is already
  guarded by the global `realtime` setting and by each rule's own flag; keep it that
  way and keep the work inside it proportional. Core catches `\Exception` from
  observers (`lib/classes/event/manager.php`) but **not `\Error`** — a TypeError here
  escapes into whatever operation fired the event.

- **`condition_manager::build_sql_data()` concatenates every condition's SQL into one
  statement, and merges params with `+=`.** The union operator does not overwrite, so
  two conditions emitting the same parameter name would silently drop the second value
  while its SQL still referenced the name. Uniqueness comes from
  `condition_sql::generate_param_alias()` / `generate_table_alias()`, whose static
  counters start at 1000 and produce the `rbparam`/`rbalias` prefixes report builder
  requires. **A condition must never hardcode a parameter or table alias.**

- **Ad-hoc tasks must not throw on a permanent failure.** `rule::get_record()` returns
  `false` for a missing record — it does not throw — so `process_rule::execute()` checks
  the result rather than wrapping the call in a catch. Passing `false` on to
  `rule_manager::process_rule()` raised a `TypeError`, and core requeued the task
  forever over a rule that no longer existed.

- **Bulk processing bypasses the cohort API on purpose.** `process_rule()` writes
  `{cohort_members}` with `insert_records`/`delete_records_select` when the rule has
  `bulkprocessing` set, which is why it is fast and why, by default, no
  `cohort_member_added` / `cohort_member_removed` events fire: anything downstream that
  depends on them (enrolment sync, notifications) does not see bulk changes. The site
  setting `bulkprocessingevents` (upstream #185) raises them per row through
  `rule_manager::trigger_cohort_member_event()`, built exactly as `cohort_add_member()`
  builds it. A chunk whose batch insert failed is replayed through `cohort_add_member()`,
  which raises its own events, so it must skip that loop; the help string says all this.

- **Nothing is written until the rule has been evaluated whole.** `process_rule()` reads the stored
  row and conditions (`rule::read_condition_records()`, never the caches: a purge does not reach
  another process's static copies), reads both differences (`read_membership_changes()`), asks
  `is_broken()` again, and only then writes, re-reading the row before each chunk
  (`is_unchanged()`), and before it marks the rule broken (`break_processed_rule()`, never
  `mark_broken()` directly) or keeps its count. An empty match set is not a failure and a failure
  is not an empty match set: `get_matching_users()` returns `[]` for both, so never remove
  anybody on its answer. Upstream's engine still does; keep this one on a sync.

- **`releasemembers` deletes rows directly too.** `cohort_manager::unmanage_cohort()`
  empties `{cohort_members}` with no events when the setting is on. Deleting a rule
  therefore empties its cohort silently.

- **Fragments carry their own access control.** `core_get_fragment` validates the
  context and nothing else — its own docblock says the callback is responsible for the
  security checks. Both callbacks in `lib.php` call `require_capability()` explicitly;
  do not remove those on the grounds that the system report also checks, because only
  one of the two fragments renders a system report.

- **A condition's `is_broken()` is what keeps a rule from producing garbage.** When a
  condition's referent disappears (course, role, cohort, tag, profile field),
  `is_broken()` must return true — `build_sql_data()` then short-circuits the whole
  rule to `1=0` rather than matching everyone. When adding a condition, write the broken
  case first. A course is gone from the moment core marks it (`condition_base::get_existing_course()`):
  its enrolments, roles and completions go one by one before its row. `{course}.deletioninprogress`
  exists on 5.3 only; the 5.2 and 5.1 branches need the `before_course_deleted` hook instead.

- **A condition's JOIN must be neutral; only its WHERE may filter.** `build_sql_data()`
  concatenates every join unconditionally and combines only the WHERE fragments with the
  rule's operator, so an INNER JOIN filters the whole result set whatever the operator is.
  Under OR that silently drops users who match a different condition. Always LEFT JOIN,
  with the discriminating predicate in the ON clause — `course_completed` shipped as an
  INNER JOIN for its whole life and nothing caught it.

- **Anything appended to a condition's WHERE with AND must be parenthesised.** Several
  WHERE bodies carry a top-level OR ("include missing data", and `get_date_sql()`'s
  "is empty"). AND binds tighter, so `A OR B AND guard` applies the guard to B alone. That
  is how `cohort_field`'s self-exclusion — the guard that stops a rule re-affirming the
  members it added itself — was defeated.

- **`{{{description}}}` is a raw sink, `{{name}}` is not.** Condition descriptions carry
  deliberate markup (badges, line breaks), so `conditions.mustache` triple-stashes them.
  Every value entering a description therefore needs the ESCAPED spelling: call
  `format_string()` WITHOUT `'escape' => false`, `s()` on anything read from config data,
  and never hand `html_writer::tag()` a raw user string — it does not escape its contents.
  `condition_manager::description_html()` (`clean_text()`) runs on every description before
  the template, the guard that also holds for other plugins' conditions; a new producer of
  the template's data must call it.

- **Descriptions must not call capability-aware core APIs.** `get_config_description()`
  runs wherever a rule is listed, and `core_course_category::get()` throws for a category
  the viewer cannot see. Read names from the table, as the course branch does. The broken
  case is already handled separately by `get_broken_description()`.

- **`simpledata => true` on `rulesconditions` / `conditionrecords` is deliberate**, even
  though they hold persistent objects rather than scalars. Dropping it was tried and
  reverted: it makes static acceleration clone on every get — on the wildcard observer's
  hot path — and fixes nothing, because a cached rule changes only through `mark_broken()`,
  which writes through to the database in the same call, and `process_rule()`, which brings it
  up to date with its row. Two tests pin the identity semantics the flag provides. A copy can
  still be older than the row, so these caches choose what to process or show and never decide a
  write.

## Testing notes

- Conditions are tested one file per condition under
  `tests/local/tool_dynamic_cohorts/condition/`. The pattern is: build the instance with
  `condition_base::get_instance(0, (object)['classname' => …])`, `set_config_data()`,
  then assert on `get_sql()` by actually running it through `$DB` — asserting on the SQL
  string alone proves nothing about whether it runs on both drivers.
- PHPUnit metadata is **attributes**, not doc-comments (`#[CoversClass]`,
  `#[DataProvider]`). The doc-comment form used to be mandatory here because moodle-cs
  on the 4.05 leg cannot see attributes and reported `TestCaseCovers.Missing` for every
  method in the file; 405 is out of the supported range now, so that constraint is gone.
  Do not convert back.
- **`advanced_testcase` runs every test inside a transaction**, and the observer is
  registered non-internal, so the callback is buffered until a commit that never comes.
  Any test that needs the observer to fire calls `$this->preventResetByRollback()` first
  — `observer_test` does. Without it the assertion measures nothing and passes.
- **Tests that render a condition description need `setAdminUser()`.** The context and
  profile-field option lists are built from capability-aware core APIs, so with no user
  they come back empty and the description is compared against something the condition
  could never have produced.
- `mdl ci` needs to clone core from GitHub. When the Docker VM has no egress, the usable
  substitutes are: `php -l` over the tree in a stack container, `npx eslint
  --max-warnings 0` and `npx grunt amd` against the mounted `moodle-502` checkout with the
  `node:22-bookworm` image, `vendor/bin/phpunit --testsuite tool_dynamic_cohorts_testsuite`
  inside the webserver container, and rendering every template against its own example
  context. That covers phplint, grunt and phpunit; phpcs, phpdoc, validate and savepoints
  still need the network.
- Behat is thin and deliberately so: the rules page loads, a non-privileged user does
  not see the controls, and one rule can be created through the modal. Everything about
  matching belongs in PHPUnit.

## When in doubt

Follow the patterns in existing files. Where this fork and upstream disagree, the
divergence is deliberate and recorded in `CHANGELOG.md` — read that before "restoring"
anything to the upstream shape.
