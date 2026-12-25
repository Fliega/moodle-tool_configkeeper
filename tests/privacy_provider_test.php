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

namespace tool_configkeeper;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use tool_configkeeper\local\snapshot_manager;
use tool_configkeeper\privacy\provider;

/**
 * Tests for the privacy provider. Needs a Moodle database.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_configkeeper\privacy\provider
 */
final class privacy_provider_test extends provider_testcase {
    public function test_user_who_saved_a_snapshot_is_found_and_anonymised_on_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        (new snapshot_manager())->capture('x', '', '', $user->id);
        $contextlist = provider::get_contexts_for_userid($user->id);
        $this->assertCount(1, $contextlist);
        provider::delete_data_for_user(new approved_contextlist($user, 'tool_configkeeper', $contextlist->get_contextids()));
        $this->assertSame(0, (int) $DB->get_field('tool_configkeeper_snap', 'userid', ['name' => 'x']));
        $this->assertCount(0, provider::get_contexts_for_userid($user->id));
    }

    public function test_export_holds_snapshots_with_the_same_name(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        foreach ([1, 2] as $unused) {
            (new snapshot_manager())->capture('x', '', '', $user->id);
        }
        $context = \context_system::instance();
        $this->export_context_data_for_user($user->id, $context, 'tool_configkeeper');
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'tool_configkeeper')]);
        $this->assertCount(2, $data->snapshots);
    }
}
