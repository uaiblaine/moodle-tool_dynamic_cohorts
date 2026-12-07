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

namespace tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition;

use tool_dynamic_cohorts\condition_base;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Unit tests for user_last_login condition class.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2024 Catalyst IT
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\user_last_login::class)]
final class user_last_login_test extends \advanced_testcase {
    /**
     * Get condition instance for testing.
     *
     * @param array $configdata Config data to be set.
     * @return condition_base
     */
    protected function get_condition(array $configdata = []): condition_base {
        $condition = condition_base::get_instance(0, (object)[
            'classname' => '\tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\user_last_login',
        ]);
        $condition->set_config_data($configdata);

        return $condition;
    }

    /**
     * Test retrieving of config data.
     */
    public function test_retrieving_configdata(): void {
        $formdata = (object)[
            'operator' => 3,
            'time' => 777777,
            'period_value' => 1,
            'period_type' => 'hour',
        ];

        $actual = $this->get_condition()::retrieve_config_data($formdata);
        $expected = [
            'operator' => 3,
            'time' => 777777,
            'period_value' => 1,
            'period_type' => 'hour',
        ];
        $this->assertEquals($expected, $actual);
    }

    /**
     * Test setting and getting config data.
     */
    public function test_set_and_get_configdata(): void {
        $condition = $this->get_condition([
            'operator' => 3,
            'time' => 777777,
            'period_value' => 1,
            'period_type' => 'hour',
        ]);

        $this->assertEquals(
            [
                'operator' => 3,
                'time' => 777777,
                'period_value' => 1,
                'period_type' => 'hour',
            ],
            $condition->get_config_data()
        );
    }

