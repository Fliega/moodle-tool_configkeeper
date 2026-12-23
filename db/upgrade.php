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

/**
 * Upgrade steps.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrades the plugin.
 *
 * @param int $oldversion the version that is installed
 * @return bool
 */
function xmldb_tool_configkeeper_upgrade($oldversion) {
    if ($oldversion < 2026122300) {
        // More settings are recognised as secrets now. Encrypt those that are already in snapshots and in the history.
        (new \tool_configkeeper\local\snapshot_manager())->protect_stored_secrets();

        upgrade_plugin_savepoint(true, 2026122300, 'tool', 'configkeeper');
    }

    return true;
}
