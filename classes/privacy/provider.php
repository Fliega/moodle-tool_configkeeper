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

namespace tool_configkeeper\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider. The plugin only records which administrator saved a snapshot or applied a run.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('tool_configkeeper_snap', [
            'userid' => 'privacy:metadata:snap:userid',
            'name' => 'privacy:metadata:snap:name',
            'note' => 'privacy:metadata:snap:note',
            'timecreated' => 'privacy:metadata:snap:timecreated',
        ], 'privacy:metadata:snap');
        $collection->add_database_table('tool_configkeeper_run', [
            'userid' => 'privacy:metadata:run:userid',
            'status' => 'privacy:metadata:run:status',
            'timecreated' => 'privacy:metadata:run:timecreated',
        ], 'privacy:metadata:run');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $contextlist = new contextlist();
        if (
            $DB->record_exists('tool_configkeeper_snap', ['userid' => $userid])
                || $DB->record_exists('tool_configkeeper_run', ['userid' => $userid])
        ) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        if (!$userlist->get_context() instanceof \context_system) {
            return;
        }
        $userlist->add_from_sql('userid', 'SELECT userid FROM {tool_configkeeper_snap} WHERE userid > 0', []);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {tool_configkeeper_run} WHERE userid > 0', []);
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        $context = \context_system::instance();
        if (!in_array($context->id, $contextlist->get_contextids())) {
            return;
        }
        $data = [
            'snapshots' => array_values($DB->get_records(
                'tool_configkeeper_snap',
                ['userid' => $userid],
                'id',
                'id, name, environment, note, source, timecreated'
            )),
            'runs' => array_values($DB->get_records(
                'tool_configkeeper_run',
                ['userid' => $userid],
                'id',
                'id, snapname, mapname, status, applied, failed, timecreated'
            )),
        ];
        writer::with_context($context)->export_data([get_string('pluginname', 'tool_configkeeper')], (object) $data);
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context instanceof \context_system) {
            $DB->set_field('tool_configkeeper_snap', 'userid', 0);
            $DB->set_field('tool_configkeeper_run', 'userid', 0);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        $DB->set_field('tool_configkeeper_snap', 'userid', 0, ['userid' => $userid]);
        $DB->set_field('tool_configkeeper_run', 'userid', 0, ['userid' => $userid]);
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        if (!$userlist->get_context() instanceof \context_system) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userlist->get_userids(), SQL_PARAMS_NAMED);
        $DB->set_field_select('tool_configkeeper_snap', 'userid', 0, "userid $insql", $params);
        $DB->set_field_select('tool_configkeeper_run', 'userid', 0, "userid $insql", $params);
    }
}
