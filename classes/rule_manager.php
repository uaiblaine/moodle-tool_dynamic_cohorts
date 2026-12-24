<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace tool_dynamic_cohorts;

use cache;
use core\event\cohort_member_added;
use core\event\cohort_member_removed;
use moodle_exception;
use tool_dynamic_cohorts\local\membership_write_guard;
use tool_dynamic_cohorts\local\rule_access;
use tool_dynamic_cohorts\local\rule_graph;
use tool_dynamic_cohorts\event\matching_failed;
use tool_dynamic_cohorts\event\rule_created;
use tool_dynamic_cohorts\event\rule_deleted;
use tool_dynamic_cohorts\event\rule_updated;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/cohort/lib.php');

/**
 * Rule manager class.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2024 Catalyst IT
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rule_manager {
    /**
     * A number of users for a bulk processing.
     */
    const BULK_PROCESSING_SIZE = 10000;

    /**
     * Membership writes made one by one before the stored rule is read again ({@see self::is_unchanged()}).
     */
    const PROCESSING_SIZE = 100;

    /**
     * Conditions logical operator AND.
     */
    const CONDITIONS_OPERATOR_AND = 0;

    /**
     * Conditions logical operator OR.
     */
    const CONDITIONS_OPERATOR_OR = 1;

    /**
     * Seconds a save waits for another rule save to finish before it is refused.
     */
    const SAVE_LOCK_TIMEOUT = 5;

    /**
     * Resource name of the lock every rule save takes ({@see self::process_form()}).
     */
    const SAVE_LOCK_KEY = 'rulesave';

    /*
       build_edit_url() and build_delete_url() used to live here. They returned URLs to
       edit.php and delete.php, both of which upstream deleted in 94e7a8e ("move edit
       form to modal") along with toggle.php and users.php — every one of those flows is
       a modal driven by amd/src/manage_rules.js now. The two builders survived the
       deletion with nothing calling them but their own tests, so they were a pair of
       public methods handing out URLs that 404. Editing and deleting are reached
       through the report builder actions in
       reportbuilder\local\systemreports\rules::add_actions(), which point at index.php
       and carry the rule id in a data attribute for the JS. */

    /**
     * Build data for setting into a rule form as default values.
     *
     * @param rule $rule Rule to build a data for.
     * @return array
     */
    public static function build_data_for_form(rule $rule): array {
        $data = (array) $rule->to_record();
        $data['conditionjson'] = '';
        $conditions = [];

        foreach ($rule->get_condition_records() as $condition) {
            $instance = condition_base::get_instance(0, $condition->to_record());

            if (!$instance) {
                $broken = false;
                $name = $condition->get('classname');
                $description = s($condition->get('configdata'));
            } else {
                $broken = $instance->is_broken();
                $name = $instance->get_name();
                $description = $broken ? $instance->get_broken_description() : $instance->get_config_description();
            }

            $conditions[] = (array)$condition->to_record() +
                ['description' => condition_manager::description_html($description)] +
                ['name' => $name] +
                ['broken' => $broken];
        }

        if (!empty($conditions)) {
            $data['conditionjson'] = json_encode($conditions);
        }

        return $data;
    }

    /**
     * A helper method for processing rule form data.
     *
     * @param \stdClass $formdata Data received from rule_form.
     * @return rule Rule instance.
     * @throws \required_capability_exception When the user may not manage a cohort the save touches.
     * @throws moodle_exception When the data is invalid, another save of the cohort is running, or the
     *     rule's cohort membership conditions would close a loop through other rules; nothing is written then.
     */
    public static function process_form(\stdClass $formdata): rule {
        /* Before the validation below, so a rule or cohort id that does not exist is decided in the
           system context instead of being reported, and before the lock, so a user who may not save
           neither waits for it nor holds up the saves of those who may. */
        self::require_save_allowed($formdata);

        $formdata->enabled = 0;
        self::validate_submitted_data($formdata);

        $ruledata = (object) [
            'name' => $formdata->name,
            'enabled' => $formdata->enabled,
            'cohortid' => $formdata->cohortid,
            'description' => $formdata->description,
            'bulkprocessing' => $formdata->bulkprocessing,
            'operator' => $formdata->operator,
            'realtime' => $formdata->realtime,
        ];

        /* One rule save at a time on the site, decided before the transaction. Two checks below read
           other rules' committed rows and act on them: cohort_manager::manage_cohort()'s "already
           managed" check ({tool_dynamic_cohorts}.cohortid has no unique key) and the loop check
           (rule_graph), whose two halves can be saved at once on two different cohorts. A lock per
           cohort would serialise only the first. Saves are rare and short, so one site-wide lock
           costs nothing. It is released after the commit (finally below); called inside an outer
           transaction, it would be released before that one commits, which no caller does. */
        $lock = self::get_save_lock();

        try {
            /* Again under the lock, on the rows as they are now: while this save waited, another one
               may have moved the rule to a cohort of another category, or core's cohort form the cohort. */
            $storedrule = self::require_save_allowed($formdata);

            // The conditions first: the loop check must not answer about a cohort the user may not name.
            condition_manager::validate_form($formdata, $storedrule);

            $targets = rule_graph::submitted_targets($formdata, $storedrule);
            if (rule_graph::closes_cycle((int) ($formdata->id ?? 0), (int) $formdata->cohortid, $targets)) {
                throw new moodle_exception('rulecycle', 'tool_dynamic_cohorts');
            }

            return self::save_form($formdata, $ruledata);
        } finally {
            $lock->release();
        }
    }

    /**
     * Refuse a save the user may not make, and read the rule it edits.
     *
     * Decided on the cohorts the save touches, not on the page the form came from: the cohort the
     * rule fills now, when editing (moving a rule off a cohort changes that cohort too), and the
     * cohort it is being pointed at. Both contexts are read from the database on every call.
     *
     * @param \stdClass $formdata Data received from rule_form.
     * @return rule|null The rule as stored now, or null for a new rule or one that is gone.
     * @throws \required_capability_exception When the user may not manage either cohort.
     */
    private static function require_save_allowed(\stdClass $formdata): ?rule {
        $storedrule = null;
        if (!empty($formdata->id)) {
            $storedrule = rule::get_record(['id' => (int) $formdata->id]) ?: null;
            rule_access::require_manage(rule_access::context_for($storedrule));
        }
        rule_access::require_manage(rule_access::context_for_cohort((int) ($formdata->cohortid ?? 0)));
        return $storedrule;
    }

    /**
     * Take the lock that serialises every rule save on the site.
     *
     * Every door that writes a rule row from a rule it read (the save, the toggle, the deletion)
     * takes it, and reads the rule again once it holds it.
     *
     * @return \core\lock\lock
     * @throws moodle_exception When another save holds it past the timeout; nothing is written then.
     */
    public static function get_save_lock(): \core\lock\lock {
        $factory = \core\lock\lock_config::get_lock_factory('tool_dynamic_cohorts');
        $lock = $factory->get_lock(self::SAVE_LOCK_KEY, self::SAVE_LOCK_TIMEOUT);
        if (!$lock) {
            throw new moodle_exception('cohortbusy', 'tool_dynamic_cohorts');
        }
        return $lock;
    }

    /**
     * Write a validated rule save, in one transaction; called under the cohort's save lock.
     *
     * @param \stdClass $formdata Data received from rule_form, validated.
     * @param \stdClass $ruledata The rule's stored fields, built from it.
     * @return rule Rule instance.
     */
    private static function save_form(\stdClass $formdata, \stdClass $ruledata): rule {
        global $DB;

        $oldcohortid = 0;

        $transaction = $DB->start_delegated_transaction();

        try {
            if (empty($formdata->id)) {
                $rule = new rule(0, $ruledata);
                $rule->create();
                rule_created::create(['context' => $rule->get_context(), 'other' => ['ruleid' => $rule->get('id')]])->trigger();
            } else {
                $rule = new rule($formdata->id);
                $oldcohortid = $rule->get('cohortid');
                $rule->from_record($ruledata);
                $rule->update();
                rule_updated::create(['context' => $rule->get_context(), 'other' => ['ruleid' => $rule->get('id')]])->trigger();
            }

            if ($oldcohortid != $formdata->cohortid) {
                cohort_manager::unmanage_cohort($oldcohortid);
                cohort_manager::manage_cohort($formdata->cohortid);
            }

            condition_manager::process_form($rule, $formdata);

            if ($rule->is_broken(true, $rule->read_condition_records())) {
                $rule->mark_broken(rule::BROKEN_CONDITION);
            } else {
                $rule->mark_unbroken();
            }

            $transaction->allow_commit();
        } catch (\Throwable $exception) {
            /* Throwable, not Exception, so a TypeError inside the transaction rolls it back
               too. And no re-throw: rollback() re-throws the ORIGINAL exception itself, so
               `throw new $exception()` was constructing a second, argument-less copy that
               could never be reached — and would have lost the message and the previous
               exception if it had been. This is core's own shape (competency\api). */
            $transaction->rollback($exception);
        }

        /* Again after the commit: until then another request still reads the old rows, and may have
           stored them after the purges above. Outside the try, where a failure would roll back a
           transaction already committed. */
        rule::purge_caches((int) $rule->get('id'));
        return $rule;
    }

    /**
     * Validate rule data.
     *
     * @param \stdClass $formdata Data received from rule_form.
     */
    private static function validate_submitted_data(\stdClass $formdata): void {
        $requiredfields = array_diff(
            array_keys(rule::properties_definition()),
            ['id', 'broken', 'usermodified', 'timecreated', 'timemodified']
        );

        foreach ($requiredfields as $field) {
            if (!isset($formdata->{$field})) {
                throw new moodle_exception('Invalid rule data. Missing field: ' . $field);
            }
        }

        if (!array_key_exists($formdata->cohortid, cohort_manager::get_cohorts())) {
            throw new moodle_exception('Invalid rule data. Cohort is invalid: ' . $formdata->cohortid);
        }

        if (!isset($formdata->conditionjson)) {
            throw new moodle_exception('Invalid rule data. Missing condition data.');
        }
    }

    /**
     * Delete rule.
     *
     * @param rule $rule
     */
    public static function delete_rule(rule $rule): void {
        self::delete_rules([$rule]);
    }

    /**
     * Delete several rules, all of them or none.
     *
     * In one transaction: a deletion cut short after the rule's row would leave its cohort claimed by
     * a rule that no longer exists, which neither this plugin's pages nor core's can release.
     *
     * @param rule[] $rules
     */
    public static function delete_rules(array $rules): void {
        global $DB;

        $ruleids = [];
        $transaction = $DB->start_delegated_transaction();

        try {
            foreach ($rules as $rule) {
                $oldruleid = $rule->get('id');
                $ruleids[] = (int) $oldruleid;
                $conditions = $rule->read_condition_records();

                // Read before anything is deleted: unmanage_cohort() below leaves the cohort in place.
                $context = $rule->get_context();

                if ($rule->delete()) {
                    rule_deleted::create(['context' => $context, 'other' => ['ruleid' => $oldruleid]])->trigger();
                    condition_manager::delete_conditions($conditions, $context);
                    cohort_manager::unmanage_cohort($rule->get('cohortid'));
                }
            }

            $transaction->allow_commit();
        } catch (\Throwable $exception) {
            // It throws the exception again ({@see self::save_form()}).
            $transaction->rollback($exception);
        }

        // After the commit, for the same reason as in save_form().
        foreach ($ruleids as $ruleid) {
            rule::purge_caches($ruleid);
        }
    }

    /**
     * Returns a list of all matching users for provided rule.
     *
     * An empty list also when the rule cannot be evaluated (it is marked broken then), so it is no
     * ground for removing anybody: {@see self::process_rule()} reads the changes itself.
     *
     * @param rule $rule A rule to get a list of users.
     * @param int|null $userid Optional user ID if we need to check just one user.
     *
     * @return array
     */
    public static function get_matching_users(rule $rule, ?int $userid = null): array {
        global $DB;

        $matchinguserscache = cache::make('tool_dynamic_cohorts', 'matchinguserscount');

        $conditions = $rule->get_condition_records();
        if (empty($conditions)) {
            $matchinguserscache->set($rule->get('id'), 0);
            return [];
        }

        $sql = "SELECT DISTINCT u.id FROM {user} u";

        /* \Throwable, not \Exception: every condition's get_sql() runs here, also on the observer's
           path, and core catches only \Exception from an observer (lib/classes/event/manager.php), so
           a TypeError would abort whatever the user was doing when the event fired. */
        try {
            $sqldata = condition_manager::build_sql_data($conditions, $rule->get('operator'), $userid);
        } catch (\Throwable $exception) {
            self::trigger_matching_failed_event($rule, $exception->getMessage());
            $rule->mark_broken(rule::BROKEN_MATCHING_FAILED);
            $matchinguserscache->set($rule->get('id'), 0);

            return [];
        }

        try {
            $users = $DB->get_records_sql($sql . $sqldata->get_join() . ' WHERE ' . $sqldata->get_where(), $sqldata->get_params());
            if (empty($userid)) {
                $matchinguserscache->set($rule->get('id'), count($users));
            }
            return $users;
        } catch (\Exception $exception) {
            self::trigger_matching_failed_event($rule, $exception->getMessage());
            $rule->mark_broken(rule::BROKEN_MATCHING_FAILED);
            $matchinguserscache->set($rule->get('id'), 0);

            return [];
        }
    }

    /**
     * Get count of matching users for a given rule.
     *
     * The rules page asks this for every rule it shows, so a count that fails is reported and answered
     * as 0, without keeping that answer and without marking the rule broken: a page view must not
     * disable a rule because one read failed. Processing decides that ({@see self::process_rule()}).
     *
     * @param \tool_dynamic_cohorts\rule $rule
     *
     * @return int
     */
    public static function get_matching_users_count(rule $rule): int {
        global $DB;

        $matchinguserscache = cache::make('tool_dynamic_cohorts', 'matchinguserscount');

        $count = $matchinguserscache->get($rule->get('id'));
        if ($count !== false) {
            return $count;
        }

        $conditions = $rule->get_condition_records();

        if (empty($conditions)) {
            $matchinguserscache->set($rule->get('id'), 0);
            return 0;
        }

        $sql = "SELECT COUNT(DISTINCT u.id) cnt FROM {user} u";

        try {
            $sqldata = condition_manager::build_sql_data($conditions, $rule->get('operator'));
        } catch (\Throwable $exception) {
            self::trigger_matching_failed_event($rule, $exception->getMessage());
            return 0;
        }

        try {
            $result = $DB->get_record_sql($sql . $sqldata->get_join() . ' WHERE ' . $sqldata->get_where(), $sqldata->get_params());
            // Not kept for a rule edited meanwhile: the save has cleared the count, and this one is the old rule's.
            if (self::is_unchanged($rule->to_record())) {
                $matchinguserscache->set($rule->get('id'), $result->cnt);
            }

            return $result->cnt;
        } catch (\Exception $exception) {
            self::trigger_matching_failed_event($rule, $exception->getMessage());
            return 0;
        }
    }

    /**
     * A helper function to trigger matching failed event.
     *
     * @param \tool_dynamic_cohorts\rule $rule Rule to trigger on.
     * @param string $error Error message.
     */
    private static function trigger_matching_failed_event(rule $rule, string $error): void {
        matching_failed::create([
            'context' => $rule->get_context(),
            'other' => [
                'ruleid' => $rule->get('id'),
                'error' => $error,
            ],
        ])->trigger();
    }

    /**
     * Process a given rule.
     *
     * A rule that cannot be evaluated writes nothing: it is marked broken, and its cohort keeps its
     * members. Every reason not to write is therefore settled before the first write.
     *
     * @param rule $rule A rule to process; it is brought up to date with its stored row.
     * @param int|null $userid Optional user ID for processing a rule just for a single user.
     */
    public static function process_rule(rule $rule, ?int $userid = null): void {
        global $DB;

        /* The rule and its conditions as stored now, not as the caller or a cache holds them. A purge
           on another node does not reach the static copies of this process, and a reader that raced a
           save can store the old rows after the purge, so either cache may hold a rule since edited. */
        $stored = $DB->get_record(rule::TABLE, ['id' => $rule->get('id')]);
        if (!$stored) {
            return;
        }
        $rule->from_record($stored);

        if (!$rule->is_enabled() || $rule->is_broken()) {
            return;
        }

        // Nothing to evaluate is not "matches nobody": the members stay.
        $conditions = $rule->read_condition_records();
        if (empty($conditions)) {
            return;
        }

        if ($rule->is_broken(true, $conditions)) {
            self::break_processed_rule($rule, $stored, rule::BROKEN_CONDITION);
            return;
        }

        $cohortid = $rule->get('cohortid');

        $cohort = $DB->get_record('cohort', ['id' => $cohortid]);
        if (!$cohort) {
            self::break_processed_rule($rule, $stored, rule::BROKEN_MISSING_COHORT);
            return;
        }

        try {
            [$userstoadd, $userstodelete] = self::read_membership_changes($rule, $conditions, $userid);
        } catch (\Throwable $exception) {
            self::break_processed_rule($rule, $stored, rule::BROKEN_MATCHING_FAILED, $exception->getMessage());
            return;
        }

        /* Asked again after the reads: a course, tag or cohort a condition names may have gone since the
           check above, and the matches read meanwhile then say nothing about the users. */
        if (($userstoadd || $userstodelete) && $rule->is_broken(true, $conditions)) {
            self::break_processed_rule($rule, $stored, rule::BROKEN_CONDITION);
            return;
        }

        if (empty($userid)) {
            // The members the rule leaves the cohort with are its matches: no need to count them in a third query.
            $members = $DB->count_records('cohort_members', ['cohortid' => $cohortid]);
            // Not kept for a rule edited during the reads: the save has cleared the count, and this one is the old rule's.
            if (!self::is_unchanged($stored)) {
                return;
            }
            cache::make('tool_dynamic_cohorts', 'matchinguserscount')
                ->set($rule->get('id'), $members + count($userstoadd) - count($userstodelete));
        }

        if ($rule->is_bulk_processing()) {
            $firebulkevents = (bool) get_config('tool_dynamic_cohorts', 'bulkprocessingevents');
            $timeadded = time();
            foreach (array_chunk($userstoadd, self::BULK_PROCESSING_SIZE) as $chunk) {
                if (!self::is_unchanged($stored)) {
                    return;
                }
                $records = [];
                foreach ($chunk as $addeduserid) {
                    // Claimed before the chunk is written; the replay below writes the same rows.
                    if (!self::claim_membership_write($rule, $stored, $addeduserid)) {
                        return;
                    }
                    $record = new \stdClass();
                    $record->userid = $addeduserid;
                    $record->cohortid = $cohortid;
                    $record->timeadded = $timeadded;
                    $records[] = $record;
                }

                /* Replay the chunk member by member when the batch insert fails. This is
                   the fleet's chunk-then-replay rule for mass membership writes, and the
                   per-row membership re-check is not optional: insert_records() is not
                   transactional and the pgsql driver commits in sub-batches, so part of a
                   failed chunk may already be in the table. Falling back to
                   cohort_add_member() also means the replayed rows fire the normal cohort
                   events whatever bulkprocessingevents says, so a replayed chunk skips the
                   event loop below; only the rows a sub-batch had already committed still
                   need their event from here when the setting is on. */
                try {
                    $DB->insert_records('cohort_members', $records);
                } catch (\dml_exception $exception) {
                    foreach ($records as $index => $record) {
                        if ($index > 0 && $index % self::PROCESSING_SIZE === 0 && !self::is_unchanged($stored)) {
                            return;
                        }
                        if (!cohort_is_member($cohortid, $record->userid)) {
                            cohort_add_member($cohortid, $record->userid);
                        } else if ($firebulkevents) {
                            self::trigger_cohort_member_event(cohort_member_added::class, $cohort, (int) $record->userid);
                        }
                    }
                    continue;
                }

                if ($firebulkevents) {
                    foreach ($records as $record) {
                        self::trigger_cohort_member_event(cohort_member_added::class, $cohort, (int) $record->userid);
                    }
                }
            }

            foreach (array_chunk($userstodelete, self::BULK_PROCESSING_SIZE) as $userids) {
                if (!self::is_unchanged($stored)) {
                    return;
                }
                foreach ($userids as $removeduserid) {
                    if (!self::claim_membership_write($rule, $stored, $removeduserid)) {
                        return;
                    }
                }
                [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
                $sql = "userid $insql AND cohortid = :cohort";
                $inparams['cohort'] = $cohortid;
                $DB->delete_records_select('cohort_members', $sql, $inparams);

                if ($firebulkevents) {
                    foreach ($userids as $removeduserid) {
                        self::trigger_cohort_member_event(cohort_member_removed::class, $cohort, $removeduserid);
                    }
                }
            }
        } else {
            foreach (array_chunk($userstoadd, self::PROCESSING_SIZE) as $chunk) {
                if (!self::is_unchanged($stored)) {
                    return;
                }
                foreach ($chunk as $addeduserid) {
                    if (!self::claim_membership_write($rule, $stored, $addeduserid)) {
                        return;
                    }
                    cohort_add_member($cohortid, $addeduserid);
                }
            }

            foreach (array_chunk($userstodelete, self::PROCESSING_SIZE) as $chunk) {
                if (!self::is_unchanged($stored)) {
                    return;
                }
                foreach ($chunk as $removeduserid) {
                    if (!self::claim_membership_write($rule, $stored, $removeduserid)) {
                        return;
                    }
                    cohort_remove_member($cohortid, $removeduserid);
                }
            }
        }
    }

    /**
     * Read who a rule adds to its cohort and who it removes, both before anything is written.
     *
     * The database works out each difference in one statement, so a cohort in step returns no rows
     * however large it is, and nobody can join or leave between a list of matches and a list of
     * members. The matches are a derived table on both sides, evaluated once per statement: as a
     * NOT IN or a correlated NOT EXISTS, PostgreSQL or MariaDB may evaluate them once per member.
     *
     * @param rule $rule The rule.
     * @param condition[] $conditions Its conditions as stored now.
     * @param int|null $userid Only this user, or null for everyone.
     * @return int[][] The ids of the users to add, and of the users to remove.
     * @throws \Throwable Whatever a condition or the database throws; nothing is written then.
     */
    private static function read_membership_changes(rule $rule, array $conditions, ?int $userid): array {
        $sqldata = condition_manager::build_sql_data($conditions, $rule->get('operator'), $userid);
        $matching = 'SELECT DISTINCT u.id FROM {user} u' . $sqldata->get_join() . ' WHERE ' . $sqldata->get_where();

        $matches = condition_sql::generate_table_alias();
        $members = condition_sql::generate_table_alias();
        $cohortparam = condition_sql::generate_param_alias();
        $params = $sqldata->get_params() + [$cohortparam => (int) $rule->get('cohortid')];

        $toadd = self::read_ids("SELECT {$matches}.id
                                   FROM ({$matching}) {$matches}
                              LEFT JOIN {cohort_members} {$members}
                                     ON {$members}.userid = {$matches}.id AND {$members}.cohortid = :{$cohortparam}
                                  WHERE {$members}.id IS NULL", $params);

        $onlyuser = '';
        if ($userid) {
            $userparam = condition_sql::generate_param_alias();
            $onlyuser = "AND {$members}.userid = :{$userparam}";
            $params[$userparam] = $userid;
        }
        $todelete = self::read_ids("SELECT {$members}.userid AS id
                                      FROM {cohort_members} {$members}
                                 LEFT JOIN ({$matching}) {$matches} ON {$matches}.id = {$members}.userid
                                     WHERE {$members}.cohortid = :{$cohortparam} {$onlyuser}
                                           AND {$matches}.id IS NULL", $params);

        return [$toadd, $todelete];
    }

    /**
     * Read a column of ids as integers, which take a fraction of the memory of a list of records.
     *
     * @param string $sql SQL returning a column named id.
     * @param array $params Its parameters.
     * @return int[]
     */
    private static function read_ids(string $sql, array $params): array {
        global $DB;

        $ids = [];
        $recordset = $DB->get_recordset_sql($sql, $params);
        foreach ($recordset as $record) {
            $ids[] = (int) $record->id;
        }
        $recordset->close();

        return $ids;
    }

    /**
     * Whether a rule is still stored as it was when its processing began.
     *
     * Asked before every chunk of writes: a long run would otherwise go on for a rule since disabled,
     * edited, deleted or pointed at another cohort, and fill the cohort it was released from. Asked too
     * before the rule is marked broken or its count kept, which would land on the edited rule. Read
     * from the table, since a cache may hold the old rule. Processing takes no lock, so a change is
     * noticed at the next chunk, not at the next write.
     *
     * @param \stdClass $stored The {tool_dynamic_cohorts} record as it was read.
     * @return bool
     */
    private static function is_unchanged(\stdClass $stored): bool {
        global $DB;

        $fields = ['enabled', 'broken', 'cohortid', 'timemodified'];
        $current = $DB->get_record(rule::TABLE, ['id' => $stored->id], implode(', ', $fields));
        if (!$current) {
            return false;
        }
        foreach ($fields as $field) {
            if ((int) $current->{$field} !== (int) $stored->{$field}) {
                return false;
            }
        }
        return true;
    }

    /**
     * Mark the rule being processed broken, unless it changed since the processing began.
     *
     * What the run found is about the rule it read. Marking goes by the id, so without this it would
     * disable the rule a manager has just corrected, and alert its managers about it.
     *
     * @param rule $rule The rule.
     * @param \stdClass $stored The {tool_dynamic_cohorts} record read when the processing began.
     * @param string $reason One of rule::BROKEN_REASONS.
     * @param string|null $error What to report in the log, null for nothing.
     */
    private static function break_processed_rule(rule $rule, \stdClass $stored, string $reason, ?string $error = null): void {
        if (!self::is_unchanged($stored)) {
            return;
        }
        if ($error !== null) {
            self::trigger_matching_failed_event($rule, $error);
        }
        $rule->mark_broken($reason);
    }

    /**
     * Claim one membership write of a rule for a user, or stop the rule.
     *
     * Every write process_rule() makes asks here first ({@see membership_write_guard}). The first
     * refusal for a rule in a process reports the failure and marks the rule broken, which alerts
     * its managers; later refusals stay quiet. A refused write is not made, and nothing after it.
     *
     * @param rule $rule The rule writing.
     * @param \stdClass $stored The {tool_dynamic_cohorts} record read when the processing began.
     * @param int $userid The user whose membership it writes.
     * @return bool Whether the write may be made.
     */
    private static function claim_membership_write(rule $rule, \stdClass $stored, int $userid): bool {
        $ruleid = (int) $rule->get('id');
        if (membership_write_guard::allow($ruleid, $userid)) {
            return true;
        }

        if (membership_write_guard::stop($ruleid)) {
            $error = get_string('membershiploop', 'tool_dynamic_cohorts', (object) [
                'limit' => membership_write_guard::LIMIT,
                'userid' => $userid,
            ]);
            self::break_processed_rule($rule, $stored, rule::BROKEN_CYCLE, $error);
        }

        return false;
    }

    /**
     * Triggers a cohort membership event for a row written by bulk processing.
     *
     * Bulk processing writes {cohort_members} directly, so it has to raise the event
     * cohort_add_member() / cohort_remove_member() would have raised. The event is built
     * exactly as those functions build it; keep the two in step.
     *
     * @param string $eventclass cohort_member_added::class or cohort_member_removed::class.
     * @param \stdClass $cohort The cohort record.
     * @param int $userid The member added or removed.
     */
    private static function trigger_cohort_member_event(string $eventclass, \stdClass $cohort, int $userid): void {
        $event = $eventclass::create([
            'context' => \core\context::instance_by_id($cohort->contextid),
            'objectid' => $cohort->id,
            'relateduserid' => $userid,
        ]);
        $event->add_record_snapshot('cohort', $cohort);
        $event->trigger();
    }

    /**
     * Returns a list of rules with provided condition.
     *
     * @param \tool_dynamic_cohorts\condition_base $condition Condition to check.
     * @return rule[]
     */
    public static function get_rules_with_condition(condition_base $condition): array {
        global $DB;

        $classname = get_class($condition);

        $cache = cache::make('tool_dynamic_cohorts', 'rulesconditions');
        $key = $classname;

        $rules = $cache->get($key);

        if ($rules === false) {
            $rules = [];
            $sql = 'SELECT DISTINCT r.id
                      FROM {tool_dynamic_cohorts} r
                      JOIN {tool_dynamic_cohorts_c} c ON c.ruleid = r.id
                     WHERE c.classname = ?
                       AND r.enabled = 1 ORDER BY r.id';

            $records = $DB->get_records_sql($sql, [$classname]);

            foreach ($records as $record) {
                $rules[$record->id] = new rule($record->id);
            }

            $cache->set($key, $rules);
        }

        return $rules;
    }

    /**
     * Returns logical operator text based on value.
     *
     * @param int $operator Operator value.
     * @return string
     */
    public static function get_logical_operator_text(int $operator): string {
        return $operator == self::CONDITIONS_OPERATOR_AND ? 'AND' : 'OR';
    }
}