    /**
     * Test getting config description.
     */
    public function test_config_description(): void {
        $now = time();

        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_EVER,
            'time' => $now,
        ]);
        $this->assertSame('Users who have logged in at least once', $condition->get_config_description());

        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_NEVER,
            'time' => $now,
        ]);
        $this->assertSame('Users who have never logged in', $condition->get_config_description());

        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_IN_LAST,
            'time' => $now,
            'period_value' => 1,
            'period_type' => 'weeks',
        ]);
        $this->assertSame('Users who have logged in in the last 1 weeks', $condition->get_config_description());

        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_BEFORE,
            'time' => $now,
            'period_value' => 1,
            'period_type' => 'weeks',
        ]);
        $this->assertSame('Users who logged in before ' . userdate($now), $condition->get_config_description());

        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_AFTER,
            'time' => $now,
            'period_value' => 1,
            'period_type' => 'weeks',
        ]);
        $this->assertSame('Users who logged in after ' . userdate($now), $condition->get_config_description());
    }

    /**
     * Test is broken.
     */
    public function test_is_broken(): void {
        $condition = condition_base::get_instance(0, (object)[
            'classname' => '\tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\user_last_login',
        ]);
        $this->assertFalse($condition->is_broken());

        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_IN_LAST,
            'period_value' => 0,
            'period_type' => 'weeks',
        ]);
        $this->assertTrue($condition->is_broken());

        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_IN_LAST,
            'period_value' => 1,
            'period_type' => 'weeks',
        ]);
        $this->assertFalse($condition->is_broken());

        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_AFTER,
            'period_value' => 1,
            'period_type' => 'weeks',
            'time' => 0,
        ]);
        $this->assertTrue($condition->is_broken());

        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_AFTER,
            'period_value' => 1,
            'period_type' => 'weeks',
        ]);
        $this->assertTrue($condition->is_broken());

        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_BEFORE,
            'period_value' => 1,
            'period_type' => 'weeks',
            'time' => 0,
        ]);
        $this->assertTrue($condition->is_broken());

        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_BEFORE,
            'period_value' => 1,
            'period_type' => 'weeks',
        ]);
        $this->assertTrue($condition->is_broken());

        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_AFTER,
            'period_value' => 1,
            'period_type' => 'weeks',
            'time' => 7777,
        ]);
        $this->assertFalse($condition->is_broken());

        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_BEFORE,
            'period_value' => 1,
            'period_type' => 'weeks',
            'time' => 777,
        ]);
        $this->assertFalse($condition->is_broken());
    }

    /**
     * Test getting correct SQL.
     */
    public function test_get_sql_data(): void {
        global $DB;

        $now = time();

        $this->resetAfterTest();

        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();

        $totalusers = $DB->count_records('user');
        $this->assertTrue($totalusers > 2);

        // No one logged in so far. Should get all users.
        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_NEVER,
        ]);
        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        $this->assertCount($totalusers, $DB->get_records_sql($sql, $result->get_params()));

        // No one logged in so far. Should get no users.
        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_EVER,
        ]);
        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        $this->assertCount(0, $DB->get_records_sql($sql, $result->get_params()));

        // Emulate login for user 1 a week ago.
        $DB->set_field('user', 'lastaccess', $now - WEEKSECS, ['id' => $user1->id]);
        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        $actual = $DB->get_records_sql($sql, $result->get_params());
        $this->assertCount(1, $actual);
        $this->assertSame($user1->id, reset($actual)->id);

        // Emulate login for user 2 now.
        $DB->set_field('user', 'lastaccess', $now, ['id' => $user2->id]);

        // In the last day. Should be user 2.
        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_IN_LAST,
            'period_value' => 1,
            'period_type' => 'days',
        ]);
        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        $actual = $DB->get_records_sql($sql, $result->get_params());
        $this->assertCount(1, $actual);
        $this->assertSame($user2->id, reset($actual)->id);

        // In the last two weeks. Should be user 1 and 2.
        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_IN_LAST,
            'period_value' => 2,
            'period_type' => 'weeks',
        ]);
        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        $actual = $DB->get_records_sql($sql, $result->get_params());
        $this->assertCount(2, $actual);

        // After now. Should be user 2.
        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_AFTER,
            'time' => $now - 5,
        ]);
        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        $actual = $DB->get_records_sql($sql, $result->get_params());
        $this->assertCount(1, $actual);
        $this->assertSame($user2->id, reset($actual)->id);

        // Before now. Should be user 1.
        $condition = $this->get_condition([
            'operator' => user_last_login::OPERATOR_BEFORE,
            'time' => $now,
        ]);
        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        $actual = $DB->get_records_sql($sql, $result->get_params());
        $this->assertCount(1, $actual);
        $this->assertSame($user1->id, reset($actual)->id);
    }

    /**
     * Test events that the condition is listening to.
     */
    public function test_get_events(): void {
        $this->assertEquals([
            '\core\event\user_loggedin',
        ], $this->get_condition()->get_events());
    }

    /**
     * The period is a whole number from 1 to MAX_PERIOD_VALUE, of a type the form offers.
     */
    public function test_period_bounds(): void {
        $condition = $this->get_condition();
        $data = fn($value, string $type = 'days') => ['operator' => user_last_login::OPERATOR_IN_LAST,
            'period_value' => $value, 'period_type' => $type];

        foreach (['12abc', 0, -1, user_last_login::MAX_PERIOD_VALUE + 1, '1.5', null] as $value) {
            $this->assertArrayHasKey('period', $condition->config_form_validate($data($value)), var_export($value, true));
        }
        foreach ([1, '1', user_last_login::MAX_PERIOD_VALUE] as $value) {
            $this->assertSame([], $condition->config_form_validate($data($value)), var_export($value, true));
        }

        // Stored: out of bounds, not a number, or an unknown type breaks the condition.
        $this->assertTrue($this->get_condition($data(user_last_login::MAX_PERIOD_VALUE + 1))->is_broken());
        $this->assertTrue($this->get_condition($data('12abc'))->is_broken());
        $this->assertTrue($this->get_condition($data(1, 'fortnights'))->is_broken());
        $this->assertFalse($this->get_condition($data(user_last_login::MAX_PERIOD_VALUE))->is_broken());
    }

    /**
     * An operator the form does not offer breaks a stored condition; before and after need a date.
     */
    public function test_operator_and_time(): void {
        $condition = $this->get_condition();

        $this->assertTrue($this->get_condition(['operator' => 99])->is_broken());
        $this->assertTrue($this->get_condition(['operator' => '1abc'])->is_broken());
        $this->assertFalse($this->get_condition(['operator' => user_last_login::OPERATOR_EVER])->is_broken());

        $before = ['operator' => user_last_login::OPERATOR_BEFORE];
        $this->assertArrayHasKey('time', $condition->config_form_validate($before + ['time' => 'x']));
        $this->assertArrayHasKey('time', $condition->config_form_validate($before));
        $this->assertSame([], $condition->config_form_validate($before + ['time' => time()]));
    }

    /**
     * A site that hides the last access shows it only to holders of viewhiddendetails for the whole site.
     */
    public function test_hidden_last_access_in_a_category(): void {
        global $CFG;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $category = \core\context\coursecat::instance($generator->create_category()->id);
        $manager = $generator->create_user();
        $roleid = $generator->create_role();
        assign_capability('tool/dynamic_cohorts:manage', CAP_ALLOW, $roleid, $category->id);
        role_assign($roleid, $manager->id, $category->id);
        $this->setUser($manager);

        $condition = $this->get_condition(['operator' => user_last_login::OPERATOR_EVER]);
        $condition->set_scope($category);

        // The control: the site does not hide it.
        $CFG->hiddenuserfields = '';
        $this->assertTrue($condition->scoped_user_may_use());
        $this->assertSame([], $condition->validate_scope());

        $CFG->hiddenuserfields = 'lastaccess';
        $this->assertFalse($condition->scoped_user_may_use());
        $this->assertArrayHasKey('operator', $condition->validate_scope());
        try {
            new \tool_dynamic_cohorts\condition_form(null, ['classname' => user_last_login::class, 'scope' => $category]);
            $this->fail('The modal was built for a hidden last access.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('conditionnotincategory', $exception->errorcode);
        }

        // No setting hides the creation date.
        $created = condition_base::get_instance(0, (object) ['classname' => user_created::class]);
        $created->set_config_data(['operator' => user_last_login::OPERATOR_IN_LAST, 'period_value' => 1, 'period_type' => 'days']);
        $created->set_scope($category);
        $this->assertSame([], $created->validate_scope());

        // Unscoped (an administrator's rule) nothing is asked.
        $condition->set_scope(null);
        $this->assertSame([], $condition->validate_scope());

        // Holding viewhiddendetails for the whole site.
        $sysrole = $generator->create_role();
        assign_capability('moodle/user:viewhiddendetails', CAP_ALLOW, $sysrole, SYSCONTEXTID);
        role_assign($sysrole, $manager->id, SYSCONTEXTID);
        $condition->set_scope($category);
        $this->assertTrue($condition->scoped_user_may_use());
        $this->assertSame([], $condition->validate_scope());
    }
}
