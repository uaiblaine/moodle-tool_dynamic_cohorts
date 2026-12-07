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

namespace tool_dynamic_cohorts\fixtures;

use tool_dynamic_cohorts\condition_sql;

/**
 * The hostile fixture, counting the times its SQL is built.
 *
 * A probe for work that must not run for a reader who will be refused: the count is the side
 * effect, read before and after the request.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class probe_condition extends hostile_condition {
    /** @var int Calls of get_sql() since the last reset. */
    public static int $sqlcalls = 0;

    /**
     * Count the call, then behave as the hostile fixture.
     *
     * @return condition_sql
     * @throws \TypeError When the config data says so.
     */
    public function get_sql(): condition_sql {
        self::$sqlcalls++;
        return parent::get_sql();
    }
}
