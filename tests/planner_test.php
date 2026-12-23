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

use tool_configkeeper\fixtures\array_target;
use tool_configkeeper\local\planner;
use tool_configkeeper\local\policy;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/array_target.php');

/**
 * Tests for the planner.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_configkeeper\local\planner
 */
final class planner_test extends \basic_testcase {
    /**
     * An item of a snapshot.
     *
     * @param int $id
     * @param string $key
     * @param string|null $value
     * @param bool $sensitive
     * @param bool $env Whether the value belongs to one environment.
     * @return \stdClass
     */
    private function item(int $id, string $key, ?string $value, bool $sensitive = false, bool $env = true): \stdClass {
        return (object) ['id' => $id, 'itemkey' => $key, 'value' => $value, 'sensitive' => $sensitive ? 1 : 0,
            'environmental' => $env ? 1 : 0];
    }

    /**
     * Statuses of a plan by key.
     *
     * @param array $rows
     * @return array
     */
    private function statuses(array $rows): array {
        $out = [];
        foreach ($rows as $row) {
            $out[$row['key']] = $row['status'];
        }
        return $out;
    }

    public function test_restores_a_value_that_was_overwritten(): void {
        $items = [$this->item(1, 'cfg:auth_oidc/endpoint', 'https://live.example.com/auth')];
        $target = new array_target(['cfg:auth_oidc/endpoint' => 'https://staging.example.com/auth']);
        $rows = planner::plan($items, $target, [], new policy(), policy::MODE_DETECTED);
        $this->assertSame('change', $rows[0]['status']);
        $this->assertSame('https://live.example.com/auth', $rows[0]['target']);
        $this->assertSame('https://staging.example.com/auth', $rows[0]['current']);
    }

    public function test_same_value_needs_no_change(): void {
        $items = [$this->item(1, 'cfg:a/url', 'https://x.example.com')];
        $rows = planner::plan(
            $items,
            new array_target(['cfg:a/url' => 'https://x.example.com']),
            [],
            new policy(),
            policy::MODE_DETECTED
        );
        $this->assertSame('same', $rows[0]['status']);
    }

    public function test_new_settings_are_never_touched(): void {
        $items = [$this->item(1, 'cfg:a/url', 'https://x.example.com')];
        $target = new array_target(['cfg:a/url' => 'https://y.example.com', 'cfg:a/brandnew' => 'https://new.example.com']);
        $rows = planner::plan($items, $target, [], new policy(), policy::MODE_ALL);
        $this->assertCount(1, $rows);
    }

    public function test_setting_that_disappeared_is_reported(): void {
        $rows = planner::plan(
            [$this->item(1, 'cfg:old/url', 'https://x.example.com')],
            new array_target([]),
            [],
            new policy(),
            policy::MODE_DETECTED
        );
        $this->assertSame('gone', $rows[0]['status']);
    }

    public function test_locked_setting_is_reported_not_written(): void {
        $items = [$this->item(1, 'cfg:a/url', 'https://x.example.com')];
        $target = new array_target(['cfg:a/url' => 'https://y.example.com'], ['cfg:a/url']);
        $this->assertSame('locked', planner::plan($items, $target, [], new policy(), policy::MODE_DETECTED)[0]['status']);
    }

    public function test_version_is_denied_even_in_all_mode(): void {
        $items = [$this->item(1, 'cfg:mod_forum/version', '2020', false, false)];
        $target = new array_target(['cfg:mod_forum/version' => '2026']);
        $this->assertSame('denied', planner::plan($items, $target, [], new policy(), policy::MODE_ALL)[0]['status']);
    }

    public function test_detected_mode_leaves_ordinary_settings_alone(): void {
        $items = [$this->item(1, 'cfg:core/sitename', 'Old name', false, false)];
        $target = new array_target(['cfg:core/sitename' => 'New name']);
        $this->assertSame('outofscope', planner::plan($items, $target, [], new policy(), policy::MODE_DETECTED)[0]['status']);
        $this->assertSame('change', planner::plan($items, $target, [], new policy(), policy::MODE_ALL)[0]['status']);
    }

    public function test_redacted_secret_cannot_be_restored(): void {
        $items = [$this->item(1, 'cfg:a/clientsecret', null, true)];
        $target = new array_target(['cfg:a/clientsecret' => 'abc']);
        $this->assertSame('nosecret', planner::plan($items, $target, [], new policy(), policy::MODE_DETECTED)[0]['status']);
    }

    public function test_override_supplies_a_missing_secret(): void {
        $items = [$this->item(1, 'cfg:a/clientsecret', null, true)];
        $rules = [['type' => 'override', 'keypattern' => 'cfg:a/clientsecret', 'findvalue' => '', 'replacevalue' => 'new']];
        $rows = planner::plan(
            $items,
            new array_target(['cfg:a/clientsecret' => 'abc']),
            $rules,
            new policy(),
            policy::MODE_LISTED
        );
        $this->assertSame('change', $rows[0]['status']);
        $this->assertSame('new', $rows[0]['target']);
    }

