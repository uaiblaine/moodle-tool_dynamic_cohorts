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

use PHPUnit\Framework\Attributes\CoversClass;
use tool_dynamic_cohorts\condition_base;
use tool_dynamic_cohorts\fixtures\hostile_condition;
use tool_dynamic_cohorts\fixtures\probe_condition;
use tool_dynamic_cohorts\reportbuilder\local\systemreports\matching_users;
use tool_dynamic_cohorts\rule;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/hostile_condition.php');
require_once(__DIR__ . '/../fixtures/probe_condition.php');

/**
 * The matching-users report, reached through core's retrieve service as any logged-in user can.
 *
 * Core builds the report (initialise()) before it asks can_view(), so nothing that depends on the
 * rule may run for a reader who is then refused: a missing rule, a rule out of reach and a rule
 * whose condition throws must read alike.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(matching_users::class)]
final class matching_users_report_access_test extends \advanced_testcase {
    /**
     * Reset after each test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        probe_condition::$sqlcalls = 0;
    }

    /**
     * A rule on a new system cohort holding one condition.
     *
     * @param string $classname Condition class name.
     * @param array $configdata Config data.
     * @return rule
     */
    private function rule_with(string $classname, array $configdata): rule {
        $cohort = $this->getDataGenerator()->create_cohort();
        $rule = new rule(0, (object) ['name' => 'Rule', 'cohortid' => $cohort->id]);
        $rule->save();

        $condition = condition_base::get_instance(0, (object) ['classname' => $classname]);
        $condition->set_config_data($configdata);
        $record = $condition->get_record();
        $record->set('ruleid', $rule->get('id'));
        $record->set('sortorder', 0);
        $record->save();

        return $rule;
    }

    /**
     * Ask core's retrieve service for the report of a rule, as a web service client does.
     *
     * @param int $ruleid Rule id.
     * @return array The response.
     */
    private function retrieve(int $ruleid): array {
        /* A new request: core keeps one report instance per report and user for the process, built
           with the parameters of its first request, so a second rule would read the first one's rows. */
        \core_reportbuilder\manager::reset_caches();
        $_POST['sesskey'] = sesskey();
        return \core_external\external_api::call_external_function('core_reportbuilder_retrieve_system_report', [
            'source' => matching_users::class,
            'context' => ['contextid' => \core\context\system::instance()->id],
            'component' => 'tool_dynamic_cohorts',
            'parameters' => [['name' => 'ruleid', 'value' => (string) $ruleid]],
            'perpage' => 100,
        ]);
    }

    /**
     * The refusal a response carries: its error code and message.
     *
     * @param array $response The response.
     * @return string
     */
    private function refusal(array $response): string {
        $this->assertTrue($response['error']);
        return $response['exception']->errorcode . ':' . $response['exception']->message;
    }

    /**
     * A missing rule, a rule the reader may not manage and a rule that throws read alike.
     */
    public function test_unreadable_rules_read_alike(): void {
        $member = $this->getDataGenerator()->create_user();
        $plain = $this->rule_with(hostile_condition::class, ['userids' => [(int) $member->id]]);
        $throwing = $this->rule_with(hostile_condition::class, ['throwsql' => 1, 'userids' => [(int) $member->id]]);

        $this->setUser($this->getDataGenerator()->create_user());
        $missing = $this->refusal($this->retrieve(999999));
        $this->assertSame($missing, $this->refusal($this->retrieve((int) $plain->get('id'))));
        $this->assertSame($missing, $this->refusal($this->retrieve((int) $throwing->get('id'))));
        $this->assertStringStartsWith('errorreportview:', $missing);

        // The controls: the administrator reads the rule's member, and an empty list for the rule
        // that throws, with no error.
        $this->setAdminUser();
        $response = $this->retrieve((int) $plain->get('id'));
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $this->assertSame(1, $response['data']['data']['totalrowcount']);

        $response = $this->retrieve((int) $throwing->get('id'));
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $this->assertSame(0, $response['data']['data']['totalrowcount']);
    }

    /**
     * No condition of the rule is built for a reader who is then refused.
     */
    public function test_unreadable_rule_runs_no_condition_sql(): void {
        $member = $this->getDataGenerator()->create_user();
        $rule = $this->rule_with(probe_condition::class, ['userids' => [(int) $member->id]]);

        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertStringStartsWith('errorreportview:', $this->refusal($this->retrieve((int) $rule->get('id'))));
        $this->assertSame(0, probe_condition::$sqlcalls);

        // The control: the same request by the administrator builds the condition's SQL.
        $this->setAdminUser();
        $response = $this->retrieve((int) $rule->get('id'));
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $this->assertGreaterThan(0, probe_condition::$sqlcalls);
        $this->assertSame(1, $response['data']['data']['totalrowcount']);
    }
}
