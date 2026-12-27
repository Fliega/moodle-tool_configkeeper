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

use tool_configkeeper\local\detector;

/**
 * Tests for the detector.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_configkeeper\local\detector
 */
final class detector_test extends \basic_testcase {
    public function test_secret_names(): void {
        foreach (
            ['clientsecret', 'apikey', 'smtppass', 'password', 'accesstoken', 'privatekey', 'bind_pw', 'dbpass',
                'pass', 'messageinbound_hostpass', 'airnotifieraccesskey'] as $name
        ) {
            $this->assertTrue(detector::is_secret_name($name), $name);
        }
    }

    public function test_policy_like_names_are_not_secrets(): void {
        foreach (
            ['minpasswordlength', 'passwordpolicy', 'tokenlifetime', 'passwordreuselimit', 'forgottenpassword',
                'gradepass', 'proxybypass', 'passthrough', 'pwa'] as $name
        ) {
            $this->assertFalse(detector::is_secret_name($name), $name);
        }
    }

    public function test_values_that_look_environmental(): void {
        foreach (
            ['https://staging.example.com/x', 'ldap://ldap.local:389', 'a@b.org', '10.0.0.5', '10.0.0.5:8080',
                'mail.example.org', 'cdn.example.org/path'] as $value
        ) {
            $this->assertTrue(detector::value_looks_environmental($value), $value);
        }
    }

    public function test_values_that_do_not(): void {
        foreach (['', '1', 'yes', 'Moodle', 'style.css', 'index.php', 'a long sentence. With dots. inside', '0,1,2'] as $value) {
            $this->assertFalse(detector::value_looks_environmental($value), $value);
        }
    }

    public function test_own_host_inside_text_counts(): void {
        $this->assertTrue(detector::value_looks_environmental('Visit staging.example.com today', ['staging.example.com']));
        $this->assertFalse(detector::value_looks_environmental('Visit us today', ['staging.example.com']));
    }

    public function test_classify_by_name_and_value(): void {
        $this->assertSame([true, true], detector::classify('clientsecret', 'abc'));
        $this->assertSame([false, true], detector::classify('serverurl', 'x'));
        $this->assertSame([false, true], detector::classify('anything', 'https://a.example.com'));
        $this->assertSame([false, false], detector::classify('sitename', 'My school'));
    }

    public function test_what_belongs_to_a_secret_is_environmental_too(): void {
        foreach (
            ['cfg:resourcekey', 'cfg:publickey', 'recaptchapublickey', 'kid', 'lti_13_kid', 'user', 'username', 'dbuser', 'dbname',
                'dbport', 'bind_dn', 'server_username', 'kafka_sasl_username', 's3key', 'access_key_id'] as $name
        ) {
            $this->assertSame([false, true], detector::classify($name, 'x'), $name);
        }
        foreach (['fielduser', 'remoteuserfield', 'localuserfield', 'iosappid', 'removeuser', 'showuser', 'kidsmode'] as $name) {
            $this->assertSame([false, false], detector::classify($name, 'x'), $name);
        }
    }

    public function test_the_address_of_a_token_service_is_not_a_secret(): void {
        $this->assertSame([false, true], detector::classify('endpoint:token_endpoint', 'https://login.example.com/token'));
    }
}
