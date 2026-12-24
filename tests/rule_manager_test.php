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
use core\event\cohort_member_removed;
use core\event\cohort_member_added;
use moodle_exception;
use tool_dynamic_cohorts\event\rule_created;
use tool_dynamic_cohorts\event\rule_deleted;
use tool_dynamic_cohorts\event\rule_updated;
use tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\cohort_membership;
use tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\user_profile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for rule manager class.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2024 Catalyst IT
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\tool_dynamic_cohorts\rule_manager::class)]
final class rule_manager_test extends \advanced_testcase {
    /**
     * Give the site its event observers back: core's own reset leaves replaced ones for one more test.
     */
    protected function tearDown(): void {
        \core\event\manager::phpunit_reset();
        parent::tearDown();
    }

    /**
     * Get condition instance for testing.
     *
     * @param string $classname Class name.
     * @param array $configdata Config data to be set.
     * @return condition_base
     */
    protected function get_condition(string $classname, array $configdata = []): condition_base {
        $condition = condition_base::get_instance(0, (object)['classname' => $classname]);
        $condition->set_config_data($configdata);

        return $condition;
    }

    /**
     * Test building rule data for form.
     */
    public function test_build_rule_data_for_form(): void {
        $this->resetAfterTest();

        $rule = new rule(0, (object)['name' => 'Test rule', 'cohortid' => 0, 'description' => 'Test description']);
        $instance = $this->get_condition(
            'tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\user_profile',
            [
                'profilefield' => 'username',
                'username_operator' => condition_base::TEXT_IS_EQUAL_TO,
                'username_value' => 'user1',
            ]
        );

        $instance->get_record()->set('ruleid', $rule->get('id'));
        $instance->get_record()->set('sortorder', 0);
        $instance->get_record()->save();

        $condition = condition::get_record(['id' => $instance->get_record()->get('id')]);
        $conditions[] = (array) $condition->to_record() +
            ['description' => $instance->get_config_description()] +
            ['name' => $instance->get_name()] +
            ['broken' => false];

        $expected = [
            'name' => 'Test rule',
            'description' => 'Test description',
            'cohortid' => 0,
            'enabled' => 0,
            'bulkprocessing' => 0,
            'broken' => 0,
            'operator' => rule_manager::CONDITIONS_OPERATOR_AND,
            'realtime' => 1,
            'id' => 0,
            'timecreated' => 0,
            'timemodified' => 0,
            'usermodified' => 0,
            'conditionjson' => json_encode($conditions),
        ];

        $this->assertSame($expected, rule_manager::build_data_for_form($rule));
    }

    /**
     * Data provider for testing test_process_rule_form_with_invalid_data.
     *
     * @return array
     */
    public static function process_rule_form_with_invalid_data_provider(): array {
        return [
            [[]],
            [['name' => 'Test']],
            [['enabled' => 1]],
            [['cohortid' => 1]],
            [['description' => '']],
            [['conditionjson' => '']],
            [['enabled' => 1, 'cohortid' => 1, 'description' => '', 'conditionjson' => '']],
            [['name' => 'Test', 'cohortid' => 1, 'description' => '', 'conditionjson' => '']],
            [['name' => 'Test', 'enabled' => 1, 'description' => '', 'conditionjson' => '']],
            [['name' => 'Test', 'enabled' => 1, 'cohortid' => 1, 'conditionjson' => '']],
            [['name' => 'Test', 'enabled' => 1, 'cohortid' => 1, 'description' => '']],
            [['name' => 'Test', 'enabled' => 1, 'cohortid' => 1, 'description' => '', 'conditionjson' => '']],
        ];
    }

    /**
     * Test processing rules with invalid data.
     *
     * @param array $formdata Broken form data
     */
    #[DataProvider('process_rule_form_with_invalid_data_provider')]
    public function test_process_rule_form_with_invalid_data(array $formdata): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage('Invalid rule data');

