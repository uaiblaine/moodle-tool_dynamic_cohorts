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

use tool_dynamic_cohorts\condition_sql;

/**
 * Common functions for conditions filtering by DB fields.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2024 Catalyst IT
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait fields_trait {
    /**
     * Gets a list of comparison operators for text fields.
     *
     * @return array A list of operators.
     */
    protected function get_text_operators(): array {
        return [
            self::TEXT_CONTAINS => get_string('contains', 'filters'),
            self::TEXT_DOES_NOT_CONTAIN => get_string('doesnotcontain', 'filters'),
            self::TEXT_IS_EQUAL_TO => get_string('isequalto', 'filters'),
            self::TEXT_IS_NOT_EQUAL_TO => get_string('isnotequalto', 'filters'),
            self::TEXT_STARTS_WITH => get_string('startswith', 'filters'),
            self::TEXT_ENDS_WITH => get_string('endswith', 'filters'),
            self::TEXT_IS_EMPTY => get_string('isempty', 'filters'),
            self::TEXT_IS_NOT_EMPTY => get_string('isnotempty', 'tool_dynamic_cohorts'),
        ];
    }

    /**
     * Gets a list of comparison operators for menu fields.
     *
     * @return array A list of operators.
     */
    protected function get_menu_operators(): array {
        return [
            self::TEXT_IS_EQUAL_TO => get_string('isequalto', 'filters'),
            self::TEXT_IS_NOT_EQUAL_TO => get_string('isnotequalto', 'filters'),
        ];
    }

    /**
     * Gets a list of comparison operators for date fields.
     *
     * @return array A list of operators.
     */
    protected function get_date_operators(): array {
        return [
            self::DATE_IS_AFTER => get_string('isafter', 'tool_dynamic_cohorts'),
            self::DATE_IS_BEFORE => get_string('isbefore', 'tool_dynamic_cohorts'),
            self::TEXT_IS_EMPTY => get_string('isempty', 'filters'),
            self::TEXT_IS_NOT_EMPTY => get_string('isnotempty', 'tool_dynamic_cohorts'),
            self::DATE_IN_THE_PAST => get_string('inthepast', 'tool_dynamic_cohorts'),
            self::DATE_IN_THE_FUTURE => get_string('inthefuture', 'tool_dynamic_cohorts'),
        ];
    }

    /**
     * Returns a field name for the configured field.
     *
     * @return string
     */
    protected function get_field_name(): string {
        return $this->get_config_data()[static::get_form_field()];
    }

    /**
     * Returns a value of the configured field.
     *
     * @return string|null
     */
    protected function get_field_value(): ?string {
        $fieldvalue = null;
        $field = $this->get_field_name();
        $configdata = $this->get_config_data();

        if (!empty($field) && isset($configdata[$field . '_value'])) {
            $fieldvalue = $configdata[$field . '_value'];
        }

        return $fieldvalue;
    }

    /**
     * Return the field name as a text.
     *
     * @return string
     */
    protected function get_field_name_text(): string {
        return $this->get_fields_info()[$this->get_field_name()]->name ?? '-';
    }

    /**
     * Return a field value as a human-readable text.
     *
     * @return string|null
     */
    protected function get_field_value_text(): ?string {
        $fieldname = $this->get_field_name();
        /* The description is HTML ({{{description}}}): the stored value is whatever the rule's author
           typed or posted, so it is escaped here. Option labels already carry the escaped spelling,
           because core's form templates print them raw too. */
        $fieldvalue = $this->get_field_value();
        $fieldinfo = $this->get_fields_info();
        $fieldvaluetext = is_scalar($fieldvalue) ? s((string) $fieldvalue) : '';

        if (!empty($fieldname) && !empty($fieldinfo[$fieldname])) {
            switch ($fieldinfo[$fieldname]->datatype) {
                case self::FIELD_DATA_TYPE_SELECT:
                case self::FIELD_DATA_TYPE_MENU:
                case self::FIELD_DATA_TYPE_CHECKBOX:
                    /* Fall back to the stored value when the option list no longer carries
                       it. The list is rebuilt from live data on every call (profile field
                       options, cohort contexts), so an option removed after the condition
                       was saved made this an undefined array key: a PHP warning, which
                       PHPUnit fails the build over, and an empty description on screen. */
                    if (is_scalar($fieldvalue)) {
                        $fieldvaluetext = $fieldinfo[$fieldname]->param1[$fieldvalue] ?? $fieldvaluetext;
                    }
                    break;
                case self::FIELD_DATA_TYPE_DATE:
                case self::FIELD_DATA_TYPE_DATETIME:
                    $fieldvaluetext = userdate((int) $fieldvalue);
            }
        }
        $fieldvalue = $fieldvaluetext;

        $nullvalue = [self::TEXT_IS_EMPTY, self::TEXT_IS_NOT_EMPTY, self::DATE_IN_THE_PAST, self::DATE_IN_THE_FUTURE];
        if (in_array($this->get_operator_value(), $nullvalue)) {
            $fieldvalue = null;
        }

        return $fieldvalue;
    }

    /**
     * Returns a value for the configured operator.
     *
     * @return int
     */
    protected function get_operator_value(): int {
        // An operator that is not an integer reads as none of them (-1), which is_known_operator() refuses.
        return self::int_value($this->get_config_data()[$this->get_field_name() . '_operator'] ?? self::TEXT_IS_EQUAL_TO) ?? -1;
    }

    /**
     * Whether the configured operator is one the condition's SQL reads for the configured field's data type.
     *
     * Read by is_broken(): get_sql() builds no WHERE for an operator it does not know. Wider than
     * the form for a checkbox, which is offered "is equal to" only while get_menu_sql() reads "is not
     * equal to" too, and rules saved before the form narrowed carry it.
     *
     * @return bool
     */
    protected function is_known_operator(): bool {
        $field = $this->get_fields_info()[$this->get_field_name()] ?? null;
        if ($field === null) {
            return false;
        }
        $operators = $field->datatype === self::FIELD_DATA_TYPE_CHECKBOX
            ? $this->get_menu_operators()
            : $this->get_operators_for_datatype($field->datatype);
        return array_key_exists($this->get_operator_value(), $operators);
    }

    /**
     *  Returns a human-readable text for the configured operator based on a field data type.
     *
     * @param string $fielddatatype Field data type.
     * @return string
     */
    protected function get_operator_text(string $fielddatatype): string {
        switch ($fielddatatype) {
            case self::FIELD_DATA_TYPE_MENU:
            case self::FIELD_DATA_TYPE_SELECT:
                return $this->get_menu_operators()[$this->get_operator_value()];
            case self::FIELD_DATA_TYPE_DATETIME:
            case self::FIELD_DATA_TYPE_DATE:
                return $this->get_date_operators()[$this->get_operator_value()];
            default:
                return $this->get_text_operators()[$this->get_operator_value()];
        }
    }

    /**
     * Adds a text field to the form.
     *
     * @param \MoodleQuickForm $mform Form to add the field to.
     * @param array $group A group to add the field to.
     * @param \stdClass $field Field info.
     * @param string $shortname A field shortname.
     */
    protected function add_text_field(\MoodleQuickForm $mform, array &$group, \stdClass $field, string $shortname): void {
        $elements = [];
        $elements[] = $mform->createElement('select', $shortname . '_operator', null, $this->get_text_operators());
        $elements[] = $mform->createElement('text', $shortname . '_value', null);

        $mform->setType($shortname . '_value', $field->paramtype ?? PARAM_TEXT);
        $mform->hideIf($shortname . '_value', $shortname . '_operator', 'in', self::TEXT_IS_EMPTY . '|' . self::TEXT_IS_NOT_EMPTY);

        $group[] = $mform->createElement('group', $shortname, '', $elements, '', false);
        $mform->hideIf($shortname, static::get_form_field(), 'neq', $shortname);
    }

    /**
     * Adds a menu field to the form.
     *
     * @param \MoodleQuickForm $mform Form to add the field to.
     * @param array $group A group to add the field to.
     * @param \stdClass $field Field info.
     * @param string $shortname A field shortname.
     */
    protected function add_menu_field(\MoodleQuickForm $mform, array &$group, \stdClass $field, string $shortname): void {
        $options = (array) $field->param1;
        $elements = [];
        $elements[] = $mform->createElement('select', $shortname . '_operator', null, $this->get_menu_operators());

        $elements[] = $mform->createElement('select', $shortname . '_value', $field->name, $options);
        $mform->hideIf($shortname . '_value', $shortname . '_operator', 'in', self::TEXT_IS_EMPTY . '|' . self::TEXT_IS_NOT_EMPTY);

        $group[] = $mform->createElement('group', $shortname, '', $elements, '', false);
        $mform->hideIf($shortname, static::get_form_field(), 'neq', $shortname);
    }

    /**
     * Adds a check box field to the form.
     *
     * @param \MoodleQuickForm $mform Form to add the field to.
     * @param array $group A group to add the field to.
     * @param \stdClass $field Field info.
     * @param string $shortname A field shortname.
     */
    protected function add_checkbox_field(\MoodleQuickForm $mform, array &$group, \stdClass $field, string $shortname): void {
        $options = (array) $field->param1;

        $elements = [];
        $elements[] = $mform->createElement('hidden', $shortname . '_operator', self::TEXT_IS_EQUAL_TO);
        $elements[] = $mform->createElement('select', $shortname . '_value', $field->name, $options);
        $group[] = $mform->createElement('group', $shortname, '', $elements, '', false);
        $mform->hideIf($shortname, self::get_form_field(), 'neq', $shortname);
    }

    /**
     * Adds a date field to the form.
     *
     * @param \MoodleQuickForm $mform Form to add the field to.
     * @param array $group A group to add the field to.
     * @param \stdClass $field Field info.
     * @param string $shortname A field shortname.
     */
    protected function add_date_field(\MoodleQuickForm $mform, array &$group, \stdClass $field, string $shortname): void {
        $elements = [];
        $elements[] = $mform->createElement('select', $shortname . '_operator', null, $this->get_date_operators());

        $elements[] = $mform->createElement('date_time_selector', $shortname . '_value');
        $mform->setDefault($shortname . '_value', usergetmidnight(time()));
        $mform->hideIf(
            $shortname . '_value',
            $shortname . '_operator',
            'in',
            self::TEXT_IS_EMPTY . '|' .
            self::TEXT_IS_NOT_EMPTY . '|' .
            self::DATE_IN_THE_PAST . '|' .
            self::DATE_IN_THE_FUTURE
        );

        $group[] = $mform->createElement('group', $shortname, '', $elements, '', false);

        $mform->hideIf($shortname . '_operator', static::get_form_field(), 'neq', $shortname);
        $mform->hideIf($shortname . '_value', static::get_form_field(), 'neq', $shortname);
        $mform->hideIf($shortname . '_value1', static::get_form_field(), 'neq', $shortname);
        $mform->hideIf($shortname, static::get_form_field(), 'neq', $shortname);
    }

    /**
     * Validate config form elements.
     *
     * @param array $data Data to validate.
     * @return array
     */
    public function config_form_validate(array $data): array {
        $errors = [];

        $fields = $this->get_fields_info();
        if (empty($data[static::get_form_field()]) || !isset($fields[$data[static::get_form_field()]])) {
            $errors['fieldgroup'] = get_string('pleaseselectfield', 'tool_dynamic_cohorts');
            return $errors;
        }

        $fieldvalue = $data[static::get_form_field()] . '_value';
        $operator = $data[static::get_form_field()] . '_operator';
        $datatype = $fields[$data[static::get_form_field()]]->datatype;

        /* The config data reaches the save as JSON the client wrote, not through this form's
           elements, so the operator is checked against the list the form offers: an unknown one
           builds no WHERE at all ({@see get_text_sql()}), which leaves the condition matching everyone. */
        if (!self::is_offered_int($data[$operator] ?? null, $this->get_operators_for_datatype($datatype))) {
            $errors['fieldgroup'] = get_string('invalidfieldvalue', 'tool_dynamic_cohorts');
            return $errors;
        }

        if (empty($data[$fieldvalue])) {
            if ($datatype == 'text' && !in_array($data[$operator], [self::TEXT_IS_EMPTY, self::TEXT_IS_NOT_EMPTY])) {
                $errors['fieldgroup'] = get_string('invalidfieldvalue', 'tool_dynamic_cohorts');
            }
        }

        return $errors;
    }

    /**
     * The operators the form offers for a field data type ({@see add_text_field()} and its siblings).
     *
     * @param string $datatype Field data type.
     * @return array Labels keyed by operator.
     */
    protected function get_operators_for_datatype(string $datatype): array {
        switch ($datatype) {
            case self::FIELD_DATA_TYPE_MENU:
            case self::FIELD_DATA_TYPE_SELECT:
            case self::FIELD_DATA_TYPE_AUTOCOMPLETE:
                return $this->get_menu_operators();
            case self::FIELD_DATA_TYPE_CHECKBOX:
                return array_intersect_key($this->get_menu_operators(), [self::TEXT_IS_EQUAL_TO => true]);
            case self::FIELD_DATA_TYPE_DATE:
            case self::FIELD_DATA_TYPE_DATETIME:
                return $this->get_date_operators();
            default:
                return $this->get_text_operators();
        }
    }

    /**
     * Get SQl data for text type fields.
     *
     * @param string $tablealias Alias for a table.
     * @param string $fieldname Field name.
     * @return condition_sql
     */
    protected function get_text_sql(string $tablealias, string $fieldname): condition_sql {
        global $DB;

        $fieldvalue = $this->get_field_value();
        $operatorvalue = $this->get_operator_value();

        if ($this->is_broken()) {
            return new condition_sql('', '', []);
        }

        $param = condition_sql::generate_param_alias();

        switch ($operatorvalue) {
            case self::TEXT_CONTAINS:
                $where = $DB->sql_like("$tablealias.$fieldname", ":$param", false, false);
                $value = $DB->sql_like_escape($fieldvalue);
                $params[$param] = "%$value%";
                break;
            case self::TEXT_DOES_NOT_CONTAIN:
                $where = $DB->sql_like("$tablealias.$fieldname", ":$param", false, false, true);
                $fieldvalue = $DB->sql_like_escape($fieldvalue);
                $params[$param] = "%$fieldvalue%";
                break;
            case self::TEXT_IS_EQUAL_TO:
                $where = $DB->sql_equal($DB->sql_compare_text("{$tablealias}.{$fieldname}"), ":$param", false, false);
                $params[$param] = $fieldvalue;
                break;
            case self::TEXT_IS_NOT_EQUAL_TO:
                $where = $DB->sql_equal($DB->sql_compare_text("{$tablealias}.{$fieldname}"), ":$param", false, false, true);
                $params[$param] = $fieldvalue;
                break;
            case self::TEXT_STARTS_WITH:
                $where = $DB->sql_like("$tablealias.$fieldname", ":$param", false, false);
                $fieldvalue = $DB->sql_like_escape($fieldvalue);
                $params[$param] = "$fieldvalue%";
                break;
            case self::TEXT_ENDS_WITH:
                $where = $DB->sql_like("$tablealias.$fieldname", ":$param", false, false);
                $fieldvalue = $DB->sql_like_escape($fieldvalue);
                $params[$param] = "%$fieldvalue";
                break;
            case self::TEXT_IS_EMPTY:
                $where = $DB->sql_compare_text("$tablealias.$fieldname") . " = " . $DB->sql_compare_text(":$param");
                $params[$param] = '';
                break;
            case self::TEXT_IS_NOT_EMPTY:
                $where = $DB->sql_compare_text("$tablealias.$fieldname") . " != " . $DB->sql_compare_text(":$param");
                $params[$param] = '';
                break;
            default:
                return new condition_sql('', '', []);
        }

        return new condition_sql('', $where, $params);
    }

    /**
     * Get SQL data for menu type fields.
     *
     * @param string $tablealias Alias for a table.
     * @param string $fieldname Field name.
     * @return condition_sql
     */
    protected function get_menu_sql(string $tablealias, string $fieldname): condition_sql {
        global $DB;

        $fieldvalue = $this->get_field_value();
        $operatorvalue = $this->get_operator_value();

        if ($this->is_broken()) {
            return new condition_sql('', '', []);
        }

        $param = condition_sql::generate_param_alias();
        $field = $DB->sql_cast_to_char($tablealias . '.' . $fieldname);

        switch ($operatorvalue) {
            case self::TEXT_IS_EQUAL_TO:
                $where = $DB->sql_equal($DB->sql_compare_text("$field"), ":$param", false, false);
                $params[$param] = $fieldvalue;
                break;
            case self::TEXT_IS_NOT_EQUAL_TO:
                $where = $DB->sql_equal($DB->sql_compare_text("$field"), ":$param", false, false, true);
                $params[$param] = $fieldvalue;
                break;
            default:
                return new condition_sql('', '', []);
        }

        return new condition_sql('', $where, $params);
    }

    /**
     * SQL reading a stored date, kept as text, as a number.
     *
     * 64 bits wide: a date before 14 December 1901 or after 19 January 2038 does not fit in 32, and
     * core's sql_cast_char2int() casts to a 32-bit integer on PostgreSQL, where one such date would
     * make the whole statement fail.
     *
     * @param string $column Qualified column.
     * @return string
     */
    private static function cast_date(string $column): string {
        global $DB;

        return $DB->get_dbfamily() === 'postgres' ? "CAST({$column} AS BIGINT)" : $DB->sql_cast_char2int($column, true);
    }

    /**
     * SQL adding the dates left off to "include missing data", beside a comparison with a date.
     *
     * Core stores 0 for an optional date left off, so {@see self::get_date_sql()} leaves it out of the
     * comparisons and it counts as missing here. The "is empty" operators read it themselves.
     *
     * @param string $datatype Field data type.
     * @param string $tablealias Alias for a table.
     * @param string $fieldname Field name.
     * @return string SQL starting with OR, or an empty string.
     */
    protected function get_unset_date_sql(string $datatype, string $tablealias, string $fieldname): string {
        $dates = [self::FIELD_DATA_TYPE_DATE, self::FIELD_DATA_TYPE_DATETIME];
        $emptiness = [self::TEXT_IS_EMPTY, self::TEXT_IS_NOT_EMPTY];
        if (!in_array($datatype, $dates, true) || in_array($this->get_operator_value(), $emptiness)) {
            return '';
        }
        return ' OR ' . self::cast_date("$tablealias.$fieldname") . ' = 0';
    }

    /**
     * Get SQL data for date type fields.
     *
     * The comparisons leave out 0, a date left off: it is not 1 January 1970.
     *
     * @param string $tablealias Alias for a table.
     * @param string $fieldname Field name.
     * @return condition_sql
     */
    protected function get_date_sql(string $tablealias, string $fieldname): condition_sql {
        $fieldvalue = $this->get_field_value();
        $operatorvalue = $this->get_operator_value();

        if ($this->is_broken()) {
            return new condition_sql('', '', []);
        }

        // We have to cast field to int as data is stored in DB as text and we comparing it to integer.
        $field = self::cast_date("$tablealias.$fieldname");
        $param = condition_sql::generate_param_alias();

        switch ($operatorvalue) {
            case self::TEXT_IS_EMPTY:
                $where = "$field = :$param OR $tablealias.$fieldname IS NULL";
                $params[$param] = 0;
                break;
            case self::TEXT_IS_NOT_EMPTY:
                /* Bind 0, not the configured date: "is not empty" means the stored
                   timestamp is not zero, exactly as the TEXT_IS_EMPTY branch above reads
                   it. The date element is only hideIf()-hidden when this operator is
                   chosen, never disabled, so the form still posts a real timestamp (the
                   default is usergetmidnight(time())) and the comparison became
                   "<> today's midnight" — including every user whose date IS empty and
                   excluding any user whose date happened to equal that midnight. */
                $where = "$field <> :$param";
                $params[$param] = 0;
                break;
            case self::DATE_IS_BEFORE:
                $where = "($field <= :$param AND $field <> 0)";
                $params[$param] = (int) $fieldvalue;
                break;
            case self::DATE_IS_AFTER:
                $where = "($field >= :$param AND $field <> 0)";
                $params[$param] = (int) $fieldvalue;
                break;
            case self::DATE_IN_THE_FUTURE:
                $where = "$field >= :$param";
                $params[$param] = time();
                break;
            case self::DATE_IN_THE_PAST:
                $where = "($field <= :$param AND $field <> 0)";
                $params[$param] = time();
                break;
            default:
                return new condition_sql('', '', []);
        }

        return new condition_sql('', $where, $params);
    }

    /**
     * Get SQL data for multi select type fields.
     *
     * @param string $tablealias Alias for a table.
     * @param string $fieldname Field name.
     * @param bool $addspace Does a field type add space?
     * @return condition_sql
     */
    protected function get_multiselect_sql(string $tablealias, string $fieldname, bool $addspace = true): condition_sql {
        global $DB;

        $fieldvalue = $this->get_field_value();
        $operatorvalue = $this->get_operator_value();

        if ($this->is_broken()) {
            return new condition_sql('', '', []);
        }
        // For some reason user profile field autocomplete adds space when saving field values
        // like implode(', ', $data). However multiselect custom field doesn't do it, instead it does
        // like implode(',', $data). To make it flexible we add space when we consider (or not) an extra
        // space when we build following SQL.
        $space = $addspace ? ' ' : '';

        /* User data for multiselect fields is stored like  Option 1, Option 2, Option 3.
           So to be accurate in our SQL we have to cover four scenarios:
           1. Value is the only element, so the whole column equals it.
           2. Value is at the beginning of the string, terminated by the separator.
           3. Value is somewhere in the middle.
           4. Value is at the end of the string.
           So our SQL should look like:
           WHERE data like 'value' OR data like 'value, %' OR data like '%, value, %' OR data like '%, value'
           This is a bit hacky, but should give us accurate results.

           The sole-element and start patterns used to be one bare 'value%', which is an
           UNANCHORED prefix: with options named "Option 1" and "Option 10", selecting
           "Option 1" matched a user storing "Option 10, Option 2". The NOT_EQUAL_TO branch
           inherited it with the opposite sign, wrongly excluding that user.
           sql_like_escape() neutralises % and _; it anchors nothing. */
        $soleparam = condition_sql::generate_param_alias();
        $startparam = condition_sql::generate_param_alias();
        $middleparam = condition_sql::generate_param_alias();
        $endparam = condition_sql::generate_param_alias();

        switch ($operatorvalue) {
            case self::TEXT_IS_EQUAL_TO:
                $value = $DB->sql_like_escape($fieldvalue);

                $where = $DB->sql_like("$tablealias.$fieldname", ":$soleparam", false, false);
                $params[$soleparam] = $value;

                $where .= ' OR ' . $DB->sql_like("$tablealias.$fieldname", ":$startparam", false, false);
                $params[$startparam] = "$value,$space%";

                $where .= ' OR ' . $DB->sql_like("$tablealias.$fieldname", ":$middleparam", false, false);
                $params[$middleparam] = "%,$space$value,$space%";

                $where .= ' OR ' . $DB->sql_like("$tablealias.$fieldname", ":$endparam", false, false);
                $params[$endparam] = "%,$space$value";

                break;
            case self::TEXT_IS_NOT_EQUAL_TO:
                $value = $DB->sql_like_escape($fieldvalue);

                $where = $DB->sql_like("$tablealias.$fieldname", ":$soleparam", false, false, true);
                $params[$soleparam] = $value;

                $where .= ' AND ' . $DB->sql_like("$tablealias.$fieldname", ":$startparam", false, false, true);
                $params[$startparam] = "$value,$space%";

                $where .= ' AND ' . $DB->sql_like("$tablealias.$fieldname", ":$middleparam", false, false, true);
                $params[$middleparam] = "%,$space$value,$space%";

                $where .= ' AND ' . $DB->sql_like("$tablealias.$fieldname", ":$endparam", false, false, true);
                $params[$endparam] = "%,$space$value";

                break;
            default:
                return new condition_sql('', '', []);
        }

        return new condition_sql('', $where, $params);
    }
}
