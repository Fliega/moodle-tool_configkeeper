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

use tool_configkeeper\local\policy;

/**
 * Tests for the policy.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_configkeeper\local\policy
 */
final class policy_test extends \basic_testcase {
    public function test_built_in_denials(): void {
        $policy = new policy();
        foreach (
            ['cfg:core/version', 'cfg:mod_forum/version', 'cfg:core/release', 'cfg:core/siteidentifier',
                'cfg:core/themerev', 'cfg:tool_x/lastrun_time', 'cfg:core/siteadmins', 'cfg:core/siteguest',
                'cfg:core/guestroleid', 'cfg:core/notloggedinroleid', 'cfg:core/defaultuserroleid',
                'cfg:core/defaultfrontpageroleid', 'cfg:core/preventexecpath',
                'cfg:core/allcomponenthash', 'cfg:theme_boost/themerev'] as $key
        ) {
            $this->assertSame('denied', $policy->denial($key), $key);
        }
        $this->assertNull($policy->denial('cfg:core/sitename'));
    }

    public function test_admin_exclude_list(): void {
        $policy = new policy([], ['cfg:auth_x/*']);
        $this->assertSame('excluded', $policy->denial('cfg:auth_x/url'));
    }

    public function test_classify_adds_extra_secret_patterns(): void {
        $policy = new policy([], [], ['cfg:local_x/license']);
        $this->assertSame([true, true], $policy->classify('cfg:local_x/license', 'abc'));
        $this->assertSame([false, false], $policy->classify('cfg:local_x/other', 'abc'));
    }

    public function test_classify_include_forces_environmental(): void {
        $policy = new policy(['cfg:local_x/mode']);
        $this->assertSame([false, true], $policy->classify('cfg:local_x/mode', 'live'));
    }

    public function test_scope_modes(): void {
        $policy = new policy(['cfg:local_x/mode']);
        $this->assertTrue($policy->in_scope(policy::MODE_DETECTED, 'cfg:a/b', true));
        $this->assertFalse($policy->in_scope(policy::MODE_DETECTED, 'cfg:a/b', false));
        $this->assertTrue($policy->in_scope(policy::MODE_DETECTED, 'cfg:local_x/mode', false));
        $this->assertFalse($policy->in_scope(policy::MODE_LISTED, 'cfg:a/b', true));
        $this->assertTrue($policy->in_scope(policy::MODE_LISTED, 'cfg:local_x/mode', false));
        $this->assertTrue($policy->in_scope(policy::MODE_ALL, 'cfg:a/b', false));
    }
}
