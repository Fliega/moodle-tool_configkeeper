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

namespace tool_configkeeper\fixtures;

/**
 * A target that keeps its settings in an array. Used by the tests.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class array_target implements \tool_configkeeper\local\target {
    /** @var string[] current values by key */
    public array $values;

    /** @var string[] keys that are locked */
    public array $locked;

    /** @var string[] keys written, in order */
    public array $writes = [];

    /**
     * Constructor.
     *
     * @param string[] $values current values by key
     * @param string[] $locked locked keys
     */
    public function __construct(array $values, array $locked = []) {
        $this->values = $values;
        $this->locked = $locked;
    }

    #[\Override]
    public function get(string $key): ?string {
        return $this->values[$key] ?? null;
    }

    #[\Override]
    public function is_locked(string $key): bool {
        return in_array($key, $this->locked, true);
    }

    #[\Override]
    public function set(string $key, string $value): void {
        $this->values[$key] = $value;
        $this->writes[] = $key;
    }
}
