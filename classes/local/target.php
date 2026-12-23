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

namespace tool_configkeeper\local;

/**
 * Something settings can be read from and written to. The live system implements it with the database,
 * tests implement it with an array.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface target {
    /**
     * Reads the current value.
     *
     * @param string $key the key
     * @return string|null null when the setting does not exist on this system
     */
    public function get(string $key): ?string;

    /**
     * Is the setting fixed in config.php, or does config.php forbid changing it?
     *
     * @param string $key the key
     * @return bool
     */
    public function is_locked(string $key): bool;

    /**
     * Writes a value to a setting that exists.
     *
     * @param string $key the key
     * @param string $value the new value
     */
    public function set(string $key, string $value): void;
}
