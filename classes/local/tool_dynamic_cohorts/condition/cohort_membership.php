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

use tool_dynamic_cohorts\cohort_manager;
use tool_dynamic_cohorts\condition_base;
use tool_dynamic_cohorts\condition_sql;

/**
 * Condition based on cohort membership.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2024 Catalyst IT
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cohort_membership extends condition_base {
    /**
     * A field name in the form.
     */
    public const FIELD_NAME = 'cohort_membership';

    /**
     * Operator value when need members of cohort(s).
     */
    public const OPERATOR_IS_MEMBER_OF = 1;

    /**
     * Operator value when don't need members of cohort(s).
     */
    public const OPERATOR_IS_NOT_MEMBER_OF = 2;

    /**
     * Cohorts one condition may name: bounds the IN list and the description.
     */
    public const MAX_COHORTS = 50;

    /**
     * Cached locally list of all cohorts.
     * @var null|array
     */
    protected $allcohorts = null;

    /**
     * Condition name.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('condition:cohort_membership', 'tool_dynamic_cohorts');
    }

    /**
     * Gets an list of comparison operators.
     *
     * @return array A list of operators.
     */
    protected function get_operators(): array {
        return [
            self::OPERATOR_IS_MEMBER_OF => get_string('ismemberof', 'tool_dynamic_cohorts'),
            self::OPERATOR_IS_NOT_MEMBER_OF => get_string('isnotmemberof', 'tool_dynamic_cohorts'),
        ];
    }

    /**
     * Returns a list of all cohorts.
     *
     * @return array
     */
    protected function get_all_cohorts(): array {
        if (is_null($this->allcohorts)) {
            $this->allcohorts = [];
            // A category-level user picks among the cohorts usable from the category only.
            $cohorts = $this->scope === null ? cohort_manager::get_cohorts() : $this->get_scoped_cohorts();
            foreach ($cohorts as $cohort) {
                // ESCAPED spelling: the autocomplete's option template and {{{description}}} print it raw.
                $this->allcohorts[$cohort->id] = cohort_manager::get_formatted_name($cohort);
            }
        }

        return $this->allcohorts;
    }

    /**
     * The configured cohorts that exist and that a condition may name, from the scope when there is one.
     *
     * The cohorts of {@see self::get_all_cohorts()}, but only the configured ones: this is asked every
     * time a rule is processed, on every cohort event.
     *
     * @return \stdClass[] Records with id, name and contextid, keyed by id.
     */
    private function get_configured_cohort_records(): array {
        global $DB;

        $ids = $this->get_configured_cohorts();
        if (empty($ids)) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, condition_sql::generate_param_alias());
        [$ownersql, $ownerparams] = self::nameable_cohorts_sql('c');
        $where = "c.id {$insql} AND {$ownersql}";
        $params += $ownerparams;
        if ($this->scope !== null) {
            [$scopesql, $scopeparams] = self::scoped_cohorts_sql('c', $this->scope);
            $where .= " AND {$scopesql}";
            $params += $scopeparams;
        }
        return $DB->get_records_sql("SELECT c.id, c.name, c.contextid FROM {cohort} c WHERE {$where}", $params);
    }

    /**
     * Set the scope, and forget a cohort list built for another one.
     *
     * @param \core\context|null $scope Course category context, or null when unscoped.
     */
    public function set_scope(?\core\context $scope): void {
        parent::set_scope($scope);
        $this->allcohorts = null;
    }

    /**
     * Its referents are checked again while the rule is processed ({@see condition_base::is_outside_recorded_scope()}).
     *
     * @return bool
     */
    protected function rechecks_scope_when_processed(): bool {
        return true;
    }

    /**
     * Available to category-level users: every cohort must be usable from their category.
     *
     * @return bool
     */
    public function supports_category_scope(): bool {
        return true;
    }

    /**
     * Errors for a configured cohort that is not usable from the scope.
     *
     * @return array
     */
    public function validate_scope(): array {
        if ($this->scope === null) {
            return [];
        }

        global $DB;

        /* Only the configured cohorts, in one query that reads no capability: this also runs while
           the rule is processed, on every event the rule listens to. A value that is not a list of
           ids is refused, never truncated to one ("12<img>" is not cohort 12). */
        $ids = self::positive_ids($this->get_config_data()[$this->get_cohort_field()] ?? []);
        if ($ids === null) {
            return [$this->get_cohort_field() => get_string('outofscope', 'tool_dynamic_cohorts')];
        }
        $ids = array_unique($ids);
        if (empty($ids)) {
            return [];
        }
        [$insql, $inparams] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, condition_sql::generate_param_alias());
        [$scopesql, $scopeparams] = self::scoped_cohorts_sql('c', $this->scope);
        // The cohorts the form offers in the scope ({@see condition_base::get_scoped_cohorts()}).
        [$ownersql, $ownerparams] = self::nameable_cohorts_sql('c');
        $sql = "SELECT COUNT(1) FROM {cohort} c WHERE c.id {$insql} AND {$scopesql} AND {$ownersql}";
        if ($DB->count_records_sql($sql, $inparams + $scopeparams + $ownerparams) == count($ids)) {
            return [];
        }
        return [$this->get_cohort_field() => get_string('outofscope', 'tool_dynamic_cohorts')];
    }

    /**
     * Add config form elements.
     *
     * @param \MoodleQuickForm $mform
     */
    public function config_form_add(\MoodleQuickForm $mform): void {
        $mform->addElement(
            'select',
            $this->get_operator_field(),
            get_string('users'),
            $this->get_operators()
        );

        $mform->addElement(
            'autocomplete',
            $this->get_cohort_field(),
            get_string('cohort', 'cohort'),
            $this->get_all_cohorts(),
            ['noselectionstring' => get_string('choosedots'), 'multiple' => true]
        );

        $mform->addRule($this->get_cohort_field(), get_string('required'), 'required');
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
           cohort id, and the list is bounded like the competency condition's. The bound counts
           every element, repeats included: the posted list is what is stored. */
        $ids = self::positive_ids($data[$this->get_cohort_field()] ?? null);
        if (empty($ids)) {
            $errors[$this->get_cohort_field()] = get_string('pleaseselectcohort', 'tool_dynamic_cohorts');
        } else if (count($ids) > self::MAX_COHORTS) {
            $errors[$this->get_cohort_field()] = get_string('cohorts_max', 'tool_dynamic_cohorts', self::MAX_COHORTS);
        }

        if (!$this->is_known_operator($data[$this->get_operator_field()] ?? self::OPERATOR_IS_MEMBER_OF)) {
            $errors[$this->get_operator_field()] = get_string('required');
        }

        return $errors;
    }

    /**
     * Whether an operator is one the form offers.
     *
     * @param mixed $operator A stored or posted operator.
     * @return bool
     */
    protected function is_known_operator($operator): bool {
        return self::is_offered_int($operator, $this->get_operators());
    }

    /**
     * Operator field.
     *
     * @return string
     */
    protected function get_operator_field(): string {
        return self::FIELD_NAME . '_operator';
    }

    /**
     * Get cohort field.
     *
     * @return string
     */
    protected function get_cohort_field(): string {
        return self::FIELD_NAME . '_value';
    }

    /**
     * Gets a list of configured cohort IDs; none when the stored value is not a list of ids (is_broken()).
     *
     * @return int[]
     */
    protected function get_configured_cohorts(): array {
        return array_values(array_unique(self::positive_ids($this->get_config_data()[$this->get_cohort_field()] ?? []) ?? []));
    }

    /**
     * Gets operator value.
     *
     * @return array|mixed
     */
    protected function get_operator_value() {
        return $this->get_config_data()[$this->get_operator_field()] ?? self::OPERATOR_IS_MEMBER_OF;
    }

    /**
     * Human-readable description of the configured condition.
     *
     * @return string
     */
    public function get_config_description(): string {
        $operator = $this->get_operators()[self::int_value($this->get_operator_value())] ?? '';

        // Names carry the escaped spelling already; a missing cohort's id is escaped for {{{description}}} too.
        $records = $this->get_configured_cohort_records();
        $cohorts = array_map(function ($cohortid) use ($records) {
            return isset($records[$cohortid]) ? cohort_manager::get_formatted_name($records[$cohortid]) : s((string) $cohortid);
        }, $this->get_configured_cohorts());

        $cohorts = implode(' ' . get_string('or', 'tool_dynamic_cohorts') . ' ', $cohorts);

        return get_string('condition:cohort_membership_description', 'tool_dynamic_cohorts', (object)[
            'operator' => $operator,
            'cohorts' => $cohorts,
        ]);
    }

    /**
     * Human readable description of the broken condition.
     *
     * @return string
     */
    public function get_broken_description(): string {
        if ($this->is_outside_recorded_scope()) {
            return get_string('brokenoutofscope', 'tool_dynamic_cohorts');
        }

        if ($this->is_using_rule_cohort()) {
            $description = get_string('condition:cohort_membership_broken_description', 'tool_dynamic_cohorts');
            $description .= '<br />';
            $description .= $this->get_config_description();
        } else {
            $description = parent::get_broken_description();
        }

        return $description;
    }

    /**
     * Gets SQL data for building SQL.
     *
     * @return condition_sql
     */
    public function get_sql(): condition_sql {
        global $DB;

        $result = new condition_sql('', '1=0', []);

        if (!$this->is_broken() && !empty($this->get_configured_cohorts())) {
            $innertable = condition_sql::generate_table_alias();
            $outertable = condition_sql::generate_table_alias();

            [$sql, $params] = $DB->get_in_or_equal(
                $this->get_configured_cohorts(),
                SQL_PARAMS_NAMED,
                condition_sql::generate_param_alias()
            );

            // Are we getting members?
            $needmembers = $this->get_operator_value() == self::OPERATOR_IS_MEMBER_OF;
            // Select all users that are members or not members of given cohorts depending on selected operator.
            $join = "LEFT JOIN (SELECT {$innertable}.userid
                          FROM {cohort_members} $innertable
                         WHERE {$innertable}.cohortid {$sql}) {$outertable}
                      ON u.id = {$outertable}.userid";

            $where = $needmembers ? "$outertable.userid is NOT NULL" : "$outertable.userid is NULL";
            $result = new condition_sql($join, $where, $params);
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
     * Check if condition is configured to check the same cohort that set for the related rule.
     *
     * @return bool
     */
    protected function is_using_rule_cohort(): bool {
        $rule = $this->get_rule();
        if ($rule && in_array($rule->get('cohortid'), $this->get_configured_cohorts())) {
            return true;
        }

        return false;
    }

    /**
     * Is condition broken.
     *
     * @return bool
     */
    public function is_broken(): bool {
        if ($this->is_outside_recorded_scope()) {
            return true;
        }

        if ($this->get_config_data()) {
            // Not a list of cohort ids, or an operator the form does not offer: get_sql() cannot read it.
            $ids = self::positive_ids($this->get_config_data()[$this->get_cohort_field()] ?? null);
            if (empty($ids) || !$this->is_known_operator($this->get_operator_value())) {
                return true;
            }
        }

        // Check if configured cohort is still exist.
        if (count($this->get_configured_cohort_records()) !== count($this->get_configured_cohorts())) {
            return true;
        }
        // Check if rule manages one of the configured cohorts.
        if ($this->is_using_rule_cohort()) {
            return true;
        }

        return false;
    }
}
