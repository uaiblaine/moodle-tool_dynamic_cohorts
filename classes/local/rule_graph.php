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

use tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\cohort_membership;
use tool_dynamic_cohorts\rule;

/**
 * The cohorts rules read through their cohort membership conditions, as a graph.
 *
 * An edge runs from the cohort a rule fills to every cohort one of its cohort membership
 * conditions names, whatever the operator: a loop of rules that read each other's cohorts can
 * rewrite a user's membership forever. Every rule counts, enabled or not and in any context,
 * because enabling a rule later would close the loop with no save in between.
 *
 * Only cohort membership conditions are read. A cohort_field condition chooses its cohorts by a
 * field at run time and can close a loop no save sees; the runtime bound
 * ({@see membership_write_guard}) stops those.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rule_graph {
    /**
     * Whether a rule filling a cohort and reading the given cohorts would close a loop.
     *
     * A condition naming the rule's own cohort is left out: the condition reports itself broken
     * ({@see cohort_membership::is_broken()}), and the rule is saved broken, as it always was.
     *
     * @param int $ruleid The rule being saved, 0 for a new one; its stored conditions are replaced by $targets.
     * @param int $cohortid The cohort the rule will fill.
     * @param array $targets Ids of the cohorts its cohort membership conditions will read.
     * @return bool
     */
    public static function closes_cycle(int $ruleid, int $cohortid, array $targets): bool {
        global $DB;

        $queue = array_values(array_diff(array_unique(array_map('intval', $targets)), [$cohortid]));
        if (empty($queue)) {
            return false;
        }

        // Stored class names may carry a leading backslash.
        [$insql, $params] = $DB->get_in_or_equal(
            [cohort_membership::class, '\\' . cohort_membership::class],
            SQL_PARAMS_NAMED,
            'cmclass'
        );
        $params['ruleid'] = $ruleid;
        $sql = "SELECT c.id, r.cohortid, c.configdata
                  FROM {tool_dynamic_cohorts} r
                  JOIN {tool_dynamic_cohorts_c} c ON c.ruleid = r.id
                 WHERE c.classname {$insql}
                   AND r.id <> :ruleid";

        $edges = [];
        $records = $DB->get_recordset_sql($sql, $params);
        foreach ($records as $record) {
            foreach (self::targets_of((string) $record->configdata) as $target) {
                $edges[(int) $record->cohortid][$target] = true;
            }
        }
        $records->close();

        $seen = [];
        while (!empty($queue)) {
            $current = array_pop($queue);
            if ($current === $cohortid) {
                return true;
            }
            if (isset($seen[$current])) {
                continue;
            }
            $seen[$current] = true;
            foreach (array_keys($edges[$current] ?? []) as $next) {
                $queue[] = $next;
            }
        }

        return false;
    }

    /**
     * The cohorts a rule save would read through cohort membership conditions.
     *
     * The submitted conditions when the form says they changed, else the rule's stored ones: the
     * save keeps those ({@see \tool_dynamic_cohorts\condition_manager::process_form()}), and a rule
     * moved to another cohort reads them from there.
     *
     * @param \stdClass $formdata Data received from rule_form.
     * @param rule|null $rule The stored rule being edited, or null for a new one.
     * @return int[]
     */
    public static function submitted_targets(\stdClass $formdata, ?rule $rule): array {
        $configs = [];

        if (!empty($formdata->isconditionschanged)) {
            $submitted = json_decode((string) ($formdata->conditionjson ?? ''), true);
            foreach (is_array($submitted) ? $submitted : [] as $record) {
                if (is_array($record) && self::is_membership((string) ($record['classname'] ?? ''))) {
                    $configs[] = (string) ($record['configdata'] ?? '');
                }
            }
        } else if ($rule !== null) {
            foreach ($rule->read_condition_records() as $condition) {
                if (self::is_membership((string) $condition->get('classname'))) {
                    $configs[] = (string) $condition->get('configdata');
                }
            }
        }

        $targets = [];
        foreach ($configs as $configdata) {
            $targets = array_merge($targets, self::targets_of($configdata));
        }
        return array_values(array_unique($targets));
    }

    /**
     * Whether a stored or submitted class name is the cohort membership condition.
     *
     * @param string $classname Class name, with or without a leading backslash.
     * @return bool
     */
    private static function is_membership(string $classname): bool {
        return ltrim($classname, '\\') === cohort_membership::class;
    }

    /**
     * The cohort ids a cohort membership condition's config data names.
     *
     * Config data that does not decode names nothing here; the save's own validation refuses it.
     *
     * @param string $configdata The condition's JSON config data.
     * @return int[]
     */
    private static function targets_of(string $configdata): array {
        $config = json_decode($configdata, true);
        if (!is_array($config)) {
            return [];
        }

        $value = $config[cohort_membership::FIELD_NAME . '_value'] ?? [];
        $value = is_array($value) ? $value : [$value];

        $ids = [];
        foreach ($value as $id) {
            if (is_scalar($id) && (int) $id > 0) {
                $ids[] = (int) $id;
            }
        }
        return $ids;
    }
}
