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

namespace tool_configkeeper\event;

/**
 * Event: A restore was rolled back.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_rolledback extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'tool_configkeeper_run';
    }

    #[\Override]
    public static function get_name() {
        return get_string('event_run_rolledback', 'tool_configkeeper');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '$this->userid' rolled back the restore run with id '$this->objectid'.";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/admin/tool/configkeeper/runs.php', ['id' => $this->objectid]);
    }
}
