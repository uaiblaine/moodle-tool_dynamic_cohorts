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

use moodle_exception;
use PHPUnit\Framework\Attributes\CoversClass;
use tool_dynamic_cohorts\fixtures\refusing_lock_factory;
use tool_dynamic_cohorts\local\rule_graph;
use tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\cohort_membership;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/admin/tool/dynamic_cohorts/tests/fixtures/refusing_lock_factory.php');

/**
 * Saving a rule: no membership loop through other rules, one rule per cohort under a lock.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(rule_manager::class)]
#[CoversClass(rule_graph::class)]
final class rule_save_guard_test extends \advanced_testcase {
    /**
     * Every test saves as the administrator: only the guard under test may refuse.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * A stored rule on a cohort with one cohort membership condition.
     *
     * @param int $cohortid The cohort the rule fills.
     * @param array $targets Ids of the cohorts the condition reads.
     * @param int $enabled Whether the rule is enabled.
     * @return rule
     */
    private function stored_rule(int $cohortid, array $targets, int $enabled = 1): rule {
        global $DB;

        $rule = new rule(0, (object) ['name' => 'Stored', 'enabled' => $enabled, 'cohortid' => $cohortid, 'realtime' => 1]);
        $rule->save();
        $record = new condition(0, (object) [
            'ruleid' => $rule->get('id'),
            'classname' => cohort_membership::class,
            'sortorder' => 0,
            'configdata' => json_encode([
                'cohort_membership_operator' => cohort_membership::OPERATOR_IS_NOT_MEMBER_OF,
                'cohort_membership_value' => array_map('strval', $targets),
            ]),
        ]);
        $record->save();
        $DB->set_field('cohort', 'component', 'tool_dynamic_cohorts', ['id' => $cohortid]);
        return $rule;
    }

    /**
     * Form data for a rule with one cohort membership condition.
     *
     * @param int $cohortid The cohort the rule fills.
     * @param array $targets Ids of the cohorts the condition reads.
     * @return \stdClass
     */
    private function form_with_membership(int $cohortid, array $targets): \stdClass {
        return (object) [
            'name' => 'New',
            'cohortid' => $cohortid,
            'description' => '',
            'bulkprocessing' => 0,
            'realtime' => 1,
            'operator' => rule_manager::CONDITIONS_OPERATOR_AND,
            'isconditionschanged' => 1,
            'conditionjson' => json_encode([[
                'id' => 0,
                'classname' => cohort_membership::class,
                'sortorder' => 0,
                'configdata' => json_encode([
                    'cohort_membership_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF,
                    'cohort_membership_value' => array_map('strval', $targets),
                ]),
            ]]),
        ];
    }

    /**
     * Form data for a rule with no condition.
     *
     * @param int $cohortid The cohort the rule fills.
     * @return \stdClass
     */
    private function form_without_conditions(int $cohortid): \stdClass {
        $form = $this->form_with_membership($cohortid, []);
        $form->conditionjson = '';
        unset($form->isconditionschanged);
        return $form;
    }

    /**
     * Save, and return the error code of a refusal or null.
     *
     * @param \stdClass $formdata Form data.
     * @return string|null
     */
    private function save(\stdClass $formdata): ?string {
        try {
            rule_manager::process_form($formdata);
            return null;
        } catch (moodle_exception $exception) {
            return $exception->errorcode;
        }
    }

    /**
     * A new rule on Y reading X is refused while X's rule reads Y, even disabled; reading Z is saved.
     */
    public function test_a_new_rule_closing_a_loop_is_refused(): void {
        global $DB;

        $x = $this->getDataGenerator()->create_cohort();
        $y = $this->getDataGenerator()->create_cohort();
        $z = $this->getDataGenerator()->create_cohort();
        // Disabled: enabling it later would start the loop, so it counts.
        $this->stored_rule((int) $x->id, [(int) $y->id], 0);

        $this->assertSame('rulecycle', $this->save($this->form_with_membership((int) $y->id, [(int) $x->id])));
        $this->assertSame(1, $DB->count_records(rule::TABLE));
        $this->assertSame('', (string) $DB->get_field('cohort', 'component', ['id' => $y->id]));
        $this->assertSame(1, $DB->count_records(condition::TABLE));

        // Control: the same rule reading a cohort no rule depends on is saved.
        $this->assertNull($this->save($this->form_with_membership((int) $y->id, [(int) $z->id])));
        $this->assertSame(2, $DB->count_records(rule::TABLE));
        $this->assertSame('tool_dynamic_cohorts', $DB->get_field('cohort', 'component', ['id' => $y->id]));
    }

    /**
     * The loop is found through another rule: X reads Y, Y reads Z, a rule on Z reading X is refused.
     */
    public function test_a_loop_through_several_rules_is_refused(): void {
        global $DB;

        $x = $this->getDataGenerator()->create_cohort();
        $y = $this->getDataGenerator()->create_cohort();
        $z = $this->getDataGenerator()->create_cohort();
        $w = $this->getDataGenerator()->create_cohort();
        $this->stored_rule((int) $x->id, [(int) $y->id]);
        $this->stored_rule((int) $y->id, [(int) $z->id]);

        $this->assertSame('rulecycle', $this->save($this->form_with_membership((int) $z->id, [(int) $x->id])));
        $this->assertSame(2, $DB->count_records(rule::TABLE));

        // Control: W reading X closes nothing, nothing reads W.
        $this->assertNull($this->save($this->form_with_membership((int) $w->id, [(int) $x->id])));
        $this->assertSame(3, $DB->count_records(rule::TABLE));
    }

    /**
     * Moving a rule to another cohort with its conditions kept is checked too.
     */
    public function test_moving_a_rule_into_a_loop_is_refused(): void {
        global $DB;

        $x = $this->getDataGenerator()->create_cohort();
        $y = $this->getDataGenerator()->create_cohort();
        $v = $this->getDataGenerator()->create_cohort();
        $w = $this->getDataGenerator()->create_cohort();
        $this->stored_rule((int) $x->id, [(int) $y->id]);
        // The rule on W reads X. Moved to Y, it would read X while X's rule reads Y.
        $moved = $this->stored_rule((int) $w->id, [(int) $x->id]);

        $form = (object) [
            'id' => $moved->get('id'),
            'name' => 'Moved',
            'cohortid' => $y->id,
            'description' => '',
            'bulkprocessing' => 0,
            'realtime' => 1,
            'operator' => rule_manager::CONDITIONS_OPERATOR_AND,
            'conditionjson' => '',
        ];
        $this->assertSame('rulecycle', $this->save($form));
        $this->assertEquals($w->id, $DB->get_field(rule::TABLE, 'cohortid', ['id' => $moved->get('id')]));

        // Control: moving it to a cohort nothing reads is saved.
        $form->cohortid = $v->id;
        $this->assertNull($this->save($form));
        $this->assertEquals($v->id, $DB->get_field(rule::TABLE, 'cohortid', ['id' => $moved->get('id')]));
    }

    /**
     * A save whose save lock cannot be had writes nothing and says so; with the lock it saves.
     */
    public function test_a_save_without_the_save_lock_is_refused(): void {
        global $CFG, $DB;

        $cohort = $this->getDataGenerator()->create_cohort();
        $form = $this->form_without_conditions((int) $cohort->id);

        refusing_lock_factory::$asked = [];
        $CFG->lock_factory = refusing_lock_factory::class;
        $this->assertSame('cohortbusy', $this->save($form));
        $this->assertSame([rule_manager::SAVE_LOCK_KEY], refusing_lock_factory::$asked);
        $this->assertSame(0, $DB->count_records(rule::TABLE));
        $this->assertSame('', (string) $DB->get_field('cohort', 'component', ['id' => $cohort->id]));

        // Control: with a factory that grants it, the same save goes through.
        $CFG->lock_factory = '\core\lock\db_record_lock_factory';
        $this->assertNull($this->save($form));
        $this->assertSame(1, $DB->count_records(rule::TABLE));
    }

    /**
     * The lock is released after a save and after a refusal taken under it.
     */
    public function test_the_save_lock_is_released(): void {
        global $CFG;

        $CFG->lock_factory = '\core\lock\db_record_lock_factory';
        $factory = \core\lock\lock_config::get_lock_factory('tool_dynamic_cohorts');

        $x = $this->getDataGenerator()->create_cohort();
        $y = $this->getDataGenerator()->create_cohort();
        $this->stored_rule((int) $x->id, [(int) $y->id]);

        // Control: this factory refuses a lock already held, in the same process.
        $held = $factory->get_lock(rule_manager::SAVE_LOCK_KEY, 0);
        $this->assertNotFalse($held);
        $this->assertFalse($factory->get_lock(rule_manager::SAVE_LOCK_KEY, 0));
        $held->release();

        // Refused under the lock (a loop), then saved: both leave the lock free.
        $this->assertSame('rulecycle', $this->save($this->form_with_membership((int) $y->id, [(int) $x->id])));
        $lock = $factory->get_lock(rule_manager::SAVE_LOCK_KEY, 0);
        $this->assertNotFalse($lock);
        $lock->release();

        $this->assertNull($this->save($this->form_without_conditions((int) $y->id)));
        $lock = $factory->get_lock(rule_manager::SAVE_LOCK_KEY, 0);
        $this->assertNotFalse($lock);
        $lock->release();
    }
}
