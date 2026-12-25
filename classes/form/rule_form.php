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

use tool_configkeeper\local\translator;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form to add or edit a rule of a map.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rule_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'mapid');
        $mform->setType('mapid', PARAM_INT);

        $types = [];
        foreach (translator::types() as $type) {
            $types[$type] = get_string('ruletype_' . $type, 'tool_configkeeper');
        }
        $mform->addElement('select', 'ruletype', get_string('ruletype', 'tool_configkeeper'), $types);
        $mform->addHelpButton('ruletype', 'ruletype', 'tool_configkeeper');

        $mform->addElement('text', 'keypattern', get_string('keypattern', 'tool_configkeeper'), ['size' => 50]);
        $mform->setType('keypattern', PARAM_RAW_TRIMMED);
        $mform->setDefault('keypattern', '*');
        $mform->addRule('keypattern', get_string('maximumchars', '', 255), 'maxlength', 255);
        $mform->addHelpButton('keypattern', 'keypattern', 'tool_configkeeper');

        $mform->addElement('text', 'findvalue', get_string('findvalue', 'tool_configkeeper'), ['size' => 50]);
        $mform->setType('findvalue', PARAM_RAW);
        $mform->hideIf('findvalue', 'ruletype', 'in', [translator::OVERRIDE, translator::SKIP]);
        $mform->addHelpButton('findvalue', 'findvalue', 'tool_configkeeper');

        $mform->addElement('text', 'replacevalue', get_string('replacevalue', 'tool_configkeeper'), ['size' => 50]);
        $mform->setType('replacevalue', PARAM_RAW);
        $mform->hideIf('replacevalue', 'ruletype', 'eq', translator::SKIP);
        if ($this->has_secret()) {
            $mform->addElement('static', 'secretkept', '', get_string('rulesecretkept', 'tool_configkeeper'));
        }

        $mform->addElement('advcheckbox', 'issecret', get_string('rulesensitive', 'tool_configkeeper'));
        $mform->addHelpButton('issecret', 'rulesensitive', 'tool_configkeeper');
        $mform->hideIf('issecret', 'ruletype', 'eq', translator::SKIP);

        $mform->addElement('advcheckbox', 'enabled', get_string('enabled', 'tool_configkeeper'));
        $mform->setDefault('enabled', 1);
        $this->add_action_buttons(true);
    }

    /**
     * Does the rule being edited already have a secret value?
     *
     * @return bool
     */
    private function has_secret(): bool {
        $rule = $this->_customdata['rule'] ?? null;
        return $rule && $rule->issecret && $rule->replacevalue !== '';
    }

    /**
     * Fills the form with the rule being edited. A secret value is never sent to the browser.
     *
     * @param int $mapid map id
     */
    public function set_rule(int $mapid): void {
        $rule = $this->_customdata['rule'] ?? null;
        if (!$rule) {
            $this->set_data(['mapid' => $mapid]);
            return;
        }
        $this->set_data(['id' => $rule->id, 'mapid' => $mapid, 'ruletype' => $rule->type, 'keypattern' => $rule->keypattern,
            'findvalue' => $rule->findvalue, 'replacevalue' => $rule->issecret ? '' : $rule->replacevalue,
            'issecret' => $rule->issecret, 'enabled' => $rule->enabled]);
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $type = $data['ruletype'];
        if (in_array($type, [translator::REPLACE, translator::REGEX], true) && trim($data['findvalue']) === '') {
            $errors['findvalue'] = get_string('required');
        }
        if ($type === translator::REGEX && trim($data['findvalue']) !== '' && !translator::valid_regex($data['findvalue'])) {
            $errors['findvalue'] = get_string('error_badregex', 'tool_configkeeper');
        }
        $kept = $this->has_secret() && !empty($data['issecret']);
        if ($type === translator::OVERRIDE && $data['replacevalue'] === '' && !$kept) {
            $errors['replacevalue'] = get_string('required');
        }
        if (trim($data['keypattern']) === '') {
            $errors['keypattern'] = get_string('required');
        }
        return $errors;
    }
}
