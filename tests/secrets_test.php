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
 * Passwords and keys do not get into pages, files or lists, and a missing one does not destroy what is there.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_configkeeper\local\snapshot_manager
 * @covers     \tool_configkeeper\local\run_manager
 * @covers     \tool_configkeeper\local\planner
 * @covers     \tool_configkeeper\local\translator
 * @covers     \tool_configkeeper\local\detector
 */
final class secrets_test extends \advanced_testcase {
    /**
     * Imports settings from a file.
     *
     * @param string[] $settings value by key
     * @return int snapshot id
     */
    private function import(array $settings): int {
        $items = array_map(
            fn(string $key, string $value): array => ['key' => $key, 'value' => $value, 'environmental' => true],
            array_keys($settings),
            $settings
        );
        return (int) (new snapshot_manager())->import(json_encode(['format' => 1, 'items' => $items]), null, 'File')->id;
    }

    /**
     * Values that are secret whatever the name of the setting is.
     *
     * @return array[]
     */
    public static function values(): array {
        return [
            'private key' => ["-----BEGIN RSA PRIVATE KEY-----\nMIIEtulip77\n-----END RSA PRIVATE KEY-----", 'MIIEtulip77'],
            'key after a certificate' => [
                "-----BEGIN CERTIFICATE-----\nMIID\n-----END CERTIFICATE-----\n-----BEGIN PRIVATE KEY-----\nMIIEtulip77\n",
                'MIIEtulip77',
            ],
            'password in an address' => ['https://moodle:tulip77@solr.example.com:8983/core', 'tulip77'],
            'password without a user' => ['redis://:tulip77@10.0.0.5:6379', 'tulip77'],
        ];
    }

    /**
     * A secret that only the value gives away stays out of the database, of files and of the list of changes.
     *
     * @dataProvider values
     * @param string $value
     * @param string $part what nobody may read
     */
    public function test_secret_recognised_by_its_value(string $value, string $part): void {
        global $DB;
        $this->resetAfterTest();
        set_config('connection', $value, 'local_keepertest');
        $manager = new snapshot_manager();
        $snap = $manager->capture('Now');
        $stored = json_encode($DB->get_records('tool_configkeeper_item', ['snapid' => $snap->id]));
        $this->assertStringNotContainsString($part, $stored);
        $this->assertStringNotContainsString($part, $manager->export((int) $snap->id, null));

        // The setting of this site has the secret, the one in the file has none.
        $DB->delete_records('config_log');
        $snapid = $this->import(['cfg:local_keepertest/connection' => 'https://plain.example.com']);
        $rows = array_column((new run_manager())->plan($snapid, 0, policy::MODE_ALL), null, 'key');
        $this->assertTrue($rows['cfg:local_keepertest/connection']['issecret'], 'The plan shows the value of today');
        (new run_manager())->apply($snapid, 0, policy::MODE_ALL, false, null, 2, false);
        foreach (['tool_configkeeper_change', 'config_log'] as $table) {
            $this->assertStringNotContainsString($part, json_encode($DB->get_records($table)), $table);
        }
    }

    /**
     * Ordinary values are not hidden.
     */
    public function test_ordinary_addresses_are_shown(): void {
        foreach (
            ['https://example.com:8443/a@b', 'https://example.com:80?mail=a@b.org', 'mail@example.com',
                'https://moodle@example.com',
                "-----BEGIN CERTIFICATE-----\nMIID\n-----END CERTIFICATE-----", "-----BEGIN PUBLIC KEY-----\nMIIB"] as $value
        ) {
            $this->assertFalse((new policy())->classify('cfg:local_keepertest/connection', $value)[0], $value);
        }
    }

    /**
     * A rule whose secret was left out of the file does not overwrite the password of this site with nothing.
     */
    public function test_rule_without_its_secret_writes_nothing(): void {
        $this->resetAfterTest();
        set_config('dbpass', 'tulip77', 'enrol_database');
        set_config('note', 'call 1234', 'enrol_database');
        $repo = new map_repository();
        $mapid = $repo->save_map((object) ['name' => 'Map']);
        $repo->save_rule((object) ['mapid' => $mapid, 'ruletype' => 'override', 'keypattern' => 'cfg:enrol_database/dbpass',
            'replacevalue' => 'rose88', 'issecret' => 1]);
        $repo->save_rule((object) ['mapid' => $mapid, 'ruletype' => 'replace', 'keypattern' => 'cfg:enrol_database/note',
            'findvalue' => '1234', 'replacevalue' => '5678', 'issecret' => 1]);
        $manager = new snapshot_manager();
        $file = $manager->export((int) $manager->capture('Here')->id, null, $mapid);
        $this->assertStringNotContainsString('rose88', $file);

        $imported = $manager->import($file, null);
        $runner = new run_manager();
        $rows = array_column($runner->plan((int) $imported->id, $imported->mapid, policy::MODE_ALL), 'status', 'key');
        $this->assertSame('nosecret', $rows['cfg:enrol_database/dbpass']);
        $this->assertSame('nosecret', $rows['cfg:enrol_database/note']);
        $runner->apply((int) $imported->id, $imported->mapid, policy::MODE_ALL, false, null, 2, false);
        $this->assertSame('tulip77', get_config('enrol_database', 'dbpass'));
        $this->assertSame('call 1234', get_config('enrol_database', 'note'));
    }

    /**
     * The key of the site was replaced, so that stored secrets cannot be opened any more.
     */
    public function test_secrets_that_cannot_be_opened_are_missing(): void {
        global $DB;
        $this->resetAfterTest();
        set_config('dbpass', 'tulip77', 'enrol_database');
        $snap = (new snapshot_manager())->capture('Before');
        $DB->set_field('tool_configkeeper_item', 'value', 'sodium:damaged', ['snapid' => $snap->id, 'issecret' => 1]);
        set_config('dbpass', 'rose88', 'enrol_database');
        $rows = array_column((new run_manager())->plan((int) $snap->id, 0, policy::MODE_ALL), 'status', 'key');
        $this->assertSame('nosecret', $rows['cfg:enrol_database/dbpass']);
        (new run_manager())->apply((int) $snap->id, 0, policy::MODE_ALL, false, null, 2, false);
        $this->assertSame('rose88', get_config('enrol_database', 'dbpass'));
    }

    /**
     * Logs and messages name what was done, not the values.
     */
    public function test_events_have_no_values(): void {
        $this->resetAfterTest();
        set_config('dbpass', 'tulip77', 'enrol_database');
        $sink = $this->redirectEvents();
        $manager = new snapshot_manager();
        $snap = $manager->capture('Before');
        $manager->import($manager->export((int) $snap->id, 'violet-harbour-58'), 'violet-harbour-58');
        set_config('dbpass', 'rose88', 'enrol_database');
        $run = (new run_manager())->apply((int) $snap->id, 0, policy::MODE_ALL, false, null, 2, false);
        (new run_manager())->rollback((int) $run->id, 2, false);
        $names = [];
        foreach ($sink->get_events() as $event) {
            if ($event->component === 'tool_configkeeper') {
                $names[] = $event->action;
                $text = json_encode($event->get_data()) . $event->get_description() . $event->get_name() . $event->get_url();
                $this->assertDoesNotMatchRegularExpression('~tulip77|rose88|violet~', $text);
            }
        }
        $this->assertSame(['created', 'exported', 'created', 'applied', 'rolledback'], str_replace('imported', 'created', $names));
    }
}
