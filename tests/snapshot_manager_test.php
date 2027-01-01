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
use tool_configkeeper\local\setting_types;
use tool_configkeeper\local\snapshot_manager;
use tool_configkeeper\local\vault;

/**
 * Tests for capturing, exporting and importing snapshots. Needs a Moodle database.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_configkeeper\local\snapshot_manager
 * @covers     \tool_configkeeper\local\setting_types
 * @covers     \tool_configkeeper\event\snapshot_exported
 * @covers     \tool_configkeeper\event\snapshot_imported
 */
final class snapshot_manager_test extends \advanced_testcase {
    public function test_capture_saves_settings_and_flags_them(): void {
        $this->resetAfterTest();
        set_config('serverurl', 'https://sso.example.com', 'auth_testplugin');
        set_config('clientsecret', 'S3CRET', 'auth_testplugin');
        set_config('colour', 'blue', 'auth_testplugin');
        $manager = new snapshot_manager();
        $snap = $manager->capture('before', 'live', 'note', 2);
        $items = [];
        foreach ($manager->items($snap->id) as $item) {
            $items[$item->itemkey] = $item;
        }
        $this->assertSame('https://sso.example.com', $items['cfg:auth_testplugin/serverurl']->value);
        $this->assertEquals(1, $items['cfg:auth_testplugin/serverurl']->environmental);
        $this->assertEquals(1, $items['cfg:auth_testplugin/clientsecret']->issecret);
        $this->assertSame('S3CRET', $items['cfg:auth_testplugin/clientsecret']->value);
        $this->assertEquals(0, $items['cfg:auth_testplugin/colour']->environmental);
        $this->assertSame($snap->itemcount, count($items));
    }

    public function test_secrets_are_sealed_in_the_database(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('clientsecret', 'S3CRET', 'auth_testplugin');
        $snap = (new snapshot_manager())->capture('before');
        $raw = $DB->get_field('tool_configkeeper_item', 'value', ['snapid' => $snap->id,
            'itemkey' => 'cfg:auth_testplugin/clientsecret']);
        $this->assertNotEquals('S3CRET', $raw);
        $this->assertSame('S3CRET', vault::open($raw));
    }

    public function test_export_and_import_round_trip(): void {
        $this->resetAfterTest();
        set_config('serverurl', 'https://sso.example.com', 'auth_testplugin');
        set_config('clientsecret', 'S3CRET', 'auth_testplugin');
        $manager = new snapshot_manager();
        $snap = $manager->capture('before', 'live');
        $json = $manager->export($snap->id, 'pw');
        $this->assertStringNotContainsString('S3CRET', $json);
        $imported = $manager->import($json, 'pw', 'copy', 2);
        $this->assertSame('import', $imported->source);
        $items = [];
        foreach ($manager->items($imported->id) as $item) {
            $items[$item->itemkey] = $item->value;
        }
        $this->assertSame('S3CRET', $items['cfg:auth_testplugin/clientsecret']);
        $this->assertSame('https://sso.example.com', $items['cfg:auth_testplugin/serverurl']);
    }

    public function test_export_without_passphrase_leaves_secrets_out(): void {
        $this->resetAfterTest();
        set_config('clientsecret', 'S3CRET', 'auth_testplugin');
        $manager = new snapshot_manager();
        $snap = $manager->capture('before');
        $imported = $manager->import($manager->export($snap->id, null), null);
        $items = [];
        foreach ($manager->items($imported->id) as $item) {
            $items[$item->itemkey] = $item->value;
        }
        $this->assertNull($items['cfg:auth_testplugin/clientsecret']);
    }

    public function test_prune_keeps_the_newest_automatic_snapshots(): void {
        global $DB;
        $this->resetAfterTest();
        $manager = new snapshot_manager();
        $manager->capture('a1', '', '', 0, 'auto');
        $manager->capture('a2', '', '', 0, 'auto');
        $manager->capture('a3', '', '', 0, 'auto');
        $manager->capture('mine');
        $this->assertSame(1, $manager->prune_auto(2));
        $this->assertSame(3, $DB->count_records('tool_configkeeper_snap'));
        $this->assertTrue($DB->record_exists('tool_configkeeper_snap', ['name' => 'mine']));
    }

