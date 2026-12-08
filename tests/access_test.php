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

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * The capability as installed from db/access.php.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class access_test extends \advanced_testcase {
    /**
     * The manage capability warns on the Define roles screen about every risk it carries.
     */
    public function test_manage_declares_its_risks(): void {
        $info = get_capability_info('tool/dynamic_cohorts:manage');

        $this->assertNotNull($info);
        $this->assertSame(RISK_CONFIG | RISK_PERSONAL | RISK_XSS, (int) $info->riskbitmask);
        $this->assertSame(CONTEXT_COURSECAT, (int) $info->contextlevel);
    }
}
