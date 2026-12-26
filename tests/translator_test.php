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

use tool_configkeeper\local\translator;

/**
 * Tests for the translator.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_configkeeper\local\translator
 */
final class translator_test extends \basic_testcase {
    /**
     * A rule that replaces the address of a test site.
     *
     * @return array
     */
    private function host_rule(): array {
        return ['type' => 'replace', 'keypattern' => '*', 'findvalue' => 'staging.example.com',
            'replacevalue' => 'www.example.com'];
    }

    public function test_replace_is_case_insensitive(): void {
        $res = translator::apply('cfg:a/b', 'https://STAGING.example.com/x', [$this->host_rule()]);
        $this->assertSame('https://www.example.com/x', $res['value']);
        $this->assertSame(0, $res['rule']);
    }

    public function test_untouched_value_reports_no_rule(): void {
        $res = translator::apply('cfg:a/b', 'hello', [$this->host_rule()]);
        $this->assertSame('hello', $res['value']);
        $this->assertNull($res['rule']);
    }

    public function test_key_pattern_limits_the_rule(): void {
        $rule = $this->host_rule();
        $rule['keypattern'] = 'cfg:auth_*';
        $this->assertSame('staging.example.com', translator::apply('cfg:mod_x/u', 'staging.example.com', [$rule])['value']);
        $this->assertSame('www.example.com', translator::apply('cfg:auth_x/u', 'staging.example.com', [$rule])['value']);
    }

    public function test_rules_run_in_order(): void {
        $rules = [
            ['type' => 'replace', 'keypattern' => '*', 'findvalue' => 'a', 'replacevalue' => 'b'],
            ['type' => 'replace', 'keypattern' => '*', 'findvalue' => 'b', 'replacevalue' => 'c'],
        ];
        $this->assertSame('cc', translator::apply('cfg:x/y', 'ab', $rules)['value']);
    }

    public function test_disabled_rule_is_ignored(): void {
        $rule = $this->host_rule() + ['enabled' => 0];
        $this->assertSame('staging.example.com', translator::apply('cfg:a/b', 'staging.example.com', [$rule])['value']);
    }

    public function test_override_wins_over_replace(): void {
        $rules = [$this->host_rule(),
            ['type' => 'override', 'keypattern' => 'cfg:a/b', 'findvalue' => '', 'replacevalue' => 'fixed']];
        $res = translator::apply('cfg:a/b', 'staging.example.com', $rules);
        $this->assertSame('override', $res['action']);
        $this->assertSame('fixed', $res['value']);
    }

    public function test_override_works_without_a_snapshot_value(): void {
        $rules = [['type' => 'override', 'keypattern' => 'cfg:a/secret', 'findvalue' => '', 'replacevalue' => 's3']];
        $res = translator::apply('cfg:a/secret', null, $rules);
        $this->assertSame('s3', $res['value']);
    }

    public function test_skip_beats_everything(): void {
        $rules = [
            ['type' => 'override', 'keypattern' => 'cfg:a/b', 'findvalue' => '', 'replacevalue' => 'x'],
            ['type' => 'skip', 'keypattern' => 'cfg:a/*', 'findvalue' => '', 'replacevalue' => ''],
        ];
        $this->assertSame('skip', translator::apply('cfg:a/b', 'v', $rules)['action']);
    }

    public function test_regex_rule(): void {
        $rule = ['type' => 'regex', 'keypattern' => '*', 'findvalue' => '~https://[a-z]+\.example\.com~',
            'replacevalue' => 'https://www.example.com'];
        $res = translator::apply('cfg:a/b', 'https://test.example.com/p', [$rule]);
        $this->assertSame('https://www.example.com/p', $res['value']);
    }

    public function test_regex_keeps_serialised_values_readable(): void {
        $value = serialize(['url' => 'https://staging.example.com/a', 'n' => [1, true, 'staging.example.com']]);
        $rule = ['type' => 'regex', 'keypattern' => '*', 'findvalue' => '~\bstaging\.example\.com~',
            'replacevalue' => 'www.example.org'];
        $expected = serialize(['url' => 'https://www.example.org/a', 'n' => [1, true, 'www.example.org']]);
        $this->assertSame($expected, translator::apply('cfg:a/b', $value, [$rule])['value']);
        // This only looks serialised.
        $this->assertSame('a: www.example.org', translator::apply('cfg:a/b', 'a: staging.example.com', [$rule])['value']);
    }

    public function test_invalid_regex_changes_nothing(): void {
        $rule = ['type' => 'regex', 'keypattern' => '*', 'findvalue' => '([', 'replacevalue' => 'x'];
        $this->assertSame('v', translator::apply('cfg:a/b', 'v', [$rule])['value']);
        $this->assertFalse(translator::valid_regex('(['));
        $this->assertFalse(translator::valid_regex('abc'));
        $this->assertTrue(translator::valid_regex('~a+~i'));
    }

    public function test_reverse_swaps_replace_and_ignores_override_and_regex(): void {
        $rules = [
            $this->host_rule(),
            ['type' => 'override', 'keypattern' => '*', 'findvalue' => '', 'replacevalue' => 'x'],
            ['type' => 'regex', 'keypattern' => '*', 'findvalue' => '~www~', 'replacevalue' => 'zzz'],
        ];
        $res = translator::apply('cfg:a/b', 'https://www.example.com', $rules, true);
        $this->assertSame('keep', $res['action']);
        $this->assertSame('https://staging.example.com', $res['value']);
    }

    public function test_serialised_values_keep_valid_lengths(): void {
        $value = serialize(['url' => 'https://staging.example.com/a', 'n' => 5]);
        $out = translator::replace_text('staging.example.com', 'live.example.org', $value);
        $this->assertSame(serialize(['url' => 'https://live.example.org/a', 'n' => 5]), $out);
    }

    public function test_serialised_objects_are_left_alone(): void {
        $value = serialize(new \ArrayObject(['staging.example.com']));
        $this->assertSame($value, translator::replace_text('staging.example.com', 'x', $value));
    }

    public function test_json_with_escaped_slashes(): void {
        $value = json_encode(['u' => 'https://staging.example.com/p']);
        $this->assertStringContainsString('https:\/\/staging.example.com\/p', $value);
        $out = translator::replace_text('https://staging.example.com', 'https://www.example.com', $value);
        $this->assertSame('https://www.example.com/p', json_decode($out, true)['u']);
    }

    public function test_empty_find_does_nothing(): void {
        $rule = ['type' => 'replace', 'keypattern' => '*', 'findvalue' => '', 'replacevalue' => 'x'];
        $this->assertSame('v', translator::apply('cfg:a/b', 'v', [$rule])['value']);
    }

    public function test_rules_may_be_objects(): void {
        $rule = (object) $this->host_rule();
        $this->assertSame('www.example.com', translator::apply('cfg:a/b', 'staging.example.com', [$rule])['value']);
    }
}
