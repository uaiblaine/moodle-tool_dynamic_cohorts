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
use tool_dynamic_cohorts\condition_sql;

/**
 * Condition using user custom profile data.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2024 Catalyst IT
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class user_custom_profile extends user_profile {
    /**
     * Field name to store include missing data option,
     */
    public const INCLUDE_MISSING_DATA_FIELD_NAME = 'include_missing_data';

    /**
     * Custom field prefix.
     */
    protected const FIELD_PREFIX = 'profile_field_';

    /**
     * Condition name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('condition:user_custom_profile', 'tool_dynamic_cohorts');
    }

    /**
     * Get a list of supported custom fields.
     *
     * @return array
     */
    protected function get_supported_custom_fields(): array {
        return [
            self::FIELD_DATA_TYPE_TEXT,
            self::FIELD_DATA_TYPE_MENU,
            self::FIELD_DATA_TYPE_CHECKBOX,
            self::FIELD_DATA_TYPE_DATETIME,
            self::FIELD_DATA_TYPE_AUTOCOMPLETE,
        ];
    }

    /**
     * Whether a custom profile field may be matched in the scope, by its visibility.
     *
     * As profile_field_base::is_visible() decides for other users: visible to everyone always;
     * visible to teachers with moodle/site:viewuseridentity in the category; private or hidden only
     * with moodle/user:viewalldetails in the system context, the only context above every user's.
     *
     * @param int $visible The field's visibility (PROFILE_VISIBLE_*).
     * @return bool
     */
    protected function custom_field_in_scope(int $visible): bool {
        if ($this->scope === null || $visible == PROFILE_VISIBLE_ALL) {
            return true;
        }
        if ($visible == PROFILE_VISIBLE_TEACHERS) {
            return has_capability('moodle/site:viewuseridentity', $this->scope);
        }
        return has_capability('moodle/user:viewalldetails', \core\context\system::instance());
    }

    /**
     * Returns a list of all fields with extra data (shortname, name, datatype and param1).
     *
     * @return \stdClass[]
     */
    protected function get_fields_info(): array {
        global $CFG;

        require_once($CFG->dirroot . '/user/profile/lib.php');

        $fields = [];

        foreach (profile_get_user_fields_with_data(0) as $customfield) {
            if (!in_array($customfield->field->datatype, $this->get_supported_custom_fields())) {
                continue;
            }

            if (!$this->custom_field_in_scope((int) $customfield->field->visible)) {
                continue;
            }

            $field = (object)array_intersect_key(
                (array)$customfield->field,
                ['id' => 1, 'shortname' => 1, 'name' => 1, 'datatype' => 1, 'param1' => 1]
            );
            /* Names and option labels in the ESCAPED spelling: both the form's option templates and
               the {{{description}}} sink print them raw. The option keys stay the stored values. */
            $formatoptions = ['context' => \core\context\system::instance()];
            $field->name = format_string($field->name, true, $formatoptions);

            switch ($field->datatype) {
                case self::FIELD_DATA_TYPE_MENU:
                case self::FIELD_DATA_TYPE_AUTOCOMPLETE:
                    $values = explode("\n", (string) $field->param1);
                    $field->param1 = array_combine(
                        $values,
                        array_map(fn(string $value): string => format_string($value, true, $formatoptions), $values)
                    );
                    break;
                case self::FIELD_DATA_TYPE_TEXT:
                    $field->paramtype = PARAM_TEXT;
                    break;
                case self::FIELD_DATA_TYPE_CHECKBOX:
                    $field->param1 = array_combine([0, 1], [get_string('no'), get_string('yes')]);
                    break;
                case self::FIELD_DATA_TYPE_DATETIME:
                    $field->paramtype = PARAM_INT;
                    break;
                default:
                    throw new coding_exception('Invalid field type ' . $field->datatype);
            }

            $shortname = self::FIELD_PREFIX . $field->shortname;
            $fields[$shortname] = $field;
        }

        return $fields;
    }

    /**
     * Add config form elements.
     *
     * @param \MoodleQuickForm $mform
     */
    public function config_form_add(\MoodleQuickForm $mform): void {
        $options = [0 => get_string('select')];

        $fields = $this->get_fields_info();
        foreach ($fields as $shortname => $field) {
            $options[$shortname] = $field->name;
        }

        $group = [];
        $group[] = $mform->createElement('select', static::get_form_field(), '', $options);

        foreach ($fields as $shortname => $field) {
            switch ($field->datatype) {
                case self::FIELD_DATA_TYPE_TEXT:
                    $this->add_text_field($mform, $group, $field, $shortname);
                    break;
                case self::FIELD_DATA_TYPE_MENU:
                case self::FIELD_DATA_TYPE_AUTOCOMPLETE:
                    $this->add_menu_field($mform, $group, $field, $shortname);
                    break;
                case self::FIELD_DATA_TYPE_CHECKBOX:
                    $this->add_checkbox_field($mform, $group, $field, $shortname);
                    break;
                case self::FIELD_DATA_TYPE_DATETIME:
                    $this->add_date_field($mform, $group, $field, $shortname);
                    break;
            }
        }

        $mform->addGroup($group, 'fieldgroup', get_string('profilefield', 'tool_dynamic_cohorts'), '', false);

        $mform->addElement(
            'checkbox',
            self::INCLUDE_MISSING_DATA_FIELD_NAME,
            '',
            get_string('includeusersmissingdata', 'tool_dynamic_cohorts')
        );

        $mform->addHelpButton(self::INCLUDE_MISSING_DATA_FIELD_NAME, self::INCLUDE_MISSING_DATA_FIELD_NAME, 'tool_dynamic_cohorts');
    }

    /**
     * Gets required config data from submitted condition form data.
     *
     * @param \stdClass $formdata
     * @return array
     */
    public static function retrieve_config_data(\stdClass $formdata): array {
        $data = parent::retrieve_config_data($formdata);
        $data[self::INCLUDE_MISSING_DATA_FIELD_NAME] = $formdata->{self::INCLUDE_MISSING_DATA_FIELD_NAME} ?? 0;

        return $data;
    }

    /**
     * Check if we should include missing data from user_info_data table.
     *
     * @return bool
     */
    protected function should_include_missing_data(): bool {
        return !empty($this->get_config_data()[self::INCLUDE_MISSING_DATA_FIELD_NAME]);
    }

    /**
     * Gets SQL data for building SQL.
     *
     * @return condition_sql
     */
    public function get_sql(): condition_sql {
        $result = new condition_sql('', '1=0', []);

        $configuredfield = $this->get_field_name();
        $fieldinfo = $this->get_fields_info()[$configuredfield];
        $datatype = $fieldinfo->datatype;
        $ud = condition_sql::generate_table_alias();

        switch ($datatype) {
            case self::FIELD_DATA_TYPE_TEXT:
                $result = $this->get_text_sql($ud, 'data');
                break;
            case self::FIELD_DATA_TYPE_CHECKBOX:
            case self::FIELD_DATA_TYPE_MENU:
                $result = $this->get_menu_sql($ud, 'data');
                break;
            case self::FIELD_DATA_TYPE_DATETIME:
                $result = $this->get_date_sql($ud, 'data');
                break;
            case self::FIELD_DATA_TYPE_AUTOCOMPLETE:
                $result = $this->get_multiselect_sql($ud, 'data');
                break;
        }

        if (!empty($result->get_params())) {
            $userinfodata = condition_sql::generate_table_alias();
            $fieldidparam = condition_sql::generate_param_alias();
            $extrafields = "{$userinfodata}.data, {$userinfodata}.userid";

            // The subquery prevents sql_cast_char2int from running on text values stored by other fields in the same column.
            $join = "LEFT JOIN (SELECT $extrafields
                                  FROM {user_info_data} $userinfodata
                                 WHERE {$userinfodata}.fieldid = :{$fieldidparam}) $ud
                            ON ({$ud}.userid = u.id)";

            $params = $result->get_params();
            $params[$fieldidparam] = $fieldinfo->id;

            $where = $result->get_where();

            if ($this->should_include_missing_data()) {
                $where .= " OR $ud.data IS NULL" . $this->get_unset_date_sql($datatype, $ud, 'data');
            }

            $result = new condition_sql($join, $where, $params);
        }

        return $result;
    }

    /**
     * Human-readable description of the configured condition.
     *
     * @return string
     */
    public function get_config_description(): string {
        $description = parent::get_config_description();

        if ($this->should_include_missing_data()) {
            $description .= ' ' . get_string('includingmissingdatadesc', 'tool_dynamic_cohorts');
        }

        return $description;
    }
}
