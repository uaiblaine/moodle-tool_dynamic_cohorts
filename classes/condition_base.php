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

/**
 * Abstract class that all conditions must extend.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2024 Catalyst IT
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class condition_base {
    /**
     * Value for text field types.
     */
    public const FIELD_DATA_TYPE_TEXT = 'text';

    /**
     * Value for menu field types.
     */
    public const FIELD_DATA_TYPE_MENU = 'menu';

    /**
     * Value for select field types.
     */
    public const FIELD_DATA_TYPE_SELECT = 'select';

    /**
     * Value for checkbox field types.
     */
    public const FIELD_DATA_TYPE_CHECKBOX = 'checkbox';

    /**
     * Value for date field types.
     */
    public const FIELD_DATA_TYPE_DATE = 'date';

    /**
     * Value for date field types.
     */
    public const FIELD_DATA_TYPE_DATETIME = 'datetime';

    /**
     * Value for autocomplete field types.
     */
    public const FIELD_DATA_TYPE_AUTOCOMPLETE = 'autocomplete';

    /**
     * Value for operator text contains.
     */
    public const TEXT_CONTAINS = 1;

    /**
     * Value for operator text doesn't contain.
     */
    public const TEXT_DOES_NOT_CONTAIN = 2;

    /**
     * Value for operator text is equal to.
     */
    public const TEXT_IS_EQUAL_TO = 3;

    /**
     * Value for operator text starts with.
     */
    public const TEXT_STARTS_WITH = 4;

    /**
     * Value for operator text ends with.
     */
    public const TEXT_ENDS_WITH = 5;

    /**
     * Value for operator text is empty.
     */
    public const TEXT_IS_EMPTY = 6;

    /**
     * Value for operator text is not empty.
     */
    public const TEXT_IS_NOT_EMPTY = 7;

    /**
     * Value for operator text is not equal to.
     */
    public const TEXT_IS_NOT_EQUAL_TO = 8;

    /**
     * Value for operator date is after.
     */
    public const DATE_IS_AFTER = 1;

    /**
     * Value for operator date is before.
     */
    public const DATE_IS_BEFORE = 2;

    /**
     * Value for operator date is in the past.
     */
    public const DATE_IN_THE_PAST = 30;

    /**
     * Value for operator date is in the future.
     */
    public const DATE_IN_THE_FUTURE = 40;

    /**
     * Config key of the category a category-level user wrote the condition in ({@see self::record_scope()}).
     */
    public const SCOPE_KEY = 'scopecontextid';

    /**
     * Standard user fields an administrator can make identity fields: the choices of core's
     * showuseridentity setting (admin/settings/users.php), without the custom profile fields.
     */
    public const IDENTITY_FIELDS = ['username', 'idnumber', 'email', 'phone1', 'phone2', 'department', 'institution',
        'city', 'country'];

    /**
     * Condition persistent object.
     *
     * @var condition $condition
     */
    protected $condition;

    /**
     * The course category context the condition is written for, or null when unscoped.
     *
     * Set by whoever builds or validates the condition for a category-level user
     * ({@see \tool_dynamic_cohorts\local\rule_access::condition_scope()}); never set while a rule is
     * processed, so get_sql() cannot depend on it (a condition that needs its scope at that
     * point records it in its config, {@see self::record_scope()}).
     *
     * @var \core\context|null $scope
     */
    protected $scope = null;

    /**
     * True while is_outside_recorded_scope() asks validate_scope() again for a rule being processed.
     *
     * Processing runs in cron and observers, with no user who wrote the condition to ask, so a check
     * about the writer (may they see this hidden course?) is made when the condition is written and
     * saved, and only the place of a referent is checked again here.
     *
     * @var bool $rechecking
     */
    protected $rechecking = false;

    /**
     * Protected constructor.
     */
    protected function __construct() {
    }

    /**
     * A copy gets its own persistent, so setting its config or scope leaves the original alone.
     */
    public function __clone() {
        if ($this->condition) {
            $this->condition = clone $this->condition;
        }
    }

    /**
     * Return an instance of condition object.
     *
     * @param int $id
     * @param \stdClass|null $record
     * @return \tool_dynamic_cohorts\condition_base|null
     */
    final public static function get_instance(int $id = 0, ?\stdClass $record = null): ?condition_base {
        $condition = new condition($id, $record);

        // In case we are getting the instance without underlying persistent data.
        if (!$classname = $condition->get('classname')) {
            $classname = get_called_class();
            $condition->set('classname', $classname);
        }

        if (!class_exists($classname) || !is_subclass_of($classname, self::class)) {
            return null;
        }

        $instance = new $classname();
        $instance->condition = $condition;

        return $instance;
    }

    /**
     * Gets required config data from submitted condition form data.
     *
     * @param \stdClass $formdata Form data generated via $mform->get_data()
     * @return array
     */
    public static function retrieve_config_data(\stdClass $formdata): array {
        $configdata = (array)$formdata;

        // Everything except these fields is considered as config data.
        unset($configdata['id']);
        unset($configdata['ruleid']);
        unset($configdata['sortorder']);

        return $configdata;
    }

    /**
     * A config data for that condition.
     *
     * @return array
     */
    public function get_config_data(): array {
        return json_decode($this->condition->get('configdata'), true);
    }

    /**
     * Sets config data.
     *
     * @param array $configdata
     */
    public function set_config_data(array $configdata): void {
        $this->condition->set('configdata', json_encode($configdata));
    }

    /**
     * Gets condition persistent record.
     *
     * @return condition
     */
    public function get_record(): condition {
        return $this->condition;
    }

    /**
     * Returns a rule record for the given condition.
     *
     * @return rule|null
     */
    public function get_rule(): ?rule {
        return rule::get_record(['id' => $this->get_record()->get('ruleid')]) ?: null;
    }

    /**
     * Whether this condition can be offered to a user who manages rules in a course category.
     *
     * False by default, so a condition from another plugin stays unavailable there until it
     * scopes its referents and an administrator enables it (setting categoryconditions).
     *
     * @return bool
     */
    public function supports_category_scope(): bool {
        return false;
    }

    /**
     * Whether the current user, writing in a course category, may use this condition at all.
     *
     * supports_category_scope() says whether the condition can be held to a category, whoever
     * writes it; this says whether the writer may read what it matches on. A condition that reads a
     * site-wide user attribute core shows only with a capability over every user (the
     * authentication method, a field the site hides) says no to a writer without it: matching on a
     * value is a way of reading it. Asked by the condition form before it is built and by the
     * condition's validate_scope() when the rule is saved; never while a rule is processed, which
     * has no writer to ask. Unscoped, always true.
     *
     * @return bool
     */
    public function scoped_user_may_use(): bool {
        return true;
    }

    /**
     * Whether a standard user field may be matched by the user writing the condition in the scope.
     *
     * Core's rules for showing it, read for the writer: a field the site hides ($CFG->hiddenuserfields)
     * only with moodle/user:viewhiddendetails in the system context, the authentication method only
     * with moodle/user:viewalldetails there (core shows it on the profile only to that holder), and a
     * field core can list as an identity field ($CFG->showuseridentity) only where it is one in the
     * scope for this user ({@see \core_user\fields::get_identity_fields()}). Always true unscoped.
     *
     * @param string $field Column of {user}.
     * @return bool
     */
    protected function user_field_in_scope(string $field): bool {
        global $CFG;

        if ($this->scope === null) {
            return true;
        }

        $system = \core\context\system::instance();
        $hidden = in_array($field, explode(',', (string) ($CFG->hiddenuserfields ?? '')), true);
        if ($hidden && !has_capability('moodle/user:viewhiddendetails', $system)) {
            return false;
        }
        if ($field === 'auth') {
            return has_capability('moodle/user:viewalldetails', $system);
        }
        if (in_array($field, self::IDENTITY_FIELDS, true)) {
            return in_array($field, \core_user\fields::get_identity_fields($this->scope, false), true);
        }
        return true;
    }

    /**
     * Set the course category context the condition is written for; null for none.
     *
     * @param \core\context|null $scope Course category context, or null when unscoped.
     */
    public function set_scope(?\core\context $scope): void {
        $this->scope = $scope;
    }

    /**
     * Errors for referents of the configured condition that lie outside the scope.
     *
     * Called by the condition modal and again when the rule is saved, so the option lists the
     * modal offers and the server-side check cannot disagree. Without a scope there is nothing
     * to check.
     *
     * @return array Form errors keyed by element name.
     */
    public function validate_scope(): array {
        return [];
    }

    /**
     * Store the scope in the config data, so the condition is held to it while the rule is processed.
     *
     * Called on save for every new or changed condition of a scoped user, before validate_scope().
     * The category is recorded because nothing else is at that point: cron and observers run with
     * no user and no page ({@see self::is_outside_recorded_scope()}).
     */
    public function record_scope(): void {
        if ($this->scope !== null) {
            $this->set_config_data([self::SCOPE_KEY => (int) $this->scope->id] + $this->get_config_data());
        }
    }

    /**
     * The category context recorded by record_scope(), or null when none was recorded or it is gone.
     *
     * @return \core\context|null
     */
    protected function get_recorded_scope(): ?\core\context {
        $config = json_decode((string) $this->condition->get('configdata'), true);
        $contextid = is_array($config) ? (int) ($config[self::SCOPE_KEY] ?? 0) : 0;
        return $contextid ? (\core\context::instance_by_id($contextid, IGNORE_MISSING) ?: null) : null;
    }

    /**
     * Whether validate_scope() can be repeated while the rule is processed.
     *
     * Only for referents whose place does not depend on who is asking (a course, a category, a
     * cohort): a profile field's visibility depends on the capabilities of the user who wrote the
     * condition, which processing does not have.
     *
     * @return bool
     */
    protected function rechecks_scope_when_processed(): bool {
        return false;
    }

    /**
     * Whether the condition reaches outside the category it was written in, as things stand now.
     *
     * A course, category or cohort the condition names may be moved or hidden after the save. A
     * condition doing so is broken: rule_manager::process_rule() then marks the rule broken and
     * stops, keeping the cohort's members, instead of matching through a referent the category
     * no longer owns. A condition without a recorded scope (written site-wide) is never affected,
     * and one whose recorded category is gone always is.
     *
     * @return bool
     */
    public function is_outside_recorded_scope(): bool {
        $config = json_decode((string) $this->condition->get('configdata'), true);
        if (!is_array($config) || empty($config[self::SCOPE_KEY])) {
            return false;
        }

        $recorded = $this->get_recorded_scope();
        if ($recorded === null) {
            return true;
        }
        if (!$this->rechecks_scope_when_processed()) {
            return false;
        }

        $previous = $this->scope;
        $this->set_scope($recorded);
        $this->rechecking = true;
        try {
            return !empty($this->validate_scope());
        } finally {
            $this->rechecking = false;
            $this->set_scope($previous);
        }
    }

    /**
     * Whether a context lies inside the scope (the scope itself or below it); always true unscoped.
     *
     * @param \core\context $context Context to test.
     * @return bool
     */
    protected function in_scope(\core\context $context): bool {
        if ($this->scope === null) {
            return true;
        }
        return $context->id == $this->scope->id || str_starts_with($context->path, $this->scope->path . '/');
    }

    /**
     * Whether a course lies inside the scope; a course that does not exist does not.
     *
     * While the condition is written (form and save), also whether the writer may see the course:
     * a hidden one only with moodle/course:viewhiddencourses in it, the rule core lists courses by,
     * so validation accepts exactly what {@see self::add_course_element()} offers. While a rule is
     * processed ({@see self::$rechecking}) only the place counts: there is no writer to ask.
     *
     * @param int $courseid Course id.
     * @return bool
     */
    protected function course_in_scope(int $courseid): bool {
        global $DB;

        $context = \core\context\course::instance($courseid, IGNORE_MISSING);
        if (!$context) {
            return $this->scope === null;
        }
        if (!$this->in_scope($context)) {
            return false;
        }
        if ($this->scope === null || $this->rechecking) {
            return true;
        }
        return self::course_listed((int) $DB->get_field('course', 'visible', ['id' => $courseid]), $context);
    }

    /**
     * A course a condition names, or null when it is gone or being deleted.
     *
     * Core marks a course ({course}.deletioninprogress) and then removes its completions, roles and
     * enrolments while the row still exists, over many tasks and events for a large one. From the mark
     * on, what is left of the course says nothing about its users, so a condition naming it is broken.
     *
     * @param int $courseid Course id.
     * @return \stdClass|null The {course} record.
     */
    protected static function get_existing_course(int $courseid): ?\stdClass {
        global $DB;

        $course = $DB->get_record('course', ['id' => $courseid]);
        return $course && empty($course->deletioninprogress) ? $course : null;
    }

    /**
     * Whether core lists a course to the current user: a visible one, or a hidden one to a holder of viewhiddencourses.
     *
     * @param int $visible The course's visible flag.
     * @param \core\context\course $context The course's context.
     * @return bool
     */
    private static function course_listed(int $visible, \core\context\course $context): bool {
        return $visible === 1 || has_capability('moodle/course:viewhiddencourses', $context);
    }

    /**
     * Add a course selector: core's searchable course element, or the scope's courses when scoped.
     *
     * Core's element searches every course the user may see, so a category-level user gets a
     * list of the courses under the scope instead, held to the same visibility rule
     * ({@see self::course_in_scope()}).
     *
     * @param \MoodleQuickForm $mform The form.
     * @param string $name Element name.
     * @param string $label Element label.
     * @param array $attributes Course element attributes; only onlywithcompletion is honoured when scoped.
     */
    protected function add_course_element(\MoodleQuickForm $mform, string $name, string $label, array $attributes = []): void {
        global $DB;

        if ($this->scope === null) {
            $mform->addElement('course', $name, $label, $attributes);
            return;
        }

        $sql = "SELECT c.id, c.fullname, c.visible
                  FROM {course} c
                  JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = :courselevel
                 WHERE " . $DB->sql_like('ctx.path', ':path');
        $params = ['courselevel' => CONTEXT_COURSE, 'path' => $DB->sql_like_escape($this->scope->path) . '/%'];
        if (!empty($attributes['onlywithcompletion'])) {
            $sql .= ' AND c.enablecompletion = 1';
        }

        $options = ['' => get_string('choosedots')];
        foreach ($DB->get_records_sql($sql . ' ORDER BY c.fullname', $params) as $course) {
            $coursecontext = \core\context\course::instance($course->id);
            if (!self::course_listed((int) $course->visible, $coursecontext)) {
                continue;
            }
            $options[$course->id] = format_string($course->fullname, true, ['context' => $coursecontext]);
        }
        $mform->addElement('autocomplete', $name, $label, $options);
    }

    /**
     * SQL restricting a cohort table to the cohorts usable from a scope: {@see self::scoped_contexts_sql()}.
     *
     * @param string $cohortalias Alias of the {cohort} table.
     * @param \core\context $scope Course category context.
     * @return array [string $sql, array $params]
     */
    public static function scoped_cohorts_sql(string $cohortalias, \core\context $scope): array {
        return self::scoped_contexts_sql("{$cohortalias}.contextid", "{$cohortalias}.visible", $scope);
    }

    /**
     * SQL restricting rows that live in a context and carry a visibility flag to those usable from a scope.
     *
     * The rows of the scope and of its subcategories, whatever their visibility, plus the visible
     * rows of its parent contexts, which is how core offers cohorts below a context
     * (cohort_get_available_cohorts()). Competency frameworks and learning plan templates carry the
     * same two columns. Read from the tables alone, not from the current user, so it means the same
     * thing in a rule's processing as in its form.
     *
     * @param string $contextcolumn Qualified context id column, e.g. "c.contextid".
     * @param string $visiblecolumn Qualified visibility column, 1 for visible, e.g. "c.visible".
     * @param \core\context $scope Course category context.
     * @return array [string $sql, array $params]
     */
    public static function scoped_contexts_sql(string $contextcolumn, string $visiblecolumn, \core\context $scope): array {
        global $DB;

        $ctxalias = condition_sql::generate_table_alias();
        $idparam = condition_sql::generate_param_alias();
        $pathparam = condition_sql::generate_param_alias();
        $params = [$idparam => $scope->id, $pathparam => $DB->sql_like_escape($scope->path) . '/%'];

        $parentsql = '';
        if ($parents = $scope->get_parent_context_ids()) {
            [$insql, $inparams] = $DB->get_in_or_equal($parents, SQL_PARAMS_NAMED, condition_sql::generate_param_alias());
            $parentsql = " OR ({$contextcolumn} {$insql} AND {$visiblecolumn} = 1)";
            $params += $inparams;
        }

        $sql = "({$contextcolumn} IN (SELECT {$ctxalias}.id
                                        FROM {context} {$ctxalias}
                                       WHERE {$ctxalias}.id = :{$idparam}
                                          OR " . $DB->sql_like("{$ctxalias}.path", ":{$pathparam}") . ")
                 {$parentsql})";

        return [$sql, $params];
    }

    /**
     * SQL restricting a cohort table to the cohorts a condition may name: those no other plugin owns.
     *
     * The same cohorts {@see cohort_manager::get_cohorts()} lists (its default): a cohort another
     * component claims is left out, and one this plugin manages is kept. Offering more in a category
     * than the unscoped list holds made a cohort_membership condition broken right after its save.
     *
     * @param string $cohortalias Alias of the {cohort} table.
     * @return array [string $sql, array $params]
     */
    protected static function nameable_cohorts_sql(string $cohortalias): array {
        $noneparam = condition_sql::generate_param_alias();
        $ownparam = condition_sql::generate_param_alias();
        return [
            "({$cohortalias}.component = :{$noneparam} OR {$cohortalias}.component = :{$ownparam})",
            [$noneparam => '', $ownparam => cohort_manager::COHORT_COMPONENT],
        ];
    }

    /**
     * The cohorts usable from the scope that a condition may name, keyed by id.
     *
     * {@see self::scoped_cohorts_sql()} and {@see self::nameable_cohorts_sql()}.
     *
     * @return array Cohort records.
     */
    protected function get_scoped_cohorts(): array {
        global $DB;

        [$sql, $params] = self::scoped_cohorts_sql('c', $this->scope);
        [$ownersql, $ownerparams] = self::nameable_cohorts_sql('c');
        return $DB->get_records_sql(
            "SELECT c.* FROM {cohort} c WHERE {$sql} AND {$ownersql} ORDER BY c.name, c.idnumber",
            $params + $ownerparams
        );
    }

    /**
     * The positive integer ids of a list, or null when the value is not such a list.
     *
     * Every element must be an integer above 0 or a string of its digits: "12<img>" is refused,
     * never read as 12 the way intval() reads it, so what validation accepts is what get_sql()
     * binds and the description prints. The config data reaches the save as JSON the client wrote.
     *
     * @param mixed $value A stored or posted value.
     * @return int[]|null The ids in the order given, or null.
     */
    protected static function positive_ids($value): ?array {
        if (!is_array($value)) {
            return null;
        }
        $ids = [];
        foreach ($value as $id) {
            if (is_int($id) && $id > 0) {
                $ids[] = $id;
            } else if (is_string($id) && preg_match('/^[1-9][0-9]{0,17}$/', $id)) {
                $ids[] = (int) $id;
            } else {
                return null;
            }
        }
        return $ids;
    }

    /**
     * How many values a posted list holds, repeats included: the posted list is what is stored.
     *
     * A cap on a list of ids counts this, not the ids left after cleaning, or one id repeated
     * past the cap is stored as posted.
     *
     * @param mixed $value A posted list or a single value.
     * @return int
     */
    protected static function posted_count($value): int {
        return is_array($value) ? count($value) : 1;
    }

    /**
     * An integer read from config data, or null when the value is not one.
     *
     * Accepts an integer or a string of its digits, as a select element posts it; nothing else,
     * so an operator or a period of "1abc" is refused rather than read as 1.
     *
     * @param mixed $value A stored or posted value.
     * @return int|null
     */
    protected static function int_value($value): ?int {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^(0|-?[1-9][0-9]{0,17})$/', $value)) {
            return (int) $value;
        }
        return null;
    }

    /**
     * Whether a value is one of the keys of a list the form offers (operators, periods, ...).
     *
     * @param mixed $value A stored or posted value.
     * @param array $options Labels keyed by integer value.
     * @return bool
     */
    protected static function is_offered_int($value, array $options): bool {
        $int = self::int_value($value);
        return $int !== null && array_key_exists($int, $options);
    }

    /**
     * Gets a list of event classes the condition will be triggered on.
     *
     * @return array
     */
    public function get_events(): array {
        return [];
    }

    /**
     * Whether an event from get_events() can change this configured condition's result.
     *
     * Asked of each configured condition of a real-time rule: the observer processes the rule for
     * the event's user when any of its conditions subscribed to the event says yes. Runs on the hot
     * path of every event the condition subscribes to, so an override decides from the event (its
     * record snapshots included) and the config data, without querying the database.
     *
     * @param \core\event\base $event An event from get_events().
     * @return bool
     */
    public function is_relevant_event(\core\event\base $event): bool {
        return true;
    }

    /**
     * Human readable description of the broken condition.
     *
     * @return string
     */
    public function get_broken_description(): string {
        // Descriptions are HTML ({@see condition_manager::description_html()}); the config data is not.
        return s($this->get_record()->get('configdata'));
    }

    /**
     * Returns the name of the condition
     *
     * @return string
     */
    abstract public function get_name(): string;

    /**
     * Add condition config form elements.
     *
     * @param \MoodleQuickForm $mform The form to add elements to
     */
    abstract public function config_form_add(\MoodleQuickForm $mform): void;

    /**
     * Validates conditions form elements.
     *
     * @param array $data Form data.
     * @return array Errors array.
     */
    abstract public function config_form_validate(array $data): array;

    /**
     * Returns elements to extend SQL for filtering users.
     * @return condition_sql
     */
    abstract public function get_sql(): condition_sql;

    /**
     * Human-readable description of the configured condition.
     *
     * @return string
     */
    abstract public function get_config_description(): string;

    /**
     * Indicate that condition is broken.
     *
     * @return bool
     */
    abstract public function is_broken(): bool;
}
