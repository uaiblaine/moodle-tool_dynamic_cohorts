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

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Every web service of the plugin declares what it requires at run time.
 *
 * Each one decides through {@see \tool_dynamic_cohorts\local\rule_access::require_manage()}, which
 * asks for both capabilities; core shows the declared list to administrators who build a service
 * and issue its tokens, so a capability left out of it is a requirement nobody is told about.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class services_test extends \advanced_testcase {
    /**
     * Each function in db/services.php declares both capabilities rule_access requires.
     */
    public function test_services_declare_both_capabilities(): void {
        global $CFG;

        $functions = [];
        require($CFG->dirroot . '/admin/tool/dynamic_cohorts/db/services.php');

        // Read from the tree: a service added later is held to the same rule.
        $this->assertNotEmpty($functions);
        foreach ($functions as $name => $function) {
            $declared = array_map('trim', explode(',', $function['capabilities'] ?? ''));
            sort($declared);
            $this->assertSame(['moodle/cohort:assign', 'tool/dynamic_cohorts:manage'], $declared, $name);

            // Each of them calls the rule function that asks for both.
            $source = file_get_contents((new \ReflectionClass($function['classname']))->getFileName());
            $this->assertStringContainsString('rule_access::require_manage(', $source, $name);
        }
    }
}
