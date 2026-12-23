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
 * Gives columns a new name whose old name is a reserved word in MySQL and MariaDB, where nothing could be saved.
 */
function tool_configkeeper_rename_reserved_columns(): void {
    global $DB;
    $dbman = $DB->get_manager();
    $secret = new xmldb_field('sensitive', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
    $columns = [
        ['tool_configkeeper_snap', new xmldb_field('release', XMLDB_TYPE_CHAR, '100'), 'moodlerelease'],
        ['tool_configkeeper_item', $secret, 'issecret'],
        ['tool_configkeeper_rule', $secret, 'issecret'],
        ['tool_configkeeper_change', $secret, 'issecret'],
    ];
    foreach ($columns as [$name, $field, $newname]) {
        $table = new xmldb_table($name);
        if ($dbman->field_exists($table, $field)) {
            $dbman->rename_field($table, $field, $newname);
        }
    }
}

/**
 * Upgrades the plugin.
 *
 * @param int $oldversion the version that is installed
 * @return bool
 */
function xmldb_tool_configkeeper_upgrade($oldversion) {
    if ($oldversion < 2026122300) {
        // The next step works with the new names already.
        tool_configkeeper_rename_reserved_columns();

        // More settings are recognised as secrets now. Encrypt those that are already in snapshots and in the history.
        (new \tool_configkeeper\local\snapshot_manager())->protect_stored_secrets();

        upgrade_plugin_savepoint(true, 2026122300, 'tool', 'configkeeper');
    }

    if ($oldversion < 2026122400) {
        tool_configkeeper_rename_reserved_columns();

        upgrade_plugin_savepoint(true, 2026122400, 'tool', 'configkeeper');
    }

    return true;
}
