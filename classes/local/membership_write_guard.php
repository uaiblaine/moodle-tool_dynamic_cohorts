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

/**
 * Per-process bound on the membership writes one rule makes for one user.
 *
 * Two realtime rules can feed each other: rule 1 fills X with the users not in Y, rule 2 fills Y
 * with the users in X. Every write raises a cohort membership event, the '*' observer processes
 * both rules again, and core drains its event buffer with no limit
 * ({@see \core\event\manager::process_buffers()}), so the request (or the cron run) never ends.
 * A cohort_field condition can close the same loop through cohorts chosen by a field, which no
 * save-time check can see, so the bound is applied where the writes happen
 * ({@see \tool_dynamic_cohorts\rule_manager::process_rule()}), on every write path.
 *
 * Writes are counted, not processings: one request legitimately processes a rule for a user
 * several times (a profile update, an enrolment and a role change in one request) without
 * changing the membership. The state is node-local and lives only as long as the process; it is
 * reset at the start of a process_rule task ({@see \tool_dynamic_cohorts\task\process_rule}),
 * never inside an event dispatch, where a reset would let the loop run on. It is held by an
 * instance in core's DI container rather than in static properties, so PHPUnit's reset of the
 * container between tests also starts a new count, where the ids of a new test repeat the old.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class membership_write_guard {
    /**
     * The most membership writes one rule makes for one user in one process.
     *
     * A legitimate change flips a rule's verdict on a user once (add or remove); a request that
     * undoes and redoes the change (unenrol and enrol again, a profile field set twice) flips it
     * two or three times. A cron process runs many tasks and resets the count only at a rule's
     * own processing task, so the changes of several tasks add up; eight leaves room for them and
     * still stops a loop of two rules after eight writes of each rule for the user.
     */
    public const LIMIT = 8;

    /** @var array Writes so far: rule id => [user id => count]. */
    private $writes = [];

    /** @var array Rules stopped in this process: rule id => true. */
    private $stopped = [];

    /**
     * The process's guard.
     *
     * @return self
     */
    private static function instance(): self {
        return \core\di::get(self::class);
    }

    /**
     * Count one membership write of a rule for a user, if the rule may still make it.
     *
     * @param int $ruleid The rule.
     * @param int $userid The user whose membership the rule would write.
     * @return bool False when the rule is stopped or the user's writes reached the limit; nothing is counted then.
     */
    public static function allow(int $ruleid, int $userid): bool {
        $guard = self::instance();
        if (isset($guard->stopped[$ruleid])) {
            return false;
        }

        $count = $guard->writes[$ruleid][$userid] ?? 0;
        if ($count >= self::LIMIT) {
            return false;
        }

        $guard->writes[$ruleid][$userid] = $count + 1;
        return true;
    }

    /**
     * Stop a rule for the rest of the process.
     *
     * A copy of the rule loaded before the stop (a cron task's, while a nested event stopped it)
     * still reads as enabled; this is what keeps it from writing.
     *
     * @param int $ruleid The rule.
     * @return bool True when this call stopped it, false when it was stopped already.
     */
    public static function stop(int $ruleid): bool {
        $guard = self::instance();
        if (isset($guard->stopped[$ruleid])) {
            return false;
        }

        $guard->stopped[$ruleid] = true;
        return true;
    }

    /**
     * Whether a rule was stopped in this process.
     *
     * @param int $ruleid The rule.
     * @return bool
     */
    public static function is_stopped(int $ruleid): bool {
        return isset(self::instance()->stopped[$ruleid]);
    }

    /**
     * The writes counted for a rule and a user.
     *
     * @param int $ruleid The rule.
     * @param int $userid The user.
     * @return int
     */
    public static function writes(int $ruleid, int $userid): int {
        return self::instance()->writes[$ruleid][$userid] ?? 0;
    }

    /**
     * Start a new count: at a task boundary only.
     */
    public static function reset(): void {
        $guard = self::instance();
        $guard->writes = [];
        $guard->stopped = [];
    }
}
