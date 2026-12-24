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

use core\event\base;
use core_component;
use moodle_exception;
use tool_dynamic_cohorts\local\rule_access;
use tool_dynamic_cohorts\event\condition_created;
use tool_dynamic_cohorts\event\condition_deleted;
use tool_dynamic_cohorts\event\condition_updated;

/**
 * Condition manager class.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2024 Catalyst IT
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class condition_manager {
    /** @var array Per-request memo of get_all_conditions(), keyed by the $excludebroken flag. */
    private static $allconditions = [];

    /**
     * Get a list of all exising conditions.
     *
     * @param bool $excludebroken Do we need to exclude broken condition?
     * @return condition_base[]
     */
    public static function get_all_conditions(bool $excludebroken = true): array {
        /* Memoised per request, not in MUC: get_name() resolves a lang string, so a
           persistent cache would need current_language() in its key. The memo matters
           because get_conditions_with_event() calls this for EVERY event the site fires
           (db/events.php registers '*'), and each uncached call reflects and instantiates
           all thirteen condition classes and then sorts them through the string manager. */
        $key = (int) $excludebroken;

        /* Not under PHPUnit: tests install condition classes, break and unbreak them and
           switch language inside one process, and a memo that outlived a test would hand
           the next one a stale list. Nothing resets plugin statics between tests
           automatically, so the guard is the reset. */
        if (!PHPUNIT_TEST && isset(self::$allconditions[$key])) {
            return self::$allconditions[$key];
        }

        $instances = [];
        $classes = core_component::get_component_classes_in_namespace(null, '\\local\\tool_dynamic_cohorts\\condition');

        foreach (array_keys($classes) as $class) {
            $reflectionclass = new \ReflectionClass($class);
            if (!$reflectionclass->isAbstract()) {
                $instance = $class::get_instance();

                if ($excludebroken && $instance->is_broken()) {
                    continue;
                }

                // Reuse the instance built above rather than constructing a second one.
                $instances[$class] = $instance;
            }
        }

        // Sort conditions by name.
        uasort($instances, function (condition_base $a, condition_base $b) {
            return ($a->get_name() <=> $b->get_name());
        });

        self::$allconditions[$key] = $instances;

        return $instances;
    }

    /**
     * Whether a condition class ships with this plugin.
     *
     * @param string $classname Condition class name, with or without a leading backslash.
     * @return bool
     */
    public static function is_builtin(string $classname): bool {
        return str_starts_with(ltrim($classname, '\\'), 'tool_dynamic_cohorts\\local\\tool_dynamic_cohorts\\condition\\');
    }

    /**
     * A condition description made safe for the conditions template, which prints it raw.
     *
     * Descriptions are HTML: the user profile interests condition shows its tags as badges. Every
     * built-in condition escapes what it interpolates from stored config data and names;
     * clean_text() is the one guard that also holds for a condition shipped by another plugin and for
     * a description posted back with the rule form. Every producer of the template's description
     * goes through here: {@see rule_manager::build_data_for_form()},
     * {@see external\rule_conditions::get_conditions()}, {@see external\condition_form::submit()} and
     * {@see rule_form::definition_after_data()}.
     *
     * @param string $description Description from get_config_description() or get_broken_description().
     * @return string
     */
    public static function description_html(string $description): string {
        return clean_text($description, FORMAT_HTML);
    }

    /**
     * The condition form a client serialised, decoded into its fields.
     *
     * amd/src/condition_form.js posts the form's serialize() string, JSON-encoded, to the condition
     * form fragment and to {@see external\condition_form::submit()}; both doors read it here.
     *
     * @param string $json The JSON-encoded query string; empty for no data.
     * @return array The form's fields.
     * @throws moodle_exception When it does not decode to a string.
     */
    public static function decode_form_data(string $json): array {
        $fields = [];
        if ($json === '') {
            return $fields;
        }

        $serialised = json_decode($json);
        if (!is_string($serialised)) {
            throw new moodle_exception('invaliddata');
        }
        parse_str($serialised, $fields);

        return $fields;
    }

    /**
     * Class names of the conditions a category-level user may use.
     *
     * Those that scope their referents (condition_base::supports_category_scope()) and that the
     * setting categoryconditions enables; until that setting is saved, every built-in one (D3).
     *
     * @return string[]
     */
    public static function category_conditions(): array {
        $setting = get_config('tool_dynamic_cohorts', 'categoryconditions');
        $enabled = $setting === false ? null : array_filter(explode(',', (string) $setting));

        $result = [];
        foreach (self::get_all_conditions(false) as $classname => $condition) {
            $allowed = $enabled === null ? self::is_builtin($classname) : in_array($classname, $enabled, true);
            if ($allowed && $condition->supports_category_scope()) {
                $result[] = $classname;
            }
        }
        return $result;
    }

    /**
     * Refuse the conditions a rule save submits, before the save writes or checks anything else.
     *
     * The checks {@see process_form()} makes inside the save's transaction, made first and
     * without writing, so a condition the user may not write is refused as such: no later check
     * (the loop check of {@see rule_manager::process_form()}) answers about a cohort or any
     * other referent outside the user's scope. process_form() makes them again on what it writes.
     *
     * @param \stdClass $formdata Data received from rule_form.
     * @param rule|null $rule The stored rule being edited, or null for a new one.
     * @throws moodle_exception When a submitted or kept condition is refused; nothing is written.
     */
    public static function validate_form(\stdClass $formdata, ?rule $rule): void {
        // The scope of the cohort the rule will fill, as process_form() reads it from the saved rule.
        $scope = rule_access::condition_scope(rule_access::context_for_cohort((int) ($formdata->cohortid ?? 0)));
        $stored = $rule !== null ? $rule->read_condition_records() : [];

        if (!empty($formdata->isconditionschanged)) {
            self::process_condition_json((string) ($formdata->conditionjson ?? ''), $stored, $scope);
        } else if ($scope !== null) {
            foreach ($stored as $condition) {
                self::check_condition_scope($condition, $scope);
            }
        }
    }

    /**
     * Process conditions for submitted rule.
     *
     * @param rule $rule Rule instance/
     * @param \stdClass $formdata Data received from rule_form.
     * @throws moodle_exception When a submitted condition is refused; nothing is written then.
     */
    public static function process_form(rule $rule, \stdClass $formdata): void {
        // Decided on the cohort the rule now fills, not on the page the form came from.
        $scope = rule_access::condition_scope($rule->get_context());

        if (empty($formdata->isconditionschanged)) {
            /* The conditions stay, but the rule may have moved to another cohort: a category-level
               user cannot keep a condition that reaches outside the new cohort's category, and the
               ones kept are held to that category from now on. A refusal rolls back the writes
               before it: the caller's transaction ({@see rule_manager::process_form()}). */
            if ($scope !== null) {
                foreach ($rule->read_condition_records() as $condition) {
                    $configdata = self::check_condition_scope($condition, $scope);
                    if ($configdata !== null && $configdata !== $condition->get('configdata')) {
                        $condition->set('configdata', $configdata);
                        self::update_condition($condition);
                    }
                }
            }
            return;
        }

        $oldconditions = $rule->read_condition_records();
        $submittedconditions = self::process_condition_json($formdata->conditionjson, $oldconditions, $scope);

        $toupdate = [];
        foreach ($submittedconditions as $condition) {
            if (empty($condition->get('id'))) {
                $condition->set('ruleid', $rule->get('id'));
                $condition->create();
                self::trigger_condition_event(condition_created::class, $condition, []);
            } else {
                $toupdate[$condition->get('id')] = $condition;
            }
        }

        $todelete = array_diff_key($oldconditions, $toupdate);
        self::delete_conditions($todelete);

        foreach ($toupdate as $conditiontoupdate) {
            self::update_condition($conditiontoupdate);
        }
    }

    /**
     * Save a stored condition and raise its update event.
     *
     * @param condition $condition The condition, with its new values set.
     */
    private static function update_condition(condition $condition): void {
        $olddescription = $condition->get('configdata');
        $instance = condition_base::get_instance(0, $condition->to_record());
        if ($instance && !$instance->is_broken()) {
            $olddescription = $instance->get_config_description();
        }

        $condition->save();

        self::trigger_condition_event(condition_updated::class, $condition, [
            'other' => [
                'olddescription' => $olddescription,
            ],
        ]);
    }

    /**
     * Take JSON from the form and return a list of validated condition persistents.
     *
     * The JSON comes from a hidden field of the rule form, so the client controls all of it:
     * every id and every configdata is checked here, before process_form() writes anything.
     *
     * @param string $formjson Conditions JSON string from the rule form.
     * @param array $ruleconditions The rule's stored condition persistents, keyed by id.
     * @param \core\context|null $scope Category scope of a category-level user, or null.
     *
     * @return condition[]
     * @throws moodle_exception When a condition belongs to another rule or fails validation.
     */
    private static function process_condition_json(string $formjson, array $ruleconditions, ?\core\context $scope): array {
        // Get only required fields for condition persistent.
        $requiredconditionfield = array_diff(
            array_keys(condition::properties_definition()),
            ['ruleid', 'usermodified', 'timecreated', 'timemodified']
        );

        $formjson = json_decode($formjson, true);
        $submittedrecords = [];

        if (is_array($formjson)) {
            // Filter out submitted conditions data to only fields required for condition persistent.
            $submittedrecords = array_map(function (array $record) use ($requiredconditionfield): array {
                return array_intersect_key($record, array_flip($requiredconditionfield));
            }, $formjson);
        }

        $conditions = [];
        foreach ($submittedrecords as $submittedrecord) {
            $id = (int) ($submittedrecord['id'] ?? 0);

            /* ruleid is stripped from the submitted record above, so the persistent below keeps
               whatever ruleid the stored row has: an id taken from ANOTHER rule's condition would
               be rewritten in place under that rule, with this rule's form as the only check. */
            if ($id !== 0 && !array_key_exists($id, $ruleconditions)) {
                throw new moodle_exception('Invalid rule data. Condition ' . $id . ' does not belong to this rule.');
            }

            // The persistent takes the id that was checked, not the raw one ("abc" is then new, not an update).
            $submittedrecord['id'] = $id;
            $condition = new condition($id, (object)$submittedrecord);

            /* A stored condition sent back unchanged is the rule's recorded state, not new input.
               Revalidating it would make a rule whose condition class was since uninstalled
               impossible to save, where it has always been saved and marked broken instead. */
            $stored = $ruleconditions[$id] ?? null;
            $unchanged = $stored
                && $stored->get('classname') === $condition->get('classname')
                && $stored->get('configdata') === $condition->get('configdata');
            if (!$unchanged) {
                self::validate_submitted_condition($condition, $scope);
            } else if ($scope !== null) {
                // Unchanged is not exempt from the scope: an administrator may have written it.
                $configdata = self::check_condition_scope($condition, $scope);
                if ($configdata !== null) {
                    $condition->set('configdata', $configdata);
                }
            }

            $conditions[] = $condition;
        }

        return $conditions;
    }

    /**
     * Validate one submitted condition the way its own config form would, and then some.
     *
     * The condition modal validates through condition_form, but the rule form stores whatever
     * its conditionjson field carries, so the same checks run again here. A condition that is
     * not broken must also build its SQL without throwing: the '*' observer runs get_sql() on
     * every event, and core does not catch an \Error (a TypeError from a getter) raised there.
     *
     * @param condition $condition Submitted condition, not yet saved.
     * @param \core\context|null $scope Category scope of a category-level user, or null.
     * @throws moodle_exception When the class is unknown, not available in a category, the config
     *     data is invalid, or a referent lies outside the scope.
     */
    private static function validate_submitted_condition(condition $condition, ?\core\context $scope): void {
        // Discovered class names carry no leading backslash; stored ones may (tests write them so).
        $classname = ltrim((string) $condition->get('classname'), '\\');
        if (!array_key_exists($classname, self::get_all_conditions(false))) {
            throw new moodle_exception('Invalid rule data. Unknown condition: ' . $classname);
        }
        /* Stored as validated, the way get_class() names it: the real-time finder
           ({@see rule_manager::get_rules_with_condition()}) compares the column with get_class(). */
        $condition->set('classname', $classname);

        $instance = condition_base::get_instance(0, $condition->to_record());

        if ($scope !== null) {
            self::require_category_condition($classname, $instance);
            $instance->set_scope($scope);
            /* Server-side, whatever the client sent: a condition that needs its scope while the
               rule is processed gets it from here, and the persistent is saved with it. Config data
               that is not a JSON object fails here already (get_config_data() is array-typed). */
            try {
                $instance->record_scope();
                $condition->set('configdata', json_encode($instance->get_config_data()));
            } catch (\Throwable $exception) {
                throw new moodle_exception('Invalid rule data. Invalid config data for condition: ' . $classname);
            }
            $instance->set_scope(null);
        }

        $configdata = json_decode((string) $condition->get('configdata'), true);
        $scopeerrors = [];

        /* Valid config first, unscoped, then the scope: a field the category does not offer is
           reported as outside the category, not as invalid. Config data that is not a JSON
           object fails config_form_validate()'s array type here too. */
        try {
            $errors = $instance->config_form_validate($configdata);
            if (empty($errors) && $scope !== null) {
                $instance->set_scope($scope);
                $scopeerrors = $instance->validate_scope();
                $instance->set_scope(null);
            }
            if (empty($errors) && empty($scopeerrors) && !$instance->is_broken()) {
                $instance->get_sql();
            }
        } catch (\Throwable $exception) {
            $errors = [$exception->getMessage()];
        }

        if (!empty($errors)) {
            throw new moodle_exception('Invalid rule data. Invalid config data for condition: ' . $classname);
        }
        if (!empty($scopeerrors)) {
            throw new moodle_exception('conditionoutofscope', 'tool_dynamic_cohorts', '', $instance->get_name());
        }
    }

    /**
     * Require a stored condition of a rule to stay within a category-level user's scope.
     *
     * A condition whose class is gone is left alone: it is broken, matches nobody, and the rule
     * is saved and marked broken as before. The condition itself is not changed; the caller
     * writes the returned config data.
     *
     * @param condition $condition A stored condition.
     * @param \core\context $scope Category scope.
     * @return string|null Its config data with this scope recorded, or null when its class is gone.
     * @throws moodle_exception When the condition is not available in a category or reaches outside it.
     */
    private static function check_condition_scope(condition $condition, \core\context $scope): ?string {
        $instance = condition_base::get_instance(0, $condition->to_record());
        if (!$instance) {
            return null;
        }

        self::require_category_condition(ltrim((string) $condition->get('classname'), '\\'), $instance);
        $instance->set_scope($scope);

        try {
            $errors = $instance->validate_scope();
            $instance->record_scope();
            $configdata = json_encode($instance->get_config_data());
        } catch (\Throwable $exception) {
            $errors = [$exception->getMessage()];
        }
        if (!empty($errors)) {
            throw new moodle_exception('conditionoutofscope', 'tool_dynamic_cohorts', '', $instance->get_name());
        }

        return $configdata;
    }

    /**
     * Require a condition class to be available to category-level users.
     *
     * @param string $classname Condition class name without a leading backslash.
     * @param condition_base $instance The condition, for its name.
     * @throws moodle_exception When it is not.
     */
    private static function require_category_condition(string $classname, condition_base $instance): void {
        if (!in_array($classname, self::category_conditions(), true)) {
            throw new moodle_exception('conditionnotincategory', 'tool_dynamic_cohorts', '', $instance->get_name());
        }
    }

    /**
     * Delete conditions.
     *
     * @param \tool_dynamic_cohorts\condition[] $conditions A list of conditions to be deleted.
     * @param \core\context|null $context Context of their events; null reads it from each condition's rule,
     *     which a caller that has already deleted the rule must not rely on.
     */
    public static function delete_conditions(array $conditions, ?\core\context $context = null): void {
        foreach ($conditions as $condition) {
            if ($condition instanceof condition) {
                $condition->delete();
                self::trigger_condition_event(condition_deleted::class, $condition, [
                    'context' => $context,
                    'other' => [
                        'ruleid' => $condition->get('ruleid'),
                    ],
                ]);
            }
        }
    }

    /**
     * Trigger condition related event.
     *
     * The condition's own code only names and describes it here: when it throws (another plugin's class
     * after an update, say), the event falls back to the stored data, so that the condition and its
     * rule can still be deleted.
     *
     * @param string $eventclass Full event class name, e.g. \tool_dynamic_cohorts\event\condition_updated.
     * @param condition $condition Related condition object.
     * @param array $data Event related data; without a context, the context of the condition's rule.
     */
    private static function trigger_condition_event(string $eventclass, condition $condition, array $data): void {
        $instance = condition_base::get_instance(0, $condition->to_record());

        if (!isset($data['other']['ruleid'])) {
            $data['other']['ruleid'] = $condition->get('ruleid');
        }

        if (empty($data['context'])) {
            $data['context'] = rule_access::context_for(rule::get_record(['id' => $condition->get('ruleid')]) ?: null);
        }

        // In case that the class related to that condition is not found,
        // we use data that we know about that condition such as class name and raw config.
        $name = $condition->get('classname');
        $description = $condition->get('configdata');
        if ($instance) {
            try {
                $name = $instance->get_name();
                $description = $instance->is_broken() ? $instance->get_broken_description() : $instance->get_config_description();
            } catch (\Throwable $exception) {
                $name = $condition->get('classname');
            }
        }

        $data['other']['name'] = $name;
        $data['other']['description'] = $description;

        $eventclass::create($data)->trigger();
    }

    /**
     * Gets a list of conditions subscribed for the given event.
     *
     * @param \core\event\base $event Event.
     * @return condition_base[]
     */
    public static function get_conditions_with_event(base $event): array {
        $conditionswithevent = [];

        foreach (self::get_all_conditions(false) as $condition) {
            $class = get_class($event);
            foreach ($condition->get_events() as $eventclass) {
                if (ltrim($class, '\\') === ltrim($eventclass, '\\')) {
                    $conditionswithevent[$condition->get_record()->get('classname')] = $condition;
                    break;
                }
            }
        }

        return $conditionswithevent;
    }

    /**
     * A helper function to build sql data for given list of conditions.
     *
     * @param \tool_dynamic_cohorts\condition[] $conditions A list of conditions.
     * @param int $operator Logical operator, one of rule_manager::CONDITIONS_OPERATOR_AND or
     *                      rule_manager::CONDITIONS_OPERATOR_OR.
     * @param int|null $userid Optional user id in case we need to build SQL for one user. For example when event is triggered.
     *
     * @return \tool_dynamic_cohorts\condition_sql
     */
    public static function build_sql_data(
        array $conditions,
        int $operator = rule_manager::CONDITIONS_OPERATOR_AND,
        ?int $userid = null
    ): condition_sql {
        global $CFG;

        $where = '';
        $join = '';
        $params = [];

        foreach ($conditions as $condition) {
            if (!$condition instanceof condition) {
                continue;
            }

            $instance = condition_base::get_instance(0, $condition->to_record());

            if (!$instance || $instance->is_broken()) {
                return new condition_sql($join, '1=0', $params);
            }

            $sqldata = $instance->get_sql();

            if (!empty($sqldata->get_join())) {
                $join .= ' ' . $sqldata->get_join();
            }

            if (!empty($sqldata->get_where())) {
                if (!empty($where)) {
                    $where .= ' ' . rule_manager::get_logical_operator_text($operator);
                }
                $where .= ' (' . $sqldata->get_where() . ')';
            }

            if (!empty($sqldata->get_params())) {
                $params += $sqldata->get_params();
            }
        }

        // If we have conditions let's wrap them all in one big condition.
        if (!empty($where)) {
            $where = ' ( ' . $where . ' ) ';
        }

        if ($userid) {
            $userparam = condition_sql::generate_param_alias();
            $where .= " AND ( u.id = :{$userparam}) ";
            $params += [$userparam => $userid];
        }

        $where .= '  AND ( u.deleted = 0) ';

        /* Nor the accounts core's cohort page never offers: the guest user and those that never
           confirmed their address. Outside the wrapped conditions, so that no operator reaches them. */
        $guestparam = condition_sql::generate_param_alias();
        $params += [$guestparam => (int) $CFG->siteguest];
        $where .= " AND ( u.confirmed = 1 AND u.id <> :{$guestparam}) ";

        return new condition_sql($join, $where, $params);
    }
}
