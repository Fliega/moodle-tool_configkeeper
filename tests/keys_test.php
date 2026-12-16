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

use tool_configkeeper\local\keys;

/**
 * Tests for keys and patterns.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_configkeeper\local\keys
 */
final class keys_test extends \basic_testcase {
    public function test_make_and_parse_round_trip(): void {
        $key = keys::make('cfg', 'auth_oidc', 'clientsecret');
        $this->assertSame('cfg:auth_oidc/clientsecret', $key);
        $this->assertSame(['cfg', 'auth_oidc', 'clientsecret'], keys::parse($key));
    }

    public function test_scope_may_contain_slashes(): void {
        $this->assertSame(['lti', 'Tool A/B', 'baseurl'], keys::parse('lti:Tool A/B/baseurl'));
    }

    public function test_invalid_key_is_rejected(): void {
        try {
            keys::parse('nonsense');
            $this->fail('expected an exception');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('nonsense', $e->getMessage());
        }
    }

    public function test_wildcards(): void {
        $this->assertTrue(keys::matches('cfg:auth_*', 'cfg:auth_oidc/endpoint'));
        $this->assertTrue(keys::matches('cfg:*/*url*', 'cfg:mod_lti/toolurl'));
        $this->assertTrue(keys::matches('CFG:CORE/WWWROOT', 'cfg:core/wwwroot'));
        $this->assertFalse(keys::matches('cfg:core/*', 'cfg:auth_oidc/x'));
    }

    public function test_pattern_characters_are_literal(): void {
        $this->assertFalse(keys::matches('cfg:core/a.c', 'cfg:core/abc'));
        $this->assertTrue(keys::matches('cfg:core/a.c', 'cfg:core/a.c'));
    }

    public function test_patterns_from_text_drops_blanks_and_comments(): void {
        $text = "# header\n\ncfg:a/*\n  cfg:b/c  \r\n#x\n";
        $this->assertSame(['cfg:a/*', 'cfg:b/c'], keys::patterns_from_text($text));
    }

    public function test_matches_any(): void {
        $this->assertTrue(keys::matches_any(['x', 'cfg:a/*'], 'cfg:a/b'));
        $this->assertFalse(keys::matches_any([], 'cfg:a/b'));
    }
}
