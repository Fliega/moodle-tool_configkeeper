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
use tool_configkeeper\local\snapshot_file;

/**
 * Tests for the export file.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_configkeeper\local\snapshot_file
 */
final class snapshot_file_test extends \basic_testcase {
    /**
     * Items of a snapshot, one of them secret.
     *
     * @return array
     */
    private function items(): array {
        return [
            (object) ['itemkey' => 'cfg:auth_x/url', 'value' => 'https://live.example.com', 'issecret' => 0, 'environmental' => 1],
            (object) ['itemkey' => 'cfg:auth_x/clientsecret', 'value' => 'S3CRET', 'issecret' => 1, 'environmental' => 1],
        ];
    }

    /**
     * Rules of a map, one of them secret.
     *
     * @return array
     */
    private function rules(): array {
        return [
            (object) ['type' => 'replace', 'keypattern' => '*', 'findvalue' => 'a.com', 'replacevalue' => 'b.com',
                'issecret' => 0, 'enabled' => 1],
            (object) ['type' => 'override', 'keypattern' => 'cfg:x/key', 'findvalue' => '', 'replacevalue' => 'KEY',
                'issecret' => 1, 'enabled' => 1],
        ];
    }

    public function test_round_trip_with_passphrase(): void {
        $json = snapshot_file::build(['environment' => 'live'], $this->items(), $this->rules(), 'pw', 2000);
        $parsed = snapshot_file::parse($json, 'pw');
        $this->assertSame('live', $parsed['meta']['environment']);
        $this->assertSame('https://live.example.com', $parsed['items'][0]->value);
        $this->assertSame('S3CRET', $parsed['items'][1]->value);
        $this->assertSame('KEY', $parsed['rules'][1]->replacevalue);
        $this->assertFalse($parsed['locked']);
    }

    public function test_file_does_not_contain_secrets_in_clear(): void {
        $json = snapshot_file::build([], $this->items(), $this->rules(), 'pw', 2000);
        $this->assertStringNotContainsString('S3CRET', $json);
        $this->assertStringNotContainsString('KEY"', $json);
        $this->assertStringContainsString('https://live.example.com', $json);
    }

    public function test_keys_in_the_file_stay_the_same(): void {
        $doc = json_decode(snapshot_file::build([], $this->items(), $this->rules(), null), true);
        $this->assertSame([false, true], array_column($doc['items'], 'sensitive'));
        $this->assertSame([false, true], array_column($doc['rules'], 'sensitive'));
    }

    public function test_without_passphrase_secrets_are_left_out(): void {
        $json = snapshot_file::build([], $this->items(), $this->rules(), null);
        $this->assertStringNotContainsString('S3CRET', $json);
        $this->assertStringNotContainsString('"secrets"', $json);
        $parsed = snapshot_file::parse($json, null);
        $this->assertNull($parsed['items'][1]->value);
        $this->assertSame(1, $parsed['items'][1]->issecret);
        $this->assertSame('', $parsed['rules'][1]->replacevalue);
    }

    public function test_locked_file_without_passphrase_still_reads(): void {
        $json = snapshot_file::build([], $this->items(), [], 'pw', 2000);
        $parsed = snapshot_file::parse($json, null);
        $this->assertTrue($parsed['locked']);
        $this->assertNull($parsed['items'][1]->value);
        $this->assertSame('https://live.example.com', $parsed['items'][0]->value);
    }

    public function test_wrong_passphrase(): void {
        $json = snapshot_file::build([], $this->items(), [], 'pw', 2000);
        try {
            snapshot_file::parse($json, 'nope');
            $this->fail('expected an exception');
        } catch (file_exception $e) {
            $this->assertSame('error_wrongpassphrase', $e->getMessage());
        }
    }

    public function test_garbage_is_refused(): void {
        foreach (['', 'not json', '{"a":1}', '{"format":2,"items":[]}', '{"format":1,"items":[{"key":"bad"}]}'] as $text) {
            try {
                snapshot_file::parse($text, null);
                $this->fail('expected an exception for ' . $text);
            } catch (file_exception $e) {
                $this->assertStringContainsString('error_', $e->getMessage());
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString('Not a valid key', $e->getMessage());
            }
        }
    }

    public function test_unknown_rule_type_is_refused(): void {
        $json = json_encode(['format' => 1, 'items' => [], 'rules' => [['type' => 'drop table']]]);
        try {
            snapshot_file::parse($json, null);
            $this->fail('expected an exception');
        } catch (file_exception $e) {
            $this->assertSame('error_notafile', $e->getMessage());
        }
    }

    /**
     * Files that cannot be stored are refused before anything is saved.
     *
     * @dataProvider unusable_files
     * @param array $doc content of the file
     */
    public function test_unusable_content_is_refused(array $doc): void {
        $this->expectException(file_exception::class);
        $this->expectExceptionMessage('error_notafile');
        snapshot_file::parse(json_encode(['format' => 1] + $doc), null);
    }

    /**
     * Files with content that does not fit.
     *
     * @return array[]
     */
    public static function unusable_files(): array {
        return [
            'the same setting twice' => [['items' => [['key' => 'cfg:a/b', 'value' => '1'], ['key' => 'cfg:a/b', 'value' => '2']]]],
            'a key that is too long' => [['items' => [['key' => 'cfg:a/' . str_repeat('b', 250), 'value' => '1']]]],
            'a list as value' => [['items' => [['key' => 'cfg:a/b', 'value' => ['1']]]]],
            'a pattern that is too long' => [[
                'items' => [], 'rules' => [['type' => 'skip', 'keypattern' => str_repeat('b', 256)]],
            ]],
        ];
    }

    public function test_lists_in_the_description_are_ignored(): void {
        $json = json_encode(['format' => 1, 'meta' => ['name' => ['x'], 'note' => 'y'], 'items' => []]);
        $this->assertSame(['note' => 'y'], snapshot_file::parse($json, null)['meta']);
    }

    public function test_relative_paths_belong_to_the_folder_of_the_user(): void {
        $this->assertSame('/home/ada/live.json', snapshot_file::absolute_path('live.json', '/home/ada'));
        $this->assertSame('/home/ada/../live.json', snapshot_file::absolute_path('../live.json', '/home/ada'));
        foreach (['/secure/live.json', 'C:\\secure\\live.json', 'c:/live.json', 'php://stdout'] as $file) {
            $this->assertSame($file, snapshot_file::absolute_path($file, '/home/ada'));
        }
    }

    public function test_written_file_is_private(): void {
        $file = tempnam(sys_get_temp_dir(), 'keeper');
        unlink($file);
        snapshot_file::write($file, '{}');
        $this->assertSame('{}', file_get_contents($file));
        $this->assertSame(0600, fileperms($file) & 0777);
        unlink($file);
        $thrown = '';
        try {
            snapshot_file::write($file . '/missing/live.json', '{}');
        } catch (file_exception $e) {
            $thrown = $e->getMessage();
        }
        $this->assertSame('error_notwritten', $thrown);
    }
}
