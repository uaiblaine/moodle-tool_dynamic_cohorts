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

use PHPUnit\Framework\Attributes\CoversClass;
use tool_dynamic_cohorts\local\rule_alert;
use tool_dynamic_cohorts\rule;

/**
 * The alert sent to a rule's managers when the rule breaks.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(notify_rule_broken::class)]
#[CoversClass(rule_alert::class)]
#[CoversClass(rule::class)]
final class notify_rule_broken_test extends \advanced_testcase {
    /** @var \core\context\coursecat The category the rule's cohort lives in. */
    private $contexta;

    /** @var \core\context\coursecat Another category. */
    private $contextb;

    /** @var int A role holding both capabilities that manage rules. */
    private $managerroleid;

    /**
     * Two categories and a role that manages rules.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $generator = $this->getDataGenerator();
        $this->contexta = \core\context\coursecat::instance($generator->create_category()->id);
        $this->contextb = \core\context\coursecat::instance($generator->create_category()->id);

        $system = \core\context\system::instance();
        $this->managerroleid = $generator->create_role();
        assign_capability('tool/dynamic_cohorts:manage', CAP_ALLOW, $this->managerroleid, $system->id);
        assign_capability('moodle/cohort:assign', CAP_ALLOW, $this->managerroleid, $system->id);
    }

    /**
     * A rule on a cohort of category A.
     *
     * @param string $name The rule's name.
     * @return rule
     */
    private function rule_in_a(string $name = 'Rule'): rule {
        $cohort = $this->getDataGenerator()->create_cohort(['contextid' => $this->contexta->id]);
        $rule = new rule(0, (object) ['name' => $name, 'enabled' => 1, 'cohortid' => $cohort->id]);
        $rule->save();
        return $rule;
    }

    /**
     * The queued alert tasks.
     *
     * @return notify_rule_broken[]
     */
    private function queued(): array {
        return array_values(\core\task\manager::get_adhoc_tasks(notify_rule_broken::class));
    }

    /**
     * Only the change from working to broken queues an alert, once.
     */
    public function test_only_the_transition_queues_one_alert(): void {
        $rule = $this->rule_in_a();
        // Loaded before the rule breaks: it still believes the rule works.
        $stale = rule::get_record(['id' => $rule->get('id')]);

        $this->assertTrue($rule->mark_broken(rule::BROKEN_MISSING_COHORT));
        $tasks = $this->queued();
        $this->assertCount(1, $tasks);
        $data = $tasks[0]->get_custom_data();
        $this->assertSame((int) $rule->get('id'), (int) $data->ruleid);
        $this->assertSame(rule::BROKEN_MISSING_COHORT, $data->reason);

        // Broken already: neither the same object nor a stale copy queues another.
        $this->assertFalse($rule->mark_broken(rule::BROKEN_CONDITION));
        $this->assertFalse($stale->mark_broken(rule::BROKEN_CYCLE));
        $this->assertCount(1, $this->queued());
        $this->assertTrue($stale->is_broken());
        $this->assertFalse($stale->is_enabled());

        // Repaired and broken again: a new transition, a new alert.
        $rule->mark_unbroken();
        $this->assertTrue($rule->mark_broken(rule::BROKEN_CYCLE));
        $this->assertCount(2, $this->queued());
    }

    /**
     * A reason the code does not know is refused before anything is written.
     */
    public function test_an_unknown_reason_is_refused(): void {
        $rule = $this->rule_in_a();
        try {
            $rule->mark_broken('anything');
            $this->fail('An unknown reason was accepted.');
        } catch (\coding_exception $exception) {
            $this->assertFalse(rule::get_record(['id' => $rule->get('id')])->is_broken());
            $this->assertCount(0, $this->queued());
        }
    }

    /**
     * The managers of the rule's context and the administrators are alerted, nobody else.
     */
    public function test_the_alert_reaches_the_rule_managers_only(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $managera = $generator->create_user();
        $suspendeda = $generator->create_user(['suspended' => 1]);
        $managerb = $generator->create_user();
        $halfa = $generator->create_user();
        $outsider = $generator->create_user();

        role_assign($this->managerroleid, $managera->id, $this->contexta->id);
        role_assign($this->managerroleid, $suspendeda->id, $this->contexta->id);
        role_assign($this->managerroleid, $managerb->id, $this->contextb->id);
        // Holds the plugin's capability in A, not moodle/cohort:assign: may not manage the rule.
        $halfrole = $generator->create_role();
        assign_capability('tool/dynamic_cohorts:manage', CAP_ALLOW, $halfrole, \core\context\system::instance()->id);
        role_assign($halfrole, $halfa->id, $this->contexta->id);

        // The convenient facts: each of them holds the plugin's capability somewhere.
        foreach ([$suspendeda, $managerb, $halfa] as $user) {
            $this->assertTrue(
                has_capability('tool/dynamic_cohorts:manage', $this->contexta, $user)
                || has_capability('tool/dynamic_cohorts:manage', $this->contextb, $user)
            );
        }

        $rule = $this->rule_in_a('Tom & Jerry "quoted"');
        $rule->mark_broken(rule::BROKEN_MATCHING_FAILED);
        $tasks = $this->queued();
        $this->assertCount(1, $tasks);

        $sink = $this->redirectMessages();
        $tasks[0]->execute();
        $messages = $sink->get_messages();
        $sink->close();

        $recipients = array_map(fn($message): int => (int) $message->useridto, $messages);
        sort($recipients);
        $expected = [(int) get_admin()->id, (int) $managera->id];
        sort($expected);
        $this->assertSame($expected, $recipients);
        $this->assertNotContains((int) $outsider->id, $recipients);

        $message = $messages[0];
        $this->assertSame('tool_dynamic_cohorts', $message->component);
        $this->assertSame('rulebroken', $message->eventtype);
        $this->assertStringContainsString('contextid=' . $this->contexta->id, $message->contexturl);
        // Each sink its own spelling of the name.
        $this->assertStringContainsString('Tom & Jerry "quoted"', $message->fullmessage);
        $this->assertStringContainsString('Tom & Jerry "quoted"', $message->subject);
        $this->assertStringContainsString('Tom &amp; Jerry', $message->fullmessagehtml);
        $this->assertStringNotContainsString('Tom & Jerry', $message->fullmessagehtml);
        // The failure's own text stays in the log; the message points there.
        $this->assertStringContainsString(
            get_string('messagerulebroken_matchingfailed', 'tool_dynamic_cohorts'),
            $message->fullmessage
        );
        $this->assertTrue($DB->record_exists(rule::TABLE, ['id' => $rule->get('id'), 'broken' => 1]));
        $this->expectOutputRegex('/2 message\(s\) sent/');
    }

    /**
     * A rule repaired before the alert runs sends nothing; broken again, the same task sends.
     */
    public function test_a_repaired_rule_sends_nothing(): void {
        global $DB;

        $rule = $this->rule_in_a();
        $rule->mark_broken(rule::BROKEN_CONDITION);
        $task = $this->queued()[0];
        $rule->mark_unbroken();

        $sink = $this->redirectMessages();
        $task->execute();
        $this->assertCount(0, $sink->get_messages());

        // Control: the same task on the rule broken again sends.
        $DB->set_field(rule::TABLE, 'broken', 1, ['id' => $rule->get('id')]);
        $task->execute();
        $this->assertCount(1, $sink->get_messages());
        $sink->close();

        $this->expectOutputRegex('/is not broken/');
    }

    /**
     * A rule deleted before the alert runs ends the task quietly.
     */
    public function test_a_deleted_rule_sends_nothing(): void {
        $rule = $this->rule_in_a();
        $rule->mark_broken(rule::BROKEN_CONDITION);
        $task = $this->queued()[0];
        $rule->delete();

        $sink = $this->redirectMessages();
        $task->execute();
        $this->assertCount(0, $sink->get_messages());
        $sink->close();

        $this->expectOutputRegex('/not found/');
    }

    /**
     * A rule name with language variants is read in each recipient's language, like the rest of the message.
     */
    public function test_the_rule_name_follows_each_recipient_language(): void {
        global $CFG;

        // A second language pack, so a recipient's language can differ from the site's.
        $langfolder = $CFG->dataroot . '/lang/xx';
        check_dir_exists($langfolder);
        file_put_contents($langfolder . '/langconfig.php', "<?php\n\$string['thislanguage'] = 'Test language';");
        get_string_manager()->reset_caches(true);
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_set_applies_to_strings('multilang', true);
        set_config('filterall', 1);
        \filter_manager::reset_caches();

        $generator = $this->getDataGenerator();
        $english = $generator->create_user(['lang' => 'en']);
        $other = $generator->create_user(['lang' => 'xx']);
        role_assign($this->managerroleid, $english->id, $this->contexta->id);
        role_assign($this->managerroleid, $other->id, $this->contexta->id);

        $rule = $this->rule_in_a('<span lang="en" class="multilang">Nameen</span><span lang="xx" class="multilang">Namexx</span>');
        $rule->mark_broken(rule::BROKEN_CYCLE);

        $sink = $this->redirectMessages();
        $this->queued()[0]->execute();
        $subjects = [];
        foreach ($sink->get_messages() as $message) {
            $subjects[(int) $message->useridto] = $message->subject;
        }
        $sink->close();

        // The control: the site language still reads its own variant.
        $this->assertStringContainsString('Nameen', $subjects[(int) $english->id]);
        $this->assertStringContainsString('Namexx', $subjects[(int) $other->id]);
        $this->assertStringNotContainsString('Nameen', $subjects[(int) $other->id]);
        $this->expectOutputRegex('/message\(s\) sent/');
    }
}
