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

/**
 * Stands in front of the $DB global: counts the rows reads return and lets a test fail one call.
 *
 * Every call goes on to the real database. Read methods note how many rows they returned, with the
 * table or SQL they read, so a test can say that nothing read a whole table. Put it in place with
 * $GLOBALS['DB'] and put the real one back in a finally block.
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class database_spy {
    /** @var array Reads so far, each [table name or SQL, rows returned]. */
    public $reads = [];

    /** @var \Closure|null Called with the method and its arguments before each call; may throw. */
    public $before = null;

    /** @var \moodle_database The real database. */
    private $database;

    /**
     * Constructor.
     *
     * @param \moodle_database $database The real database.
     */
    public function __construct(\moodle_database $database) {
        $this->database = $database;
    }

    /**
     * Pass a call on, noting the rows a read returned.
     *
     * @param string $name Method.
     * @param array $arguments Arguments.
     * @return mixed
     */
    public function __call(string $name, array $arguments) {
        if ($this->before) {
            ($this->before)($name, $arguments);
        }
        $result = $this->database->$name(...$arguments);
        if (is_array($result) && preg_match('/^get_(records|fieldset)/', $name)) {
            $this->reads[] = [(string) $arguments[0], count($result)];
        } else if ($name === 'get_recordset_sql') {
            $rows = $this->database->get_fieldset_sql(...$arguments);
            $this->reads[] = [(string) $arguments[0], count($rows)];
        }
        return $result;
    }

    /**
     * The most rows one read of a table returned.
     *
     * @param string $table Table name, without braces.
     * @return int
     */
    public function most_rows(string $table): int {
        $counts = [0];
        foreach ($this->reads as [$source, $rows]) {
            if ($source === $table || str_contains($source, '{' . $table . '}')) {
                $counts[] = $rows;
            }
        }
        return max($counts);
    }
}
