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

namespace tool_dynamic_cohorts\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\writer;
use PHPUnit\Framework\Attributes\CoversClass;
use tool_dynamic_cohorts\rule;

/**
 * The provider acts only on what it was approved for: the system context and the listed users.
 *
 * Core sends neither an empty user list nor another context today; these pin that the provider
 * would still do nothing with them rather than fail or export.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(provider::class)]
final class provider_bounds_test extends \advanced_testcase {
    /**
     * A rule written by a new user, who is returned.
     *
     * @return \stdClass The user.
     */
    private function author(): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $rule = new rule(0, (object) ['name' => 'Rule of ' . $user->id,
            'cohortid' => $this->getDataGenerator()->create_cohort()->id]);
        $rule->save();
        $this->setUser(null);
        return $user;
    }

    /**
     * An empty approved user list deletes nothing and does not throw.
     */
    public function test_delete_data_for_users_with_no_users(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->author();
        $system = \core\context\system::instance();

        provider::delete_data_for_users(new approved_userlist($system, 'tool_dynamic_cohorts', []));
        $this->assertSame(1, $DB->count_records(rule::TABLE, ['usermodified' => $user->id]));

        // The control: the same call listing the user.
        provider::delete_data_for_users(new approved_userlist($system, 'tool_dynamic_cohorts', [$user->id]));
        $this->assertSame(0, $DB->count_records(rule::TABLE, ['usermodified' => $user->id]));
    }

    /**
     * The export runs only for an approved system context.
     */
    public function test_export_only_for_the_system_context(): void {
        $this->resetAfterTest();
        $user = $this->author();
        $system = \core\context\system::instance();
        $category = \core\context\coursecat::instance($this->getDataGenerator()->create_category()->id);
        $path = [get_string('pluginname', 'tool_dynamic_cohorts')];

        provider::export_user_data(new approved_contextlist($user, 'tool_dynamic_cohorts', []));
        $this->assertFalse(writer::with_context($system)->has_any_data());

        provider::export_user_data(new approved_contextlist($user, 'tool_dynamic_cohorts', [$category->id]));
        $this->assertFalse(writer::with_context($system)->has_any_data());
        $this->assertFalse(writer::with_context($category)->has_any_data());

        // The control: approved for the system context, the rule is exported there.
        provider::export_user_data(new approved_contextlist($user, 'tool_dynamic_cohorts', [$system->id]));
        $data = writer::with_context($system)->get_data($path);
        $this->assertSame('Rule of ' . $user->id, $data->rules[0]['rulename']);
    }
}
