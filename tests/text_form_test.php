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

use tool_configkeeper\form\capture_form;
use tool_configkeeper\form\map_form;

/**
 * Tests that notes and descriptions are stored as they were written. Needs a Moodle database.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_configkeeper\form\capture_form
 * @covers     \tool_configkeeper\form\map_form
 */
final class text_form_test extends \advanced_testcase {
    public function test_text_after_a_less_than_sign_is_kept(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $text = 'Before the update, only <5 users online & "mail" off';
        capture_form::mock_submit(['name' => 'Live', 'note' => $text]);
        $this->assertSame($text, (new capture_form())->get_data()->note);
        map_form::mock_submit(['name' => 'Staging to live', 'description' => $text]);
        $this->assertSame($text, (new map_form())->get_data()->description);

        // Names too. Every page escapes them.
        $name = 'Load <200 & "p<0.05"';
        capture_form::mock_submit(['name' => $name, 'environment' => 'a<b', 'note' => '']);
        $data = (new capture_form())->get_data();
        $this->assertSame([$name, 'a<b'], [$data->name, $data->environment]);
        map_form::mock_submit(['name' => $name, 'description' => '']);
        $this->assertSame($name, (new map_form())->get_data()->name);
    }
}
