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

use tool_configkeeper\adapter\config_adapter;
use tool_configkeeper\adapter\lti_adapter;
use tool_configkeeper\adapter\oauth2_adapter;

/**
 * Tests for the database adapters. Needs a Moodle database.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_configkeeper\adapter\config_adapter
 * @covers     \tool_configkeeper\adapter\lti_adapter
 * @covers     \tool_configkeeper\adapter\oauth2_adapter
 */
final class adapters_test extends \advanced_testcase {
    public function test_config_adapter_reads_and_writes_core_and_plugin_settings(): void {
        $this->resetAfterTest();
        $adapter = new config_adapter();
        set_config('testsetting', 'a');
        set_config('testsetting', 'b', 'auth_testplugin');
        $this->assertSame('a', $adapter->get('core', 'testsetting'));
        $this->assertSame('b', $adapter->get('auth_testplugin', 'testsetting'));
        $adapter->set('core', 'testsetting', 'c');
        $adapter->set('auth_testplugin', 'testsetting', 'd');
        $this->assertSame('c', get_config('core', 'testsetting'));
        $this->assertSame('d', get_config('auth_testplugin', 'testsetting'));
        $this->assertNull($adapter->get('auth_testplugin', 'nothere'));
    }

    public function test_config_adapter_detects_settings_fixed_in_config_php(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->forced_plugin_settings = ['auth_testplugin' => ['fixed' => 'x']];
        $adapter = new config_adapter();
        $this->assertTrue($adapter->is_locked('auth_testplugin', 'fixed'));
        $this->assertFalse($adapter->is_locked('auth_testplugin', 'free'));
    }

    public function test_config_adapter_collects_keys(): void {
        $this->resetAfterTest();
        set_config('testsetting', 'b', 'auth_testplugin');
        $all = iterator_to_array((new config_adapter())->collect());
        $this->assertSame('b', $all['cfg:auth_testplugin/testsetting']);
    }

    public function test_oauth2_adapter_matches_issuers_by_name(): void {
        global $DB;
        $this->resetAfterTest();
        $now = time();
        $issuerid = $DB->insert_record('oauth2_issuer', (object) ['name' => 'Staging SSO', 'baseurl' => 'https://a.example.com',
            'clientid' => 'abc', 'clientsecret' => 'def', 'image' => '', 'enabled' => 1, 'showonloginpage' => 0,
            'basicauth' => 0, 'timecreated' => $now, 'timemodified' => $now, 'usermodified' => 0, 'sortorder' => 0,
            'servicetype' => '', 'loginparams' => '', 'loginparamsoffline' => '', 'alloweddomains' => '',
            'loginscopes' => '', 'loginscopesoffline' => '']);
        $DB->insert_record('oauth2_endpoint', (object) ['issuerid' => $issuerid, 'name' => 'token_endpoint',
            'url' => 'https://a.example.com/token', 'timecreated' => $now, 'timemodified' => $now, 'usermodified' => 0]);
        $adapter = new oauth2_adapter();
        $all = iterator_to_array($adapter->collect());
        $this->assertSame('https://a.example.com', $all['oauth2:Staging SSO/baseurl']);
        $this->assertSame('https://a.example.com/token', $all['oauth2:Staging SSO/endpoint:token_endpoint']);
        $adapter->set('Staging SSO', 'baseurl', 'https://live.example.com');
        $adapter->set('Staging SSO', 'endpoint:token_endpoint', 'https://live.example.com/token');
        $this->assertSame('https://live.example.com', $adapter->get('Staging SSO', 'baseurl'));
        $this->assertSame('https://live.example.com/token', $adapter->get('Staging SSO', 'endpoint:token_endpoint'));
    }

    public function test_lti_adapter_moves_the_domain_with_the_address(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->dirroot . '/mod/lti/locallib.php');
        $state = (object) ['state' => LTI_TOOL_STATE_CONFIGURED, 'course' => SITEID];
        $id = lti_add_type($state, (object) ['lti_typename' => 'Library', 'lti_toolurl' => 'https://a.example.org/x']);
        $adapter = new lti_adapter();
        $adapter->set('Library', 'baseurl', 'https://b.example.net/x');
        $this->assertSame('https://b.example.net/x', $adapter->get('Library', 'baseurl'));
        $this->assertSame('b.example.net', $DB->get_field('lti_types', 'tooldomain', ['id' => $id]));
        $this->assertSame((string) $id, lti_get_tool_by_url_match('https://b.example.net/x', SITEID)->id);

        // A domain that somebody chose stays.
        $DB->set_field('lti_types', 'tooldomain', 'chosen.example', ['id' => $id]);
        $adapter->set('Library', 'baseurl', 'https://c.example.net/x');
        $this->assertSame('chosen.example', $DB->get_field('lti_types', 'tooldomain', ['id' => $id]));
    }

    public function test_lti_adapter_without_the_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $manager = $DB->get_manager();
        $manager->rename_table(new \xmldb_table('lti_types'), 'lti_types_away');
        try {
            $adapter = new lti_adapter();
            $this->assertSame([], iterator_to_array($adapter->collect()));
            $this->assertNull($adapter->get('Library', 'baseurl'));
        } finally {
            $manager->rename_table(new \xmldb_table('lti_types_away'), 'lti_types');
        }
    }

    public function test_config_adapter_respects_preventexecpath(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->preventexecpath = false;
        $this->assertFalse((new config_adapter())->is_locked('antivirus_clamav', 'pathtoclam'));
        $CFG->preventexecpath = true;
        $adapter = new config_adapter();
        foreach (['pathtodot', 'aspellpath', 'pathtogs', 'pathtopython'] as $name) {
            $this->assertTrue($adapter->is_locked('core', $name), $name);
        }
        $this->assertTrue($adapter->is_locked('antivirus_clamav', 'pathtoclam'));
        $this->assertTrue($adapter->is_locked('filter_tex', 'pathlatex'));
        $this->assertFalse($adapter->is_locked('auth_testplugin', 'serverurl'));
    }

    public function test_config_adapter_wants_the_exact_name(): void {
        $this->resetAfterTest();
        set_config('testsetting', 'a');
        set_config('testsetting', 'b', 'auth_testplugin');
        $adapter = new config_adapter();
        foreach (['testsetting ', 'TestSetting', "tests\u{00e9}tting"] as $name) {
            $this->assertNull($adapter->get('core', $name), $name);
            $this->assertNull($adapter->get('auth_testplugin', $name), $name);
        }
        $this->assertNull($adapter->get('auth_testplugin ', 'testsetting'));
    }
}
