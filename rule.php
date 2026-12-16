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

/**
 * Add or edit a rule of a map.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$mapid = required_param('mapid', PARAM_INT);
$id = optional_param('id', 0, PARAM_INT);
$url = new moodle_url('/admin/tool/configkeeper/rule.php', ['mapid' => $mapid, 'id' => $id]);
admin_externalpage_setup('tool_configkeeper_maps', '', null, $url);
require_capability('tool/configkeeper:capture', context_system::instance());

use tool_configkeeper\form\rule_form;
use tool_configkeeper\local\map_repository;

$DB->get_record('tool_configkeeper_map', ['id' => $mapid], '*', MUST_EXIST);
$repo = new map_repository();
$back = new moodle_url('/admin/tool/configkeeper/maps.php', ['id' => $mapid]);

$form = new rule_form($url);
if ($form->is_cancelled()) {
    redirect($back);
}
if ($data = $form->get_data()) {
    $repo->save_rule($data);
    redirect($back, get_string('saved', 'tool_configkeeper'), null, \core\output\notification::NOTIFY_SUCCESS);
}
if ($id) {
    foreach ($repo->rules($mapid) as $rule) {
        if ((int) $rule->id === $id) {
            $form->set_data(['id' => $id, 'mapid' => $mapid, 'ruletype' => $rule->type, 'keypattern' => $rule->keypattern,
                'findvalue' => $rule->findvalue, 'replacevalue' => $rule->replacevalue, 'sensitive' => $rule->sensitive,
                'enabled' => $rule->enabled]);
        }
    }
} else {
    $form->set_data(['mapid' => $mapid]);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string($id ? 'editrule' : 'addrule', 'tool_configkeeper'));
$form->display();
echo $OUTPUT->footer();
