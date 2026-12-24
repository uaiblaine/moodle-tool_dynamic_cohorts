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

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_value;
use core_external\external_single_structure;
use tool_dynamic_cohorts\event\rule_updated;
use tool_dynamic_cohorts\local\rule_access;
use tool_dynamic_cohorts\rule;
use invalid_parameter_exception;
use tool_dynamic_cohorts\rule_manager;

/**
 * Rules external APIs.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2024 Catalyst IT
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rules extends external_api {
    /**
     * Describes the parameters for delete_rule webservice.
     *
     * @return external_function_parameters
     */
    public static function delete_rules_parameters(): external_function_parameters {
        return new external_function_parameters(
            [
                'ruleids' => new external_multiple_structure(
                    new external_value(PARAM_INT, 'Rule IDs'),
                    'List of rule ids to delete.'
                ),
            ]
        );
    }

    /**
     * Deletes provided rules.
     *
     * @param array $ruleids Rule IDs; at least one, each deleted once.
     * @return array
     * @throws invalid_parameter_exception When the list is empty or a rule does not exist.
     */
    public static function delete_rules(array $ruleids): array {
        $params = self::validate_parameters(self::delete_rules_parameters(), ['ruleids' => $ruleids]);

        /* Each rule once, so it is deleted and its rule_deleted event raised once. An empty list
           names no rule whose context could decide the call, so it is refused rather than answered
           as done without any check. */
        $ruleids = array_values(array_unique(array_map('intval', $params['ruleids'])));
        if (empty($ruleids)) {
            throw new invalid_parameter_exception('No rule to delete.');
        }

        /* One operation for the whole list: every rule must exist and be manageable by the caller
           in its own cohort's context before any of them is deleted, so one refused id leaves every
           rule in place. Decided before the save lock, so a caller who may not delete never waits
           for it, and again under it, on the rules as they are when it is held: a save that moved
           one of them to another category's cohort may have run while this call waited. */
        foreach ($ruleids as $ruleid) {
            self::require_rule((int) $ruleid);
        }

        $lock = rule_manager::get_save_lock();
        try {
            $rulestodelete = [];
            foreach ($ruleids as $ruleid) {
                $rulestodelete[] = self::require_rule((int) $ruleid)[0];
            }
            rule_manager::delete_rules($rulestodelete);
        } finally {
            $lock->release();
        }

        return [];
    }

    /**
     * Load a rule the caller may manage, deciding in its cohort's context.
     *
     * A missing id is decided in the system context ({@see rule_access::context_for()}), so only a
     * site-level manager learns that it does not exist.
     *
     * @param int $ruleid Rule ID.
     * @return array The rule, and the context it was decided in.
     * @throws \required_capability_exception When the caller may not manage the rule.
     * @throws invalid_parameter_exception When the rule does not exist.
     */
    private static function require_rule(int $ruleid): array {
        $rule = rule::get_record(['id' => $ruleid]) ?: null;
        $context = rule_access::context_for($rule);
        self::validate_context($context);
        rule_access::require_manage($context);
        if (empty($rule)) {
            throw new invalid_parameter_exception('Rule does not exist. ID: ' . $ruleid);
        }
        return [$rule, $context];
    }

    /**
     * Returns description of method result value.
     *
     * @return external_single_structure
     */
    public static function delete_rules_returns(): external_single_structure {
        return new external_single_structure([]);
    }

    /**
     * Enable or disable rule.
     *
     * @return external_function_parameters
     */
    public static function toggle_status_parameters(): external_function_parameters {
        return new external_function_parameters([
            'ruleid' => new external_value(PARAM_INT, 'The rule ID to toggle'),
        ]);
    }

    /**
     * Toggle rule.
     *
     * @param int $ruleid Rule ID.
     * @return array
     */
    public static function toggle_status(int $ruleid): array {
        self::validate_parameters(self::toggle_status_parameters(), ['ruleid' => $ruleid]);

        /* Before the save lock, so a caller who may not manage the rule never waits for it, and
           again under it: the toggle saves the whole row, so a rule read before a save that moved it
           would put the old cohort back. */
        self::require_rule($ruleid);
        $lock = rule_manager::get_save_lock();
        try {
            return self::toggle_locked($ruleid);
        } finally {
            $lock->release();
        }
    }

    /**
     * Toggle a rule, under the save lock.
     *
     * @param int $ruleid Rule ID.
     * @return array
     * @throws invalid_parameter_exception When the rule is broken (it is disabled then) or gone.
     * @throws \moodle_exception When a rule with no conditions would be enabled.
     */
    private static function toggle_locked(int $ruleid): array {
        [$rule, $context] = self::require_rule($ruleid);

        if ($rule->is_broken()) {
            // Disable broken rule.
            $rule->set('enabled', 0);
            $rule->save();
            rule_updated::create(['context' => $context, 'other' => ['ruleid' => $rule->get('id')]])->trigger();

            /* The lang string, not a hardcoded English literal: this message reaches the
               user through Notification.exception in amd/src/manage_rules.js. */
            throw new invalid_parameter_exception(
                get_string('cannotenablebrokenrule', 'tool_dynamic_cohorts') . ' ID: ' . $ruleid
            );
        }

        $newvalue = (int) !$rule->is_enabled();

        // With no conditions there is nothing to evaluate. Disabling such a rule stays possible.
        if ($newvalue && empty($rule->read_condition_records())) {
            throw new \moodle_exception('cannotenableemptyrule', 'tool_dynamic_cohorts');
        }

        $rule->set('enabled', $newvalue);
        $rule->save();
        rule_updated::create(['context' => $context, 'other' => ['ruleid' => $rule->get('id')]])->trigger();

        return [
            'ruleid' => $rule->get('id'),
            'enabled' => $newvalue,
        ];
    }

    /**
     * Returns description of method result value.
     *
     * @return external_single_structure
     */
    public static function toggle_status_returns(): external_single_structure {
        return new external_single_structure([
            'ruleid' => new external_value(PARAM_INT, 'The rule ID'),
            'enabled' => new external_value(PARAM_INT, 'New status for the rule'),
        ]);
    }
}
