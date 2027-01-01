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

use tool_configkeeper\local\file_exception;
use tool_configkeeper\local\map_repository;
use tool_configkeeper\local\policy;
use tool_configkeeper\local\run_manager;
use tool_configkeeper\local\snapshot_manager;

/**
 * Sites and files with unusual content: names used twice, files edited by hand, very long values.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_configkeeper\local\snapshot_manager
 * @covers     \tool_configkeeper\local\snapshot_file
 * @covers     \tool_configkeeper\local\export_crypto
 * @covers     \tool_configkeeper\adapter\oauth2_adapter
 * @covers     \tool_configkeeper\adapter\lti_adapter
 * @covers     \tool_configkeeper\adapter\config_adapter
 */
final class sources_test extends \advanced_testcase {
    /**
     * Adds an OAuth 2 service.
     *
     * @param string $name
     * @param string[] $endpoints names
     */
    private function issuer(string $name, array $endpoints): void {
        global $DB;
        $common = ['timecreated' => 1, 'timemodified' => 1, 'usermodified' => 2];
        $id = $DB->insert_record('oauth2_issuer', (object) ($common + ['name' => $name, 'image' => '',
            'baseurl' => 'https://a.example.com', 'clientid' => 'x', 'clientsecret' => 'y',
            'loginscopes' => '', 'loginscopesoffline' => '', 'loginparams' => '',
            'loginparamsoffline' => '', 'alloweddomains' => '', 'sortorder' => 0]));
        foreach ($endpoints as $n => $endpoint) {
            $DB->insert_record('oauth2_endpoint', (object) ($common + ['issuerid' => $id, 'name' => $endpoint,
                'url' => "https://e$n.example.com"]));
        }
    }

    /**
     * Adds an external tool.
     *
     * @param string $name
     * @param string[] $fields names of its settings
     */
    private function tool(string $name, array $fields = []): void {
        global $DB;
        $id = $DB->insert_record('lti_types', (object) ['name' => $name, 'baseurl' => 'https://tool.example.com',
            'tooldomain' => 'tool.example.com', 'state' => 1, 'course' => SITEID,
            'coursevisible' => 1, 'createdby' => 2, 'timecreated' => 1, 'timemodified' => 1]);
        foreach ($fields as $n => $field) {
            $DB->insert_record('lti_types_config', (object) ['typeid' => $id, 'name' => $field, 'value' => "value $n"]);
        }
    }

    /**
     * Moodle allows two endpoints or tool settings with the same name. They cannot be told apart, but the rest is saved.
     */
    public function test_names_used_twice_do_not_stop_a_snapshot(): void {
        global $DB;
        $this->resetAfterTest();
        $this->issuer('Campus', ['token_endpoint', 'userinfo_endpoint', 'userinfo_endpoint']);
        $this->tool('Library', ['resourcekey', 'custom', 'custom']);
        $manager = new snapshot_manager();
        $snap = $manager->capture('Now');
        $keys = array_column($manager->items((int) $snap->id), 'itemkey');
        $this->assertContains('oauth2:Campus/endpoint:token_endpoint', $keys);
        $this->assertContains('lti:Library/cfg:resourcekey', $keys);
        $this->assertNotContains('oauth2:Campus/endpoint:userinfo_endpoint', $keys);
        $this->assertNotContains('lti:Library/cfg:custom', $keys);
        $this->assertCount(2, $snap->warnings);

        // A snapshot from before the second one was added does not write the same value into both.
        $file = json_encode(['format' => 1, 'items' => [
            ['key' => 'oauth2:Campus/endpoint:userinfo_endpoint', 'value' => 'https://old.example.com', 'environmental' => true],
            ['key' => 'lti:Library/cfg:custom', 'value' => 'old', 'environmental' => true],
        ]]);
        $run = (new run_manager())->apply((int) $manager->import($file, null)->id, 0, policy::MODE_ALL, false, null, 2, false);
        $this->assertSame(0, $run->applied);
        $this->assertNotContains('https://old.example.com', $DB->get_fieldset_select('oauth2_endpoint', 'url', ''));
    }

    /**
     * Names that differ only in case or accents are the same for the index of MySQL and MariaDB.
     */
    public function test_names_that_are_the_same_for_the_database(): void {
        global $DB;
        $this->resetAfterTest();
        $this->tool('Médiathèque');
        $this->tool('mediatheque');
        $manager = new snapshot_manager();
        $snap = $manager->capture('Now');
        $tools = array_filter(array_column($manager->items((int) $snap->id), 'itemkey'), fn($key) => str_starts_with($key, 'lti:'));
        $both = $DB->get_dbfamily() === 'mysql' ? 1 : 2;
        $this->assertCount($both, $tools);
        $this->assertCount(2 - $both, $snap->warnings);

        $file = json_encode(['format' => 1, 'items' => [
            ['key' => 'cfg:local_a/Color', 'value' => '1'], ['key' => 'cfg:local_a/color', 'value' => '2'],
        ]]);
        $imported = $manager->import($file, null);
        $this->assertSame($both, (int) $imported->itemcount);
        $this->assertSame($both, $DB->count_records('tool_configkeeper_item', ['snapid' => $imported->id]));
    }