    public function test_delete_removes_items(): void {
        global $DB;
        $this->resetAfterTest();
        $manager = new snapshot_manager();
        $snap = $manager->capture('x');
        $manager->delete($snap->id);
        $this->assertFalse($DB->record_exists('tool_configkeeper_item', ['snapid' => $snap->id]));
    }

    public function test_password_fields_of_admin_pages_are_secrets(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('pin', '1234', 'auth_testplugin');
        $page = new \admin_settingpage('tool_configkeeper_testpage', 'Test');
        $root = admin_get_root(true, true);
        $page->add(new \admin_setting_configpasswordunmask('auth_testplugin/pin', 'Pin', '', ''));
        $page->add(new \admin_setting_configexecutable('auth_testplugin/converter', 'Converter', '', ''));
        $root->add('root', $page);
        $secrets = setting_types::secrets();
        $paths = setting_types::paths();
        $manager = new snapshot_manager();
        $items = array_column($manager->items($manager->capture('x')->id), null, 'itemkey');
        admin_get_root(true, true);

        $this->assertContains('cfg:auth_testplugin/pin', $secrets);
        $this->assertNotContains('cfg:auth_testplugin/converter', $secrets);
        $this->assertContains('cfg:auth_testplugin/converter', $paths);
        $this->assertEquals(1, $items['cfg:auth_testplugin/pin']->issecret);
    }

    public function test_stored_secrets_are_protected_afterwards(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('bind_pw', 'S3CRET', 'auth_ldap');
        $manager = new snapshot_manager();
        $snap = $manager->capture('old');
        $conditions = ['snapid' => $snap->id, 'itemkey' => 'cfg:auth_ldap/bind_pw'];
        $id = $DB->get_field('tool_configkeeper_item', 'id', $conditions, MUST_EXIST);

        // The way earlier versions stored it.
        $DB->update_record('tool_configkeeper_item', (object) ['id' => $id, 'value' => 'S3CRET', 'issecret' => 0,
            'environmental' => 0]);
        $repo = new map_repository();
        $mapid = $repo->save_map((object) ['name' => 'map']);
        $repo->save_rule((object) ['mapid' => $mapid, 'ruletype' => 'override', 'keypattern' => 'cfg:a/colour',
            'replacevalue' => 'HIDDEN', 'issecret' => 1]);
        $runid = $DB->insert_record('tool_configkeeper_run', (object) ['mapid' => $mapid]);
        foreach (['cfg:auth_db/pass' => 'S3CRET', 'cfg:a/colour' => 'HIDDEN', 'cfg:a/size' => 'big'] as $key => $value) {
            $DB->insert_record('tool_configkeeper_change', (object) ['runid' => $runid, 'itemkey' => $key, 'oldvalue' => 'old',
                'newvalue' => $value]);
        }

        // It is hidden and left out of files at once, and encrypted by the upgrade.
        $this->assertStringNotContainsString('S3CRET', $manager->export($snap->id, null));
        $this->assertSame(3, $manager->protect_stored_secrets());
        $item = $DB->get_record('tool_configkeeper_item', ['id' => $id]);
        $this->assertEquals([1, 1], [$item->issecret, $item->environmental]);
        $this->assertSame('S3CRET', vault::open($item->value));
        $this->assertNotEquals('S3CRET', $item->value);
        $changes = $DB->get_records('tool_configkeeper_change', ['runid' => $runid], '', 'itemkey, issecret, oldvalue, newvalue');
        $this->assertSame('S3CRET', vault::open($changes['cfg:auth_db/pass']->newvalue));
        $this->assertNotEquals('S3CRET', $changes['cfg:auth_db/pass']->newvalue);
        $this->assertSame('HIDDEN', vault::open($changes['cfg:a/colour']->newvalue));
        $this->assertNotEquals('HIDDEN', $changes['cfg:a/colour']->newvalue);
        $this->assertEquals(0, $changes['cfg:a/size']->issecret);
        $this->assertSame('big', $changes['cfg:a/size']->newvalue);
        $this->assertSame(0, $manager->protect_stored_secrets());
    }

