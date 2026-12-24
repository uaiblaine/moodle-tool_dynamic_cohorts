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

use html_writer;
use lang_string;
use moodle_url;
use tool_dynamic_cohorts\condition_base;
use tool_dynamic_cohorts\condition_sql;

/**
 * Condition using user profile interests.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2025 Catalyst IT Australia Pty Ltd
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class user_profile_interests extends condition_base {
    use fields_trait;

    /**
     * Tags one condition may name: bounds the IN list and the description.
     */
    public const MAX_TAGS = 50;

    /**
     * Gets a list of comparison operators for tag fields.
     *
     * @return array A list of operators.
     */
    protected function get_tag_operators(): array {
        return [
            self::TEXT_CONTAINS => get_string('contains', 'filters'),
            self::TEXT_DOES_NOT_CONTAIN => get_string('doesnotcontain', 'filters'),
        ];
    }

    /**
     * Return field name in the condition config form.
     *
     * @return string
     */
    protected static function get_form_field(): string {
        return 'tags';
    }

    /**
     * Available to category-level users: it refers to nothing outside the user (D2).
     *
     * @return bool
     */
    public function supports_category_scope(): bool {
        return true;
    }

    /**
     * Condition name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('condition:user_profile_interests', 'tool_dynamic_cohorts');
    }

    /**
     * Add config form elements.
     *
     * @param \MoodleQuickForm $mform
     */
    public function config_form_add(\MoodleQuickForm $mform): void {
        // Operator selection.
        $mform->addElement(
            'select',
            'tags_operator',
            new lang_string('condition:user_profile_interests', 'tool_dynamic_cohorts'),
            $this->get_tag_operators()
        );

        // Tag selection.
        $mform->addElement('autocomplete', 'tags', null, $this->get_tags(), ['multiple' => true]);

        // Link to the tag management page.
        $mform->addElement(
            'static',
            'managetags',
            null,
            html_writer::link(new moodle_url('/tag/manage.php'), get_string('managetags', 'core_tag'), ['target' => '_blank'])
        );

        // Increase the height of the form to make room for the autocomplete dropdown.
        $mform->addElement('html', html_writer::empty_tag('div', ['style' => 'height: 12rem;']));
    }

    /**
     * Validate config form elements.
     *
     * @param array $data Data to validate.
     * @return array
     */
    public function config_form_validate(array $data): array {
        $errors = [];

        /* The save takes the config data from the JSON the client wrote: every element must be a
           tag id ("12<img>" is not tag 12), the list is bounded (every element, repeats included: the
           posted list is what is stored), and the operator is one the form offers. */
        $ids = self::positive_ids($data['tags'] ?? null);
        if (empty($ids)) {
            $errors['tags'] = get_string('required');
        } else if (count($ids) > self::MAX_TAGS) {
            $errors['tags'] = get_string('tags_max', 'tool_dynamic_cohorts', self::MAX_TAGS);
        }

        if (!self::is_offered_int($data['tags_operator'] ?? null, $this->get_tag_operators())) {
            $errors['tags_operator'] = get_string('required');
        }

        return $errors;
    }

    /**
     * Configured tag ids; none when the stored value is not a list of ids (is_broken()).
     *
     * @return int[]
     */
    protected function get_configured_tags(): array {
        return array_values(array_unique(self::positive_ids($this->get_config_data()['tags'] ?? null) ?? []));
    }

    /**
     * Human-readable description of the configured condition.
     *
     * @return string
     */
    public function get_config_description(): string {
        $data = $this->get_config_data();
        $tags = $this->get_tags();
        $badges = [];
        foreach ($this->get_configured_tags() as $id) {
            /* get_tags() only lists tags that still have at least one user instance, so a
               tag stops appearing there as soon as the last user carrying it is untagged —
               while the id stays in this condition's stored config. Reading $tags[$id]
               straight was an undefined array key then: a PHP warning (which PHPUnit fails
               the build over, --fail-on-warning) and a blank badge on screen. The sibling
               cohort_membership condition already falls back to the raw id here. */
            // Both spellings escaped: html_writer::tag() does not escape, and the badge lands in {{{description}}}.
            $label = $tags[$id] ?? get_string('missingtag', 'tool_dynamic_cohorts', s((string) $id));
            $badges[] = html_writer::tag('span', $label, ['class' => 'badge bg-secondary text-dark']);
        }

        return self::int_value($data['tags_operator'] ?? null) === self::TEXT_CONTAINS
            ? get_string('condition:user_profile_interests_description', 'tool_dynamic_cohorts', implode(' ', $badges))
            : get_string('condition:user_profile_interests_description_not', 'tool_dynamic_cohorts', implode(' ', $badges));
    }

    /**
     * Gets SQL for a given condition.
     *
     * @return condition_sql
     */
    public function get_sql(): condition_sql {
        global $DB;

        $data = $this->get_config_data();
        $tags = $this->get_configured_tags();
        // Matches nobody rather than everyone: "does not contain" over no valid tag would be every user.
        if (empty($tags) || $this->is_broken()) {
            return new condition_sql('', '1=0', []);
        }

        // A TABLE alias: $inner names the derived table in the join, not a bound parameter.
        $inner = condition_sql::generate_table_alias();
        [$insql, $params] = $DB->get_in_or_equal($tags, SQL_PARAMS_NAMED, condition_sql::generate_param_alias());

        $join = "LEFT JOIN (SELECT ti.id, ti.itemid
                      FROM {tag_instance} ti
                     WHERE ti.component = 'core' AND ti.itemtype = 'user'
                           AND ti.tagid $insql) $inner ON u.id = $inner.itemid";

        $contains = self::int_value($data['tags_operator'] ?? null) === self::TEXT_CONTAINS;
        $where = $contains ? "$inner.itemid IS NOT NULL" : "$inner.itemid IS NULL";

        $result = new condition_sql($join, $where, $params);

        return $result;
    }

    /**
     * A list of events the condition is listening to.
     *
     * @return string[]
     */
    public function get_events(): array {
        return [
            '\core\event\user_created',
            '\core\event\user_updated',
        ];
    }

    /**
     * Is condition broken.
     *
     * @return bool
     */
    public function is_broken(): bool {
        $data = $this->get_config_data();

        if (empty($data)) {
            return false;
        }

        // Not a list of tag ids, or a missing or unknown operator: get_sql() cannot read it.
        if (
            empty(self::positive_ids($data['tags'] ?? null))
            || !self::is_offered_int($data['tags_operator'] ?? null, $this->get_tag_operators())
        ) {
            return true;
        }

        // A tag deleted or merged into another: its id would match nobody, or everybody when negated.
        return !empty($this->get_missing_tags());
    }

    /**
     * Configured tags that no longer exist.
     *
     * Read from {tag}, not {tag_instance}: a tag nobody carries for now is still there. Core's nightly
     * tag task deletes one that is not standard, and it then counts as missing like any other, since
     * the same word typed later is a new tag with a new id.
     *
     * @return int[]
     */
    private function get_missing_tags(): array {
        global $DB;

        $ids = $this->get_configured_tags();
        if (empty($ids)) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids);
        $existing = array_map('intval', $DB->get_fieldset_select('tag', 'id', "id {$insql}", $params));
        return array_values(array_diff($ids, $existing));
    }

    /**
     * Human readable description of the broken condition: the missing tags.
     *
     * @return string
     */
    public function get_broken_description(): string {
        $missing = $this->get_missing_tags();
        if (empty($missing)) {
            return parent::get_broken_description();
        }
        return implode(', ', array_map(fn(int $id): string => get_string('missingtag', 'tool_dynamic_cohorts', $id), $missing));
    }

    /**
     * Get a list of all user profile interest tags.
     *
     * @return array A list of tags with tag ID as the key and tag rawname (display name) as the value.
     */
    private function get_tags(): array {
        global $DB;

        $params = [
            'component' => 'core',
            'itemtype' => 'user',
        ];
        $sql = "SELECT DISTINCT tag.id, tag.rawname
                           FROM {tag} tag
                           JOIN {tag_instance} ti ON ti.tagid = tag.id
                          WHERE ti.component = :component AND ti.itemtype = :itemtype";

        $records = $DB->get_records_sql($sql, $params);

        /* Escape once, in the getter, because BOTH consumers are raw sinks:
           config_form_add() puts these into an autocomplete, whose option labels core
           renders through a triple stash in element-select.mustache, and
           get_config_description() puts them through html_writer::tag(), which does not
           escape its contents (lib/classes/output/html_writer.php:44-46), into the
           {{{description}}} triple stash. Tag rawnames are typed by ordinary users. What
           keeps this from being live XSS today is core's PARAM_TAG cleaner stripping
           [<>`] on write — a defence that lives entirely outside this plugin — and "&"
           and quotes survive it and reach the page as raw markup either way. */
        return array_combine(
            array_column($records, 'id'),
            array_map('s', array_column($records, 'rawname'))
        );
    }
}
