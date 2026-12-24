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

namespace tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition;

use coding_exception;
use core_course_category;
use context_system;
use context_coursecat;
use tool_dynamic_cohorts\condition_base;
use tool_dynamic_cohorts\condition_sql;

/**
 * Condition based on cohort membership.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2024 Catalyst IT
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cohort_field extends condition_base {
    use fields_trait {
        config_form_validate as protected validate_field_config;
        get_field_value_text as protected field_value_text;
    }

    /**
     * Supported fields from 'cohort' table.
     */
    public const SUPPORTED_STANDARD_FIELDS = ['contextid', 'name', 'idnumber', 'visible', 'component', 'theme'];

    /**
     * Custom field prefix.
     */
    public const CUSTOM_FIELD_PREFIX = 'custom_field_';

    /**
     * A field name in the form.
     */
    public const FIELD_NAME = 'cohort_field';

    /**
     * Operator value when need members of cohort(s).
     */
    public const OPERATOR_IS_MEMBER_OF = 1;

    /**
     * Operator value when don't need members of cohort(s).
     */
    public const OPERATOR_IS_NOT_MEMBER_OF = 2;

    /**
     * Condition name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('condition:cohort_field', 'tool_dynamic_cohorts');
    }

    /**
     * Gets an list of comparison operators.
     *
     * @return array A list of operators.
     */
    protected function get_cohort_operators(): array {
        return [
            self::OPERATOR_IS_MEMBER_OF => get_string('ismemberof', 'tool_dynamic_cohorts'),
            self::OPERATOR_IS_NOT_MEMBER_OF => get_string('isnotmemberof', 'tool_dynamic_cohorts'),
        ];
    }

    /**
     * Get a list of supported custom fields.
     *
     * @return array
     */
    protected function get_supported_custom_fields(): array {
        return [self::FIELD_DATA_TYPE_TEXT, self::FIELD_DATA_TYPE_SELECT,
            self::FIELD_DATA_TYPE_CHECKBOX, self::FIELD_DATA_TYPE_DATE];
    }

    /**
     * Returns a list of all fields with extra data (shortname, name, datatype, param1 and type).
     *
     * The context field's options are the categories the current user may see
     * ({@see self::get_category_options()}) only for the form; elsewhere (descriptions, is_broken(),
     * get_sql(), which also run in cron and observers) they are read from the tables.
     *
     * @param bool $forform Whether the options are for the condition form.
     * @return \stdClass[]
     */
    protected function get_fields_info(bool $forform = false): array {
        $fields = [];

        // Standard fields.
        foreach (self::SUPPORTED_STANDARD_FIELDS as $field) {
            $fields[$field] = new \stdClass();
            $fields[$field]->shortname = $field;

            switch ($field) {
                case 'contextid':
                    $options = $forform ? $this->get_category_options() : $this->get_configured_context_option();
                    $fields[$field]->name = get_string('context', 'role');
                    $fields[$field]->datatype = self::FIELD_DATA_TYPE_MENU;
                    $fields[$field]->paramtype = PARAM_INT;
                    $fields[$field]->param1 = $options;
                    break;
                case 'visible':
                    $fields[$field]->name = get_string('visible', 'cohort');
                    $fields[$field]->param1 = array_combine([0, 1], [get_string('no'), get_string('yes')]);
                    $fields[$field]->datatype = self::FIELD_DATA_TYPE_CHECKBOX;
                    $fields[$field]->paramtype = PARAM_INT;
                    break;
                case 'theme':
                    $fields[$field]->name = get_string('theme');
                    $fields[$field]->datatype = self::FIELD_DATA_TYPE_TEXT;
                    $fields[$field]->paramtype = PARAM_TEXT;
                    break;
                default:
                    // Literal ids, not get_string($field, ...) — the fleet bans dynamic string ids.
                    $fields[$field]->name = match ($field) {
                        'name' => get_string('name', 'cohort'),
                        'idnumber' => get_string('idnumber', 'cohort'),
                        'component' => get_string('component', 'cohort'),
                    };
                    $fields[$field]->datatype = self::FIELD_DATA_TYPE_TEXT;
                    $fields[$field]->paramtype = PARAM_TEXT;
                    break;
            }
        }

        /* Work out custom fields. The class_exists() guard that used to wrap this was a
           4.4-era shim: core_cohort\customfield\cohort_handler has existed since Moodle
           4.3, and this plugin now requires 5.1. */
        $handler = \core_cohort\customfield\cohort_handler::create();

        foreach ($handler->get_fields() as $customfield) {
            if (!in_array($customfield->get('type'), $this->get_supported_custom_fields())) {
                continue;
            }

            $shortname = self::CUSTOM_FIELD_PREFIX . $customfield->get('shortname');
            $fields[$shortname] = new \stdClass();
            $fields[$shortname]->id = $customfield->get('id');
            $fields[$shortname]->name = $customfield->get_formatted_name();
            $fields[$shortname]->shortname = $shortname;
            $fields[$shortname]->datatype = $customfield->get('type');

            switch ($fields[$shortname]->datatype) {
                case self::FIELD_DATA_TYPE_SELECT:
                    $fields[$shortname]->param1 = $customfield->get_options();
                    break;
                case self::FIELD_DATA_TYPE_TEXT:
                    $fields[$shortname]->paramtype = PARAM_TEXT;
                    break;
                case self::FIELD_DATA_TYPE_CHECKBOX:
                    $fields[$shortname]->param1 = array_combine([0, 1], [get_string('no'), get_string('yes')]);
                    break;
                case self::FIELD_DATA_TYPE_DATE:
                    $fields[$shortname]->paramtype = PARAM_INT;
                    break;
                default:
                    throw new coding_exception('Invalid field type ' . $fields[$shortname]->datatype);
            }
        }

        return $fields;
    }

    /**
     * The configured context as an option, read from the tables, or none when it is gone.
     *
     * @return array The label keyed by context id, or empty.
     */
    protected function get_configured_context_option(): array {
        $configdata = $this->get_config_data();
        if (($configdata[self::get_form_field()] ?? '') !== 'contextid') {
            return [];
        }
        $contextid = self::int_value($configdata['contextid_value'] ?? null);
        $label = $contextid === null ? null : self::category_context_label($contextid);
        return $label === null ? [] : [$contextid => $label];
    }

    /**
     * The name of the system context or of a course category's context, from the tables, escaped.
     *
     * Not through core_course_category, whose listing follows the current user's capabilities: a
     * category hidden from whoever happens to process the rule (an observer runs as the user who
     * fired the event) would make the condition broken for good. The label has the form of
     * make_categories_list()'s, the parents' names joined with " / ", each through format_string().
     *
     * @param int $contextid A context id.
     * @return string|null Null when the id names neither the system context nor an existing category.
     */
    protected static function category_context_label(int $contextid): ?string {
        global $DB;

        $system = context_system::instance();
        if ($contextid === (int) $system->id) {
            return $system->get_context_name();
        }

        $sql = "SELECT cc.id, cc.path
                  FROM {context} ctx
                  JOIN {course_categories} cc ON cc.id = ctx.instanceid
                 WHERE ctx.id = :contextid AND ctx.contextlevel = :level";
        $category = $DB->get_record_sql($sql, ['contextid' => $contextid, 'level' => CONTEXT_COURSECAT]);
        if (!$category) {
            return null;
        }

        $ids = array_map('intval', array_filter(explode('/', (string) $category->path)));
        $names = $DB->get_records_list('course_categories', 'id', $ids, '', 'id, name');
        $parts = [];
        foreach ($ids as $id) {
            if (isset($names[$id])) {
                $context = context_coursecat::instance($id, IGNORE_MISSING) ?: $system;
                $parts[] = format_string($names[$id]->name, true, ['context' => $context]);
            }
        }
        return implode(' / ', $parts);
    }

    /**
     * Get a list of category options for the form.
     *
     * The categories the current user may see, as core lists them: for the form only, where the
     * writer picks among them ({@see self::config_form_validate()} holds a save to the same list).
     *
     * @return array
     */
    protected function get_category_options(): array {
        $options = [];
        $syscontext = context_system::instance();
        $options[$syscontext->id] = $syscontext->get_context_name();

        foreach (core_course_category::make_categories_list() as $cid => $name) {
            $context = context_coursecat::instance($cid);
            $options[$context->id] = $name;
        }

        return $options;
    }

    /**
     * Add config form elements.
     *
     * @param \MoodleQuickForm $mform
     */
    public function config_form_add(\MoodleQuickForm $mform): void {
        $mform->addElement(
            'select',
            $this->get_cohort_operator_field(),
            get_string('users'),
            $this->get_cohort_operators()
        );

        $options = [0 => get_string('select')];

        $fields = $this->get_fields_info(true);
        foreach ($fields as $shortname => $field) {
            $options[$shortname] = $field->name;
        }

        $group = [];
        $group[] = $mform->createElement('select', $this->get_form_field(), '', $options);
        $includemissing = [];

        foreach ($fields as $shortname => $field) {
            switch ($field->datatype) {
                case self::FIELD_DATA_TYPE_TEXT:
                    $this->add_text_field($mform, $group, $field, $shortname);
                    break;
                case self::FIELD_DATA_TYPE_SELECT:
                case self::FIELD_DATA_TYPE_MENU:
                    $this->add_menu_field($mform, $group, $field, $shortname);
                    break;
                case self::FIELD_DATA_TYPE_CHECKBOX:
                    $this->add_checkbox_field($mform, $group, $field, $shortname);
                    break;
                case self::FIELD_DATA_TYPE_DATE:
                    $this->add_date_field($mform, $group, $field, $shortname);
                    break;
                default:
                    throw new coding_exception('Invalid field type ' . $field->datatype);
            }

            // Create "include missing data" checkbox for each of custom fields.
            if ($this->is_custom_field($shortname)) {
                $name = $shortname . '_include_missing_data';
                $includemissing[$name] = $mform->createElement(
                    'checkbox',
                    $name,
                    '',
                    get_string('cf_include_missing_data', 'tool_dynamic_cohorts')
                );

                $mform->hideIf($name, self::get_form_field(), 'neq', $shortname);
            }
        }

        $mform->addGroup($group, 'fieldgroup', get_string('cohortswith', 'tool_dynamic_cohorts'), '', false);

        // Add "include missing data" checkbox.
        foreach ($includemissing as $fieldname => $element) {
            $mform->addElement($element);
            $mform->addHelpButton($fieldname, 'cf_include_missing_data', 'tool_dynamic_cohorts');
        }
    }

    /**
     * Gets required config data from submitted condition form data.
     *
     * @param \stdClass $formdata
     * @return array
     */
    public static function retrieve_config_data(\stdClass $formdata): array {
        $configdata = parent::retrieve_config_data($formdata);
        $fieldname = $configdata[self::get_form_field()];

        $data = [];

        // Get field name itself.
        $data[self::get_form_field()] = $fieldname;

        // Only get required values related to the selected configuration.
        foreach ($configdata as $key => $value) {
            if ($key == self::get_cohort_operator_field() || strpos($key, $fieldname . '_') === 0) {
                $data[$key] = $value;
            }
        }

        return $data;
    }

    /**
     * Validate config form elements: the field's, then the cohort operator and the context.
     *
     * @param array $data Data to validate.
     * @return array
     */
    public function config_form_validate(array $data): array {
        $errors = $this->validate_field_config($data);
        if (!empty($errors)) {
            return $errors;
        }

        // The save takes the config data from the JSON the client wrote: an operator the form offers.
        $operator = $data[self::get_cohort_operator_field()] ?? self::OPERATOR_IS_MEMBER_OF;
        if (!self::is_offered_int($operator, $this->get_cohort_operators())) {
            return [self::get_cohort_operator_field() => get_string('required')];
        }

        // A context the form offered this writer: the categories core lists to them, and the system.
        if ($data[self::get_form_field()] === 'contextid') {
            $contextid = self::int_value($data['contextid_value'] ?? null);
            if ($contextid === null || !array_key_exists($contextid, $this->get_category_options())) {
                return ['fieldgroup' => get_string('invalidfieldvalue', 'tool_dynamic_cohorts')];
            }
        }

        return [];
    }

    /**
     * Return a field value as a human-readable text: the context's name read from the tables.
     *
     * @return string|null
     */
    protected function get_field_value_text(): ?string {
        if ($this->get_field_name() === 'contextid') {
            $label = self::category_context_label((int) self::int_value($this->get_field_value()));
            if ($label !== null) {
                return $label;
            }
        }
        return $this->field_value_text();
    }

    /**
     * Field related field.
     *
     * @return string
     */
    protected static function get_form_field(): string {
        return self::FIELD_NAME . '_field';
    }

    /**
     * Operator field.
     *
     * @return string
     */
    protected static function get_cohort_operator_field(): string {
        return self::FIELD_NAME . '_operator';
    }

    /**
     * Gets operator value.
     *
     * @return array|mixed
     */
    protected function get_cohort_operator_value() {
        return $this->get_config_data()[self::get_cohort_operator_field()] ?? self::OPERATOR_IS_MEMBER_OF;
    }

    /**
     * Human-readable description of the configured condition.
     *
     * @return string
     */
    public function get_config_description(): string {
        $cohortoperator = $this->get_cohort_operators()[$this->get_cohort_operator_value()];
        $configuredfieldname = $this->get_field_name();

        if (empty($configuredfieldname)) {
            return '';
        }

        $fieldinfo = $this->get_fields_info()[$configuredfieldname];
        $displayedfieldname = $this->get_field_name_text();
        $fieldoperator = $this->get_operator_text($fieldinfo->datatype);

        $fieldvalue = $this->get_field_value_text();

        $description = get_string('condition:cohort_field_description', 'tool_dynamic_cohorts', (object)[
            'operator' => $cohortoperator,
            'field' => $displayedfieldname,
            'fieldoperator' => $fieldoperator,
            'fieldvalue' => $fieldvalue,
        ]);

        if ($this->should_include_missing_data()) {
            $description .= ' ' . get_string('cf_includingmissingdatadesc', 'tool_dynamic_cohorts');
        }

        return $description;
    }

    /**
     * Check if a given field is a custom field.
     *
     * @param string $fieldname Field name.
     * @return bool
     */
    protected function is_custom_field(string $fieldname): bool {
        return strpos($fieldname, self::CUSTOM_FIELD_PREFIX) === 0;
    }

    /**
     * Check if we should include missing data from user_info_data table.
     *
     * @return bool
     */
    protected function should_include_missing_data(): bool {
        return !empty($this->get_config_data()[$this->get_field_name() . '_include_missing_data']);
    }

    /**
     * Gets SQL data for building SQL.
     *
     * We are getting all members for cohorts that match configured condition of
     * one of the fields from {cohort} table or a custom field that stores value
     * in {customfield_data} table in 'value' column.
     *
     * @return condition_sql
     */
    public function get_sql(): condition_sql {
        $result = new condition_sql('', '1=0', []);

        if (!$this->is_broken()) {
            $configuredfield = $this->get_field_name();
            $fieldinfo = $this->get_fields_info()[$configuredfield];
            $datatype = $fieldinfo->datatype;
            $fieldstable = condition_sql::generate_table_alias();

            // For custom fields target DB column "value" is from {customfield_data}.
            // For regular fields target DB column is from {cohort} table, so it's same as configured field.
            $dbcolumn = !$this->is_custom_field($configuredfield) ? $configuredfield : 'value';

            switch ($datatype) {
                case self::FIELD_DATA_TYPE_TEXT:
                    $fieldsqldata = $this->get_text_sql($fieldstable, $dbcolumn);
                    break;
                case self::FIELD_DATA_TYPE_CHECKBOX:
                case self::FIELD_DATA_TYPE_MENU:
                case self::FIELD_DATA_TYPE_SELECT:
                    $fieldsqldata = $this->get_menu_sql($fieldstable, $dbcolumn);
                    break;
                case self::FIELD_DATA_TYPE_DATE:
                    $fieldsqldata = $this->get_date_sql($fieldstable, $dbcolumn);
                    break;
                default:
                    throw new coding_exception('Invalid field type ' . $datatype);
            }

            // Including only cohorts with configured fields.
            $fieldwhere = $fieldsqldata->get_where();
            $fieldjoin = $fieldsqldata->get_join();
            $params = $fieldsqldata->get_params();

            if ($this->is_custom_field($configuredfield)) {
                $cohorttbl = condition_sql::generate_table_alias();
                $fieldidparam = condition_sql::generate_param_alias();

                $params[$fieldidparam] = $fieldinfo->id;

                $cohortwhere = $fieldwhere;

                if ($this->should_include_missing_data()) {
                    $cohortwhere .= " OR $fieldstable.instanceid IS NULL"
                        . $this->get_unset_date_sql($datatype, $fieldstable, $dbcolumn);
                }

                // The subquery prevents sql_cast_char2int from running on text values stored by other fields in the same column.
                $cohortsql = "SELECT $cohorttbl.id
                                FROM {cohort} $cohorttbl
                           LEFT JOIN (SELECT {$fieldstable}.instanceid, {$fieldstable}.value
                                        FROM {customfield_data} {$fieldstable}
                                       WHERE {$fieldstable}.fieldid = :{$fieldidparam}) {$fieldstable}
                                  ON {$fieldstable}.instanceid = {$cohorttbl}.id
                                     $fieldjoin
                               WHERE ($cohortwhere)";
            } else {
                $cohorttbl = $fieldstable;
                $cohortsql = "SELECT $cohorttbl.id
                                FROM {cohort} $cohorttbl
                                     $fieldjoin
                               WHERE ($fieldwhere)";
            }

            /* Both WHERE bodies are parenthesised because the self-exclusion below is
               appended with AND, which binds tighter than OR. $cohortwhere gains a
               top-level OR whenever "include missing data" is ticked, and get_date_sql()
               emits one for "is empty" — so "WHERE A OR B AND id <> :own" excluded the
               rule's own cohort from the second disjunct only, letting the rule re-affirm
               the members it had added itself. The non-custom branch cannot reach a
               top-level OR today (its fields are only text/menu/checkbox), but it is
               wrapped too so a future date-typed standard field cannot reopen this. */

            // Exclude cohort that managed by a related rule.
            $rule = $this->get_rule();
            if ($rule) {
                $selectedcohortparam = condition_sql::generate_param_alias();
                $cohortsql .= " AND $cohorttbl.id <> :$selectedcohortparam";
                $params[$selectedcohortparam] = $rule->get('cohortid');
            }

            /* Written by a category-level user: only the cohorts usable from the category it was
               written in. Read from the config, because this runs in cron and observers, where
               there is no user and no scope to ask. */
            if ($scope = $this->get_recorded_scope()) {
                [$scopesql, $scopeparams] = self::scoped_cohorts_sql($cohorttbl, $scope);
                $cohortsql .= " AND $scopesql";
                $params += $scopeparams;
            }

            $cohortmemberstbl = condition_sql::generate_table_alias();
            $outertbl = condition_sql::generate_table_alias();

            // Are we getting members?
            $needmembers = $this->get_cohort_operator_value() == self::OPERATOR_IS_MEMBER_OF;
            // Select all users that are members or not members of selected cohorts depending on selected operator.
            $join = "LEFT JOIN (SELECT {$cohortmemberstbl}.userid
                          FROM {cohort_members} $cohortmemberstbl
                         WHERE {$cohortmemberstbl}.cohortid IN ({$cohortsql})) {$outertbl}
                      ON u.id = {$outertbl}.userid";

            $cohortwhere = $needmembers ? "$outertbl.userid is NOT NULL" : "$outertbl.userid is NULL";
            $result = new condition_sql($join, $cohortwhere, $params);
        }

        return $result;
    }

    /**
     * A list of events the condition is listening to.
     *
     * @return string[]
     */
    public function get_events(): array {
        return [
            '\core\event\cohort_member_added',
            '\core\event\cohort_member_removed',
        ];
    }

    /**
     * Is condition broken.
     *
     * @return bool
     */
    public function is_broken(): bool {
        if ($this->get_config_data()) {
            $configuredfield = $this->get_field_name();
            $fieldvalue = $this->get_field_value();
            $operatorvalue = $this->get_operator_value();

            // Misconfigured.
            if ($fieldvalue === '' && $operatorvalue != self::TEXT_IS_EMPTY && $operatorvalue != self::TEXT_IS_NOT_EMPTY) {
                return true;
            }

            // Configured field is gone.
            if (!array_key_exists($configuredfield, $this->get_fields_info())) {
                return true;
            }

            // An operator the SQL does not read for the field: get_sql() would build no WHERE.
            if (!$this->is_known_operator()) {
                return true;
            }

            /* Configured category is gone: read from the tables, not from the categories the current
               user may see, which on an observer is whoever fired the event. */
            if ($configuredfield == 'contextid') {
                $contextid = self::int_value($fieldvalue);
                if ($contextid === null || self::category_context_label($contextid) === null) {
                    return true;
                }
            }

            // A cohort operator the form does not offer: get_sql() would read it as "not a member".
            if (!self::is_offered_int($this->get_cohort_operator_value(), $this->get_cohort_operators())) {
                return true;
            }

            // The category it was written in is gone: matching every cohort instead would widen it.
            if (!empty($this->get_config_data()[self::SCOPE_KEY]) && !$this->get_recorded_scope()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Available to category-level users: the cohorts it matches are limited to their category's.
     *
     * @return bool
     */
    public function supports_category_scope(): bool {
        return true;
    }

    /**
     * Errors when the recorded scope is missing or wider than the scope.
     *
     * @return array
     */
    public function validate_scope(): array {
        if ($this->scope === null) {
            return [];
        }

        $recorded = $this->get_recorded_scope();
        if (!$recorded || !$this->in_scope($recorded)) {
            return [self::get_form_field() => get_string('outofscope', 'tool_dynamic_cohorts')];
        }
        return [];
    }
}
