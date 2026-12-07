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

namespace tool_dynamic_cohorts\local;

use core\event\cohort_member_added;
use core\event\cohort_member_removed;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use tool_dynamic_cohorts\condition_base;
use tool_dynamic_cohorts\event\matching_failed;
use tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\cohort_membership;
use tool_dynamic_cohorts\rule;
use tool_dynamic_cohorts\rule_manager;
use tool_dynamic_cohorts\task\notify_rule_broken;
use tool_dynamic_cohorts\task\process_rule;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/cohort/lib.php');

/**
 * Two realtime rules that feed each other must not rewrite a user's membership forever.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(membership_write_guard::class)]
#[CoversClass(rule_manager::class)]
final class membership_write_guard_test extends \advanced_testcase {
    /**
     * Every test starts from an empty per-process count: the guard's state is static.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        membership_write_guard::reset();
        set_config('realtime', 1, 'tool_dynamic_cohorts');
    }

    /**
     * Forget the counts this test left behind.
     */
    protected function tearDown(): void {
        membership_write_guard::reset();
        parent::tearDown();
    }

    /**
     * An enabled realtime rule on a cohort with one cohort membership condition.
     *
     * @param int $cohortid The cohort the rule fills.
     * @param int $operator cohort_membership::OPERATOR_IS_MEMBER_OF or OPERATOR_IS_NOT_MEMBER_OF.
     * @param array $targets Ids of the cohorts the condition reads.
     * @param int $bulk 1 for bulk processing.
     * @return rule
     */
    private function membership_rule(int $cohortid, int $operator, array $targets, int $bulk = 0): rule {
        $rule = new rule(0, (object) [
            'name' => 'Rule on ' . $cohortid,
            'enabled' => 1,
            'cohortid' => $cohortid,
            'realtime' => 1,
            'bulkprocessing' => $bulk,
        ]);
        $rule->save();

        $condition = condition_base::get_instance(0, (object) ['classname' => cohort_membership::class]);
        $condition->set_config_data([
            'cohort_membership_operator' => $operator,
            'cohort_membership_value' => array_map('strval', $targets),
        ]);
        $record = $condition->get_record();
        $record->set('ruleid', $rule->get('id'));
        $record->set('sortorder', 0);
        $record->save();

        return $rule;
    }

    /**
     * The queued alerts, as [ruleid, reason] pairs.
     *
     * @return array
     */
    private function queued_alerts(): array {
        $alerts = [];
        foreach (\core\task\manager::get_adhoc_tasks(notify_rule_broken::class) as $task) {
            $data = $task->get_custom_data();
            $alerts[] = [(int) $data->ruleid, (string) $data->reason];
        }
        return $alerts;
    }

    /**
     * Rule 1 fills X with the users NOT in Y, rule 2 fills Y with the users in X: the loop stops.
     *
     * Without the guard this test never returns: core drains the event buffer with no limit.
     */
    public function test_two_rules_feeding_each_other_stop(): void {
        $this->preventResetByRollback();

        $x = $this->getDataGenerator()->create_cohort();
        $y = $this->getDataGenerator()->create_cohort();
        $unrelated = $this->getDataGenerator()->create_cohort();
        $user = $this->getDataGenerator()->create_user();

        $rule1 = $this->membership_rule((int) $x->id, cohort_membership::OPERATOR_IS_NOT_MEMBER_OF, [(int) $y->id]);
        $rule2 = $this->membership_rule((int) $y->id, cohort_membership::OPERATOR_IS_MEMBER_OF, [(int) $x->id]);

        // An event that has nothing to do with either cohort starts it.
        cohort_add_member($unrelated->id, $user->id);

        $rule1 = rule::get_record(['id' => $rule1->get('id')]);
        $rule2 = rule::get_record(['id' => $rule2->get('id')]);
        $broken = array_values(array_filter([$rule1, $rule2], fn(rule $rule): bool => $rule->is_broken()));
        $this->assertCount(1, $broken, 'Exactly one rule of the loop is stopped.');
        $this->assertFalse($broken[0]->is_enabled());

        // Bounded: neither rule wrote the user's membership more than the limit allows.
        foreach ([$rule1, $rule2] as $rule) {
            $this->assertLessThanOrEqual(
                membership_write_guard::LIMIT,
                membership_write_guard::writes((int) $rule->get('id'), (int) $user->id)
            );
        }
        $this->assertSame(
            membership_write_guard::LIMIT,
            membership_write_guard::writes((int) $broken[0]->get('id'), (int) $user->id)
        );

        // Its managers are told once, with the reason.
        $this->assertSame([[(int) $broken[0]->get('id'), rule::BROKEN_CYCLE]], $this->queued_alerts());
    }

    /**
     * Control: a chain that converges (X from Z, Y from X) is processed in full, nobody is stopped.
     */
    public function test_a_converging_chain_is_not_stopped(): void {
        $this->preventResetByRollback();

        $x = $this->getDataGenerator()->create_cohort();
        $y = $this->getDataGenerator()->create_cohort();
        $z = $this->getDataGenerator()->create_cohort();
        $user = $this->getDataGenerator()->create_user();

        $rule1 = $this->membership_rule((int) $x->id, cohort_membership::OPERATOR_IS_MEMBER_OF, [(int) $z->id]);
        $rule2 = $this->membership_rule((int) $y->id, cohort_membership::OPERATOR_IS_MEMBER_OF, [(int) $x->id]);

        cohort_add_member($z->id, $user->id);

        $this->assertTrue(cohort_is_member($x->id, $user->id));
        $this->assertTrue(cohort_is_member($y->id, $user->id));
        foreach ([$rule1, $rule2] as $rule) {
            $rule = rule::get_record(['id' => $rule->get('id')]);
            $this->assertFalse($rule->is_broken());
            $this->assertTrue($rule->is_enabled());
            $this->assertSame(1, membership_write_guard::writes((int) $rule->get('id'), (int) $user->id));
        }
        $this->assertSame([], $this->queued_alerts());
    }

    /**
     * Every write path: non-bulk add and remove, bulk insert and bulk delete.
     *
     * @return array
     */
    public static function write_path_provider(): array {
        return [
            'add, one by one' => [0, true],
            'remove, one by one' => [0, false],
            'add, in bulk' => [1, true],
            'remove, in bulk' => [1, false],
        ];
    }

    /**
     * A user whose allowance is spent is not written; another user of the same rule is (control).
     *
     * @param int $bulk 1 for bulk processing.
     * @param bool $add Whether the write is an add (else a remove).
     */
    #[DataProvider('write_path_provider')]
    public function test_a_spent_allowance_refuses_the_write(int $bulk, bool $add): void {
        global $DB;

        set_config('bulkprocessingevents', 1, 'tool_dynamic_cohorts');
        /* The writes counted here are this test's own: where a test runs outside a transaction
           (MariaDB), the observer would otherwise process the rule as the fixture adds members, and
           spend part of the allowance before it is counted below. */
        set_config('realtime', 0, 'tool_dynamic_cohorts');

        $x = $this->getDataGenerator()->create_cohort();
        $z = $this->getDataGenerator()->create_cohort();
        $control = $this->getDataGenerator()->create_user();
        $spent = $this->getDataGenerator()->create_user();

        $rule = $this->membership_rule((int) $x->id, cohort_membership::OPERATOR_IS_MEMBER_OF, [(int) $z->id], $bulk);
        foreach ([$control, $spent] as $user) {
            // Members of Z are added to X; members of X outside Z are removed.
            cohort_add_member($add ? $z->id : $x->id, $user->id);
        }

        $sink = $this->redirectEvents();

        // Control: the same rule writes a user with an allowance left.
        rule_manager::process_rule($rule, (int) $control->id);
        $this->assertSame($add, cohort_is_member($x->id, $control->id));
        $this->assertSame(1, membership_write_guard::writes((int) $rule->get('id'), (int) $control->id));

        for ($i = 0; $i < membership_write_guard::LIMIT; $i++) {
            $this->assertTrue(membership_write_guard::allow((int) $rule->get('id'), (int) $spent->id));
        }
        $sink->clear();
        rule_manager::process_rule($rule, (int) $spent->id);

        // Refused: membership unchanged, no membership event, the failure reported, the rule stopped.
        $this->assertSame(!$add, cohort_is_member($x->id, $spent->id));
        $classes = array_map(fn($event): string => get_class($event), $sink->get_events());
        $this->assertNotContains(cohort_member_added::class, $classes);
        $this->assertNotContains(cohort_member_removed::class, $classes);
        $this->assertContains(matching_failed::class, $classes);
        $this->assertTrue((bool) $DB->get_field(rule::TABLE, 'broken', ['id' => $rule->get('id')]));
        $this->assertFalse((bool) $DB->get_field(rule::TABLE, 'enabled', ['id' => $rule->get('id')]));
        $this->assertSame([[(int) $rule->get('id'), rule::BROKEN_CYCLE]], $this->queued_alerts());
        $sink->close();
    }

    /**
     * Once a rule is stopped in a process, a stale copy of it writes nothing more there.
     */
    public function test_a_stopped_rule_writes_nothing_more(): void {
        $x = $this->getDataGenerator()->create_cohort();
        $z = $this->getDataGenerator()->create_cohort();
        $user = $this->getDataGenerator()->create_user();
        cohort_add_member($z->id, $user->id);

        $rule = $this->membership_rule((int) $x->id, cohort_membership::OPERATOR_IS_MEMBER_OF, [(int) $z->id]);
        // A copy loaded before the stop, as a cron task holds it while a nested event stops the rule.
        $stale = rule::get_record(['id' => $rule->get('id')]);

        // Control: with the rule not stopped, the stale copy writes.
        $this->assertTrue($stale->is_enabled());
        $this->assertFalse(membership_write_guard::is_stopped((int) $rule->get('id')));

        $this->assertTrue(membership_write_guard::stop((int) $rule->get('id')));
        $this->assertFalse(membership_write_guard::stop((int) $rule->get('id')), 'A stop is reported once.');
        rule_manager::process_rule($stale, (int) $user->id);
        $this->assertFalse(cohort_is_member($x->id, $user->id));

        membership_write_guard::reset();
        rule_manager::process_rule($stale, (int) $user->id);
        $this->assertTrue(cohort_is_member($x->id, $user->id));
    }

    /**
     * The count starts again at a process_rule task, and only there.
     */
    public function test_the_count_resets_at_the_task_boundary(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $z = $this->getDataGenerator()->create_cohort();
        cohort_add_member($z->id, $user->id);

        $direct = $this->membership_rule(
            (int) $this->getDataGenerator()->create_cohort()->id,
            cohort_membership::OPERATOR_IS_MEMBER_OF,
            [(int) $z->id]
        );
        $bytask = $this->membership_rule(
            (int) $this->getDataGenerator()->create_cohort()->id,
            cohort_membership::OPERATOR_IS_MEMBER_OF,
            [(int) $z->id]
        );
        foreach ([$direct, $bytask] as $rule) {
            for ($i = 0; $i < membership_write_guard::LIMIT; $i++) {
                membership_write_guard::allow((int) $rule->get('id'), (int) $user->id);
            }
        }

        // Within the process: refused.
        rule_manager::process_rule($direct, (int) $user->id);
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $direct->get('cohortid'), 'userid' => $user->id]));

        // A task starts a new count: written.
        $task = new process_rule();
        $task->set_custom_data($bytask->get('id'));
        ob_start();
        $task->execute();
        ob_end_clean();
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $bytask->get('cohortid'), 'userid' => $user->id]));
        $this->assertFalse((bool) $DB->get_field(rule::TABLE, 'broken', ['id' => $bytask->get('id')]));
    }
}
