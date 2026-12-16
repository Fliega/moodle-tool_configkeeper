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

use tool_configkeeper\local\map_repository;
use tool_configkeeper\local\policy;
use tool_configkeeper\local\run_manager;
use tool_configkeeper\local\snapshot_manager;

/**
 * Tests for planning, applying and rolling back. Needs a Moodle database.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_configkeeper\local\run_manager
 */
final class run_manager_test extends \advanced_testcase {
    /**
     * Saves a snapshot, then simulates a database copy that overwrote the values.
     *
     * @return int snapshot id
     */
    private function snapshot_then_overwrite(): int {
        set_config('serverurl', 'https://sso.live.example.com', 'auth_testplugin');
        set_config('clientsecret', 'LIVE-SECRET', 'auth_testplugin');
        set_config('colour', 'blue', 'auth_testplugin');
        $snap = (new snapshot_manager())->capture('before upgrade', 'live');
        set_config('serverurl', 'https://sso.staging.example.com', 'auth_testplugin');
        set_config('clientsecret', 'STAGING-SECRET', 'auth_testplugin');
        set_config('colour', 'red', 'auth_testplugin');
        set_config('brandnew', 'https://new.example.com', 'auth_testplugin');
        return (int) $snap->id;
    }

    public function test_apply_restores_environment_settings_only(): void {
        $this->resetAfterTest();
        $snapid = $this->snapshot_then_overwrite();
        $run = (new run_manager())->apply($snapid, 0, policy::MODE_DETECTED, false, null, 2, false);
        $this->assertGreaterThanOrEqual(2, $run->applied);
        $this->assertSame(0, (int) $run->failed);
        $this->assertSame('https://sso.live.example.com', get_config('auth_testplugin', 'serverurl'));
        $this->assertSame('LIVE-SECRET', get_config('auth_testplugin', 'clientsecret'));
        $this->assertSame('red', get_config('auth_testplugin', 'colour'), 'ordinary options stay as the upgrade left them');
        $this->assertSame('https://new.example.com', get_config('auth_testplugin', 'brandnew'), 'new settings are untouched');
    }

    public function test_all_mode_restores_ordinary_options_too(): void {
        $this->resetAfterTest();
        $snapid = $this->snapshot_then_overwrite();
        (new run_manager())->apply($snapid, 0, policy::MODE_ALL, false, null, 2, false);
        $this->assertSame('blue', get_config('auth_testplugin', 'colour'));
    }

    public function test_map_translates_values(): void {
        $this->resetAfterTest();
        $snapid = $this->snapshot_then_overwrite();
        $repo = new map_repository();
        $mapid = $repo->save_map((object) ['name' => 'live to staging']);
        $repo->save_rule((object) ['mapid' => $mapid, 'ruletype' => 'replace', 'keypattern' => '*',
            'findvalue' => 'live.example.com', 'replacevalue' => 'test.example.com']);
        (new run_manager())->apply($snapid, $mapid, policy::MODE_DETECTED, false, null, 2, false);
        $this->assertSame('https://sso.test.example.com', get_config('auth_testplugin', 'serverurl'));
    }

    public function test_only_selected_items_are_written(): void {
        $this->resetAfterTest();
        $snapid = $this->snapshot_then_overwrite();
        $runner = new run_manager();
        $rows = array_filter($runner->plan($snapid, 0, policy::MODE_DETECTED),
            fn($r) => $r['key'] === 'cfg:auth_testplugin/serverurl');
        $row = reset($rows);
        $runner->apply($snapid, 0, policy::MODE_DETECTED, false, [(int) $row['id']], 2, false);
        $this->assertSame('https://sso.live.example.com', get_config('auth_testplugin', 'serverurl'));
        $this->assertSame('STAGING-SECRET', get_config('auth_testplugin', 'clientsecret'));
    }

    public function test_rollback_puts_old_values_back(): void {
        $this->resetAfterTest();
        $snapid = $this->snapshot_then_overwrite();
        $runner = new run_manager();
        $run = $runner->apply($snapid, 0, policy::MODE_DETECTED, false, null, 2, false);
        $result = $runner->rollback($run->id, 2, false);
        $this->assertSame(0, $result->conflicts);
        $this->assertSame('https://sso.staging.example.com', get_config('auth_testplugin', 'serverurl'));
        $this->assertSame('STAGING-SECRET', get_config('auth_testplugin', 'clientsecret'));
    }

    public function test_rollback_leaves_settings_changed_since(): void {
        $this->resetAfterTest();
        $snapid = $this->snapshot_then_overwrite();
        $runner = new run_manager();
        $run = $runner->apply($snapid, 0, policy::MODE_DETECTED, false, null, 2, false);
        set_config('serverurl', 'https://someone.else.example.com', 'auth_testplugin');
        $result = $runner->rollback($run->id, 2, false);
        $this->assertGreaterThanOrEqual(1, $result->conflicts);
        $this->assertSame('https://someone.else.example.com', get_config('auth_testplugin', 'serverurl'));
        $this->assertSame('partial', $result->status);
    }

    public function test_a_run_cannot_be_rolled_back_twice(): void {
        $this->resetAfterTest();
        $snapid = $this->snapshot_then_overwrite();
        $runner = new run_manager();
        $run = $runner->apply($snapid, 0, policy::MODE_DETECTED, false, null, 2, false);
        $runner->rollback($run->id, 2, false);
        $this->expectException(\moodle_exception::class);
        $runner->rollback($run->id, 2, false);
    }

    public function test_versions_are_never_written(): void {
        $this->resetAfterTest();
        set_config('version', '2024010100', 'auth_testplugin');
        $snapid = (int) (new snapshot_manager())->capture('x')->id;
        set_config('version', '2026010100', 'auth_testplugin');
        (new run_manager())->apply($snapid, 0, policy::MODE_ALL, false, null, 2, false);
        $this->assertSame('2026010100', get_config('auth_testplugin', 'version'));
    }
}
