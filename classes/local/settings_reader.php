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
 * Reads the plugin's own settings and builds the policy from them.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class settings_reader {
    /**
     * The policy as configured by the admin.
     *
     * @return policy
     */
    public static function policy(): policy {
        raise_memory_limit(MEMORY_HUGE);
        return new policy(
            keys::patterns_from_text((string) get_config('tool_configkeeper', 'includepatterns')),
            keys::patterns_from_text((string) get_config('tool_configkeeper', 'excludepatterns')),
            array_merge(
                keys::patterns_from_text((string) get_config('tool_configkeeper', 'secretpatterns')),
                setting_types::secrets()
            ),
            self::hosts()
        );
    }

    /**
     * Host names of this system, used to recognise values that mention it.
     *
     * @return string[]
     */
    public static function hosts(): array {
        global $CFG;
        $host = parse_url($CFG->wwwroot, PHP_URL_HOST);
        return $host ? [$host] : [];
    }

    /**
     * The default mode of a restore.
     *
     * @return string
     */
    public static function default_mode(): string {
        $mode = get_config('tool_configkeeper', 'defaultmode');
        return in_array($mode, [policy::MODE_DETECTED, policy::MODE_LISTED, policy::MODE_ALL], true)
            ? $mode : policy::MODE_DETECTED;
    }

    /**
     * The label of this system, for example live or staging.
     *
     * @return string
     */
    public static function environment(): string {
        return (string) get_config('tool_configkeeper', 'environment');
    }
}
