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

use PHPUnit\Framework\Attributes\CoversClass;
use tool_dynamic_cohorts\condition_base;
use tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\competency_proficiency;
use tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\course_completed;
use tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\course_not_completed;
use tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\user_enrolment;
use tool_dynamic_cohorts\local\tool_dynamic_cohorts\condition\user_role;
use tool_dynamic_cohorts\rule;
use tool_dynamic_cohorts\rule_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/cohort/lib.php');

/**
 * Deleting a course a rule names breaks the rule before the course is emptied.
 *
 * Core marks the course (deletioninprogress) and then removes its completions, roles and enrolments
 * one by one while its row still exists; the row goes last.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(condition_base::class)]
#[CoversClass(user_enrolment::class)]
#[CoversClass(user_role::class)]
#[CoversClass(course_completed::class)]
#[CoversClass(course_not_completed::class)]
#[CoversClass(competency_proficiency::class)]
final class course_deletion_test extends \advanced_testcase {
    /**
     * Reset after each test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * An enabled real-time rule on a new cohort holding one condition and some members.
     *
     * @param string $classname Condition class name.
     * @param array $configdata Config data.
     * @param int[] $members Users already in the cohort.
     * @return rule
     */
    private function rule_with(string $classname, array $configdata, array $members): rule {
        $cohort = $this->getDataGenerator()->create_cohort();
        foreach ($members as $userid) {
            cohort_add_member($cohort->id, $userid);
        }
        $rule = new rule(0, (object) ['name' => 'Rule', 'enabled' => 1, 'realtime' => 1, 'cohortid' => $cohort->id]);
        $rule->save();

        $condition = condition_base::get_instance(0, (object) ['classname' => $classname]);
        $condition->set_config_data($configdata);
        $record = $condition->get_record();
        $record->set('ruleid', $rule->get('id'));
        $record->set('sortorder', 0);
        $record->save();

        return $rule;
    }

    /**
     * Members of a rule's cohort.
     *
     * @param rule $rule The rule.
     * @return int[] User ids, sorted.
     */
    private function members(rule $rule): array {
        global $DB;

        $userids = array_map('intval', $DB->get_fieldset('cohort_members', 'userid', ['cohortid' => $rule->get('cohortid')]));
        sort($userids);
        return $userids;
    }

    /**
     * Real-time rules on the course's enrolments and roles keep their cohorts while the course is deleted.
     */
    public function test_deleting_a_course_keeps_the_members(): void {
        global $DB;

        // The observer runs after the commit, so not inside the test's own transaction.
        $this->preventResetByRollback();
        $course = $this->getDataGenerator()->create_course();
        $student = (int) $this->getDataGenerator()->create_user()->id;
        $second = (int) $this->getDataGenerator()->create_user()->id;
        $this->getDataGenerator()->enrol_user($student, $course->id, 'student');
        $this->getDataGenerator()->enrol_user($second, $course->id, 'student');
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);

        $enrolment = ['courseid' => $course->id, 'enrolmethod' => '', 'roleid' => 0];
        $role = ['contextlevel' => CONTEXT_COURSE, 'courseid' => $course->id, 'roleid' => $roleid];
        $in = [
            $this->rule_with(
                user_enrolment::class,
                $enrolment + ['operator' => user_enrolment::OPERATOR_ENROLLED],
                [$student, $second]
            ),
            $this->rule_with(user_role::class, $role + ['operator' => user_role::OPERATOR_HAVE_ROLE], [$student, $second]),
        ];
        $out = [
            $this->rule_with(user_enrolment::class, $enrolment + ['operator' => user_enrolment::OPERATOR_NOT_ENROLLED], []),
            $this->rule_with(user_role::class, $role + ['operator' => user_role::OPERATOR_DO_NOT_HAVE_ROLE], []),
        ];

        // The control: an unenrolment that is not a deletion is applied by all of them.
        $leaver = (int) $this->getDataGenerator()->create_user()->id;
        $this->getDataGenerator()->enrol_user($leaver, $course->id, 'student');
        $this->assertSame([$student, $second, $leaver], $this->members($in[0]));
        $this->assertSame([$student, $second, $leaver], $this->members($in[1]));
        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->unenrol_user($instance, $leaver);
        $this->assertSame([$student, $second], $this->members($in[0]));
        $this->assertSame([$student, $second], $this->members($in[1]));
        $this->assertSame([$leaver], $this->members($out[0]));
        $this->assertSame([$leaver], $this->members($out[1]));

        $this->assertTrue(delete_course($course, false));

        $this->assertSame([$student, $second], $this->members($in[0]));
        $this->assertSame([$student, $second], $this->members($in[1]));
        $this->assertSame([$leaver], $this->members($out[0]));
        $this->assertSame([$leaver], $this->members($out[1]));
        foreach (array_merge($in, $out) as $rule) {
            $this->assertTrue(rule::get_record(['id' => $rule->get('id')])->is_broken());
        }
    }

    /**
     * Every condition naming a course is broken, and says why, from the moment core marks the course.
     *
     * A run between the removal of the course's data and of its row is what a cron task does during a
     * long deletion.
     */
    public function test_a_course_being_deleted_breaks_every_course_condition(): void {
        global $CFG, $DB;

        $CFG->enablecompletion = 1;
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $member = (int) $this->getDataGenerator()->create_user()->id;
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_competency');
        $this->setAdminUser();
        $framework = $generator->create_framework();
        $competency = $generator->create_competency(['competencyframeworkid' => $framework->get('id')]);

        $courseid = (int) $course->id;
        $configs = [
            course_completed::class => ['courseid' => $courseid, 'operator' => course_completed::OPERATOR_ANY],
            course_not_completed::class => ['courseid' => $courseid],
            user_enrolment::class => ['courseid' => $courseid, 'enrolmethod' => '', 'roleid' => 0],
            user_role::class => ['contextlevel' => CONTEXT_COURSE, 'courseid' => $courseid, 'roleid' => $roleid,
                'operator' => user_role::OPERATOR_HAVE_ROLE],
            competency_proficiency::class => ['competencyids' => [(int) $competency->get('id')], 'courseid' => $courseid,
                'source' => competency_proficiency::SOURCE_COURSE],
        ];

        $rules = [];
        foreach ($configs as $classname => $configdata) {
            $condition = condition_base::get_instance(0, (object) ['classname' => $classname]);
            $condition->set_config_data($configdata);
            $this->assertFalse($condition->is_broken(), 'The control: the course is there. ' . $classname);
            $rules[$classname] = $this->rule_with($classname, $configdata, [$member]);
        }

        $DB->set_field('course', 'deletioninprogress', 1, ['id' => $courseid]);

        foreach ($configs as $classname => $configdata) {
            $condition = condition_base::get_instance(0, (object) ['classname' => $classname]);
            $condition->set_config_data($configdata);
            $this->assertTrue($condition->is_broken(), $classname);
            $missing = get_string('missingcourse', 'tool_dynamic_cohorts');
            $this->assertSame($missing, $condition->get_broken_description(), $classname);

            rule_manager::process_rule($rules[$classname]);
            $this->assertSame([$member], $this->members($rules[$classname]), $classname);
            $this->assertTrue(rule::get_record(['id' => $rules[$classname]->get('id')])->is_broken(), $classname);
        }
    }
}
