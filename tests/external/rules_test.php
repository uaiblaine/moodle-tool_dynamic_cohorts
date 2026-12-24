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

namespace tool_dynamic_cohorts\external;

use externallib_advanced_testcase;
use tool_dynamic_cohorts\condition;
use tool_dynamic_cohorts\fixtures\database_spy;
use tool_dynamic_cohorts\fixtures\hostile_condition;
use tool_dynamic_cohorts\rule;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');
require_once(__DIR__ . '/../fixtures/database_spy.php');
require_once(__DIR__ . '/../fixtures/hostile_condition.php');

/**
 * Tests for matching users external APIs .
 *
 * @package    tool_dynamic_cohorts
 * @copyright  2024 Catalyst IT
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\tool_dynamic_cohorts\external\rules::class)]
final class rules_test extends externallib_advanced_testcase {
    /**
     * Test exception if rule is not exist.
     */
    public function test_delete_rules_exception_on_invalid_rule(): void {
        $this->resetAfterTest();

        $this->setAdminUser();
        $this->expectException(\invalid_parameter_exception::class);
        $this->expectExceptionMessage('Rule does not exist. ID: 777');

        rules::delete_rules([777]);
    }

    /**
     * Test required permissions.
     */
    public function test_delete_rules_permissions(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $this->expectException(\required_capability_exception::class);
        $this->expectExceptionMessage('Sorry, but you do not currently have permissions to do that (Manage rules).');

        rules::delete_rules([777]);
    }

    /**
     * Each rule is decided in its cohort's context: one refused rule leaves every rule in place.
     */
    public function test_delete_rules_checks_each_rule_in_its_cohort_context(): void {
        global $DB;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();

        $category = $generator->create_category();
        $categorycontext = \core\context\coursecat::instance($category->id);
        $systemcohort = $generator->create_cohort();
        $categorycohort = $generator->create_cohort(['contextid' => $categorycontext->id]);

        $systemrule = new rule(0, (object)['name' => 'System rule', 'cohortid' => $systemcohort->id]);
        $systemrule->save();
        $categoryrule = new rule(0, (object)['name' => 'Category rule', 'cohortid' => $categorycohort->id]);
        $categoryrule->save();
        $spare = new rule(0, (object)['name' => 'Spare rule', 'cohortid' => $generator->create_cohort()->id]);
        $spare->save();

        // A site-level rule manager whose capability is prohibited in one category.
        $user = $generator->create_user();
        $roleid = $generator->create_role();
        $systemcontext = \core\context\system::instance();
        assign_capability('tool/dynamic_cohorts:manage', CAP_ALLOW, $roleid, $systemcontext->id);
        assign_capability('moodle/cohort:assign', CAP_ALLOW, $roleid, $systemcontext->id);
        assign_capability('tool/dynamic_cohorts:manage', CAP_PROHIBIT, $roleid, $categorycontext->id);
        role_assign($roleid, $user->id, $systemcontext->id);
        $this->setUser($user);

        try {
            rules::delete_rules([$systemrule->get('id'), $categoryrule->get('id')]);
            $this->fail('A rule in a context where the capability is prohibited was deleted.');
        } catch (\required_capability_exception $exception) {
            $this->assertTrue($DB->record_exists(rule::TABLE, ['id' => $systemrule->get('id')]));
            $this->assertTrue($DB->record_exists(rule::TABLE, ['id' => $categoryrule->get('id')]));
        }

        // The control: the same user may delete a rule outside that category.
        rules::delete_rules([$spare->get('id')]);
        $this->assertFalse($DB->record_exists(rule::TABLE, ['id' => $spare->get('id')]));
    }

    /**
     * Test exception thrown on deleting invalid rule.
     */
    public function test_exception_delete_rules_when_one_is_invalid(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $rule = new rule(0, (object)['name' => 'Test rule 1']);
        $rule->save();

        $this->expectException(\invalid_parameter_exception::class);
        $this->expectExceptionMessage('Rule does not exist. ID: 777');

        rules::delete_rules([$rule->get('id'), 777]);
    }

    /**
     * Test rules are not deleted if one is invalid.
     */
    public function test_delete_rules_keep_rules_when_one_is_invalid(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $rule1 = new rule(0, (object)['name' => 'Test rule 1']);
        $rule1->save();

        $rule2 = new rule(0, (object)['name' => 'Test rule 2']);
        $rule2->save();

        $this->assertCount(2, rule::get_records());

        try {
            rules::delete_rules([$rule1->get('id'), $rule2->get('id'), 777]);
        } catch (\invalid_parameter_exception $exception) {
            $this->assertSame(
                'Invalid parameter value detected (Rule does not exist. ID: 777)',
                $exception->getMessage()
            );
            $this->assertCount(2, rule::get_records());
        }
    }

    /**
     * Test exception if rule is not exist.
     */
    public function test_toggle_status_exception_on_invalid_rule(): void {
        $this->resetAfterTest();

        $this->setAdminUser();
        $this->expectException(\invalid_parameter_exception::class);
        $this->expectExceptionMessage('Rule does not exist. ID: 777');

        rules::toggle_status(777);
    }

    /**
     * Test required permissions.
     */
    public function test_toggle_status_permissions(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $this->expectException(\required_capability_exception::class);
        $this->expectExceptionMessage('Sorry, but you do not currently have permissions to do that (Manage rules).');

        rules::toggle_status(777);
    }

    /**
     * A broken rule is not enabled, and the message says why with debugging off too: the page shows only the message.
     */
    public function test_exception_toggle_status_on_broken_rule(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        set_debugging(DEBUG_NONE);
        $rule = new rule(0, (object) ['name' => 'Test rule 1']);
        $rule->set('broken', 1);
        $rule->save();
        (new condition(0, (object) ['ruleid' => $rule->get('id'), 'classname' => 'test', 'sortorder' => 0]))->save();
        $toggle = function () use ($rule): array {
            $_POST['sesskey'] = sesskey();
            return \core_external\external_api::call_external_function(
                'tool_dynamic_cohorts_toggle_rule_status',
                ['ruleid' => (int) $rule->get('id')],
                true
            );
        };
        $enabled = fn(): int => (int) $DB->get_field(rule::TABLE, 'enabled', ['id' => $rule->get('id')], MUST_EXIST);

        $response = $toggle();
        $this->assertTrue($response['error']);
        $this->assertSame(get_string('cannotenablebrokenrule', 'tool_dynamic_cohorts'), $response['exception']->message);
        $this->assertSame('cannotenablebrokenrule', $response['exception']->errorcode);
        $this->assertSame(0, $enabled());

        // The control: the same rule, no longer broken, is enabled.
        $DB->set_field(rule::TABLE, 'broken', 0, ['id' => $rule->get('id')]);
        $this->assertFalse($toggle()['error']);
        $this->assertSame(1, $enabled());
    }

    /**
     * Test toggling status on rule.
     */
    public function test_toggle_status_on_rule(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $rule = new rule(0, (object)['name' => 'Test rule 1']);
        $rule->save();
        (new condition(0, (object) ['ruleid' => $rule->get('id'), 'classname' => 'test', 'sortorder' => 0]))->save();

        $this->assertFalse($rule->is_enabled());

        rules::toggle_status($rule->get('id'));
        $rule = rule::get_record(['id' => $rule->get('id')]);
        $this->assertTrue($rule->is_enabled());

        rules::toggle_status($rule->get('id'));
        $rule = rule::get_record(['id' => $rule->get('id')]);
        $this->assertFalse($rule->is_enabled());
    }

    /**
     * A rule with no conditions cannot be enabled: it would match nobody and empty its cohort.
     */
    public function test_toggle_status_refuses_a_rule_without_conditions(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $rule = new rule(0, (object) ['name' => 'Empty']);
        $rule->save();
        $toggle = function () use ($rule): array {
            $_POST['sesskey'] = sesskey();
            return \core_external\external_api::call_external_function(
                'tool_dynamic_cohorts_toggle_rule_status',
                ['ruleid' => (int) $rule->get('id')],
                true
            );
        };
        $enabled = fn(): int => (int) $DB->get_field(rule::TABLE, 'enabled', ['id' => $rule->get('id')], MUST_EXIST);

        // Warm, so the refusal cannot come from a cached list that is empty for another reason.
        $this->assertSame([], $rule->get_condition_records());
        $response = $toggle();
        $this->assertTrue($response['error']);
        $this->assertSame('cannotenableemptyrule', $response['exception']->errorcode);
        $this->assertSame(0, $enabled());

        // The control: with a condition it is enabled. Written as another node would, past this process's caches.
        $DB->insert_record(condition::TABLE, (object) ['ruleid' => $rule->get('id'), 'classname' => 'test', 'sortorder' => 0,
            'configdata' => '{}', 'usermodified' => 0, 'timecreated' => 0, 'timemodified' => 0]);
        $this->assertFalse($toggle()['error']);
        $this->assertSame(1, $enabled());

        // One already enabled with no conditions can still be disabled.
        $DB->delete_records(condition::TABLE, ['ruleid' => $rule->get('id')]);
        $this->assertFalse($toggle()['error']);
        $this->assertSame(0, $enabled());
    }

    /**
     * Call the delete service as amd/src/manage_rules.js does.
     *
     * @param array $ruleids Rule ids.
     * @return array The response.
     */
    private function call_delete(array $ruleids): array {
        $_POST['sesskey'] = sesskey();
        return \core_external\external_api::call_external_function(
            'tool_dynamic_cohorts_delete_rules',
            ['ruleids' => $ruleids],
            true
        );
    }

    /**
     * An empty list is refused, not answered as a deletion of nothing.
     */
    public function test_delete_rules_refuses_an_empty_list(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $cohort = $this->getDataGenerator()->create_cohort();
        $rule = new rule(0, (object) ['name' => 'Kept', 'cohortid' => $cohort->id]);
        $rule->save();

        $response = $this->call_delete([]);
        $this->assertTrue($response['error']);
        $this->assertSame('invalidparameter', $response['exception']->errorcode);
        $this->assertTrue($DB->record_exists(rule::TABLE, ['id' => $rule->get('id')]));

        // The control: the same call naming the rule deletes it.
        $this->assertFalse($this->call_delete([(int) $rule->get('id')])['error']);
        $this->assertFalse($DB->record_exists(rule::TABLE, ['id' => $rule->get('id')]));
    }

    /**
     * A rule named twice is deleted once, with one event.
     */
    public function test_delete_rules_deduplicates(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $cohort = $this->getDataGenerator()->create_cohort();
        $rule = new rule(0, (object) ['name' => 'Twice', 'cohortid' => $cohort->id]);
        $rule->save();
        $other = new rule(0, (object) ['name' => 'Once', 'cohortid' => $this->getDataGenerator()->create_cohort()->id]);
        $other->save();

        $sink = $this->redirectEvents();
        $response = $this->call_delete([(int) $rule->get('id'), (int) $rule->get('id'), (int) $other->get('id')]);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));

        $deleted = array_filter($sink->get_events(), fn($event) => $event instanceof \tool_dynamic_cohorts\event\rule_deleted);
        $ids = array_map(fn($event) => (int) $event->other['ruleid'], array_values($deleted));
        sort($ids);
        $expected = [(int) $rule->get('id'), (int) $other->get('id')];
        sort($expected);
        $this->assertSame($expected, $ids);
        $this->assertFalse($DB->record_exists(rule::TABLE, ['id' => $rule->get('id')]));
        $this->assertFalse($DB->record_exists(rule::TABLE, ['id' => $other->get('id')]));
    }

    /**
     * A rule on a managed cohort, holding one condition of the hostile fixture.
     *
     * @param array $configdata Config data of the condition.
     * @return rule
     */
    private function managed_rule(array $configdata): rule {
        global $DB;

        $cohort = $this->getDataGenerator()->create_cohort();
        $DB->set_field('cohort', 'component', 'tool_dynamic_cohorts', ['id' => $cohort->id]);
        $rule = new rule(0, (object) ['name' => 'Managed', 'cohortid' => $cohort->id]);
        $rule->save();
        (new condition(0, (object) ['ruleid' => $rule->get('id'), 'classname' => hostile_condition::class,
            'configdata' => json_encode($configdata), 'sortorder' => 0]))->save();
        return $rule;
    }

    /**
     * A condition whose description throws does not stop its rule from being deleted.
     */
    public function test_delete_rules_survives_a_throwing_description(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $rule = $this->managed_rule(['throwdescription' => 1]);

        $sink = $this->redirectEvents();
        $response = $this->call_delete([(int) $rule->get('id')]);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));

        $this->assertFalse($DB->record_exists(rule::TABLE, ['id' => $rule->get('id')]));
        $this->assertFalse($DB->record_exists(condition::TABLE, ['ruleid' => $rule->get('id')]));
        $this->assertSame('', $DB->get_field('cohort', 'component', ['id' => $rule->get('cohortid')], MUST_EXIST));
        // The event says what is known without the class: its name and the stored config.
        $events = array_filter($sink->get_events(), fn($event) => $event instanceof \tool_dynamic_cohorts\event\condition_deleted);
        $event = reset($events);
        $this->assertSame(hostile_condition::class, $event->other['name']);
        $this->assertSame('{"throwdescription":1}', $event->other['description']);
    }

    /**
     * A deletion that fails half way leaves every rule of the list, its conditions and its cohort as they were.
     */
    public function test_delete_rules_that_fails_deletes_nothing(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        // Otherwise the test's own transaction is the outermost one and nothing is rolled back here.
        $this->preventResetByRollback();
        $first = $this->managed_rule([]);
        $second = $this->managed_rule([]);
        $ids = [(int) $first->get('id'), (int) $second->get('id')];

        $deleted = 0;
        $spy = new database_spy($DB);
        $spy->before = function (string $method, array $arguments) use (&$deleted): void {
            if ($method === 'delete_records' && $arguments[0] === condition::TABLE && ++$deleted === 2) {
                throw new \dml_write_exception('Refused by the test');
            }
        };
        $real = $GLOBALS['DB'];
        $GLOBALS['DB'] = $spy;
        try {
            $response = $this->call_delete($ids);
        } finally {
            $GLOBALS['DB'] = $real;
        }
        $this->assertTrue($response['error']);
        $this->assertSame(2, $deleted, 'The premise: the first rule was deleted before the failure.');

        foreach ([$first, $second] as $rule) {
            $this->assertTrue($DB->record_exists(rule::TABLE, ['id' => $rule->get('id')]));
            $this->assertTrue($DB->record_exists(condition::TABLE, ['ruleid' => $rule->get('id')]));
            $this->assertSame(
                'tool_dynamic_cohorts',
                $DB->get_field('cohort', 'component', ['id' => $rule->get('cohortid')], MUST_EXIST)
            );
        }

        // The control: the same call without the failure deletes both and frees their cohorts.
        $response = $this->call_delete($ids);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $this->assertSame(0, $DB->count_records(rule::TABLE));
        $this->assertSame(0, $DB->count_records(condition::TABLE));
        $this->assertFalse($DB->record_exists('cohort', ['component' => 'tool_dynamic_cohorts']));
    }
}
