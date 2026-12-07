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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Unit tests for user profile condition class.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2024 Catalyst IT
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\user_profile::class)]
final class user_profile_test extends \advanced_testcase {
    /**
     * Get condition instance for testing.
     *
     * @param array $configdata Config data to be set.
     * @return condition_base
     */
    protected function get_condition(array $configdata = []): condition_base {
        $condition = condition_base::get_instance(0, (object)[
            'classname' => '\tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\user_profile',
        ]);
        $condition->set_config_data($configdata);

        return $condition;
    }

    /**
     * Test retrieving of config data.
     */
    public function test_retrieving_configdata(): void {
        $formdata = (object)[
            'id' => 1,
            'profilefield' => 'firstname',
            'firstname_operator' => 3,
            'firstname_value' => 123,
            'invalid_firstname' => 'invalid',
            'ruleid' => 1,
            'position' => 0,
        ];

        $actual = $this->get_condition()::retrieve_config_data($formdata);
        $expected = [
            'profilefield' => 'firstname',
            'firstname_operator' => 3,
            'firstname_value' => 123,
        ];
        $this->assertEquals($expected, $actual);
    }

    /**
     * Test setting and getting config data.
     */
    public function test_set_and_get_configdata(): void {
        $instance = $this->get_condition([
            'profilefield' => 'firstname',
            'firstname_operator' => 3,
            'firstname_value' => 123,
        ]);

        $this->assertEquals(
            ['profilefield' => 'firstname', 'firstname_operator' => 3, 'firstname_value' => 123],
            $instance->get_config_data()
        );
    }

    /**
     * Data provider for testing config description.
     *
     * @return array[]
     */
    public static function config_description_data_provider(): array {
        return [
            [condition_base::TEXT_CONTAINS, 'Users with First name contains 123'],
            [condition_base::TEXT_DOES_NOT_CONTAIN, 'Users with First name doesn\'t contain 123'],
            [condition_base::TEXT_IS_EQUAL_TO, 'Users with First name is equal to 123'],
            [condition_base::TEXT_IS_NOT_EQUAL_TO, 'Users with First name isn\'t equal to 123'],
            [condition_base::TEXT_STARTS_WITH, 'Users with First name starts with 123'],
            [condition_base::TEXT_ENDS_WITH, 'Users with First name ends with 123'],
            [condition_base::TEXT_IS_EMPTY, 'Users with First name is empty '],
            [condition_base::TEXT_IS_NOT_EMPTY, 'Users with First name is not empty '],
        ];
    }

    /**
     * Test getting config description.
     *
     * @param int $operator
     * @param string $expected
     */
    #[DataProvider('config_description_data_provider')]
    public function test_config_description(int $operator, string $expected): void {
        $instance = $this->get_condition([
            'profilefield' => 'firstname',
            'firstname_operator' => $operator,
            'firstname_value' => '123',
        ]);

        $this->assertSame($expected, $instance->get_config_description());
    }

    /**
     * Test getting config description.
     */
    public function test_config_description_for_auth_field(): void {
        $instance = $this->get_condition([
            'profilefield' => 'auth',
            'auth_operator' => condition_base::TEXT_IS_EQUAL_TO,
            'auth_value' => 'manual',
        ]);

        $this->assertSame('Users with Authentication method is equal to Manual accounts', $instance->get_config_description());
    }

    /**
     * Test setting and getting config data.
     */
    public function test_get_sql_data(): void {
        global $DB;

        $this->resetAfterTest();

        $this->getDataGenerator()->create_user(['username' => 'user1username']);
        $this->getDataGenerator()->create_user(['username' => 'user2username']);
        $this->getDataGenerator()->create_user(['username' => 'different', 'suspended' => '1']);

        $condition = $this->get_condition([
            'profilefield' => 'username',
            'username_operator' => condition_base::TEXT_IS_EQUAL_TO,
            'username_value' => 'user1username',
        ]);

        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        $this->assertCount(1, $DB->get_records_sql($sql, $result->get_params()));

        $condition->set_config_data([
            'profilefield' => 'username',
            'username_operator' => condition_base::TEXT_STARTS_WITH,
            'username_value' => 'user',
        ]);

        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        $this->assertCount(2, $DB->get_records_sql($sql, $result->get_params()));

        $condition->set_config_data([
            'profilefield' => 'username',
            'username_operator' => condition_base::TEXT_ENDS_WITH,
            'username_value' => 'username',
        ]);

        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        $this->assertCount(2, $DB->get_records_sql($sql, $result->get_params()));

        $condition->set_config_data([
            'profilefield' => 'username',
            'username_operator' => condition_base::TEXT_IS_NOT_EQUAL_TO,
            'username_value' => 'user1username',
        ]);

        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        $totalusers = $DB->count_records('user');
        $this->assertCount($totalusers - 1, $DB->get_records_sql($sql, $result->get_params()));

        $condition = $this->get_condition([
            'profilefield' => 'suspended',
            'suspended_operator' => condition_base::TEXT_IS_EQUAL_TO,
            'suspended_value' => 1,
        ]);

        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        $this->assertCount(1, $DB->get_records_sql($sql, $result->get_params()));

        $condition = $this->get_condition([
            'profilefield' => 'suspended',
            'suspended_operator' => condition_base::TEXT_IS_NOT_EQUAL_TO,
            'suspended_value' => 1,
        ]);

        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        $this->assertCount($totalusers - 1, $DB->get_records_sql($sql, $result->get_params()));
    }