    public function test_stored_addresses_with_a_password_are_protected_afterwards(): void {
        global $DB;
        $this->resetAfterTest();
        $address = 'https://keeper:S3CRET@proxy.example.com';
        $manager = new snapshot_manager();
        $snap = $manager->capture('old');
        $itemid = $DB->insert_record('tool_configkeeper_item', (object) ['snapid' => $snap->id,
            'itemkey' => 'cfg:local_sample/service', 'value' => $address]);
        $runid = $DB->insert_record('tool_configkeeper_run', (object) ['mapid' => 0]);
        // The password was in the value that the restore replaced, so the new value does not give it away.
        $changeid = $DB->insert_record('tool_configkeeper_change', (object) ['runid' => $runid,
            'itemkey' => 'cfg:local_sample/service', 'oldvalue' => $address, 'newvalue' => 'https://proxy.example.com']);

        $this->assertSame(2, $manager->protect_stored_secrets());

        $value = $DB->get_field('tool_configkeeper_item', 'value', ['id' => $itemid]);
        $this->assertStringNotContainsString('S3CRET', $value);
        $this->assertSame($address, vault::open($value));
        $change = $DB->get_record('tool_configkeeper_change', ['id' => $changeid]);
        $this->assertEquals(1, $change->issecret);
        $this->assertStringNotContainsString('S3CRET', $change->oldvalue);
        $this->assertSame($address, vault::open($change->oldvalue));
        $this->assertSame('https://proxy.example.com', vault::open($change->newvalue));
    }

    public function test_export_and_import_are_logged(): void {
        $this->resetAfterTest();
        $manager = new snapshot_manager();
        $snap = $manager->capture('x');
        $sink = $this->redirectEvents();
        $manager->export($snap->id, null);
        $json = $manager->export($snap->id, 'pw');
        $imported = $manager->import($json, 'pw');
        $events = array_values(array_filter($sink->get_events(), fn($e) => $e->component === 'tool_configkeeper'));
        $sink->close();
        $this->assertCount(3, $events);
        $this->assertInstanceOf(event\snapshot_exported::class, $events[0]);
        $this->assertFalse($events[0]->other['secrets']);
        $this->assertTrue($events[1]->other['secrets']);
        $this->assertInstanceOf(event\snapshot_imported::class, $events[2]);
        $this->assertEquals($imported->id, $events[2]->objectid);
    }

    public function test_long_labels_do_not_stop_a_snapshot(): void {
        $this->resetAfterTest();
        $manager = new snapshot_manager();
        $snap = $manager->capture(str_repeat('n', 300), str_repeat('e', 150));
        $this->assertSame(255, strlen($snap->name));
        $this->assertSame(100, strlen($snap->environment));
        $json = json_encode(['format' => 1, 'meta' => ['name' => str_repeat('n', 300), 'environment' => str_repeat('e', 150),
            'map' => str_repeat('m', 300)], 'items' => [['key' => 'cfg:a/b', 'value' => '1']], 'rules' => [['type' => 'skip']]]);
        $snap = $manager->import($json, null);
        $this->assertSame(1, $snap->itemcount);
        $this->assertCount(1, (new map_repository())->rules($snap->mapid));
    }

    public function test_settings_with_a_name_that_is_too_long_are_left_out(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $issuer = \core\oauth2\api::create_standard_issuer('google');
        $DB->set_field('oauth2_issuer', 'name', str_repeat('x', 250), ['id' => $issuer->get('id')]);
        $snap = (new snapshot_manager())->capture('before');
        $this->assertGreaterThan(100, $snap->itemcount);
        $this->assertStringContainsString('name too long', implode(' ', $snap->warnings));
    }

    /**
     * A snapshot saved before a setting was recognised is restored together with its other half.
     */
    public function test_old_snapshots_know_what_belongs_to_a_secret(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('dbuser', 'moodle_staging', 'enrol_database');
        $manager = new snapshot_manager();
        $snap = $manager->capture('Old');
        $user = ['snapid' => $snap->id, 'itemkey' => 'cfg:enrol_database/dbuser'];
        $DB->set_field('tool_configkeeper_item', 'environmental', 0, $user);
        $items = array_column($manager->items((int)$snap->id), 'environmental', 'itemkey');
        $this->assertEquals(1, $items['cfg:enrol_database/dbuser']);
        $this->assertEquals(0, $items['cfg:enrol_database/remoteuserfield']);
        $this->assertEquals(1, $items['cfg:auth_db/name']);
    }
}
