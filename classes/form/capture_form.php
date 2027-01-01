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

namespace tool_configkeeper\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form to save a snapshot of this system.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class capture_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('text', 'name', get_string('snapname', 'tool_configkeeper'), ['size' => 50]);
        $mform->setType('name', PARAM_RAW_TRIMMED);
        $mform->setDefault('name', get_string('snapnamedefault', 'tool_configkeeper', userdate(time(), '%Y-%m-%d')));
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255);
        $mform->addElement('text', 'environment', get_string('environment', 'tool_configkeeper'), ['size' => 20]);
        $mform->setType('environment', PARAM_RAW_TRIMMED);
        $mform->setDefault('environment', \tool_configkeeper\local\settings_reader::environment());
        $mform->addRule('environment', get_string('maximumchars', '', 100), 'maxlength', 100);
        $mform->addHelpButton('environment', 'environment', 'tool_configkeeper');
        $mform->addElement('textarea', 'note', get_string('note', 'tool_configkeeper'), ['rows' => 2, 'cols' => 50]);
        $mform->setType('note', PARAM_RAW_TRIMMED);
        $this->add_action_buttons(false, get_string('capture', 'tool_configkeeper'));
    }
}
