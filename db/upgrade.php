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
 * Upgrade hook.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2024 Catalyst IT
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion The old version of the plugin
 * @return bool
 */
function xmldb_tool_dynamic_cohorts_upgrade($oldversion): bool {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2024032501) {
        $table = new xmldb_table('tool_dynamic_cohorts');
        $field = new xmldb_field('operator', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, 0);

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_plugin_savepoint(true, 2024032501, 'tool', 'dynamic_cohorts');
    }

    if ($oldversion < 2024091300) {
        // Define field realtime to be added to tool_dynamic_cohorts.
        $table = new xmldb_table('tool_dynamic_cohorts');
        $field = new xmldb_field('realtime', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1', 'operator');

        // Conditionally launch add field realtime.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Dynamic_cohorts savepoint reached.
        upgrade_plugin_savepoint(true, 2024091300, 'tool', 'dynamic_cohorts');
    }

    if ($oldversion < 2026100511) {
        /* Store every condition class without a leading backslash. The real-time finder
           (rule_manager::get_rules_with_condition()) matches the stored name against get_class(),
           which has none, so a condition saved with one was never processed on events. */
        $conditions = $DB->get_recordset('tool_dynamic_cohorts_c', null, '', 'id, classname');
        foreach ($conditions as $condition) {
            $classname = ltrim((string) $condition->classname, '\\');
            if ($classname !== $condition->classname) {
                $DB->set_field('tool_dynamic_cohorts_c', 'classname', $classname, ['id' => $condition->id]);
            }
        }
        $conditions->close();

        upgrade_plugin_savepoint(true, 2026100511, 'tool', 'dynamic_cohorts');
    }

    if ($oldversion < 2026100513) {
        /* Release what a rule deletion that failed half way left behind: a cohort claimed by no rule,
           which no page can release, and the conditions of rules that are gone. The cohort's members
           stay, whatever the releasemembers setting says. */
        $DB->set_field_select(
            'cohort',
            'component',
            '',
            'component = ? AND id NOT IN (SELECT cohortid FROM {tool_dynamic_cohorts})',
            ['tool_dynamic_cohorts']
        );
        $DB->delete_records_select('tool_dynamic_cohorts_c', 'ruleid NOT IN (SELECT id FROM {tool_dynamic_cohorts})');

        upgrade_plugin_savepoint(true, 2026100513, 'tool', 'dynamic_cohorts');
    }

    return true;
}
