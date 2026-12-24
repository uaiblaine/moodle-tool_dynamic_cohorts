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

use core\event\cohort_member_added;
use core\event\cohort_member_removed;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use tool_dynamic_cohorts\event\matching_failed;
use tool_dynamic_cohorts\fixtures\database_spy;
use tool_dynamic_cohorts\fixtures\hostile_condition;
use tool_dynamic_cohorts\fixtures\testable_observer;
use tool_dynamic_cohorts\local\membership_write_guard;
use tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\cohort_membership;
use tool_dynamic_cohorts\task\notify_rule_broken;
use tool_dynamic_cohorts\task\process_rule;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/cohort/lib.php');
require_once(__DIR__ . '/fixtures/database_spy.php');
require_once(__DIR__ . '/fixtures/hostile_condition.php');
require_once(__DIR__ . '/fixtures/testable_observer.php');

/**
 * What a rule's processing writes, and when it writes nothing.
 *
 * The promise under all of these: a rule that cannot be evaluated changes nobody's membership, and a
 * rule is evaluated and applied as it is stored now, not as some process read it earlier.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(rule_manager::class)]
#[CoversClass(rule::class)]
#[CoversClass(observer::class)]
final class rule_processing_test extends \advanced_testcase {
    /**
     * Reset after each test, with no real-time processing but the one a test asks for.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('realtime', 0, 'tool_dynamic_cohorts');
        hostile_condition::$brokencalls = 0;
    }

    /**
     * Give the site its event observers back: core's own reset leaves replaced ones for one more test.
     */
    protected function tearDown(): void {
        \core\event\manager::phpunit_reset();
        parent::tearDown();
    }

    /**
     * An enabled real-time rule on a new cohort with the given members, holding one condition or none.
     *
     * @param array|null $configdata Config data of the condition; null for a rule with no condition.
     * @param int[] $members Users already in the cohort.
     * @param int $bulk 1 for bulk processing.
     * @param string $classname Condition class name.
     * @return rule
     */
    private function rule_with(
        ?array $configdata,
        array $members = [],
        int $bulk = 0,
        string $classname = hostile_condition::class
    ): rule {
        global $DB;

        $cohort = $this->getDataGenerator()->create_cohort();
        $DB->insert_records('cohort_members', array_map(
            fn(int $userid): array => ['cohortid' => $cohort->id, 'userid' => $userid, 'timeadded' => 1],
            $members
        ));

        $rule = new rule(0, (object) [
            'name' => 'Rule',
            'enabled' => 1,
            'realtime' => 1,
            'bulkprocessing' => $bulk,
            'cohortid' => $cohort->id,
        ]);
        $rule->save();

        if ($configdata !== null) {
            $condition = condition_base::get_instance(0, (object) ['classname' => $classname]);
            $condition->set_config_data($configdata);
            $record = $condition->get_record();
            $record->set('ruleid', $rule->get('id'));
            $record->set('sortorder', 0);
            $record->save();
        }

        return $rule;
    }

    /**
     * New users' ids, in order.
     *
     * @param int $count How many.
     * @return int[]
     */
    private function users(int $count): array {
        global $CFG, $DB;

        $prefix = 'bulk' . $DB->count_records('user') . '_';
        $DB->insert_records('user', array_map(
            fn(int $i): array => ['username' => $prefix . $i, 'confirmed' => 1, 'mnethostid' => $CFG->mnet_localhost_id],
            range(1, $count)
        ));
        $select = $DB->sql_like('username', '?');
        $ids = array_map('intval', $DB->get_fieldset_select('user', 'id', $select, [$DB->sql_like_escape($prefix) . '%']));
        sort($ids);
        return $ids;
    }

    /**
     * Members of a cohort.
     *
     * @param int $cohortid The cohort.
     * @return int[] User ids, sorted.
     */
    private function members(int $cohortid): array {
        global $DB;

        $userids = array_map('intval', $DB->get_fieldset('cohort_members', 'userid', ['cohortid' => $cohortid]));
        sort($userids);
        return $userids;
    }

    /**
     * Run some code with the spy in the place of $DB.
     *
     * @param database_spy $spy The spy.
     * @param \Closure $code The code.
     */
    private function with_spy(database_spy $spy, \Closure $code): void {
        $real = $GLOBALS['DB'];
        $GLOBALS['DB'] = $spy;
        try {
            $code();
        } finally {
            $GLOBALS['DB'] = $real;
        }
    }

    /**
     * How the matching fails, and how the rule is processed.
     *
     * @return array
     */
    public static function failure_provider(): array {
        $cases = [];
        foreach (['throwsql' => 'a condition throws', 'badsql' => 'the database refuses the SQL'] as $flag => $why) {
            foreach ([0 => 'one by one', 1 => 'in bulk'] as $bulk => $how) {
                $cases["{$why}, {$how}, whole rule"] = [$flag, $bulk, false];
                $cases["{$why}, {$how}, one user"] = [$flag, $bulk, true];
            }
        }
        return $cases;
    }

    /**
     * A rule whose users cannot be matched is broken and its cohort keeps its members.
     *
     * @param string $flag What the condition does.
     * @param int $bulk 1 for bulk processing.
     * @param bool $oneuser Whether to process one user, as an event does.
     */
    #[DataProvider('failure_provider')]
    public function test_a_failed_match_keeps_the_members(string $flag, int $bulk, bool $oneuser): void {
        [$member, $other] = $this->users(2);
        $userid = $oneuser ? $member : null;

        $rule = $this->rule_with([$flag => 1, 'userids' => [$other]], [$member], $bulk);
        rule_manager::process_rule($rule, $userid);
        $this->assertSame([$member], $this->members((int) $rule->get('cohortid')));
        $this->assertTrue(rule::get_record(['id' => $rule->get('id')])->is_broken());

        // The control: the same rule without the failure removes the member it does not match.
        $control = $this->rule_with(['userids' => [$other]], [$member], $bulk);
        rule_manager::process_rule($control, $userid);
        $this->assertNotContains($member, $this->members((int) $control->get('cohortid')));
        $this->assertFalse(rule::get_record(['id' => $control->get('id')])->is_broken());
    }

    /**
     * What a condition names disappears after the rule was found whole: while the SQL is built, or while it runs.
     */
    public function test_a_condition_breaking_while_matching_keeps_the_members(): void {
        [$member, $other] = $this->users(2);

        foreach ([1, 2] as $calls) {
            hostile_condition::$brokencalls = 0;
            $rule = $this->rule_with(['breakafter' => $calls, 'userids' => [$other]], [$member]);
            rule_manager::process_rule($rule);
            $this->assertSame([$member], $this->members((int) $rule->get('cohortid')), "Broken after {$calls} calls.");
            $this->assertTrue(rule::get_record(['id' => $rule->get('id')])->is_broken());
        }

        // The control: the condition stays whole.
        hostile_condition::$brokencalls = 0;
        $rule = $this->rule_with(['breakafter' => 100, 'userids' => [$other]], [$member]);
        rule_manager::process_rule($rule);
        $this->assertSame([$other], $this->members((int) $rule->get('cohortid')));
    }

    /**
     * An enabled rule with no conditions changes nobody.
     */
    public function test_a_rule_without_conditions_keeps_the_members(): void {
        [$member, $other] = $this->users(2);

        $rule = $this->rule_with(null, [$member]);
        rule_manager::process_rule($rule);
        $this->assertSame([$member], $this->members((int) $rule->get('cohortid')));
        $this->assertFalse(rule::get_record(['id' => $rule->get('id')])->is_broken());

        // The control: a condition that matches nobody does empty the cohort.
        $control = $this->rule_with(['userids' => []], [$member]);
        rule_manager::process_rule($control);
        $this->assertSame([], $this->members((int) $control->get('cohortid')));
    }

    /**
     * A process that read a rule's conditions before they were edited elsewhere applies the stored ones.
     */
    public function test_a_task_reads_the_stored_conditions(): void {
        global $DB;

        [$old, $new] = $this->users(2);
        $rule = $this->rule_with(['userids' => [$old]]);

        // The warm copy of a long-lived cron worker, then the edit of another node, which cannot reach it.
        $this->assertCount(1, $rule->get_condition_records());
        $DB->set_field(condition::TABLE, 'configdata', json_encode(['userids' => [$new]]), ['ruleid' => $rule->get('id')]);
        $cached = json_decode(array_values($rule->get_condition_records())[0]->get('configdata'), true);
        $this->assertSame([$old], $cached['userids'], 'The premise: the cached copy is the old one.');

        $task = new process_rule();
        $task->set_custom_data($rule->get('id'));
        ob_start();
        $task->execute();
        ob_end_clean();

        $this->assertSame([$new], $this->members((int) $rule->get('cohortid')));
    }

    /**
     * An event processes the stored rule, whatever copy of it the finder's cache holds.
     */
    public function test_an_event_reads_the_stored_rule(): void {
        global $DB;

        [$user] = $this->users(1);
        $rule = $this->rule_with(['userids' => [$user]]);
        $oldcohort = (int) $rule->get('cohortid');
        $newcohort = (int) $this->getDataGenerator()->create_cohort()->id;
        $event = \core\event\user_loggedin::create([
            'userid' => $user,
            'objectid' => $user,
            'other' => ['username' => 'user'],
        ]);
        $conditions = [hostile_condition::get_instance()];

        // As the race leaves it: the cached copy enabled on the old cohort, the stored row moved and disabled.
        $this->assertCount(1, rule_manager::get_rules_with_condition($conditions[0]));
        $DB->update_record(rule::TABLE, (object) ['id' => $rule->get('id'), 'cohortid' => $newcohort, 'enabled' => 0]);
        testable_observer::process_with($event, $conditions);
        $this->assertSame([], $this->members($oldcohort));
        $this->assertSame([], $this->members($newcohort));

        // The control: enabled where it now points, it fills the new cohort and still not the old one.
        $DB->set_field(rule::TABLE, 'enabled', 1, ['id' => $rule->get('id')]);
        testable_observer::process_with($event, $conditions);
        $this->assertSame([], $this->members($oldcohort));
        $this->assertSame([$user], $this->members($newcohort));
    }

    /**
     * A rule deleted since it was read writes nothing.
     */
    public function test_a_deleted_rule_writes_nothing(): void {
        global $DB;

        [$user] = $this->users(1);
        $rule = $this->rule_with(['userids' => [$user]]);
        $DB->delete_records(rule::TABLE, ['id' => $rule->get('id')]);

        rule_manager::process_rule($rule);
        $this->assertSame([], $this->members((int) $rule->get('cohortid')));
    }

    /**
     * What a manager changes in mid-run, and the direction of the writes under way.
     *
     * @return array
     */
    public static function midrun_provider(): array {
        return [
            'disabled while removing' => ['enabled', false],
            'disabled while adding' => ['enabled', true],
            'moved while removing' => ['cohortid', false],
            'moved while adding' => ['cohortid', true],
            'edited and enabled again while adding' => ['timemodified', true],
        ];
    }

    /**
     * A rule disabled or moved while it is processed stops at the next chunk of writes.
     *
     * @param string $field The stored field that changes after the first write.
     * @param bool $add Whether the run adds members (else it removes them).
     */
    #[DataProvider('midrun_provider')]
    public function test_a_run_stops_when_the_rule_changes(string $field, bool $add): void {
        global $DB;

        $count = rule_manager::PROCESSING_SIZE + 20;
        $users = $this->users($count);

        // The control: left alone, the run writes everyone.
        $control = $this->rule_with(['userids' => $add ? $users : []], $add ? [] : $users);
        rule_manager::process_rule($control);
        $this->assertCount($add ? $count : 0, $this->members((int) $control->get('cohortid')));

        $rule = $this->rule_with(['userids' => $add ? $users : []], $add ? [] : $users);
        $cohortid = (int) $rule->get('cohortid');
        $newcohortid = (int) $this->getDataGenerator()->create_cohort()->id;
        self::$onmembership = function () use ($DB, $rule, $field, $newcohortid): void {
            $value = match ($field) {
                'enabled' => 0,
                'cohortid' => $newcohortid,
                'timemodified' => time() + MINSECS,
            };
            $DB->set_field(rule::TABLE, $field, $value, ['id' => $rule->get('id')]);
        };
        \core\event\manager::phpunit_replace_observers([[
            'eventname' => '\\' . ($add ? cohort_member_added::class : cohort_member_removed::class),
            'callback' => [self::class, 'on_membership'],
        ]]);
        rule_manager::process_rule($rule);

        $written = $add ? rule_manager::PROCESSING_SIZE : $count - rule_manager::PROCESSING_SIZE;
        $this->assertCount($written, $this->members($cohortid));
        $this->assertSame([], $this->members($newcohortid));
    }

    /** @var \Closure|null What {@see self::on_membership()} does. */
    private static $onmembership = null;

    /**
     * Observer the tests above put in the place of the site's.
     */
    public static function on_membership(): void {
        (self::$onmembership)();
    }

    /**
     * A bulk run checks the rule again between chunks, and while it replays one the database refused.
     */
    public function test_a_bulk_run_stops_when_the_rule_changes(): void {
        global $DB;

        set_config('bulkprocessingevents', 1, 'tool_dynamic_cohorts');
        $count = rule_manager::PROCESSING_SIZE + 20;
        $users = $this->users($count);
        [$member] = $this->users(1);
        $rules = [];
        self::$onmembership = function () use ($DB, &$rules): void {
            $DB->set_field(rule::TABLE, 'enabled', 0, ['id' => end($rules)->get('id')]);
        };
        $observers = [['eventname' => '\\' . cohort_member_added::class, 'callback' => [self::class, 'on_membership']]];

        // The control: nobody disables the rule, so it adds and then removes.
        $rules[] = $this->rule_with(['userids' => $users], [$member], 1);
        rule_manager::process_rule($rules[0]);
        $this->assertSame($users, $this->members((int) $rules[0]->get('cohortid')));

        // Disabled once the first chunk is in: the removals, which come after it, are not made.
        \core\event\manager::phpunit_replace_observers($observers);
        $rules[] = $this->rule_with(['userids' => $users], [$member], 1);
        rule_manager::process_rule($rules[1]);
        $this->assertCount($count + 1, $this->members((int) $rules[1]->get('cohortid')));

        // The batch insert is refused, so its members go in one by one.
        $rules[] = $this->rule_with(['userids' => $users], [$member], 1);
        $spy = new database_spy($DB);
        $spy->before = function (string $method, array $arguments): void {
            if ($method === 'insert_records' && $arguments[0] === 'cohort_members') {
                throw new \dml_write_exception('Refused by the test');
            }
        };
        $this->with_spy($spy, fn() => rule_manager::process_rule($rules[2]));
        $this->assertCount(rule_manager::PROCESSING_SIZE + 1, $this->members((int) $rules[2]->get('cohortid')));
    }

    /**
     * How a run writes, in which direction, and for whom.
     *
     * @return array
     */
    public static function write_path_provider(): array {
        return [
            'add, one by one, whole rule' => [0, true, false],
            'remove, one by one, whole rule' => [0, false, false],
            'add, in bulk, whole rule' => [1, true, false],
            'remove, in bulk, whole rule' => [1, false, false],
            'add, one by one, one user' => [0, true, true],
            'remove, one by one, one user' => [0, false, true],
            'add, in bulk, one user' => [1, true, true],
            'remove, in bulk, one user' => [1, false, true],
        ];
    }

    /**
     * A rule disabled while its users are being read writes nobody.
     *
     * @param int $bulk 1 for bulk processing.
     * @param bool $add Whether the run adds a member (else it removes one).
     * @param bool $oneuser Whether to process one user, as an event does.
     */
    #[DataProvider('write_path_provider')]
    public function test_a_rule_disabled_during_the_read_writes_nothing(int $bulk, bool $add, bool $oneuser): void {
        global $DB;

        $users = $this->users(1);
        $userid = $oneuser ? $users[0] : null;
        $rule = $this->rule_with(['userids' => $add ? $users : []], $add ? [] : $users, $bulk);
        $cohortid = (int) $rule->get('cohortid');

        $real = $DB;
        $spy = new database_spy($DB);
        $spy->before = function (string $method) use ($real, $rule): void {
            if ($method === 'get_recordset_sql') {
                $real->set_field(rule::TABLE, 'enabled', 0, ['id' => $rule->get('id')]);
            }
        };
        $this->with_spy($spy, fn() => rule_manager::process_rule($rule, $userid));
        $this->assertSame($add ? [] : $users, $this->members($cohortid));

        // The control: enabled again and left alone, it writes.
        $DB->set_field(rule::TABLE, 'enabled', 1, ['id' => $rule->get('id')]);
        rule_manager::process_rule($rule, $userid);
        $this->assertSame($add ? $users : [], $this->members($cohortid));
    }

    /**
     * What a run finds wrong with a rule, and the read during which the rule is edited.
     *
     * @return array
     */
    public static function stale_verdict_provider(): array {
        return [
            'the database refuses the SQL' => [['badsql' => 1], 'get_recordset_sql', null],
            'a condition breaks during the reads' => [['breakafter' => 1], 'get_recordset_sql', null],
            'a condition was broken already' => [['broken' => 1], 'get_records', condition::TABLE],
            'the cohort is gone' => [[], 'get_record', 'cohort'],
        ];
    }

    /**
     * A run whose rule is edited meanwhile does not mark the edited rule broken: it judged the old one.
     *
     * @param array $configdata Config data of the condition.
     * @param string $method The database call before which the edit is stored.
     * @param string|null $table The table that call reads, null for any.
     */
    #[DataProvider('stale_verdict_provider')]
    public function test_a_rule_edited_during_the_read_is_not_marked_broken(
        array $configdata,
        string $method,
        ?string $table
    ): void {
        global $DB;

        [$member, $other] = $this->users(2);

        foreach ([true, false] as $edited) {
            hostile_condition::$brokencalls = 0;
            $rule = $this->rule_with($configdata + ['userids' => [$other]], [$member]);
            if ($table === 'cohort') {
                $DB->delete_records('cohort', ['id' => $rule->get('cohortid')]);
            }
            $spy = $edited ? $this->editing_spy($rule, $method, $table) : new database_spy($DB);
            $sink = $this->redirectEvents();
            $this->with_spy($spy, fn() => rule_manager::process_rule($rule));
            $failures = array_filter($sink->get_events(), fn($event) => $event instanceof matching_failed);
            $sink->close();

            // Without the edit, the control, the same run does mark the rule and alerts its managers.
            $this->assertSame([$member], $this->members((int) $rule->get('cohortid')));
            $this->assertSame($edited ? 0 : 1, (int) $DB->get_field(rule::TABLE, 'broken', ['id' => $rule->get('id')]));
            $this->assertCount($edited ? 0 : 1, \core\task\manager::get_adhoc_tasks(notify_rule_broken::class));
            $this->assertCount(!$edited && isset($configdata['badsql']) ? 1 : 0, $failures);
        }
    }

    /**
     * The number of users the old conditions match is not kept for a rule edited while they were counted.
     *
     * @param bool $page Whether the rules page counts (else a run does).
     */
    #[DataProvider('count_provider')]
    public function test_a_rule_edited_during_the_read_keeps_no_count(bool $page): void {
        global $DB;

        $users = $this->users(2);
        $cache = \cache::make('tool_dynamic_cohorts', 'matchinguserscount');
        $count = $page ? rule_manager::get_matching_users_count(...) : rule_manager::process_rule(...);

        $rule = $this->rule_with(['userids' => $users]);
        $spy = $this->editing_spy($rule, $page ? 'get_record_sql' : 'get_recordset_sql');
        $this->with_spy($spy, fn() => $count($rule));
        $this->assertNull($spy->before, 'The premise: the rule was edited.');
        $this->assertFalse($cache->get($rule->get('id')));

        // The control: left alone, the number is kept.
        $control = $this->rule_with(['userids' => $users]);
        $count($control);
        $this->assertSame(2, (int) $cache->get($control->get('id')));
    }

    /**
     * Who counts the users a rule matches.
     *
     * @return array
     */
    public static function count_provider(): array {
        return ['a run' => [false], 'the rules page' => [true]];
    }

    /**
     * A rule edited after its last check is not marked broken for the writes the old one made.
     */
    public function test_a_rule_edited_before_the_write_limit_is_not_marked_broken(): void {
        global $DB;

        $users = $this->users(2);
        \core\event\manager::phpunit_replace_observers([[
            'eventname' => '\\' . cohort_member_added::class,
            'callback' => [self::class, 'on_membership'],
        ]]);

        foreach ([true, false] as $edited) {
            $rule = $this->rule_with(['userids' => $users]);
            // With the first user in, whichever it is, nobody has a write left.
            self::$onmembership = function () use ($rule, $users, $edited): void {
                foreach ($users as $userid) {
                    while (membership_write_guard::allow((int) $rule->get('id'), $userid)) {
                        continue;
                    }
                }
                if ($edited) {
                    $this->edit($rule);
                }
            };
            rule_manager::process_rule($rule);

            // Without the edit, the control, reaching the limit does mark the rule.
            $this->assertCount(1, $this->members((int) $rule->get('cohortid')));
            $this->assertSame($edited ? 0 : 1, (int) $DB->get_field(rule::TABLE, 'broken', ['id' => $rule->get('id')]));
            $this->assertTrue(membership_write_guard::is_stopped((int) $rule->get('id')));
        }
    }

    /**
     * Leave a rule as another request's save does: disabled, and with nothing cached.
     *
     * @param rule $rule The rule.
     */
    private function edit(rule $rule): void {
        global $DB;

        $DB->update_record(rule::TABLE, (object) [
            'id' => $rule->get('id'),
            'enabled' => 0,
            'timemodified' => time() + MINSECS,
        ]);
        rule::purge_caches((int) $rule->get('id'));
    }

    /**
     * A spy that edits a rule just before a database call.
     *
     * @param rule $rule The rule.
     * @param string $method The call.
     * @param string|null $table The table it reads, null for any.
     * @return database_spy
     */
    private function editing_spy(rule $rule, string $method, ?string $table = null): database_spy {
        global $DB;

        $spy = new database_spy($DB);
        $spy->before = function (string $called, array $arguments) use ($spy, $rule, $method, $table): void {
            if ($called === $method && ($table === null || $arguments[0] === $table)) {
                $spy->before = null;
                $this->edit($rule);
            }
        };
        return $spy;
    }

    /**
     * The database works out the difference: a cohort in step reads none of its members.
     */
    public function test_a_cohort_in_step_reads_no_members(): void {
        global $DB;

        $users = $this->users(30);
        $rule = $this->rule_with(['userids' => $users], $users);

        $spy = new database_spy($DB);
        $this->with_spy($spy, fn() => rule_manager::process_rule($rule));
        $this->assertSame(0, $spy->most_rows('cohort_members'));
        $this->assertSame($users, $this->members((int) $rule->get('cohortid')));

        // The control: with two members out of step, those two are read.
        $DB->delete_records_list('cohort_members', 'userid', array_slice($users, 0, 2));
        $spy = new database_spy($DB);
        $this->with_spy($spy, fn() => rule_manager::process_rule($rule));
        $this->assertSame(2, $spy->most_rows('cohort_members'));
        $this->assertSame($users, $this->members((int) $rule->get('cohortid')));
    }

    /**
     * A run adds each user once however many rows the conditions join, and refreshes the count of matches.
     */
    public function test_a_run_adds_each_user_once_and_refreshes_the_count(): void {
        [$twice, $once, $member] = $this->users(3);
        $first = $this->rule_with(null, [$twice, $once]);
        $second = $this->rule_with(null, [$twice]);
        $rule = $this->rule_with([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF,
            'cohort_membership_value' => [(string) $first->get('cohortid'), (string) $second->get('cohortid')],
        ], [$once, $member], 1, cohort_membership::class);

        $cache = \cache::make('tool_dynamic_cohorts', 'matchinguserscount');
        $cache->set($rule->get('id'), 50);
        rule_manager::process_rule($rule);
        $this->assertSame([$twice, $once], $this->members((int) $rule->get('cohortid')));
        $this->assertSame(2, $cache->get($rule->get('id')));

        // One user's processing says nothing about the total.
        rule_manager::process_rule($rule, $twice);
        $this->assertSame(2, $cache->get($rule->get('id')));
    }

    /**
     * Rules leave out the guest account and unconfirmed accounts, as core's cohort page does.
     */
    public function test_guest_and_unconfirmed_accounts_are_never_matched(): void {
        global $CFG;

        $confirmed = (int) $this->getDataGenerator()->create_user()->id;
        $unconfirmed = (int) $this->getDataGenerator()->create_user(['confirmed' => 0])->id;
        $guest = (int) $CFG->siteguest;
        $rule = $this->rule_with(['userids' => [$confirmed, $unconfirmed, $guest]]);

        $this->assertSame([$confirmed], array_map('intval', array_keys(rule_manager::get_matching_users($rule))));
        $this->assertSame(1, (int) rule_manager::get_matching_users_count($rule));
        rule_manager::process_rule($rule);
        $this->assertSame([$confirmed], $this->members((int) $rule->get('cohortid')));
    }

    /**
     * The user whose event finds a rule broken is not recorded as the person who updated it.
     */
    public function test_breaking_a_rule_leaves_its_author(): void {
        global $DB;

        $author = $this->getDataGenerator()->create_user();
        $student = $this->getDataGenerator()->create_user();
        $this->setUser($author);
        $rule = $this->rule_with(['broken' => 1]);
        $this->assertSame((int) $author->id, (int) $rule->get('usermodified'));

        $this->setUser($student);
        rule_manager::process_rule($rule, (int) $student->id);

        $row = $DB->get_record(rule::TABLE, ['id' => $rule->get('id')], '*', MUST_EXIST);
        $this->assertSame(1, (int) $row->broken);
        $this->assertSame((int) $author->id, (int) $row->usermodified);
        $this->assertCount(0, privacy\provider::get_contexts_for_userid((int) $student->id));
        $this->assertCount(1, privacy\provider::get_contexts_for_userid((int) $author->id));
    }
}
