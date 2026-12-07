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

use PHPUnit\Framework\Attributes\CoversClass;
use tool_dynamic_cohorts\condition;
use tool_dynamic_cohorts\condition_manager;
use tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\cohort_membership;
use tool_dynamic_cohorts\rule;

/**
 * The condition modal's web service, entered as the browser enters it.
 *
 * The preview it returns describes the posted form only: a condition id is echoed back for the
 * client, never read, so an id of another rule's condition and an id that does not exist give the
 * same answer as a new condition.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(condition_form::class)]
#[CoversClass(condition_manager::class)]
final class condition_form_test extends \advanced_testcase {
    /** @var string A condition whose form needs one select only. */
    private const LAST_LOGIN = 'tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\user_last_login';

    /** @var string The cohort membership condition. */
    private const MEMBERSHIP = 'tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\cohort_membership';

    /**
     * Reset after each test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Call the service as amd/src/condition_form.js does.
     *
     * @param string $classname Condition class.
     * @param string $jsonformdata The serialised form, JSON-encoded.
     * @param int $contextid The page's context id, 0 for the system.
     * @return array The response.
     */
    private function call(string $classname, string $jsonformdata, int $contextid = 0): array {
        $_POST['sesskey'] = sesskey();
        return \core_external\external_api::call_external_function(
            'tool_dynamic_cohorts_submit_condition_form',
            ['classname' => $classname, 'jsonformdata' => $jsonformdata, 'contextid' => $contextid],
            true
        );
    }

    /**
     * The serialised condition form, as jQuery's serialize() posts it, JSON-encoded.
     *
     * @param array $fields Form fields besides the form's own markers.
     * @return string
     */
    private function form(array $fields): string {
        // An explicit '&': 5.1 sets arg_separator.output to '&amp;', which would rename every field.
        return json_encode(http_build_query($fields + ['_qf__tool_dynamic_cohorts_condition_form' => 1,
            'sesskey' => sesskey()], '', '&'));
    }

    /**
     * A stored condition of a rule on a new cohort.
     *
     * @param string $classname Condition class.
     * @param array $configdata Config data.
     * @param int $cohortid Cohort of the rule, 0 for a new one.
     * @return condition
     */
    private function stored_condition(string $classname, array $configdata, int $cohortid = 0): condition {
        $cohortid = $cohortid ?: (int) $this->getDataGenerator()->create_cohort()->id;
        $rule = new rule(0, (object) ['name' => 'Foreign', 'cohortid' => $cohortid]);
        $rule->save();
        $condition = new condition(0, (object) ['ruleid' => $rule->get('id'), 'classname' => $classname,
            'sortorder' => 0, 'configdata' => json_encode($configdata)]);
        $condition->save();
        return $condition;
    }

    /**
     * The response without the echoed id.
     *
     * @param array $response A successful response.
     * @return array
     */
    private function without_id(array $response): array {
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        unset($response['data']['id']);
        return $response['data'];
    }

    /**
     * A foreign condition id, a missing one and none give the same preview; only the id is echoed.
     */
    public function test_preview_reads_no_stored_condition(): void {
        $this->setAdminUser();
        $foreign = (int) $this->stored_condition(self::LAST_LOGIN, ['operator' => 1])->get('id');
        $fields = ['sortorder' => 0, 'operator' => 1];

        $new = $this->call(self::LAST_LOGIN, $this->form(['id' => 0] + $fields));
        $other = $this->call(self::LAST_LOGIN, $this->form(['id' => $foreign] + $fields));
        $missing = $this->call(self::LAST_LOGIN, $this->form(['id' => 999999] + $fields));

        $this->assertSame($this->without_id($new), $this->without_id($other));
        $this->assertSame($this->without_id($new), $this->without_id($missing));

        // The control: the id itself goes back to the client, which keeps it for the save.
        $this->assertSame(0, $new['data']['id']);
        $this->assertSame($foreign, $other['data']['id']);
        $this->assertSame(999999, $missing['data']['id']);
    }

    /**
     * The preview does not read the rule a foreign condition belongs to.
     *
     * A cohort membership condition is broken when its rule fills one of the cohorts it checks; that
     * rule is the stored row's, so a preview that loaded the row told whether another rule fills C.
     */
    public function test_preview_reads_no_foreign_rule(): void {
        $this->setAdminUser();
        $cohortid = (int) $this->getDataGenerator()->create_cohort()->id;
        $field = cohort_membership::FIELD_NAME;
        $configdata = [$field . '_operator' => cohort_membership::OPERATOR_IS_MEMBER_OF, $field . '_value' => [$cohortid]];
        $foreign = $this->stored_condition(self::MEMBERSHIP, $configdata, $cohortid);

        // The premise: read with its own rule, the stored condition is broken.
        $this->assertTrue(\tool_dynamic_cohorts\condition_base::get_instance((int) $foreign->get('id'))->is_broken());

        $fields = ['sortorder' => 0] + $configdata;
        $new = $this->call(self::MEMBERSHIP, $this->form(['id' => 0] + $fields));
        $other = $this->call(self::MEMBERSHIP, $this->form(['id' => (int) $foreign->get('id')] + $fields));

        $this->assertSame($this->without_id($new), $this->without_id($other));
        $this->assertStringNotContainsString(
            get_string('condition:cohort_membership_broken_description', 'tool_dynamic_cohorts'),
            $other['data']['description']
        );
    }

    /**
     * The posted form must be a JSON string; anything else is refused as invalid data, not a TypeError.
     */
    public function test_form_data_must_decode_to_a_string(): void {
        $this->setAdminUser();

        foreach (['{"id":0}', '[1]', 'not json', '5'] as $jsonformdata) {
            $response = $this->call(self::LAST_LOGIN, $jsonformdata);
            $this->assertTrue($response['error'], $jsonformdata);
            $this->assertSame('invaliddata', $response['exception']->errorcode, $jsonformdata);
        }

        // The control: the same call with the form serialised as the browser does.
        $response = $this->call(self::LAST_LOGIN, $this->form(['id' => 0, 'sortorder' => 0, 'operator' => 1]));
        $this->assertFalse($response['error']);
        $this->assertSame(self::LAST_LOGIN, $response['data']['classname']);
    }
}
