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

use PHPUnit\Framework\Attributes\CoversClass;
use tool_dynamic_cohorts\condition_base;
use tool_dynamic_cohorts\condition_form;

/**
 * Tests of the authentication method condition in a course category.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(auth_method::class)]
#[CoversClass(condition_form::class)]
final class auth_method_test extends \advanced_testcase {
    /**
     * A category manager matches on the authentication method only with viewalldetails for the whole site.
     */
    public function test_scoped_user_needs_viewalldetails(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $category = \core\context\coursecat::instance($generator->create_category()->id);
        $manager = $generator->create_user();
        $roleid = $generator->create_role();
        assign_capability('tool/dynamic_cohorts:manage', CAP_ALLOW, $roleid, $category->id);
        // Holding it in the category is not enough: core shows the method for the user's whole profile.
        assign_capability('moodle/user:viewalldetails', CAP_ALLOW, $roleid, $category->id);
        role_assign($roleid, $manager->id, $category->id);
        $this->setUser($manager);

        $condition = condition_base::get_instance(0, (object) ['classname' => auth_method::class]);
        $condition->set_config_data(['authmethod' => 'auth', 'auth_operator' => condition_base::TEXT_IS_EQUAL_TO,
            'auth_value' => 'manual']);
        $condition->set_scope($category);

        $this->assertFalse($condition->scoped_user_may_use());
        $this->assertArrayHasKey('fieldgroup', $condition->validate_scope());
        try {
            new condition_form(null, ['classname' => auth_method::class, 'scope' => $category]);
            $this->fail('The modal was built for the authentication method.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('conditionnotincategory', $exception->errorcode);
        }

        // Unscoped (an administrator's rule, and processing) nothing is asked.
        $condition->set_scope(null);
        $this->assertSame([], $condition->validate_scope());
        $this->assertFalse($condition->is_broken());

        // The control: viewalldetails for the whole site.
        $sysrole = $generator->create_role();
        assign_capability('moodle/user:viewalldetails', CAP_ALLOW, $sysrole, SYSCONTEXTID);
        role_assign($sysrole, $manager->id, SYSCONTEXTID);
        $condition->set_scope($category);
        $this->assertTrue($condition->scoped_user_may_use());
        $this->assertSame([], $condition->validate_scope());
        $this->assertInstanceOf(
            condition_form::class,
            new condition_form(null, ['classname' => auth_method::class, 'scope' => $category])
        );
    }
}
