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
        $rows = array_filter(
            $runner->plan($snapid, 0, policy::MODE_DETECTED),
            fn($r) => $r['key'] === 'cfg:auth_testplugin/serverurl'
        );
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

    public function test_second_rollback_tries_again_what_was_left_alone(): void {
        $this->resetAfterTest();
        $snapid = $this->snapshot_then_overwrite();
        $runner = new run_manager();
        $run = $runner->apply($snapid, 0, policy::MODE_DETECTED, false, null, 2, false);
        $restored = get_config('auth_testplugin', 'serverurl');
        set_config('serverurl', 'https://someone.else.example.com', 'auth_testplugin');
        $runner->rollback($run->id, 2, false);

        $result = $runner->rollback($run->id, 2, false);
        $this->assertSame('partial', $result->status);
        $this->assertSame(1, $result->conflicts);
        $this->assertSame('https://someone.else.example.com', get_config('auth_testplugin', 'serverurl'));

        set_config('serverurl', $restored, 'auth_testplugin');
        $result = $runner->rollback($run->id, 2, false);
        $this->assertSame('rolledback', $result->status);
        $this->assertSame('https://sso.staging.example.com', get_config('auth_testplugin', 'serverurl'));
    }

    public function test_a_map_that_is_gone_is_an_error(): void {
        $this->resetAfterTest();
        $snapid = $this->snapshot_then_overwrite();
        $this->expectException(\dml_missing_record_exception::class);
        (new run_manager())->apply($snapid, 4711, policy::MODE_DETECTED, false, null, 2, false);
    }

    public function test_a_snapshot_that_is_gone_is_an_error(): void {
        $this->resetAfterTest();
        $this->expectException(\dml_missing_record_exception::class);
        (new run_manager())->plan(4711, 0, policy::MODE_DETECTED);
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

    /**
     * Imports a snapshot with the given settings, none of them marked as secret.
     *
     * @param string[] $settings value by key
     * @return int snapshot id
     */
    private function import(array $settings): int {
        $items = [];
        foreach ($settings as $key => $value) {
            $items[] = ['key' => $key, 'value' => $value, 'issecret' => false, 'environmental' => true];
        }
        return (int) (new snapshot_manager())->import(json_encode(['format' => 1, 'items' => $items]), null, 'file')->id;
    }

    /**
     * The plan of a snapshot by key.
     *
     * @param int $snapid snapshot id
     * @param int $mapid map id
     * @return array[] rows by key
     */
    private function rows(int $snapid, int $mapid = 0): array {
        return array_column((new run_manager())->plan($snapid, $mapid, policy::MODE_ALL), null, 'key');
    }

    public function test_site_administrators_and_default_roles_are_never_written(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $names = ['siteadmins', 'siteguest', 'guestroleid', 'defaultuserroleid'];
        $before = $DB->get_records_list('config', 'name', $names, 'name', 'name, value');
        $snapid = $this->import(array_fill_keys(array_map(fn($name) => 'cfg:core/' . $name, $names), $user->id));
        foreach ($this->rows($snapid) as $key => $row) {
            $this->assertSame('denied', $row['status'], $key);
        }
        $run = (new run_manager())->apply($snapid, 0, policy::MODE_ALL, false, null, 2, false);
        $this->assertSame(0, $run->applied);
        $this->assertEquals($before, $DB->get_records_list('config', 'name', $names, 'name', 'name, value'));
        $this->assertFalse(is_siteadmin($user));
    }

    public function test_paths_are_locked_with_preventexecpath(): void {
        global $CFG;
        $this->resetAfterTest();
        set_config('pathtoclam', '/usr/bin/clamscan', 'antivirus_clamav');
        $snapid = $this->import(['cfg:antivirus_clamav/pathtoclam' => '/tmp/other']);
        $CFG->preventexecpath = true;
        $this->assertSame('locked', $this->rows($snapid)['cfg:antivirus_clamav/pathtoclam']['status']);
        (new run_manager())->apply($snapid, 0, policy::MODE_ALL, false, null, 2, false);
        $this->assertSame('/usr/bin/clamscan', get_config('antivirus_clamav', 'pathtoclam'));

        // Rolling back an earlier run does not write the path either.
        $CFG->preventexecpath = false;
        $run = (new run_manager())->apply($snapid, 0, policy::MODE_ALL, false, null, 2, false);
        $this->assertSame('/tmp/other', get_config('antivirus_clamav', 'pathtoclam'));
        $CFG->preventexecpath = true;
        $this->assertSame(1, (new run_manager())->rollback($run->id, 2, false)->conflicts);
        $this->assertSame('/tmp/other', get_config('antivirus_clamav', 'pathtoclam'));
    }

    public function test_secrets_from_a_file_that_does_not_mark_them(): void {
        global $DB;
        $this->resetAfterTest();
        $DB->delete_records('config_log');
        set_config('dbpass', 'REAL', 'enrol_database');
        $snapid = $this->import(['cfg:enrol_database/dbpass' => 'OTHER']);
        $item = $DB->get_record('tool_configkeeper_item', ['snapid' => $snapid]);
        $this->assertEquals(1, $item->issecret);
        $this->assertNotEquals('OTHER', $item->value);
        $this->assertTrue($this->rows($snapid)['cfg:enrol_database/dbpass']['issecret']);

        $run = (new run_manager())->apply($snapid, 0, policy::MODE_ALL, false, null, 2, false);
        $change = $DB->get_record('tool_configkeeper_change', ['runid' => $run->id]);
        $this->assertEquals(1, $change->issecret);
        $this->assertNotEquals('REAL', $change->oldvalue);
        $this->assertNotEquals('OTHER', $change->newvalue);
        $this->assertSame('OTHER', get_config('enrol_database', 'dbpass'));

        // The list of configuration changes shows that something happened, but not the values.
        $log = $DB->get_record('config_log', ['plugin' => 'enrol_database', 'name' => 'dbpass']);
        $this->assertSame('********', $log->oldvalue);
        $this->assertSame('********', $log->value);
    }

    public function test_value_of_a_secret_rule_is_encrypted_in_the_history(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('colour', 'red', 'auth_testplugin');
        $snapid = $this->import(['cfg:auth_testplugin/colour' => 'blue']);
        $repo = new map_repository();
        $mapid = $repo->save_map((object) ['name' => 'map']);
        $repo->save_rule((object) ['mapid' => $mapid, 'ruletype' => 'override', 'keypattern' => 'cfg:auth_testplugin/colour',
            'replacevalue' => 'HIDDEN', 'issecret' => 1]);
        $run = (new run_manager())->apply($snapid, $mapid, policy::MODE_ALL, false, null, 2, false);
        $this->assertSame('HIDDEN', get_config('auth_testplugin', 'colour'));
        $change = $DB->get_record('tool_configkeeper_change', ['runid' => $run->id]);
        $this->assertEquals(1, $change->issecret);
        $this->assertStringNotContainsString('HIDDEN', $change->newvalue);
    }

    public function test_written_settings_are_in_the_list_of_configuration_changes(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('colour', 'red', 'auth_testplugin');
        $snapid = $this->import(['cfg:auth_testplugin/colour' => 'blue']);
        $run = (new run_manager())->apply($snapid, 0, policy::MODE_ALL, false, null, 2, false);
        $conditions = ['plugin' => 'auth_testplugin', 'name' => 'colour'];
        $log = $DB->get_record('config_log', $conditions);
        $this->assertSame('red', $log->oldvalue);
        $this->assertSame('blue', $log->value);
        (new run_manager())->rollback($run->id, 2, false);
        $this->assertSame(2, $DB->count_records('config_log', $conditions));
    }
}
