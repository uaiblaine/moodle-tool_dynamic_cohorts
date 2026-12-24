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

use PHPUnit\Framework\Attributes\CoversFunction;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/upgradelib.php');
require_once(__DIR__ . '/../db/upgrade.php');

/**
 * The upgrade steps that change stored rows.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('xmldb_tool_dynamic_cohorts_upgrade')]
final class upgrade_test extends \advanced_testcase {
    /**
     * A cohort left claimed by a rule that is gone is released with its members, and that rule's conditions go.
     */
    public function test_cohorts_and_conditions_of_deleted_rules_are_released(): void {
        global $DB;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $cohorts = [];
        $owners = ['ruled' => 'tool_dynamic_cohorts', 'orphan' => 'tool_dynamic_cohorts', 'foreign' => 'enrol_other'];
        foreach ($owners as $name => $component) {
            $cohorts[$name] = (int) $generator->create_cohort(['component' => $component])->id;
        }
        cohort_add_member($cohorts['orphan'], $generator->create_user()->id);
        $rule = new rule(0, (object) ['name' => 'Kept', 'cohortid' => $cohorts['ruled']]);
        $rule->save();
        $kept = new condition(0, (object) ['ruleid' => $rule->get('id'), 'classname' => 'test', 'sortorder' => 0]);
        $kept->save();
        (new condition(0, (object) ['ruleid' => $rule->get('id') + 1000, 'classname' => 'test', 'sortorder' => 0]))->save();

        // The step's savepoint refuses to record a version the site already has.
        set_config('version', 2026100512, 'tool_dynamic_cohorts');
        xmldb_tool_dynamic_cohorts_upgrade(2026100512);

        $this->assertSame('', $DB->get_field('cohort', 'component', ['id' => $cohorts['orphan']]));
        $this->assertSame(1, $DB->count_records('cohort_members', ['cohortid' => $cohorts['orphan']]));
        $this->assertSame('tool_dynamic_cohorts', $DB->get_field('cohort', 'component', ['id' => $cohorts['ruled']]));
        $this->assertSame('enrol_other', $DB->get_field('cohort', 'component', ['id' => $cohorts['foreign']]));
        $this->assertEquals([$kept->get('id')], array_values($DB->get_fieldset(condition::TABLE, 'id')));
    }
}