    /**
     * Test events that the condition is listening to.
     */
    public function test_get_events(): void {
        $this->assertEquals([
            '\core\event\user_created',
            '\core\event\user_updated',
        ], $this->get_condition()->get_events());
    }

    /**
     * Test is broken.
     */
    public function test_is_broken(): void {
        $condition = $this->get_condition();

        // Not configured should be always valid.
        $this->assertFalse($condition->is_broken());

        $condition->set_config_data([
            'profilefield' => 'username',
            'username_operator' => condition_base::TEXT_IS_EMPTY,
            'username_value' => '',
        ]);
        $this->assertFalse($condition->is_broken());

        $condition->set_config_data([
            'profilefield' => 'username',
            'username_operator' => condition_base::TEXT_IS_NOT_EMPTY,
            'username_value' => '',
        ]);
        $this->assertFalse($condition->is_broken());

        // Break condition.
        $condition->set_config_data([
            'profilefield' => 'username',
            'username_operator' => condition_base::TEXT_IS_EQUAL_TO,
            'username_value' => '',
        ]);
        $this->assertTrue($condition->is_broken());

        // Break condition.
        $condition->set_config_data([
            'profilefield' => 'notexisting',
            'username_operator' => condition_base::TEXT_IS_EQUAL_TO,
            'username_value' => '123',
        ]);
        $this->assertTrue($condition->is_broken());
    }

    /**
     * In a category, standard fields follow core's rules for showing them to the condition's writer.
     */
    public function test_scoped_fields_follow_core_rules(): void {
        global $CFG;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $category = \core\context\coursecat::instance($generator->create_category()->id);
        $manager = $generator->create_user();
        $roleid = $generator->create_role();
        assign_capability('tool/dynamic_cohorts:manage', CAP_ALLOW, $roleid, $category->id);
        role_assign($roleid, $manager->id, $category->id);
        $this->setUser($manager);

        $field = fn(string $name) => ['profilefield' => $name, "{$name}_operator" => condition_base::TEXT_CONTAINS,
            "{$name}_value" => 'x'];
        $scoped = function (array $config) use ($category): array {
            $condition = $this->get_condition($config);
            $condition->set_scope($category);
            return $condition->validate_scope();
        };

        // The control: a field that is never an identity field.
        $this->assertSame([], $scoped($field('firstname')));

        // The fields core can make identity fields are matched only where they are identity fields for the writer.
        $identity = ['department', 'institution', 'city', 'country'];
        $CFG->showuseridentity = 'email';
        foreach ($identity as $name) {
            $this->assertArrayHasKey('fieldgroup', $scoped($field($name)), $name);
        }
        $CFG->showuseridentity = implode(',', $identity);
        assign_capability('moodle/site:viewuseridentity', CAP_ALLOW, $roleid, $category->id);
        foreach ($identity as $name) {
            $this->assertSame([], $scoped($field($name)), $name);
        }

        // The authentication method: only with viewalldetails for the whole site.
        $auth = ['profilefield' => 'auth', 'auth_operator' => condition_base::TEXT_IS_EQUAL_TO, 'auth_value' => 'manual'];
        assign_capability('moodle/user:viewalldetails', CAP_ALLOW, $roleid, $category->id);
        $this->assertArrayHasKey('fieldgroup', $scoped($auth));
        $sysrole = $generator->create_role();
        assign_capability('moodle/user:viewalldetails', CAP_ALLOW, $sysrole, SYSCONTEXTID);
        role_assign($sysrole, $manager->id, SYSCONTEXTID);
        $this->assertSame([], $scoped($auth));
    }

    /**
     * The operator is an integer the form offers: a string PHP reads only in part is refused when
     * posted, and breaks the condition when stored, instead of throwing wherever it is read.
     */
    public function test_operator_must_be_an_offered_integer(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $config = fn($operator) => ['profilefield' => 'username', 'username_operator' => $operator, 'username_value' => 'x'];

        // The control: the operator as the form posts it, a numeric string.
        $offered = (string) condition_base::TEXT_CONTAINS;
        $this->assertSame([], $this->get_condition()->config_form_validate($config($offered)));
        $this->assertFalse($this->get_condition($config($offered))->is_broken());
        $this->get_condition($config($offered))->get_config_description();

        foreach ([$offered . 'abc', $offered . '.0', ' ' . $offered, '0' . $offered, 99] as $operator) {
            $this->assertArrayHasKey('fieldgroup', $this->get_condition()->config_form_validate($config($operator)), $operator);
            $this->assertTrue($this->get_condition($config($operator))->is_broken(), $operator);
        }
    }
}
