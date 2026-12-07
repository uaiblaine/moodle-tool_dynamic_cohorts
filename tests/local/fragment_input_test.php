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

use PHPUnit\Framework\Attributes\CoversFunction;
use tool_dynamic_cohorts\condition_manager;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The condition form fragment refuses input of the wrong shape, entered through core_get_fragment.
 *
 * Its arguments are JSON the client writes: the serialised form must decode to a string and the
 * defaults to an object whose config data is itself a JSON string. Anything else is refused as
 * invalid data, never left to a \TypeError.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('tool_dynamic_cohorts_output_fragment_condition_form')]
#[CoversClass(condition_manager::class)]
final class fragment_input_test extends \advanced_testcase {
    /** @var string A condition whose form needs one select only. */
    private const LAST_LOGIN = 'tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\user_last_login';

    /**
     * Load the fragment as amd/src/condition_form.js does.
     *
     * @param string $jsonformdata The serialised form, JSON-encoded.
     * @param string $defaults The condition being edited, JSON-encoded.
     * @return array The response.
     */
    private function call(string $jsonformdata, string $defaults): array {
        global $OUTPUT;

        // A fresh renderer, as setup.php gives each request: core_get_fragment prints the header once.
        $OUTPUT = new \bootstrap_renderer();
        $_POST['sesskey'] = sesskey();
        return \core_external\external_api::call_external_function('core_get_fragment', [
            'component' => 'tool_dynamic_cohorts',
            'callback' => 'condition_form',
            'contextid' => \core\context\system::instance()->id,
            'args' => [
                ['name' => 'classname', 'value' => self::LAST_LOGIN],
                ['name' => 'jsonformdata', 'value' => $jsonformdata],
                ['name' => 'defaults', 'value' => $defaults],
            ],
        ], true);
    }

    /**
     * Assert a response is the refusal for invalid data.
     *
     * @param array $response The response.
     * @param string $label What was sent, for the failure message.
     */
    private function assert_invalid(array $response, string $label): void {
        $this->assertTrue($response['error'], $label);
        $this->assertSame('invaliddata', $response['exception']->errorcode, $label . ': ' . $response['exception']->message);
    }

    /**
     * A serialised form that does not decode to a string is refused.
     */
    public function test_fragment_form_data_must_decode_to_a_string(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        foreach (['{"id":0}', '[1]'] as $jsonformdata) {
            $this->assert_invalid($this->call($jsonformdata, '""'), $jsonformdata);
        }

        // The control: a form posted back after a failed save, as the browser sends it.
        $form = json_encode(http_build_query(['id' => 0, 'sortorder' => 0, 'operator' => 1], '', '&'));
        $response = $this->call($form, '""');
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $this->assertStringContainsString('<form', $response['data']['html']);
    }

    /**
     * Defaults that are not an object carrying JSON config data are refused.
     */
    public function test_fragment_defaults_must_be_an_object(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        foreach (['"x"', '[1]', '{"configdata":{"operator":1}}', '{"configdata":5}', '{"id":3}'] as $defaults) {
            $this->assert_invalid($this->call('""', $defaults), $defaults);
        }

        // The control: the condition being edited, as rule_conditions returns it.
        $defaults = json_encode(['id' => 3, 'sortorder' => 0, 'classname' => self::LAST_LOGIN,
            'configdata' => json_encode(['operator' => 1])]);
        $response = $this->call('""', $defaults);
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));
        $this->assertMatchesRegularExpression('/<input\\b[^>]*name="id"[^>]*value="3"/', $response['data']['html']);

        // A new condition has no defaults: the client sends an empty string.
        $this->assertFalse($this->call('""', '""')['error']);
    }
}