        rule_manager::process_form((object)$formdata);
    }

    /**
     * Test new rules are created when processing form data.
     */
    public function test_process_rule_form_new_rule(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertEquals(0, $DB->count_records(rule::TABLE));

        $cohort1 = $this->getDataGenerator()->create_cohort();
        $cohort2 = $this->getDataGenerator()->create_cohort();
        $cohort3 = $this->getDataGenerator()->create_cohort();

        $formdata = ['name' => 'Test', 'cohortid' => $cohort1->id, 'description' => '',
            'conditionjson' => '', 'bulkprocessing' => 1, 'realtime' => 1, 'operator' => rule_manager::CONDITIONS_OPERATOR_AND];

        $rule = rule_manager::process_form((object)$formdata);
        $this->assertEquals(1, $DB->count_records(rule::TABLE));

        $rule = rule::get_record(['id' => $rule->get('id')]);
        unset($formdata['conditionjson']);
        foreach ($formdata as $field => $value) {
            $this->assertEquals($value, $rule->get($field));
        }

        $formdata = ['name' => 'Test', 'cohortid' => $cohort2->id, 'description' => '',
            'conditionjson' => '', 'bulkprocessing' => 1, 'realtime' => 0, 'operator' => rule_manager::CONDITIONS_OPERATOR_AND];
        $rule = rule_manager::process_form((object)$formdata);
        $this->assertEquals(2, $DB->count_records(rule::TABLE));

        $rule = rule::get_record(['id' => $rule->get('id')]);
        unset($formdata['conditionjson']);
        foreach ($formdata as $field => $value) {
            $this->assertEquals($value, $rule->get($field));
        }

        $cohort = $this->getDataGenerator()->create_cohort();
        $formdata = ['name' => 'Test1', 'cohortid' => $cohort3->id, 'description' => '',
            'conditionjson' => '', 'bulkprocessing' => 0, 'realtime' => 1, 'operator' => rule_manager::CONDITIONS_OPERATOR_AND];
        $rule = rule_manager::process_form((object)$formdata);
        $this->assertEquals(3, $DB->count_records(rule::TABLE));

        $rule = rule::get_record(['id' => $rule->get('id')]);
        unset($formdata['conditionjson']);
        foreach ($formdata as $field => $value) {
            $this->assertEquals($value, $rule->get($field));
        }
    }

    /**
     * Test existing rules are updated when processing form data.
     */
    public function test_process_rule_form_existing_rule(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertEquals(0, $DB->count_records(rule::TABLE));

        $cohort = $this->getDataGenerator()->create_cohort();
        $formdata = ['name' => 'Test', 'cohortid' => $cohort->id, 'description' => ''];
        $rule = new rule(0, (object)$formdata);
        $rule->create();

        $this->assertEquals(1, $DB->count_records(rule::TABLE));
        unset($formdata['conditionjson']);
        foreach ($formdata as $field => $value) {
            $this->assertEquals($value, $rule->get($field));
        }

        $cohort = $this->getDataGenerator()->create_cohort();
        $formdata = ['id' => $rule->get('id'), 'name' => 'Test1', 'cohortid' => $cohort->id,
            'description' => 'D', 'conditionjson' => '', 'bulkprocessing' => 1, 'realtime' => 1,
            'operator' => rule_manager::CONDITIONS_OPERATOR_AND];
        $rule = rule_manager::process_form((object)$formdata);
        $this->assertEquals(1, $DB->count_records(rule::TABLE));

        $rule = rule::get_record(['id' => $rule->get('id')]);
        unset($formdata['conditionjson']);
        foreach ($formdata as $field => $value) {
            $this->assertEquals($value, $rule->get($field));
        }
    }

    /**
     * Test trying to submit form data and sending not existing cohort.
     */
    public function test_process_rule_form_with_not_existing_cohort(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage('Invalid rule data. Cohort is invalid: 999');

        $formdata = ['name' => 'Test', 'cohortid' => 999, 'description' => '', 'conditionjson' => '',
            'bulkprocessing' => 1, 'realtime' => 1, 'operator' => rule_manager::CONDITIONS_OPERATOR_AND];
        rule_manager::process_form((object)$formdata);
    }

    /**
     * Test trying to submit form data and sending a cohort taken by other component.
     */
    public function test_process_rule_form_with_cohort_managed_by_other_component(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $cohort = $this->getDataGenerator()->create_cohort(['component' => 'mod_assign']);
        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage('Invalid rule data. Cohort is invalid: ' . $cohort->id);

        $formdata = ['name' => 'Test', 'cohortid' => $cohort->id, 'description' => '',
            'conditionjson' => '', 'bulkprocessing' => 1, 'realtime' => 1, 'operator' => rule_manager::CONDITIONS_OPERATOR_AND];
        rule_manager::process_form((object)$formdata);
    }

    /**
     * Test trying to submit form data and sending a cohort taken by other rule.
     */
    public function test_process_rule_form_with_cohort_managed_by_another_rule(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $cohort = $this->getDataGenerator()->create_cohort(['component' => 'tool_dynamic_cohorts']);
        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage('Cohort ' . $cohort->id . ' is already managed by tool_dynamic_cohorts');

        $formdata = ['name' => 'Test1', 'cohortid' => $cohort->id, 'description' => 'D', 'conditionjson' => '',
            'bulkprocessing' => 1, 'realtime' => 1, 'operator' => rule_manager::CONDITIONS_OPERATOR_AND];
        rule_manager::process_form((object)$formdata);
        $this->assertEquals('tool_dynamic_cohorts', $DB->get_field('cohort', 'component', ['id' => $cohort->id]));

        // Trying to make a new rule with a cohort that is already taken. Should throw exception.
        $formdata = ['name' => 'Test2', 'cohortid' => $cohort->id, 'description' => 'D',
            'conditionjson' => '', 'bulkprocessing' => 1, 'realtime' => 1, 'operator' => rule_manager::CONDITIONS_OPERATOR_AND];
        rule_manager::process_form((object)$formdata);
    }

    /**
     * Test submitting form data keeps cohort.
     */
    public function test_process_rule_form_update_rule_form_keeping_cohort(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $cohort = $this->getDataGenerator()->create_cohort();

        $formdata = ['name' => 'Test1', 'cohortid' => $cohort->id, 'description' => 'D',
            'conditionjson' => '', 'bulkprocessing' => 1, 'realtime' => 1, 'operator' => rule_manager::CONDITIONS_OPERATOR_AND];
        $rule = rule_manager::process_form((object)$formdata);
        $this->assertEquals('tool_dynamic_cohorts', $DB->get_field('cohort', 'component', ['id' => $cohort->id]));

        // Update the rule, changing the name. Should work as cohort is the same.
        $formdata = ['id' => $rule->get('id'), 'name' => 'Test1',
            'cohortid' => $cohort->id, 'description' => 'D', 'conditionjson' => '',
            'bulkprocessing' => 1, 'realtime' => 1, 'operator' => rule_manager::CONDITIONS_OPERATOR_AND];
        rule_manager::process_form((object)$formdata);

        $this->assertEquals('tool_dynamic_cohorts', $DB->get_field('cohort', 'component', ['id' => $cohort->id]));
    }

    /**
     * Test triggering events.
     */
    public function test_process_rule_form_triggers_events(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $cohort = $this->getDataGenerator()->create_cohort();

        $eventsink = $this->redirectEvents();
        $formdata = ['name' => 'Test1', 'cohortid' => $cohort->id, 'description' => 'D',
            'conditionjson' => '', 'bulkprocessing' => 1, 'realtime' => 1, 'operator' => rule_manager::CONDITIONS_OPERATOR_AND];
        $rule = rule_manager::process_form((object) $formdata);

        $events = array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof rule_created;
        });

        $this->assertCount(1, $events);
        $this->assertEquals($rule->get('id'), reset($events)->other['ruleid']);
        $eventsink->clear();

        // Update the rule, changing the name. Should work as cohort is the same.
        $formdata = ['id' => $rule->get('id'), 'name' => 'Test1',
            'cohortid' => $cohort->id, 'description' => 'D', 'conditionjson' => '', 'bulkprocessing' => 1,
            'realtime' => 1, 'operator' => rule_manager::CONDITIONS_OPERATOR_AND];
        rule_manager::process_form((object) $formdata);

        $events = array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof rule_updated;
        });

        $this->assertCount(1, $events);
        $this->assertEquals($rule->get('id'), reset($events)->other['ruleid']);
        $eventsink->clear();
    }

    /**
     * Test trying to submit form data and sending a cohort taken by other component.
     */
    public function test_process_rule_form_without_condition_data(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $cohort = $this->getDataGenerator()->create_cohort(['component' => 'tool_dynamic_cohorts']);
        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage('Invalid rule data. Missing condition data.');

        $formdata = ['name' => 'Test', 'cohortid' => $cohort->id, 'description' => '', 'bulkprocessing' => 1,
            'realtime' => 1, 'operator' => rule_manager::CONDITIONS_OPERATOR_AND];
        rule_manager::process_form((object)$formdata);
    }

    /**
     * Test conditions created when processing rule form data.
     */
    public function test_process_rule_form_with_conditions(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $cohort = $this->getDataGenerator()->create_cohort();

        $this->assertEquals(0, $DB->count_records(rule::TABLE));

        // Creating rule without conditions.
        $formdata = ['name' => 'Test', 'cohortid' => $cohort->id, 'description' => '',
            'conditionjson' => '', 'bulkprocessing' => 1, 'realtime' => 1, 'operator' => rule_manager::CONDITIONS_OPERATOR_AND];
        $rule = rule_manager::process_form((object)$formdata);

        // No conditions yet. Rule should be ok.
        $this->assertFalse($rule->is_broken());
        // Rules disabled by default.
        $this->assertFalse($rule->is_enabled());

        $this->assertEquals(1, $DB->count_records(rule::TABLE));
        $this->assertCount(0, $rule->get_condition_records());

        // Updating the rule with 3 new conditions, but flag isconditionschanged is not set. Each one
        // names a course that does not exist: a real condition class, valid config, but broken.
        $completed = 'tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\course_completed';
        $conditionjson = json_encode([
            ['id' => 0, 'classname' => $completed, 'sortorder' => 0, 'configdata' => '{"courseid":999991}'],
            ['id' => 0, 'classname' => $completed, 'sortorder' => 1, 'configdata' => '{"courseid":999992}'],
            ['id' => 0, 'classname' => $completed, 'sortorder' => 2, 'configdata' => '{"courseid":999993}'],
        ]);

        $formdata = ['id' => $rule->get('id'), 'name' => 'Test', 'enabled' => 1, 'cohortid' => $cohort->id,
            'description' => '', 'conditionjson' => $conditionjson, 'bulkprocessing' => 1,
            'realtime' => 1, 'operator' => rule_manager::CONDITIONS_OPERATOR_AND];
        $rule = rule_manager::process_form((object)$formdata);
        $this->assertEquals(1, $DB->count_records(rule::TABLE));
        $this->assertCount(0, $rule->get_condition_records());

        // No conditions yet. Rule should be ok.
        $this->assertFalse($rule->is_broken());
        // Rules disabled by default.
        $this->assertFalse($rule->is_enabled());

        // Updating the rule with 3 new conditions. Expecting 3 new conditions to be created.
        $formdata = ['id' => $rule->get('id'), 'name' => 'Test', 'enabled' => 1, 'cohortid' => $cohort->id,
            'description' => '', 'conditionjson' => $conditionjson, 'isconditionschanged' => true,
            'realtime' => 1, 'bulkprocessing' => 1, 'operator' => rule_manager::CONDITIONS_OPERATOR_AND];
        $rule = rule_manager::process_form((object)$formdata);
        $this->assertEquals(1, $DB->count_records(rule::TABLE));
        $this->assertCount(3, $rule->get_condition_records());

        // Rule should be broken as all conditions are broken (their courses do not exist).
        $this->assertTrue($rule->is_broken());
        $this->assertFalse($rule->is_enabled());

        $courseids = function (rule $rule): array {
            $ids = [];
            foreach (condition::get_records(['ruleid' => $rule->get('id')]) as $condition) {
                $ids[] = json_decode($condition->get('configdata'), true)['courseid'];
            }
            sort($ids);
            return $ids;
        };
        $this->assertSame([999991, 999992, 999993], $courseids($rule));

        // Updating the rule with 1 new condition, 1 deleted condition (sortorder 1) and
        // two updated conditions (course changed). Expecting 1 new condition, 2 updated and 1 deleted.
        $conditions = $rule->get_condition_records();
        $conditionjson = [];

        foreach ($conditions as $condition) {
            if ($condition->get('sortorder') != 1) {
                $courseid = json_decode($condition->get('configdata'), true)['courseid'] + 10;
                $conditionjson[] = [
                    'id' => $condition->get('id'),
                    'classname' => $completed,
                    'sortorder' => $condition->get('sortorder'),
                    'configdata' => json_encode(['courseid' => $courseid]),
                ];
            }
        }

        $conditionjson[] = ['id' => 0, 'classname' => $completed, 'sortorder' => 2, 'configdata' => '{"courseid":999994}'];
        $conditionjson = json_encode($conditionjson);

        $formdata = ['id' => $rule->get('id'), 'name' => 'Test', 'enabled' => 1, 'cohortid' => $cohort->id,
            'description' => '', 'conditionjson' => $conditionjson, 'isconditionschanged' => true,
            'realtime' => 1, 'bulkprocessing' => 1, 'operator' => rule_manager::CONDITIONS_OPERATOR_AND];
        $rule = rule_manager::process_form((object)$formdata);
        $this->assertEquals(1, $DB->count_records(rule::TABLE));
        $this->assertCount(3, $rule->get_condition_records());
        $this->assertTrue($rule->is_broken());
        $this->assertFalse($rule->is_enabled());

        $this->assertSame([999994, 1000001, 1000003], $courseids($rule));

        $formdata = ['id' => $rule->get('id'), 'name' => 'Test', 'enabled' => 1, 'cohortid' => $cohort->id,
            'description' => '', 'conditionjson' => '', 'isconditionschanged' => true,
            'realtime' => 1, 'bulkprocessing' => 1, 'operator' => rule_manager::CONDITIONS_OPERATOR_AND];
        $rule = rule_manager::process_form((object)$formdata);
        $this->assertEquals(1, $DB->count_records(rule::TABLE));
        $this->assertCount(0, $rule->get_condition_records());

        // Should be unbroken as all broken conditions are gone.
        $this->assertFalse($rule->is_broken());
        // Rules are disabled by default.
        $this->assertFalse($rule->is_enabled());
    }

    /**
     * A refused condition rolls the whole rule save back: no rule, and the cohort is not claimed.
     */
    public function test_process_rule_form_refused_condition_writes_nothing(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        // Otherwise the test's own transaction is the outermost one, and rolling back the
        // delegated transaction in process_form() is deferred until the test ends.
        $this->preventResetByRollback();
        $cohort = $this->getDataGenerator()->create_cohort();

        $conditionjson = json_encode([
            ['id' => 0, 'classname' => 'tool_dynamic_cohorts\not_a_condition', 'sortorder' => 0, 'configdata' => '{}'],
        ]);
        $formdata = ['name' => 'Test', 'cohortid' => $cohort->id, 'description' => '', 'conditionjson' => $conditionjson,
            'isconditionschanged' => true, 'bulkprocessing' => 1, 'realtime' => 1,
            'operator' => rule_manager::CONDITIONS_OPERATOR_AND];

        try {
            rule_manager::process_form((object)$formdata);
            $this->fail('A rule with an unknown condition class was saved.');
        } catch (moodle_exception $exception) {
            $this->assertStringContainsString('Unknown condition', $exception->getMessage());
        }

        $this->assertEquals(0, $DB->count_records(rule::TABLE));
        $this->assertEquals(0, $DB->count_records(condition::TABLE));
        $this->assertSame('', (string) $DB->get_field('cohort', 'component', ['id' => $cohort->id]));
    }

    /**
     * Test rule deleting clear all related tables.
     */
    public function test_deleting_rule_deletes_all_related_records(): void {
        global $DB;

        $this->resetAfterTest();

        $this->assertSame(0, $DB->count_records(rule::TABLE));
        $this->assertSame(0, $DB->count_records(condition::TABLE));

        $cohort = $this->getDataGenerator()->create_cohort();

        $rule = new rule(0, (object)['name' => 'Test rule', 'cohortid' => $cohort->id]);
        $rule->save();

        $condition = new condition(0, (object)['ruleid' => $rule->get('id'), 'classname' => 'test', 'sortorder' => 0]);
        $condition->save();

        $this->assertSame(1, $DB->count_records(rule::TABLE));
        $this->assertSame(1, $DB->count_records(condition::TABLE));

        rule_manager::delete_rule($rule);
        $this->assertSame(0, $DB->count_records(rule::TABLE));
        $this->assertSame(0, $DB->count_records(condition::TABLE));
    }

    /**
     * Test cohorts are getting released after related rules are deleted.
     */
    public function test_deleting_rule_releases_cohorts(): void {
        global $DB;

        $this->resetAfterTest();

        $cohort1 = $this->getDataGenerator()->create_cohort();
        $cohort2 = $this->getDataGenerator()->create_cohort();
        $this->assertEquals('', $DB->get_field('cohort', 'component', ['id' => $cohort1->id]));
        $this->assertEquals('', $DB->get_field('cohort', 'component', ['id' => $cohort2->id]));

        $rule1 = new rule(0, (object)['name' => 'Test rule', 'cohortid' => $cohort1->id]);
        $rule1->save();
        cohort_manager::manage_cohort($cohort1->id);

        $this->assertEquals('tool_dynamic_cohorts', $DB->get_field('cohort', 'component', ['id' => $cohort1->id]));

        $rule2 = new rule(0, (object)['name' => 'Test rule 2', 'cohortid' => $cohort2->id]);
        $rule2->save();
        cohort_manager::manage_cohort($cohort2->id);
        $this->assertEquals('tool_dynamic_cohorts', $DB->get_field('cohort', 'component', ['id' => $cohort1->id]));

        rule_manager::delete_rule($rule1);
        $this->assertEquals('tool_dynamic_cohorts', $DB->get_field('cohort', 'component', ['id' => $cohort2->id]));

        rule_manager::delete_rule($rule2);
        $this->assertEquals('', $DB->get_field('cohort', 'component', ['id' => $cohort2->id]));
    }

    /**
     * Test deleting a rule triggers event.
     */
    public function test_deleting_rule_triggers_event(): void {
        $this->resetAfterTest();

        $cohort = $this->getDataGenerator()->create_cohort(['component' => 'tool_dynamic_cohorts']);

        $rule = new rule(0, (object)['name' => 'Test rule', 'cohortid' => $cohort->id]);
        $rule->save();
        $expectedruleid = $rule->get('id');

        $eventsink = $this->redirectEvents();

        rule_manager::delete_rule($rule);

        $events = array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof rule_deleted;
        });

        $this->assertCount(1, $events);
        $this->assertEquals($expectedruleid, reset($events)->other['ruleid']);
    }

    /**
     * Basic test for get matching users to make sure it all works.
     */
    public function test_get_matching_users(): void {
        $this->resetAfterTest();

        $user1 = $this->getDataGenerator()->create_user(['username' => 'user1username']);
        $user2 = $this->getDataGenerator()->create_user(['username' => 'user2username']);
        $user3 = $this->getDataGenerator()->create_user(['username' => 'test']);

        $cohort = $this->getDataGenerator()->create_cohort();

        $rule = new rule(0, (object)['name' => 'Test rule 1', 'cohortid' => $cohort->id]);
        $rule->save();

        $condition = user_profile::get_instance(0, (object)['ruleid' => $rule->get('id'), 'sortorder' => 1]);
        $condition->set_config_data([
            'profilefield' => 'username',
            'username_operator' => condition_base::TEXT_IS_EQUAL_TO,
            'username_value' => 'user1username',
        ]);
        $condition->get_record()->save();

        $users = rule_manager::get_matching_users($rule);

        $this->assertArrayHasKey($user1->id, $users);
        $this->assertArrayNotHasKey($user2->id, $users);
        $this->assertArrayNotHasKey($user3->id, $users);

        $this->assertEquals(1, rule_manager::get_matching_users_count($rule));
    }

    /**
     * Basic test for get matching users with or logic to make sure it all works.
     */
    public function test_get_matching_users_or_logic(): void {
        $this->resetAfterTest();

        $this->getDataGenerator()->create_user(['username' => 'user1username']);
        $this->getDataGenerator()->create_user(['username' => 'user2username']);
        $this->getDataGenerator()->create_user(['username' => 'test']);

        $cohort = $this->getDataGenerator()->create_cohort();

        $rule = new rule(0, (object)['name' => 'Test rule 1', 'cohortid' => $cohort->id,
            'operator' => rule_manager::CONDITIONS_OPERATOR_OR]);
        $rule->save();

        $condition = user_profile::get_instance(0, (object)['ruleid' => $rule->get('id'), 'sortorder' => 1]);
        $condition->set_config_data([
            'profilefield' => 'username',
            'username_operator' => condition_base::TEXT_IS_EQUAL_TO,
            'username_value' => 'user1username',
        ]);
        $condition->get_record()->save();

        $condition = user_profile::get_instance(0, (object)['ruleid' => $rule->get('id'), 'sortorder' => 1]);
        $condition->set_config_data([
            'profilefield' => 'username',
            'username_operator' => condition_base::TEXT_IS_EQUAL_TO,
            'username_value' => 'user2username',
        ]);
        $condition->get_record()->save();
        $this->assertEquals(2, rule_manager::get_matching_users_count($rule));
    }

    /**
     * Test rule processing.
     */
    public function test_rule_processing(): void {
        global $DB;

        $this->resetAfterTest();

        $user1 = $this->getDataGenerator()->create_user(['username' => 'user1']);
        $user2 = $this->getDataGenerator()->create_user(['username' => 'user2']);
        $user3 = $this->getDataGenerator()->create_user(['username' => 'test']);

        $cohort1 = $this->getDataGenerator()->create_cohort();
        $cohort2 = $this->getDataGenerator()->create_cohort();

        cohort_add_member($cohort1->id, $user1->id);
        cohort_add_member($cohort1->id, $user2->id);
        cohort_add_member($cohort1->id, $user3->id);

        $rule = new rule(0, (object)['name' => 'Test rule 1', 'cohortid' => $cohort2->id]);
        $rule->save();

        $condition = cohort_membership::get_instance(0, (object)['ruleid' => $rule->get('id'), 'sortorder' => 0]);
        $condition->set_config_data([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF,
            'cohort_membership_value' => [$cohort1->id],
        ]);
        $condition->get_record()->save();

        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user1->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user2->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user3->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user1->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user2->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user3->id]));

        $eventsink = $this->redirectEvents();

        // Rule disabled by default.
        rule_manager::process_rule($rule);
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user1->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user2->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user3->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user1->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user2->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user3->id]));

        $events = array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof cohort_member_removed;
        });
        $this->assertCount(0, $events);

        $events = array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof cohort_member_added;
        });
        $this->assertCount(0, $events);

        $eventsink->clear();

        // Enable rule and get all users added to Cohort2.
        $rule->set('enabled', 1);
        $rule->save();
        rule_manager::process_rule($rule);
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user1->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user2->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user3->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user1->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user2->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user3->id]));

        $events = array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof cohort_member_removed;
        });
        $this->assertCount(0, $events);

        $events = array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof cohort_member_added;
        });
        $this->assertCount(3, $events);

        $eventsink->clear();

        // Now change the condition and let all users to be removed from Cohort2.
        $condition->set_config_data([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_NOT_MEMBER_OF,
            'cohort_membership_value' => [$cohort1->id],
        ]);
        $condition->get_record()->save();

        rule_manager::process_rule($rule);
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user1->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user2->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user3->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user1->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user2->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user3->id]));

        $events = array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof cohort_member_removed;
        });
        $this->assertCount(3, $events);
        $eventsink->clear();

        // Create a new user and check if we can process him individually.
        $user4 = $this->getDataGenerator()->create_user(['username' => 'user4']);
        rule_manager::process_rule($rule, $user4->id);

        $events = array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof cohort_member_added;
        });
        $this->assertCount(1, $events);
        $eventsink->clear();

        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user1->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user2->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user3->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user4->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user1->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user2->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user3->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user4->id]));
    }

    /**
     * Test rule processing in bulk.
     */
    public function test_rule_processing_with_bulk_processing_enabled(): void {
        global $DB;

        $this->resetAfterTest();

        $user1 = $this->getDataGenerator()->create_user(['username' => 'user1']);
        $user2 = $this->getDataGenerator()->create_user(['username' => 'user2']);
        $user3 = $this->getDataGenerator()->create_user(['username' => 'test']);

        $cohort1 = $this->getDataGenerator()->create_cohort();
        $cohort2 = $this->getDataGenerator()->create_cohort();

        cohort_add_member($cohort1->id, $user1->id);
        cohort_add_member($cohort1->id, $user2->id);
        cohort_add_member($cohort1->id, $user3->id);

        $rule = new rule(0, (object)['name' => 'Test rule 1', 'cohortid' => $cohort2->id, 'bulkprocessing' => 1]);
        $rule->save();

        $condition = cohort_membership::get_instance(0, (object)['ruleid' => $rule->get('id'), 'sortorder' => 0]);
        $condition->set_config_data([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF,
            'cohort_membership_value' => [$cohort1->id],
        ]);
        $condition->get_record()->save();

        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user1->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user2->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user3->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user1->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user2->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user3->id]));

        $eventsink = $this->redirectEvents();

        // Rule disabled by default.
        rule_manager::process_rule($rule);
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user1->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user2->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user3->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user1->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user2->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user3->id]));

        $events = array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof cohort_member_removed;
        });
        $this->assertCount(0, $events);

        $events = array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof cohort_member_added;
        });
        $this->assertCount(0, $events);

        $eventsink->clear();

        $rule->set('enabled', 1);
        $rule->save();
        rule_manager::process_rule($rule);
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user1->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user2->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user3->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user1->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user2->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user3->id]));

        $events = array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof cohort_member_removed;
        });
        $this->assertCount(0, $events);

        $events = array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof cohort_member_added;
        });
        $this->assertCount(0, $events);

        $eventsink->clear();

        // Now change the condition and let all users to be removed from Cohort2.
        $condition->set_config_data([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_NOT_MEMBER_OF,
            'cohort_membership_value' => [$cohort1->id],
        ]);
        $condition->get_record()->save();

        rule_manager::process_rule($rule);
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user1->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user2->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user3->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user1->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user2->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user3->id]));

        $events = array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof cohort_member_removed;
        });
        $this->assertCount(0, $events);
        $eventsink->clear();

        // Create a new user and check if we can process him individually.
        $user4 = $this->getDataGenerator()->create_user(['username' => 'user4']);
        rule_manager::process_rule($rule, $user4->id);

        $events = array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof cohort_member_added;
        });
        $this->assertCount(0, $events);
        $eventsink->clear();

        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user1->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user2->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user3->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort1->id, 'userid' => $user4->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user1->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user2->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user3->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user4->id]));
    }


    /**
     * Test that bulk processing triggers cohort member events when bulkprocessingevents is on.
     *
     * test_rule_processing_with_bulk_processing_enabled() is the control: the same rule with
     * the setting at its default triggers none.
     */
    public function test_rule_processing_with_bulk_processing_and_bulk_events_enabled(): void {
        global $DB;

        $this->resetAfterTest();

        set_config('bulkprocessingevents', 1, 'tool_dynamic_cohorts');

        $user1 = $this->getDataGenerator()->create_user(['username' => 'user1']);
        $user2 = $this->getDataGenerator()->create_user(['username' => 'user2']);

        $cohort1 = $this->getDataGenerator()->create_cohort();
        $cohort2 = $this->getDataGenerator()->create_cohort();

        cohort_add_member($cohort1->id, $user1->id);
        cohort_add_member($cohort1->id, $user2->id);

        $rule = new rule(0, (object)['name' => 'Test rule 1', 'cohortid' => $cohort2->id, 'bulkprocessing' => 1, 'enabled' => 1]);
        $rule->save();

        $condition = cohort_membership::get_instance(0, (object)['ruleid' => $rule->get('id'), 'sortorder' => 0]);
        $condition->set_config_data([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF,
            'cohort_membership_value' => [$cohort1->id],
        ]);
        $condition->get_record()->save();

        $eventsink = $this->redirectEvents();

        rule_manager::process_rule($rule);

        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user1->id]));
        $this->assertTrue($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user2->id]));

        $addedevents = array_values(array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof cohort_member_added;
        }));
        $this->assertCount(2, $addedevents);
        $relateduserids = array_map(fn($event) => (int) $event->relateduserid, $addedevents);
        sort($relateduserids);
        $this->assertSame([(int) $user1->id, (int) $user2->id], $relateduserids);
        foreach ($addedevents as $event) {
            $this->assertEquals($cohort2->id, $event->objectid);
            $this->assertEquals(\core\context\system::instance()->id, $event->contextid);
        }

        $eventsink->clear();

        // Now let both users be removed from cohort2.
        $condition->set_config_data([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_NOT_MEMBER_OF,
            'cohort_membership_value' => [$cohort1->id],
        ]);
        $condition->get_record()->save();

        rule_manager::process_rule($rule);

        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user1->id]));
        $this->assertFalse($DB->record_exists('cohort_members', ['cohortid' => $cohort2->id, 'userid' => $user2->id]));

        $removedevents = array_values(array_filter($eventsink->get_events(), function ($event) {
            return $event instanceof cohort_member_removed;
        }));
        $this->assertCount(2, $removedevents);
        $relateduserids = array_map(fn($event) => (int) $event->relateduserid, $removedevents);
        sort($relateduserids);
        $this->assertSame([(int) $user1->id, (int) $user2->id], $relateduserids);
        foreach ($removedevents as $event) {
            $this->assertEquals($cohort2->id, $event->objectid);
        }
    }
    /**
     * Test getting rules with condition.
     */
    public function test_get_rules_with_condition(): void {
        $this->resetAfterTest();

        $rule1 = new rule(0, (object)['name' => 'Test rule1 1', 'enabled' => 1]);
        $rule1->save();

        $rule2 = new rule(0, (object)['name' => 'Test rule1 2', 'enabled' => 0]);
        $rule2->save();

        $rule3 = new rule(0, (object)['name' => 'Test rule1 3', 'enabled' => 1]);
        $rule3->save();

        $classname = 'tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\user_profile';
        $cache = cache::make('tool_dynamic_cohorts', 'rulesconditions');
        $key = $classname;

        $this->assertFalse($cache->get($key));

        $condition1 = $this->get_condition($classname);
        $record1 = $condition1->get_record();
        $record1->set('ruleid', $rule1->get('id'));
        $record1->set('sortorder', 0);
        $record1->save();

        $condition2 = $this->get_condition($classname);
        $record2 = $condition2->get_record();
        $record2->set('ruleid', $rule2->get('id'));
        $record2->set('sortorder', 0);
        $record2->save();

        $condition3 = $this->get_condition($classname);
        $record3 = $condition3->get_record();
        $record3->set('ruleid', $rule3->get('id'));
        $record3->set('sortorder', 0);
        $record3->save();

        $rules = rule_manager::get_rules_with_condition($condition1);

        $this->assertCount(2, $rules);
        $this->assertArrayHasKey($rule1->get('id'), $rules);
        $this->assertArrayHasKey($rule3->get('id'), $rules);
        $this->assertSame($rules, $cache->get($key));

        $rule1->delete();
        $this->assertFalse($cache->get($key));

        $rules = rule_manager::get_rules_with_condition($condition1);
        $this->assertSame($rules, $cache->get($key));

        $rule2->save();
        $this->assertFalse($cache->get($key));

        $rules = rule_manager::get_rules_with_condition($condition1);
        $this->assertSame($rules, $cache->get($key));

        $rule4 = new rule(0, (object)['name' => 'Test rule1 3', 'enabled' => 1]);
        $rule4->save();
        $this->assertFalse($cache->get($key));
    }

    /**
     * Testing logical operator text.
     */
    public function test_get_logical_operator_text(): void {
        $this->assertSame('AND', rule_manager::get_logical_operator_text(0));
        $this->assertSame('OR', rule_manager::get_logical_operator_text(rand(1, 1000)));
    }

    /**
     * Test that a list of matching users is cached.
     */
    public function test_matching_users_get_cached(): void {
        $this->resetAfterTest();

        $user1 = $this->getDataGenerator()->create_user(['username' => 'user1username']);
        $user2 = $this->getDataGenerator()->create_user(['username' => 'user2username']);
        $user3 = $this->getDataGenerator()->create_user(['username' => 'test']);

        $cohort = $this->getDataGenerator()->create_cohort();

        $rule = new rule(0, (object)['name' => 'Test rule 1', 'cohortid' => $cohort->id]);
        $rule->save();

        $condition = user_profile::get_instance(0, (object)['ruleid' => $rule->get('id'), 'sortorder' => 1]);
        $condition->set_config_data([
            'profilefield' => 'username',
            'username_operator' => condition_base::TEXT_IS_EQUAL_TO,
            'username_value' => 'user1username',
        ]);
        $condition->get_record()->save();

        $cache = cache::make('tool_dynamic_cohorts', 'matchinguserscount');

        // Empty cache initially.
        $this->assertFalse($cache->get($rule->get('id')));

        $users = rule_manager::get_matching_users($rule);
        $this->assertEquals(1, rule_manager::get_matching_users_count($rule));

        $this->assertArrayHasKey($user1->id, $users);
        $this->assertArrayNotHasKey($user2->id, $users);
        $this->assertArrayNotHasKey($user3->id, $users);

        // Should be only one matching user and the count value should be cached.
        $this->assertSame(1, $cache->get($rule->get('id')));

        // Hack into the cached value and check if cached result is returned.
        $cache->set($rule->get('id'), 50);
        $this->assertEquals(50, rule_manager::get_matching_users_count($rule));

        // Get the users again and check that cache is reset.
        rule_manager::get_matching_users($rule);
        $this->assertSame(1, $cache->get($rule->get('id')));
    }

    /**
     * The number the rules page shows is computed again after a few minutes, also for a disabled rule.
     */
    public function test_matching_users_count_expires(): void {
        $this->resetAfterTest();
        $this->getDataGenerator()->create_user(['username' => 'match1']);
        $rule = new rule(0, (object) ['name' => 'Disabled', 'cohortid' => $this->getDataGenerator()->create_cohort()->id]);
        $rule->save();
        $condition = user_profile::get_instance(0, (object) ['ruleid' => $rule->get('id'), 'sortorder' => 1]);
        $condition->set_config_data([
            'profilefield' => 'username',
            'username_operator' => condition_base::TEXT_STARTS_WITH,
            'username_value' => 'match',
        ]);
        $condition->get_record()->save();

        $this->assertEquals(1, rule_manager::get_matching_users_count($rule));
        $this->getDataGenerator()->create_user(['username' => 'match2']);
        // The control: within its life the cached number is the answer.
        $this->assertEquals(1, rule_manager::get_matching_users_count($rule));

        $now = new \ReflectionProperty(\core_cache\cache::class, 'now');
        $before = \core_cache\cache::now(true);
        $now->setValue(null, $before + HOURSECS);
        try {
            $this->assertEquals(2, rule_manager::get_matching_users_count($rule));
        } finally {
            $now->setValue(null, $before);
        }
    }

    /**
     * A save clears the caches again once it is committed: a reader may have stored the old rows meanwhile.
     */
    public function test_a_save_and_a_deletion_purge_after_the_commit(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->preventResetByRollback();
        $cohort = $this->getDataGenerator()->create_cohort();
        $names = ['rulesconditions', 'conditionrecords'];

        /* Core runs a buffered event as the transaction commits, after the last write inside it: what
           this stores is what another request that read the old rows would. */
        foreach ([rule_created::class, rule_deleted::class] as $eventname) {
            \core\event\manager::phpunit_replace_observers([[
                'eventname' => '\\' . $eventname,
                'callback' => [self::class, 'store_stale_rows'],
                'internal' => false,
            ]]);
            self::$stalestored = 0;
            if ($eventname === rule_created::class) {
                $rule = rule_manager::process_form((object) ['name' => 'Test', 'cohortid' => $cohort->id, 'description' => '',
                    'conditionjson' => '', 'bulkprocessing' => 0, 'realtime' => 1,
                    'operator' => rule_manager::CONDITIONS_OPERATOR_AND]);
            } else {
                rule_manager::delete_rule($rule);
            }
            $this->assertSame(1, self::$stalestored, 'The premise: the old rows were stored after the last write.');
            foreach ($names as $name) {
                $this->assertFalse(cache::make('tool_dynamic_cohorts', $name)->get('stale'), "{$name}, {$eventname}");
            }
        }
    }

    /**
     * A save and a deletion go by the stored conditions, whatever the cache holds.
     */
    public function test_a_save_and_a_deletion_read_the_stored_conditions(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $cohort = $this->getDataGenerator()->create_cohort();
        $rule = new rule(0, (object) ['name' => 'Test', 'cohortid' => $cohort->id]);
        $rule->save();

        // Written past this process's caches, as another node writes it.
        $warm = function () use ($DB, $rule): int {
            $DB->delete_records(condition::TABLE, ['ruleid' => $rule->get('id')]);
            cache::make('tool_dynamic_cohorts', 'conditionrecords')->purge();
            $this->assertSame([], $rule->get_condition_records());
            $id = (int) $DB->insert_record(condition::TABLE, (object) ['ruleid' => $rule->get('id'), 'sortorder' => 0,
                'classname' => 'gone', 'configdata' => '{}', 'usermodified' => 0, 'timecreated' => 0, 'timemodified' => 0]);
            $this->assertSame([], $rule->get_condition_records(), 'The premise: the cached list is the old one.');
            return $id;
        };

        $id = $warm();
        $formdata = fn(bool $changed): \stdClass => (object) ['id' => $rule->get('id'), 'name' => 'Test', 'description' => '',
            'cohortid' => $cohort->id, 'bulkprocessing' => 0, 'realtime' => 1, 'isconditionschanged' => $changed,
            'operator' => rule_manager::CONDITIONS_OPERATOR_AND,
            'conditionjson' => json_encode([['id' => $id, 'classname' => 'gone', 'sortorder' => 0, 'configdata' => '{}']])];
        rule_manager::process_form($formdata(true));
        $this->assertEquals([$id], array_values($DB->get_fieldset(condition::TABLE, 'id', ['ruleid' => $rule->get('id')])));

        // Its class does not exist, so the saved rule is broken: decided on the stored condition too.
        $warm();
        $this->assertTrue(rule_manager::process_form($formdata(false))->is_broken());

        $warm();
        rule_manager::delete_rule(new rule($rule->get('id')));
        $this->assertSame(0, $DB->count_records(condition::TABLE));
    }

    /** @var int How many times {@see self::store_stale_rows()} ran. */
    private static $stalestored = 0;

    /**
     * Observer that stores old rows in the plugin's caches, as a request that read them before a commit does.
     */
    public static function store_stale_rows(): void {
        self::$stalestored++;
        foreach (['rulesconditions', 'conditionrecords'] as $name) {
            cache::make('tool_dynamic_cohorts', $name)->set('stale', ['old']);
        }
    }
}
