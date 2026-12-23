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
use tool_configkeeper\local\snapshot_file;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/array_target.php');

/**
 * The whole migration story, in memory: save on live, copy staging over it, import the file, restore.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_configkeeper\local\planner
 * @covers     \tool_configkeeper\local\snapshot_file
 */
final class migration_workflow_test extends \basic_testcase {
    /**
     * Applies every change of a plan to the target, the way run_manager does.
     *
     * @param array $rows plan rows
     * @param array_target $target the system
     */
    private function apply(array $rows, array_target $target): void {
        foreach ($rows as $row) {
            if ($row['status'] === planner::CHANGE) {
                $target->set($row['key'], $row['target']);
            }
        }
    }

    public function test_live_is_restored_after_staging_was_copied_over_it(): void {
        $live = [
            'cfg:core/sitename' => 'Live school',
            'cfg:core/version' => '2024100700',
            'cfg:auth_oidc/endpoint' => 'https://login.live.example.com/auth',
            'cfg:auth_oidc/clientsecret' => 'LIVE-SECRET',
            'cfg:mod_lti/toolurl' => 'https://lti.live.example.com/launch',
            'cfg:local_x/mode' => 'strict',
            'oauth2:Microsoft/baseurl' => 'https://graph.live.example.com',
        ];
        // 1. On live, before the copy: save a file with a passphrase.
        $items = [];
        foreach ($live as $key => $value) {
            [$sensitive, $env] = (new policy())->classify($key, $value);
            $items[] = (object) ['itemkey' => $key, 'value' => $value, 'sensitive' => $sensitive ? 1 : 0,
                'environmental' => $env ? 1 : 0];
        }
        $json = snapshot_file::build(['environment' => 'live'], $items, [], 'pw', 2000);

        // 2. Staging gets copied over live, and has newer versions plus one new setting.
        $copied = new array_target([
            'cfg:core/sitename' => 'Staging school',
            'cfg:core/version' => '2025010100',
            'cfg:auth_oidc/endpoint' => 'https://login.staging.example.com/auth',
            'cfg:auth_oidc/clientsecret' => 'STAGING-SECRET',
            'cfg:mod_lti/toolurl' => 'https://lti.staging.example.com/launch',
            'cfg:local_x/mode' => 'relaxed',
            'oauth2:Microsoft/baseurl' => 'https://graph.staging.example.com',
            'cfg:auth_oidc/newendpoint' => 'https://new.staging.example.com',
        ]);

        // 3. Import and restore.
        $parsed = snapshot_file::parse($json, 'pw');
        $rows = planner::plan($parsed['items'], $copied, [], new policy(), policy::MODE_DETECTED);
        $this->apply($rows, $copied);

        $this->assertSame('https://login.live.example.com/auth', $copied->get('cfg:auth_oidc/endpoint'));
        $this->assertSame('LIVE-SECRET', $copied->get('cfg:auth_oidc/clientsecret'));
        $this->assertSame('https://lti.live.example.com/launch', $copied->get('cfg:mod_lti/toolurl'));
        $this->assertSame('https://graph.live.example.com', $copied->get('oauth2:Microsoft/baseurl'));
        $this->assertSame('2025010100', $copied->get('cfg:core/version'), 'the upgraded version stays');
        $this->assertSame('Staging school', $copied->get('cfg:core/sitename'), 'ordinary options stay');
        $this->assertSame('relaxed', $copied->get('cfg:local_x/mode'));
        $this->assertSame('https://new.staging.example.com', $copied->get('cfg:auth_oidc/newendpoint'), 'new settings stay');
    }

    public function test_a_second_plan_finds_nothing_left_to_do(): void {
        $items = [(object) ['id' => 1, 'itemkey' => 'cfg:a/url', 'value' => 'https://live.example.com', 'sensitive' => 0,
            'environmental' => 1]];
        $target = new array_target(['cfg:a/url' => 'https://staging.example.com']);
        $this->apply(planner::plan($items, $target, [], new policy(), policy::MODE_DETECTED), $target);
        $again = planner::summary(planner::plan($items, $target, [], new policy(), policy::MODE_DETECTED));
        $this->assertSame(0, $again['change']);
        $this->assertSame(1, $again['same']);
    }

    public function test_staging_snapshot_can_be_pushed_to_live_with_a_map_and_back_with_the_reverse(): void {
        $staging = [(object) ['id' => 1, 'itemkey' => 'cfg:a/url', 'value' => 'https://staging.example.com/x', 'sensitive' => 0,
            'environmental' => 1]];
        $rules = [['type' => 'replace', 'keypattern' => '*', 'findvalue' => 'staging.example.com',
            'replacevalue' => 'www.example.com']];
        $live = new array_target(['cfg:a/url' => 'https://other.example.com/x']);
        $rows = planner::plan($staging, $live, $rules, new policy(), policy::MODE_DETECTED);
        $this->assertSame('https://www.example.com/x', $rows[0]['target']);

        $livesnap = [(object) ['id' => 1, 'itemkey' => 'cfg:a/url', 'value' => 'https://www.example.com/x', 'sensitive' => 0,
            'environmental' => 1]];
        $back = planner::plan(
            $livesnap,
            new array_target(['cfg:a/url' => 'zzz']),
            $rules,
            new policy(),
            policy::MODE_DETECTED,
            true
        );
        $this->assertSame('https://staging.example.com/x', $back[0]['target']);
    }
}
