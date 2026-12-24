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

use cache;
use cache_helper;
use core\persistent;

/**
 * Rules persistent
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2024 Catalyst IT
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rule extends persistent {
    /**
     * Table.
     */
    const TABLE = 'tool_dynamic_cohorts';

    /**
     * Broken because it rewrote a user's membership too often in one process: a loop with another rule.
     */
    public const BROKEN_CYCLE = 'cycle';

    /**
     * Broken because a condition is broken or cannot be built.
     */
    public const BROKEN_CONDITION = 'brokencondition';

    /**
     * Broken because the cohort it fills is gone.
     */
    public const BROKEN_MISSING_COHORT = 'missingcohort';

    /**
     * Broken because matching its users failed (the error is in the matching_failed event).
     */
    public const BROKEN_MATCHING_FAILED = 'matchingfailed';

    /**
     * Every reason a rule is marked broken for; the alert has a message for each.
     */
    public const BROKEN_REASONS = [
        self::BROKEN_CYCLE,
        self::BROKEN_CONDITION,
        self::BROKEN_MISSING_COHORT,
        self::BROKEN_MATCHING_FAILED,
    ];

    /**
     * Return the definition of the properties of this model.
     *
     * @return array
     */
    protected static function define_properties() {
        return [
            'name' => [
                'type' => PARAM_TEXT,
            ],
            'description' => [
                'type' => PARAM_TEXT,
                'default' => null,
                'null' => NULL_ALLOWED,
            ],
            'cohortid' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
            'enabled' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
            'bulkprocessing' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
            'broken' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
            'operator' => [
                'type' => PARAM_INT,
                'default' => 0,
            ],
            'realtime' => [
                'type' => PARAM_INT,
                'default' => 1,
            ],
        ];
    }

    /**
     * Get a list of condition records for that rule.
     *
     * @return condition[]
     */
    public function get_condition_records(): array {
        $cache = cache::make('tool_dynamic_cohorts', 'conditionrecords');
        $key = $this->get('id');
        $conditions = $cache->get($key);

        if ($conditions === false) {
            $conditions = $this->read_condition_records();
            $cache->set($key, $conditions);
        }

        return $conditions;
    }

    /**
     * Get the condition records for that rule as they are stored now, past the cache.
     *
     * For what writes on the strength of them: processing, a save, a deletion, enabling the rule. The
     * cache may hold what another node has since changed ({@see rule_manager::process_rule()}).
     *
     * @return condition[]
     */
    public function read_condition_records(): array {
        $conditions = [];
        foreach (condition::get_records(['ruleid' => $this->get('id')], 'sortorder') as $condition) {
            $conditions[$condition->get('id')] = $condition;
        }
        return $conditions;
    }

    /**
     * Return if the rule is enabled.
     *
     * @return bool
     */
    public function is_enabled(): bool {
        return (bool) $this->get('enabled');
    }

    /**
     * The context a rule's access is decided in: its cohort's context.
     *
     * Read from {cohort} on every call rather than stored on the rule, because the cohort is
     * what the rule changes and an administrator can move it. A rule whose cohort is gone falls
     * back to the system context, so only site-level managers reach it.
     *
     * @return \core\context
     */
    public function get_context(): \core\context {
        return \tool_dynamic_cohorts\local\rule_access::context_for_cohort((int) $this->get('cohortid'));
    }

    /**
     * Check if this rule should process in bulk.
     * @return bool
     */
    public function is_bulk_processing(): bool {
        return (bool) $this->get('bulkprocessing');
    }

    /**
     * Check if this rule should process realtime.
     * @return bool
     */
    public function is_realtime(): bool {
        return (bool) $this->get('realtime');
    }

    /**
     * Return if the rule is broken.
     *
     * @param bool $checkconditions If false, only DB state will be checked, otherwise conditions state will be checked.
     * @param condition[]|null $conditions The conditions to check; null for the rule's cached ones.
     * @return bool
     */
    public function is_broken(bool $checkconditions = false, ?array $conditions = null): bool {
        if ($checkconditions) {
            $broken = false;

            foreach ($conditions ?? $this->get_condition_records() as $condition) {
                $instance = condition_base::get_instance(0, $condition->to_record());
                if (!$instance || $instance->is_broken()) {
                    $broken = true;
                    break;
                }
            }
        } else {
            $broken = (bool) $this->get('broken');
        }

        return $broken;
    }

    /**
     * Mark rule as broken, and disable it.
     *
     * Only the change from working to broken queues the alert to the rule's managers
     * ({@see task\notify_rule_broken}), and only once: the flag is read from the database, not
     * from this object, which may be a cached copy loaded before another process broke the rule.
     * The alert is a queued task, never a send here: this runs on the '*' observer's path. Inside
     * a caller's transaction the task is queued with it and goes if it rolls back.
     *
     * @param string $reason One of self::BROKEN_REASONS.
     * @return bool Whether this call changed the rule from working to broken.
     * @throws \coding_exception When the reason is not one of self::BROKEN_REASONS; nothing is written then.
     */
    public function mark_broken(string $reason): bool {
        global $DB;

        if (!in_array($reason, self::BROKEN_REASONS, true)) {
            throw new \coding_exception('Unknown reason for a broken rule: ' . $reason);
        }

        $ruleid = (int) $this->get('id');
        $stored = $ruleid ? $DB->get_field(self::TABLE, 'broken', ['id' => $ruleid]) : false;

        $this->write_flags(['broken' => 1, 'enabled' => 0]);

        // A row that was not there (false) has no managers to tell; one broken already was told.
        if ($stored === false || (int) $stored !== 0) {
            return false;
        }

        $task = new task\notify_rule_broken();
        $task->set_custom_data(['ruleid' => $ruleid, 'reason' => $reason]);
        $task->set_component('tool_dynamic_cohorts');
        \core\task\manager::queue_adhoc_task($task, true);

        return true;
    }

    /**
     * Mark rule as unbroken,
     */
    public function mark_unbroken(): void {
        $this->write_flags(['broken' => 0]);
    }

    /**
     * Write some fields of the stored rule and nothing else.
     *
     * Processing marks rules from objects it read earlier, possibly cached copies, and takes no save
     * lock; persistent::save() would write every field back, undoing a save that moved the rule to
     * another cohort meanwhile. A rule not stored yet is saved whole, as before.
     *
     * usermodified stays too: on an event the current user is whoever fired it, not somebody who
     * updated the rule, and the privacy provider finds and exports rules by that column. A save stamps
     * its author itself, before it marks the rule.
     *
     * @param array $fields Values keyed by field name.
     * @return void
     */
    private function write_flags(array $fields): void {
        global $DB;

        foreach ($fields as $name => $value) {
            $this->set($name, $value);
        }
        if (!$this->get('id')) {
            $this->save();
            return;
        }

        $DB->update_record(self::TABLE, (object) (['id' => $this->get('id'), 'timemodified' => time()] + $fields));
        $this->after_update(true);
    }

    /**
     * Forget everything cached about the rules, and one rule's count of matching users.
     *
     * @param int $ruleid The rule that changed.
     */
    public static function purge_caches(int $ruleid): void {
        cache_helper::purge_by_event('ruleschanged');
        cache::make('tool_dynamic_cohorts', 'matchinguserscount')->delete($ruleid);
    }

    /**
     * Hook after a rule is deleted.
     *
     * @param bool $result Whether or not the delete was successful.
     * @return void
     */
    protected function after_delete($result): void {
        if ($result) {
            cache_helper::purge_by_event('ruleschanged');
        }
    }

    /**
     * Hook after created a rule.
     */
    protected function after_create() {
        cache_helper::purge_by_event('ruleschanged');
    }

    /**
     * Hook after updating a rule.
     *
     * @param bool $result
     */
    protected function after_update($result) {
        self::purge_caches((int) $this->get('id'));
    }
}
