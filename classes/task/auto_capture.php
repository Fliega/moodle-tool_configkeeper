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

namespace tool_configkeeper\task;

use tool_configkeeper\local\settings_reader;
use tool_configkeeper\local\snapshot_manager;

/**
 * Saves a snapshot every night, and keeps only the newest few. Off until an admin enables the task.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class auto_capture extends \core\task\scheduled_task {
    #[\Override]
    public function get_name() {
        return get_string('task_autocapture', 'tool_configkeeper');
    }

    #[\Override]
    public function execute() {
        $manager = new snapshot_manager();
        $snap = $manager->capture(
            get_string('autosnapshotname', 'tool_configkeeper', userdate(time(), '%Y-%m-%d')),
            settings_reader::environment(),
            '',
            0,
            'auto'
        );
        foreach ($snap->warnings as $warning) {
            mtrace('Warning: ' . $warning);
        }
        $keep = (int) get_config('tool_configkeeper', 'autokeep') ?: 7;
        $manager->prune_auto($keep);
    }
}
