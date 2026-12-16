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

use tool_configkeeper\local\snapshot_manager;
use tool_configkeeper\local\vault;

/**
 * Tests for capturing, exporting and importing snapshots. Needs a Moodle database.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_configkeeper\local\snapshot_manager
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
        $this->assertEquals(1, $items['cfg:auth_testplugin/clientsecret']->sensitive);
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
}
