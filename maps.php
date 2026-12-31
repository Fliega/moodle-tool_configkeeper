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
 * Maps and their rules.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = optional_param('id', 0, PARAM_INT);
$url = new moodle_url('/admin/tool/configkeeper/maps.php', $id ? ['id' => $id] : []);
admin_externalpage_setup('tool_configkeeper_maps', '', null, $url);
$context = context_system::instance();
require_capability('tool/configkeeper:view', $context);
$canedit = has_capability('tool/configkeeper:capture', $context);

use tool_configkeeper\form\map_form;
use tool_configkeeper\local\map_repository;
use tool_configkeeper\output\display;

$repo = new map_repository();
$listurl = new moodle_url('/admin/tool/configkeeper/maps.php');

$deletemap = optional_param('deletemap', 0, PARAM_INT);
$deleterule = optional_param('deleterule', 0, PARAM_INT);
if ($canedit && ($deletemap || $deleterule)) {
    require_sesskey();
    if ($deletemap && !optional_param('confirm', 0, PARAM_BOOL)) {
        $map = $DB->get_record('tool_configkeeper_map', ['id' => $deletemap], '*', MUST_EXIST);
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string('confirmdeletemap', 'tool_configkeeper', s($map->name)),
            new moodle_url($listurl, ['deletemap' => $deletemap, 'confirm' => 1, 'sesskey' => sesskey()]),
            new moodle_url($listurl, ['id' => $deletemap])
        );
        echo $OUTPUT->footer();
        exit;
    }
    if ($deletemap) {
        $repo->delete_map($deletemap);
        redirect($listurl, get_string('deleted'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $repo->delete_rule($deleterule);
    redirect($url, get_string('deleted'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$form = new map_form($listurl);
if ($canedit && ($data = $form->get_data())) {
    $newid = $repo->save_map($data);
    redirect(
        new moodle_url($listurl, ['id' => $newid]),
        get_string('saved', 'tool_configkeeper'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pluginname', 'tool_configkeeper'));
echo display::tabs('maps');

if ($id) {
    $map = $DB->get_record('tool_configkeeper_map', ['id' => $id], '*', MUST_EXIST);
    echo $OUTPUT->heading(s($map->name), 3);
    echo html_writer::tag('p', s($map->description), ['class' => 'text-muted']);
    $table = new html_table();
    $table->attributes['class'] = 'table table-sm';
    $table->head = ['#', get_string('ruletype', 'tool_configkeeper'), get_string('keypattern', 'tool_configkeeper'),
        get_string('findvalue', 'tool_configkeeper'), get_string('replacevalue', 'tool_configkeeper'), ''];
    foreach ($repo->rules($id) as $n => $rule) {
        $actions = '';
        if ($canedit) {
            $actions = html_writer::link(
                new moodle_url('/admin/tool/configkeeper/rule.php', ['mapid' => $id, 'id' => $rule->id]),
                get_string('edit')
            ) . ' · ' . html_writer::link(new moodle_url($url, ['deleterule' => $rule->id,
                'sesskey' => sesskey()]), get_string('delete'));
        }
        $type = get_string('ruletype_' . $rule->type, 'tool_configkeeper');
        $table->data[] = [$n + 1, $rule->enabled ? $type : html_writer::tag('s', $type),
            html_writer::tag('code', s($rule->keypattern)),
            html_writer::tag('code', s($rule->findvalue)), display::value($rule->replacevalue, (bool) $rule->issecret), $actions];
    }
    echo html_writer::table($table);
    if ($canedit) {
        echo html_writer::tag('p', html_writer::link(
            new moodle_url('/admin/tool/configkeeper/rule.php', ['mapid' => $id]),
            get_string('addrule', 'tool_configkeeper'),
            ['class' => 'btn btn-primary']
        ) . ' '
            . html_writer::link(
                new moodle_url($url, ['deletemap' => $id, 'sesskey' => sesskey()]),
                get_string('deletemap', 'tool_configkeeper'),
                ['class' => 'btn btn-outline-danger ms-2']
            ), ['class' => 'mt-3']);
    }
    echo html_writer::tag('p', html_writer::link($listurl, get_string('backtomaps', 'tool_configkeeper')));
} else {
    echo html_writer::tag('p', get_string('mapsintro', 'tool_configkeeper'), ['class' => 'lead']);
    $maps = $repo->all();
    if ($maps) {
        $table = new html_table();
        $table->attributes['class'] = 'table table-sm';
        $table->head = [get_string('mapname', 'tool_configkeeper'), get_string('description'),
            get_string('rulecount', 'tool_configkeeper')];
        foreach ($maps as $map) {
            $table->data[] = [html_writer::link(new moodle_url($listurl, ['id' => $map->id]), s($map->name)), s($map->description),
                $DB->count_records('tool_configkeeper_rule', ['mapid' => $map->id])];
        }
        echo html_writer::table($table);
    } else {
        echo $OUTPUT->notification(get_string('nomaps', 'tool_configkeeper'), \core\output\notification::NOTIFY_INFO);
    }
    if ($canedit) {
        echo $OUTPUT->heading(get_string('addmap', 'tool_configkeeper'), 4);
        $form->display();
    }
}
echo $OUTPUT->footer();
