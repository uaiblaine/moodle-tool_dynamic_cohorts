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

use core\context;
use tool_dynamic_cohorts\rule;

/**
 * The message telling a rule's managers that the rule broke and was disabled.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rule_alert {
    /**
     * Who is told about a rule: the site administrators and whoever may manage it.
     *
     * Managing a rule takes every capability of {@see rule_access::CAPABILITIES} in its context,
     * and get_users_by_capability() given several returns the holders of ANY of them, so each is
     * asked on its own and the answers are intersected. Suspended and deleted accounts are left
     * out.
     *
     * @param context $context The rule's context ({@see rule::get_context()}).
     * @return array User records keyed by id, administrators first.
     */
    public static function recipients(context $context): array {
        $holders = null;
        foreach (rule_access::CAPABILITIES as $capability) {
            $found = get_users_by_capability($context, $capability, 'u.*');
            $holders = $holders === null ? $found : array_intersect_key($holders, $found);
        }

        $recipients = [];
        foreach (get_admins() + ($holders ?? []) as $user) {
            if (empty($user->deleted) && empty($user->suspended) && \core_user::is_real_user((int) $user->id)) {
                $recipients[(int) $user->id] = $user;
            }
        }

        return $recipients;
    }

    /**
     * Send the alert about a broken rule to its recipients.
     *
     * Built in each recipient's language. The rule's name is PARAM_TEXT, so each body gets its
     * own spelling: plain in the subject and the plain body, escaped in the HTML body. The
     * failure's own text (a matching_failed error can carry SQL) is never sent; the message
     * points to the log entries that hold it.
     *
     * @param rule $rule The broken rule.
     * @param string $reason One of rule::BROKEN_REASONS.
     * @return int How many messages were handed to the message API.
     */
    public static function send(rule $rule, string $reason): int {
        $context = $rule->get_context();
        $url = new \moodle_url('/admin/tool/dynamic_cohorts/index.php', ['contextid' => $context->id]);
        $sent = 0;
        foreach (self::recipients($context) as $user) {
            $previouslang = force_current_language($user->lang);
            try {
                // In the recipient's language too: a multilang filter picks the name's variant.
                $plainname = format_string($rule->get('name'), true, ['context' => $context, 'escape' => false]);
                $htmlname = format_string($rule->get('name'), true, ['context' => $context]);
                $reasontext = self::reason_text($reason);
                $linkname = get_string('messagerulebroken_contexturlname', 'tool_dynamic_cohorts');
                $action = get_string('messagerulebroken_action', 'tool_dynamic_cohorts');

                $message = new \core\message\message();
                $message->component = 'tool_dynamic_cohorts';
                $message->name = 'rulebroken';
                $message->userfrom = \core_user::get_noreply_user();
                $message->userto = $user;
                $message->subject = get_string('messagerulebroken_subject', 'tool_dynamic_cohorts', $plainname);
                $message->fullmessage = get_string('messagerulebroken_body', 'tool_dynamic_cohorts', $plainname)
                    . "\n\n" . $reasontext . "\n\n" . $action . "\n" . $url->out(false);
                $message->fullmessageformat = FORMAT_PLAIN;
                $message->fullmessagehtml = '<p>' . get_string('messagerulebroken_body', 'tool_dynamic_cohorts', $htmlname) . '</p>'
                    . '<p>' . s($reasontext) . '</p>'
                    . '<p>' . s($action) . ' <a href="' . $url->out(true) . '">' . s($linkname) . '</a></p>';
                $message->smallmessage = $message->subject;
                $message->notification = 1;
                $message->contexturl = $url->out(false);
                $message->contexturlname = $linkname;

                if (message_send($message)) {
                    $sent++;
                }
            } catch (\Throwable $exception) {
                // One recipient's failure must not make the task retry and alert the others twice.
                mtrace('Dynamic cohort rule alert not sent to user ' . $user->id . ': ' . $exception->getMessage());
            } finally {
                force_current_language($previouslang);
            }
        }

        return $sent;
    }

    /**
     * The sentence saying why a rule broke.
     *
     * @param string $reason One of rule::BROKEN_REASONS.
     * @return string
     */
    private static function reason_text(string $reason): string {
        return match ($reason) {
            rule::BROKEN_CYCLE => get_string('messagerulebroken_cycle', 'tool_dynamic_cohorts'),
            rule::BROKEN_CONDITION => get_string('messagerulebroken_brokencondition', 'tool_dynamic_cohorts'),
            rule::BROKEN_MISSING_COHORT => get_string('messagerulebroken_missingcohort', 'tool_dynamic_cohorts'),
            rule::BROKEN_MATCHING_FAILED => get_string('messagerulebroken_matchingfailed', 'tool_dynamic_cohorts'),
        };
    }
}