    public function test_map_translates_the_target_value(): void {
        $items = [$this->item(1, 'cfg:a/url', 'https://staging.example.com/api')];
        $rules = [['type' => 'replace', 'keypattern' => '*', 'findvalue' => 'staging.example.com',
            'replacevalue' => 'www.example.com']];
        $rows = planner::plan(
            $items,
            new array_target(['cfg:a/url' => 'https://test.example.com/api']),
            $rules,
            new policy(),
            policy::MODE_DETECTED
        );
        $this->assertSame('https://www.example.com/api', $rows[0]['target']);
        $this->assertSame(0, $rows[0]['rule']);
    }

    public function test_skip_rule(): void {
        $items = [$this->item(1, 'cfg:a/url', 'https://x.example.com')];
        $rules = [['type' => 'skip', 'keypattern' => 'cfg:a/*', 'findvalue' => '', 'replacevalue' => '']];
        $rows = planner::plan($items, new array_target(['cfg:a/url' => 'other']), $rules, new policy(), policy::MODE_ALL);
        $this->assertSame('skipped', $rows[0]['status']);
    }

    public function test_rows_are_sorted_changes_first(): void {
        $items = [
            $this->item(1, 'cfg:b/url', 'https://same.example.com'),
            $this->item(2, 'cfg:a/url', 'https://a.example.com'),
            $this->item(3, 'cfg:c/url', 'https://c.example.com'),
        ];
        $target = new array_target(['cfg:b/url' => 'https://same.example.com', 'cfg:a/url' => 'x', 'cfg:c/url' => 'y']);
        $rows = planner::plan($items, $target, [], new policy(), policy::MODE_DETECTED);
        $this->assertSame(['cfg:a/url', 'cfg:c/url', 'cfg:b/url'], array_column($rows, 'key'));
    }

    public function test_summary_counts_every_status(): void {
        $items = [$this->item(1, 'cfg:a/url', 'https://a.example.com'), $this->item(2, 'cfg:core/version', '1', false, false)];
        $rows = planner::plan(
            $items,
            new array_target(['cfg:a/url' => 'x', 'cfg:core/version' => '2']),
            [],
            new policy(),
            policy::MODE_DETECTED
        );
        $sum = planner::summary($rows);
        $this->assertSame(1, $sum['change']);
        $this->assertSame(1, $sum['denied']);
        $this->assertSame(0, $sum['locked']);
    }

    public function test_statuses_helper_is_used_for_ordering(): void {
        $rows = planner::plan(
            [$this->item(1, 'cfg:a/url', 'https://a.example.com')],
            new array_target([]),
            [],
            new policy(),
            policy::MODE_DETECTED
        );
        $this->assertSame(['cfg:a/url' => 'gone'], $this->statuses($rows));
    }

    public function test_known_secret_is_hidden_whatever_the_snapshot_says(): void {
        $items = [$this->item(1, 'cfg:core/smtppass', 'x', false, false)];
        $rows = planner::plan($items, new array_target(['cfg:core/smtppass' => 'real']), [], new policy(), policy::MODE_ALL);
        $this->assertSame('change', $rows[0]['status']);
        $this->assertTrue($rows[0]['sensitive']);
    }

    public function test_value_from_a_secret_rule_is_hidden(): void {
        $items = [$this->item(1, 'cfg:a/colour', 'blue of A', false, false)];
        $target = new array_target(['cfg:a/colour' => 'red']);
        $override = ['type' => 'override', 'keypattern' => 'cfg:a/colour', 'findvalue' => '', 'replacevalue' => 'HIDDEN'];
        $rows = planner::plan($items, $target, [$override + ['sensitive' => 1]], new policy(), policy::MODE_ALL);
        $this->assertTrue($rows[0]['sensitive']);
        $rows = planner::plan($items, $target, [$override], new policy(), policy::MODE_ALL);
        $this->assertFalse($rows[0]['sensitive']);

        // The secret rule is not the last one that changes the value.
        $rules = [
            ['type' => 'replace', 'keypattern' => '*', 'findvalue' => 'blue', 'replacevalue' => 'HIDDEN', 'sensitive' => 1],
            ['type' => 'replace', 'keypattern' => '*', 'findvalue' => 'of A', 'replacevalue' => 'of B', 'sensitive' => 0],
        ];
        $rows = planner::plan($items, $target, $rules, new policy(), policy::MODE_ALL);
        $this->assertSame('HIDDEN of B', $rows[0]['target']);
        $this->assertTrue($rows[0]['sensitive']);
    }
}
