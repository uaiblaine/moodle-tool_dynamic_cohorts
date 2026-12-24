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
use tool_dynamic_cohorts\fixtures\database_spy;
use tool_dynamic_cohorts\rule;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../../fixtures/database_spy.php');

/**
 * Unit tests for cohort membership condition class.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2024 Catalyst IT
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\cohort_membership::class)]
final class cohort_membership_test extends \advanced_testcase {
    /**
     * Get condition instance for testing.
     *
     * @param array $configdata Config data to be set.
     * @return condition_base
     */
    protected function get_condition(array $configdata = []): condition_base {
        $condition = condition_base::get_instance(0, (object)[
            'classname' => '\tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\cohort_membership',
        ]);
        $condition->set_config_data($configdata);

        return $condition;
    }

    /**
     * Test class constants.
     */
    public function test_constants(): void {
        $this->assertSame('cohort_membership', cohort_membership::FIELD_NAME);
        $this->assertSame(1, cohort_membership::OPERATOR_IS_MEMBER_OF);
        $this->assertSame(2, cohort_membership::OPERATOR_IS_NOT_MEMBER_OF);
    }

    /**
     * Test retrieving of config data.
     */
    public function test_retrieving_configdata(): void {
        $formdata = (object)[
            'id' => 1,
            'cohort_membership_operator' => 3,
            'cohort_membership_value' => 123,
            'ruleid' => 1,
            'sortorder' => 0,
        ];

        $actual = $this->get_condition()::retrieve_config_data($formdata);
        $expected = [
            'cohort_membership_operator' => 3,
            'cohort_membership_value' => 123,
        ];
        $this->assertEquals($expected, $actual);
    }

    /**
     * Test setting and getting config data.
     */
    public function test_set_and_get_configdata(): void {
        $condition = $this->get_condition([
            'cohort_membership_operator' => 3,
            'cohort_membership_value' => 123,
        ]);

        $this->assertEquals(
            ['cohort_membership_operator' => 3, 'cohort_membership_value' => 123],
            $condition->get_config_data()
        );
    }

    /**
     * Test getting config description.
     */
    public function test_config_description(): void {
        $this->resetAfterTest();

        $cohort1 = $this->getDataGenerator()->create_cohort();
        $cohort2 = $this->getDataGenerator()->create_cohort();

        $condition = $this->get_condition([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF,
            'cohort_membership_value' => [$cohort1->id],
        ]);
        $this->assertSame('Users who are members of ' . $cohort1->name, $condition->get_config_description());

        $condition = $this->get_condition([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_NOT_MEMBER_OF,
            'cohort_membership_value' => [$cohort1->id, $cohort2->id],
        ]);
        $this->assertSame(
            'Users who are not members of ' . $cohort1->name . ' OR ' . $cohort2->name,
            $condition->get_config_description()
        );

        $condition = $this->get_condition([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF,
            'cohort_membership_value' => [$cohort1->id, $cohort2->id, 777],
        ]);
        $this->assertSame(
            'Users who are members of ' . $cohort1->name . ' OR ' . $cohort2->name . ' OR ' . 777,
            $condition->get_config_description()
        );
    }

    /**
     * Test getting rule.
     */
    public function test_get_rule(): void {
        $this->resetAfterTest();

        // Rule is not set.
        $condition = $this->get_condition();
        $this->assertNull($condition->get_rule());

        // Create a rule and set it to an instance.
        $rule = new rule(0, (object)['name' => 'Test rule 1']);
        $rule->save();

        $condition = cohort_membership::get_instance(0, (object)['ruleid' => $rule->get('id')]);
        $this->assertEquals($condition->get_rule()->get('id'), $rule->get('id'));
    }

    /**
     * Test is broken.
     */
    public function test_is_broken(): void {
        $this->resetAfterTest();

        $cohort1 = $this->getDataGenerator()->create_cohort();
        $cohort2 = $this->getDataGenerator()->create_cohort();

        $rule = new rule(0, (object)['name' => 'Test rule 1', 'cohortid' => $cohort1->id]);
        $rule->save();

        // Should be ok by default.
        $condition = cohort_membership::get_instance(0, (object)['ruleid' => $rule->get('id')]);
        $this->assertFalse($condition->is_broken());

        // Existing cohort.
        $condition->set_config_data([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF,
            'cohort_membership_value' => [$cohort2->id],
        ]);
        $this->assertFalse($condition->is_broken());

        // Non existing cohort.
        $condition->set_config_data([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF,
            'cohort_membership_value' => [777],
        ]);
        $this->assertTrue($condition->is_broken());

        // Cohort is taken by a rule.
        $condition->set_config_data([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF,
            'cohort_membership_value' => [$cohort1->id],
        ]);
        $this->assertTrue($condition->is_broken());

        // One of the cohorts is taken by a rule.
        $condition->set_config_data([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF,
            'cohort_membership_value' => [$cohort1->id, $cohort2->id],
        ]);
        $this->assertTrue($condition->is_broken());
    }

    /**
     * Test getting broken description.
     */
    public function test_get_broken_description(): void {
        $this->resetAfterTest();

        $cohort1 = $this->getDataGenerator()->create_cohort();
        $cohort2 = $this->getDataGenerator()->create_cohort();

        $rule = new rule(0, (object)['name' => 'Test rule 1', 'cohortid' => $cohort1->id]);
        $rule->save();

        // Default broken description.
        $condition = cohort_membership::get_instance(0, (object)['ruleid' => $rule->get('id')]);
        $condition->set_config_data([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF,
            'cohort_membership_value' => [$cohort2->id],
        ]);

        $this->assertSame(
            // Escaped: descriptions are HTML.
            s('{"cohort_membership_operator":1,"cohort_membership_value":["' . $cohort2->id . '"]}'),
            $condition->get_broken_description()
        );

        // Broken description if using the same cohort as the rule does.
        $condition->set_config_data([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF,
            'cohort_membership_value' => [$cohort1->id, $cohort2->id],
        ]);
        $this->assertSame(
            get_string('condition:cohort_membership_broken_description', 'tool_dynamic_cohorts')
            . '<br />'
            . "Users who are members of {$cohort1->name} OR {$cohort2->name}",
            $condition->get_broken_description()
        );
    }

    /**
     * Test setting and getting config data.
     */
    public function test_get_sql_data(): void {
        global $DB;

        $this->resetAfterTest();

        $cohort1 = $this->getDataGenerator()->create_cohort();
        $cohort2 = $this->getDataGenerator()->create_cohort();

        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();

        cohort_add_member($cohort1->id, $user1->id);
        cohort_add_member($cohort1->id, $user2->id);

        $totalusers = $DB->count_records('user');

        $condition = $this->get_condition([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF,
            'cohort_membership_value' => [$cohort1->id],
        ]);
        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        // User 1 and user 2 as they are members of cohort 1.
        $this->assertCount(2, $DB->get_records_sql($sql, $result->get_params()));

        $condition = $this->get_condition([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF,
            'cohort_membership_value' => [$cohort2->id],
        ]);
        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        // Cohort is empty.
        $this->assertCount(0, $DB->get_records_sql($sql, $result->get_params()));

        $condition = $this->get_condition([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF,
            'cohort_membership_value' => [$cohort1->id, $cohort2->id],
        ]);
        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        // User 1 and user 2 as they are members of cohort 1.
        $this->assertCount(2, $DB->get_records_sql($sql, $result->get_params()));

        $condition = $this->get_condition([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_NOT_MEMBER_OF,
            'cohort_membership_value' => [$cohort1->id],
        ]);
        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        // Everyone except user 1 and user 2 as they are member of cohort 1.
        $this->assertCount($totalusers - 2, $DB->get_records_sql($sql, $result->get_params()));

        $condition = $this->get_condition([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_NOT_MEMBER_OF,
            'cohort_membership_value' => [$cohort2->id],
        ]);
        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        // Everyone as cohort is empty.
        $this->assertCount($totalusers, $DB->get_records_sql($sql, $result->get_params()));

        $condition = $this->get_condition([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_NOT_MEMBER_OF,
            'cohort_membership_value' => [$cohort1->id, $cohort2->id],
        ]);
        $result = $condition->get_sql();
        $sql = "SELECT u.id FROM {user} u {$result->get_join()} WHERE {$result->get_where()}";
        // Everyone except user 1 and user 2 as they are member of cohort 1.
        $this->assertCount($totalusers - 2, $DB->get_records_sql($sql, $result->get_params()));
    }

    /**
     * Test events that the condition is listening to.
     */
    public function test_get_events(): void {
        $this->assertEquals([
            '\core\event\cohort_member_added',
            '\core\event\cohort_member_removed',
        ], $this->get_condition()->get_events());
    }

    /**
     * Cohort ids must be integers: "5<img>" is refused, never read as cohort 5.
     */
    public function test_cohort_ids_must_be_integers(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();

        $cohort = $generator->create_cohort();
        $good = ['cohort_membership_operator' => 1, 'cohort_membership_value' => [(string) $cohort->id]];
        $bad = ['cohort_membership_operator' => 1, 'cohort_membership_value' => [$cohort->id . '<img src=x>']];

        // The control beside each refusal.
        $condition = $this->get_condition();
        $this->assertSame([], $condition->config_form_validate($good));
        $this->assertArrayHasKey('cohort_membership_value', $condition->config_form_validate($bad));
        $this->assertFalse($this->get_condition($good)->is_broken());
        $this->assertTrue($this->get_condition($bad)->is_broken());
        $this->assertStringNotContainsString('img', $this->get_condition($bad)->get_config_description());

        // In a category the scope check refuses it too, where intval() used to read the cohort's id.
        $category = \core\context\coursecat::instance($generator->create_category()->id);
        $scoped = $generator->create_cohort(['contextid' => $category->id]);
        $inscope = $this->get_condition(['cohort_membership_operator' => 1, 'cohort_membership_value' => [(string) $scoped->id]]);
        $inscope->set_scope($category);
        $this->assertSame([], $inscope->validate_scope());
        $tampered = $this->get_condition(['cohort_membership_operator' => 1, 'cohort_membership_value' => [$scoped->id . 'x']]);
        $tampered->set_scope($category);
        $this->assertArrayHasKey('cohort_membership_value', $tampered->validate_scope());
    }

    /**
     * A condition names at most MAX_COHORTS cohorts.
     */
    public function test_cohort_list_is_bounded(): void {
        $ids = range(1, cohort_membership::MAX_COHORTS + 1);
        $condition = $this->get_condition();

        $this->assertArrayHasKey('cohort_membership_value', $condition->config_form_validate(
            ['cohort_membership_operator' => 1, 'cohort_membership_value' => $ids]
        ));
        // The control: the cap itself.
        $this->assertSame([], $condition->config_form_validate(
            ['cohort_membership_operator' => 1, 'cohort_membership_value' => array_slice($ids, 0, cohort_membership::MAX_COHORTS)]
        ));
    }

    /**
     * One cohort repeated counts once per copy against the cap, and a stored repeat is read once.
     */
    public function test_repeated_cohorts_are_bounded_and_read_once(): void {
        $this->resetAfterTest();
        $cohort = $this->getDataGenerator()->create_cohort(['name' => 'Repeated cohort']);
        $config = fn(int $copies) => [
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF,
            'cohort_membership_value' => array_fill(0, $copies, (string) $cohort->id),
        ];

        // The stored config is the posted one: the copies themselves are what the cap bounds.
        $condition = $this->get_condition();
        $this->assertArrayHasKey('cohort_membership_value', $condition->config_form_validate(
            $config(cohort_membership::MAX_COHORTS + 1)
        ));
        $this->assertSame([], $condition->config_form_validate($config(cohort_membership::MAX_COHORTS)));

        // A row stored before the cap (or written by hand) names its cohort once and binds it once.
        $stored = $this->get_condition($config(3));
        $this->assertSame(1, substr_count($stored->get_config_description(), 'Repeated cohort'));
        $this->assertCount(1, array_filter($stored->get_sql()->get_params(), fn($value) => (int) $value === (int) $cohort->id));
    }

    /**
     * An operator the form does not offer is refused on save and breaks a stored condition.
     */
    public function test_unknown_operator(): void {
        $this->resetAfterTest();
        $cohort = $this->getDataGenerator()->create_cohort();
        $config = fn($operator) => ['cohort_membership_operator' => $operator, 'cohort_membership_value' => [$cohort->id]];

        $condition = $this->get_condition();
        $this->assertArrayHasKey('cohort_membership_operator', $condition->config_form_validate($config(3)));
        $this->assertSame([], $condition->config_form_validate($config(cohort_membership::OPERATOR_IS_NOT_MEMBER_OF)));
        $this->assertTrue($this->get_condition($config(3))->is_broken());
        $this->assertFalse($this->get_condition($config(cohort_membership::OPERATOR_IS_NOT_MEMBER_OF))->is_broken());
    }

    /**
     * In a category, only the cohorts the unscoped list holds: none another component owns.
     */
    public function test_scope_offers_only_cohorts_a_condition_may_name(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();

        $category = \core\context\coursecat::instance($generator->create_category()->id);
        $plain = $generator->create_cohort(['contextid' => $category->id]);
        $managed = $generator->create_cohort(['contextid' => $category->id, 'component' => 'tool_dynamic_cohorts']);
        $other = $generator->create_cohort(['contextid' => $category->id, 'component' => 'enrol_meta']);

        $scoped = function (int $cohortid) use ($category): condition_base {
            $condition = $this->get_condition(['cohort_membership_operator' => 1, 'cohort_membership_value' => [$cohortid]]);
            $condition->set_scope($category);
            return $condition;
        };

        // The form's list.
        $condition = $scoped((int) $plain->id);
        $offered = (new \ReflectionMethod($condition, 'get_all_cohorts'))->invoke($condition);
        $this->assertArrayHasKey($plain->id, $offered);
        $this->assertArrayHasKey($managed->id, $offered);
        $this->assertArrayNotHasKey($other->id, $offered);

        // The save's check agrees with it.
        $this->assertSame([], $scoped((int) $plain->id)->validate_scope());
        $this->assertSame([], $scoped((int) $managed->id)->validate_scope());
        $this->assertArrayHasKey('cohort_membership_value', $scoped((int) $other->id)->validate_scope());

        // Why: processing reads the unscoped list, where that cohort breaks the condition.
        $stored = fn($cohort) => $this->get_condition(
            ['cohort_membership_operator' => 1, 'cohort_membership_value' => [$cohort->id]]
        );
        $this->assertTrue($stored($other)->is_broken());
        $this->assertFalse($stored($plain)->is_broken());
    }

    /**
     * Checking and describing the condition reads the cohorts it names, never every cohort of the site.
     */
    public function test_only_the_configured_cohorts_are_read(): void {
        global $DB;

        $this->resetAfterTest();
        $cohorts = [];
        for ($i = 0; $i < 10; $i++) {
            $cohorts[] = $this->getDataGenerator()->create_cohort(['name' => "Cohort {$i}"]);
        }
        $condition = $this->get_condition([
            'cohort_membership_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF,
            'cohort_membership_value' => [(string) $cohorts[3]->id, (string) $cohorts[7]->id],
        ]);

        $spy = new database_spy($DB);
        $real = $GLOBALS['DB'];
        $GLOBALS['DB'] = $spy;
        try {
            $broken = $condition->is_broken();
            $description = $condition->get_config_description();
        } finally {
            $GLOBALS['DB'] = $real;
        }
        $this->assertFalse($broken);
        $this->assertStringContainsString('Cohort 3 OR Cohort 7', $description);
        $this->assertSame(2, $spy->most_rows('cohort'));

        // A cohort another plugin has since claimed is not one a condition may name; this plugin's own is.
        $DB->set_field('cohort', 'component', 'tool_dynamic_cohorts', ['id' => $cohorts[3]->id]);
        $this->assertFalse($condition->is_broken());
        $DB->set_field('cohort', 'component', 'enrol_other', ['id' => $cohorts[3]->id]);
        $this->assertTrue($condition->is_broken());
    }
}
