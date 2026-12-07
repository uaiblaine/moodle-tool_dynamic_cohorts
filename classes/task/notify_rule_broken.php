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

namespace tool_dynamic_cohorts\task;

use core\task\adhoc_task;
use tool_dynamic_cohorts\local\rule_alert;
use tool_dynamic_cohorts\rule;

/**
 * Tell a rule's managers that it broke and was disabled.
 *
 * Queued by {@see rule::mark_broken()} on the change from working to broken only. It runs on any
 * node, on a cron that may be new: everything it decides is read again from the database. A rule
 * deleted or repaired since sends nothing; a permanent failure ends the run instead of throwing,
 * since a thrown task is retried and would alert again.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notify_rule_broken extends adhoc_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('task_notify_rule_broken', 'tool_dynamic_cohorts');
    }

    /**
     * Send the alert, if the rule is still there and still broken.
     *
     * @return void
     */
    public function execute() {
        $data = (array) $this->get_custom_data();
        $ruleid = (int) ($data['ruleid'] ?? 0);
        $reason = (string) ($data['reason'] ?? '');

        if (!in_array($reason, rule::BROKEN_REASONS, true)) {
            mtrace("Dynamic cohort rule alert: unknown reason for rule with ID {$ruleid}, nothing sent.");
            return;
        }

        $rule = $ruleid > 0 ? rule::get_record(['id' => $ruleid]) : false;
        if (empty($rule)) {
            mtrace("Dynamic cohort rule alert: rule with ID {$ruleid} is not found, nothing sent.");
            return;
        }

        if (!$rule->is_broken()) {
            mtrace("Dynamic cohort rule alert: rule with ID {$ruleid} is not broken any more, nothing sent.");
            return;
        }

        $sent = rule_alert::send($rule, $reason);
        mtrace("Dynamic cohort rule alert: rule with ID {$ruleid} is broken ({$reason}), {$sent} message(s) sent.");
    }
}
