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
 * Form to import an export file.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class import_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement(
            'filepicker',
            'snapfile',
            get_string('exportfile', 'tool_configkeeper'),
            null,
            ['accepted_types' => ['.json']]
        );
        $mform->addRule('snapfile', null, 'required', null, 'client');
        $mform->addElement('passwordunmask', 'passphrase', get_string('passphrase', 'tool_configkeeper'));
        $mform->setType('passphrase', PARAM_RAW);
        $mform->addHelpButton('passphrase', 'passphraseimport', 'tool_configkeeper');
        $mform->addElement('text', 'name', get_string('snapname', 'tool_configkeeper'), ['size' => 50]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255);
        $mform->addHelpButton('name', 'importname', 'tool_configkeeper');
        $this->add_action_buttons(false, get_string('import', 'tool_configkeeper'));
    }
}
