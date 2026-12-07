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

use core\lock\lock;
use core\lock\lock_factory;

/**
 * A lock factory that grants every lock and runs a script while the first caller waits for it.
 *
 * The sibling of refusing_lock_factory. One PHPUnit process has no second request to change
 * the data while a save waits for its lock, so the factory plays that request: `$before` runs once,
 * before the first lock is handed over, and is forgotten before it starts, so a script that saves
 * through the code under test (and asks for the lock itself) does not run again. Installed through
 * `$CFG->lock_factory`, core's own seam ({@see \core\lock\lock_config::get_lock_factory_class()}).
 *
 * @package     tool_dynamic_cohorts
 * @copyright   2026 Anderson Blaine
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class waiting_lock_factory implements lock_factory {
    /** @var callable|null Run once, before the first lock is handed over, then forgotten. */
    public static $before = null;

    /** @var string The lock type this factory was built for. */
    protected $type;

    /**
     * Build the factory for one lock type.
     *
     * @param string $type Unique namespace for the locks this factory would generate.
     */
    public function __construct($type) {
        $this->type = $type;
    }

    /**
     * Whether waiting for a lock can be bounded by a timeout.
     *
     * @return bool
     */
    public function supports_timeout() {
        return true;
    }

    /**
     * Whether a lock would be released when the process ends.
     *
     * @return bool
     */
    public function supports_auto_release() {
        return true;
    }

    /**
     * Whether this factory can be used in this environment.
     *
     * @return bool
     */
    public function is_available() {
        return true;
    }

    /**
     * Run the script, once, then grant the lock.
     *
     * @param string $resource Identifier for the lock.
     * @param int $timeout Seconds to wait for the lock before giving up.
     * @param int $maxlifetime Seconds before a stale lock may be reclaimed.
     * @return \core\lock\lock
     */
    public function get_lock($resource, $timeout, $maxlifetime = 86400) {
        if (self::$before !== null) {
            $run = self::$before;
            // Forgotten before it runs: the script may save through the code under test.
            self::$before = null;
            $run($resource);
        }
        return new lock($resource, $this);
    }

    /**
     * Release a lock this factory handed out.
     *
     * @param \core\lock\lock $lock The lock to release.
     * @return bool
     */
    public function release_lock(lock $lock) {
        return true;
    }
}