    /**
     * Files that somebody has edited by hand.
     *
     * @return array[]
     */
    public static function edited(): array {
        $item = ['key' => 'cfg:a/b', 'value' => '1'];
        $blob = ['cipher' => 'aes-256-gcm', 'iter' => 2000, 'salt' => 'eA==', 'iv' => 'eA==', 'tag' => 'eA==', 'data' => 'eA=='];
        $document = fn(array $more): array => [$more + ['format' => 1, 'items' => [$item]]];
        return [
            'version as a list' => [['format' => [1], 'items' => []]],
            'rules as a word' => [['format' => 1, 'items' => [], 'rules' => 'none']],
            'rule as a word' => [['format' => 1, 'items' => [], 'rules' => ['skip']]],
            'rule with a list as type' => [['format' => 1, 'items' => [], 'rules' => [['type' => ['skip']]]]],
            'setting as a word' => [['format' => 1, 'items' => ['cfg:a/b']]],
            'nothing as setting' => [['format' => 1, 'items' => [null]]],
            'key with a zero byte' => [['format' => 1, 'items' => [['key' => "cfg:a/b\0c", 'value' => '1']]]],
            'secrets as a word' => $document(['secrets' => 'hidden']),
            'parts of secrets as lists' => $document(['secrets' => ['salt' => ['x'], 'data' => ['x']] + $blob]),
            'secrets cut off' => $document(['secrets' => ['tag' => base64_encode(str_repeat('x', 16))] + $blob]),
            'pattern that does not work' => $document(['rules' => [['type' => 'regex', 'find' => '~broken(~']]]),
        ];
    }

    /**
     * Every one of them ends with a message, not with an error of PHP, and leaves nothing behind.
     *
     * @dataProvider edited
     * @param array $doc
     */
    public function test_files_edited_by_hand(array $doc): void {
        global $DB;
        $this->resetAfterTest();
        try {
            (new snapshot_manager())->import(json_encode($doc), 'violet-harbour-58');
            $this->fail('The file was accepted');
        } catch (file_exception $e) {
            $this->assertTrue(get_string_manager()->string_exists($e->getMessage(), 'tool_configkeeper'));
        }
        $this->assertSame(0, $DB->count_records('tool_configkeeper_snap'));
        $this->assertSame(0, $DB->count_records('tool_configkeeper_map'));
    }

    /**
     * Names in a file are shown as they are and never run as HTML.
     */
    public function test_labels_and_notes_of_a_file_stay_text(): void {
        $this->resetAfterTest();
        $name = '<img src=x onerror=alert(1)> p<0.05 & more';
        $snap = (new snapshot_manager())->import(json_encode(['format' => 1, 'items' => [],
            'meta' => ['name' => $name, 'map' => $name], 'rules' => [['type' => 'skip', 'keypattern' => $name]]]), null);
        $this->assertSame($name, $snap->name);
        $rule = (new map_repository())->rules($snap->mapid)[0];
        $this->assertSame($name, $rule->keypattern);
        $this->assertStringNotContainsString('<img', output\display::key('cfg:a/' . $name) . output\display::value($name, false));
    }

    /**
     * A long text that names the site, such as a footer, belongs to the site as a short one does.
     */
    public function test_very_long_values(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $host = parse_url($CFG->wwwroot, PHP_URL_HOST);
        $footer = str_repeat('<p>Imprint and contact, ä ö ü</p>', 30000) . "<a href=\"https://$host/help\">Help</a>";
        set_config('footer', $footer, 'local_keepertest');
        set_config('word', str_repeat('a', 300000), 'local_keepertest');
        $manager = new snapshot_manager();
        $start = microtime(true);
        $imported = $manager->import($manager->export((int) $manager->capture('Now')->id, null), null);
        $this->assertLessThan(20, microtime(true) - $start);
        $items = array_column($manager->items((int) $imported->id), null, 'itemkey');
        $this->assertSame($footer, $items['cfg:local_keepertest/footer']->value);
        $this->assertEquals(1, $items['cfg:local_keepertest/footer']->environmental);
        $this->assertEquals(0, $items['cfg:local_keepertest/word']->environmental);

        set_config('footer', 'empty', 'local_keepertest');
        (new run_manager())->apply((int) $imported->id, 0, policy::MODE_DETECTED, false, null, 2, false);
        $this->assertSame($footer, $DB->get_field('config_plugins', 'value', ['plugin' => 'local_keepertest', 'name' => 'footer']));
    }

    /**
     * Settings that config.php fixes, and settings of a plugin that is gone.
     */
    public function test_fixed_and_removed_settings(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        set_config('serverurl', 'https://old.example.com', 'local_keepertest');
        set_config('serverurl', 'https://old.example.com', 'local_removed');
        set_config('supportpage', 'https://old.example.com');
        $snapid = (int) (new snapshot_manager())->capture('Old')->id;
        foreach (['local_keepertest', null] as $plugin) {
            set_config($plugin ? 'serverurl' : 'supportpage', 'https://new.example.com', $plugin);
        }
        unset_all_config_for_plugin('local_removed');
        $run = (new run_manager())->apply($snapid, 0, policy::MODE_DETECTED, false, null, 2, false);
        $this->assertSame(2, $run->applied);

        // After the restore, config.php fixes both. Rolling back leaves them alone.
        $CFG->forced_plugin_settings['local_keepertest']['serverurl'] = 'https://fixed.example.com';
        $CFG->config_php_settings['supportpage'] = 'https://fixed.example.com';
        $rows = array_column((new run_manager())->plan($snapid, 0, policy::MODE_DETECTED), 'status', 'key');
        $this->assertSame(['locked', 'locked', 'gone'], [$rows['cfg:local_keepertest/serverurl'], $rows['cfg:core/supportpage'],
            $rows['cfg:local_removed/serverurl']]);
        $result = (new run_manager())->rollback((int) $run->id, 2, false);
        $this->assertSame([0, 2], [$result->restored, $result->conflicts]);
        $this->assertFalse($DB->record_exists('config_plugins', ['plugin' => 'local_removed']));
        unset($CFG->forced_plugin_settings['local_keepertest'], $CFG->config_php_settings['supportpage']);
        $this->assertSame(2, (new run_manager())->rollback((int) $run->id, 2, false)->restored);
    }
}
