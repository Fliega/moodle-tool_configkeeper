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

/**
 * Tests for the correction of stored data by the upgrade. Needs a Moodle database.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::tool_configkeeper_correct_history
 */
final class upgrade_test extends \advanced_testcase {
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->dirroot . '/admin/tool/configkeeper/db/upgrade.php');
        require_once($CFG->dirroot . '/mod/lti/locallib.php');
        parent::setUpBeforeClass();
    }

    /**
     * Adds a run with one change.
     *
     * @param string $runstatus status of the run
     * @param string $status status of the change
     * @param string $key the setting
     * @param string $old value before
     * @param string $new value after
     * @return int id of the run
     */
    private function add_run(string $runstatus, string $status, string $key, string $old, string $new): int {
        global $DB;
        $runid = $DB->insert_record('tool_configkeeper_run', (object) ['status' => $runstatus, 'timecreated' => time()]);
        $DB->insert_record('tool_configkeeper_change', (object) ['runid' => $runid, 'itemkey' => $key,
            'oldvalue' => $old, 'newvalue' => $new, 'status' => $status]);
        return $runid;
    }

    public function test_status_of_runs(): void {
        global $DB;
        $this->resetAfterTest();
        $expected = [
            $this->add_run('rolledback', 'conflict', 'cfg:a/b', '1', '2') => 'partial',
            $this->add_run('rolledback', 'rolledback', 'cfg:a/b', '1', '2') => 'rolledback',
            $this->add_run('applied', 'applied', 'cfg:a/b', '1', '2') => 'applied',
        ];
        tool_configkeeper_correct_history();
        tool_configkeeper_correct_history();
        $this->assertEquals($expected, $DB->get_records_menu('tool_configkeeper_run', null, 'id', 'id, status'));
    }

    public function test_domain_of_external_tools(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $state = (object) ['state' => LTI_TOOL_STATE_CONFIGURED, 'course' => SITEID];
        $ids = [];
        foreach (['Restored', 'Chosen', 'Untouched'] as $name) {
            $ids[$name] = lti_add_type($state, (object) ['lti_typename' => $name, 'lti_toolurl' => 'https://live.example.org/x']);
        }
        $domains = ['Restored' => 'staging.example.net', 'Chosen' => 'chosen.example', 'Untouched' => 'staging.example.net'];
        foreach ($domains as $name => $domain) {
            $DB->set_field('lti_types', 'tooldomain', $domain, ['id' => $ids[$name]]);
        }
        foreach (['Restored', 'Chosen'] as $name) {
            $old = 'https://staging.example.net/x';
            $this->add_run('applied', 'applied', "lti:{$name}/baseurl", $old, 'https://live.example.org/x');
        }
        tool_configkeeper_correct_history();
        tool_configkeeper_correct_history();
        $domains['Restored'] = 'live.example.org';
        foreach ($domains as $name => $domain) {
            $this->assertSame($domain, $DB->get_field('lti_types', 'tooldomain', ['id' => $ids[$name]]), $name);
        }
    }
}
