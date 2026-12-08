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

/**
 * Plugin capabilities are defined here.
 *
 * @package     tool_dynamic_cohorts
 * @category    access
 * @copyright   2024 Catalyst IT
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$capabilities = [
    /*
     * Decided in the context of the cohort a rule fills, so it is granted at the system level
     * or in a course category ({@see \tool_dynamic_cohorts\local\rule_access}, which also
     * requires moodle/cohort:assign there).
     *
     * RISK_PERSONAL: it guards the matching-users report
     * (reportbuilder\local\systemreports\matching_users::can_view()), which lists every
     * user a rule selects together with their username, email and idnumber, and is
     * explicitly downloadable. The same data is reachable through the web services in
     * db/services.php. Without the flag the Define roles screen offers no warning when it is
     * granted to a non-admin role. Core's precedent for the same exposure is
     * moodle/user:viewalldetails.
     *
     * RISK_CONFIG and RISK_XSS (taken from upstream catalyst#198): a cohort can carry course
     * enrolments (enrol_cohort) and roles (tool_cohortroles), so whoever writes the rules decides
     * who receives them, the reason core flags moodle/role:assign with RISK_XSS. The plugin's own
     * output stays escaped or cleaned ({@see \tool_dynamic_cohorts\condition_manager::description_html()}).
     * Archetypes stay empty on purpose: admin-only by default.
     */
    'tool/dynamic_cohorts:manage' => [
        'riskbitmask' => RISK_CONFIG | RISK_PERSONAL | RISK_XSS,
        'captype' => 'write',
        'contextlevel' => CONTEXT_COURSECAT,
        'archetypes' => [
        ],
    ],
];
