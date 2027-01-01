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
 * The restore plan: what would change, and the button that does it.
 *
 * Viewing this page changes nothing. It is the dry run.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = required_param('id', PARAM_INT);
$mapid = optional_param('mapid', 0, PARAM_INT);
$mode = optional_param('mode', \tool_configkeeper\local\settings_reader::default_mode(), PARAM_ALPHA);
$reverse = optional_param('reverse', 0, PARAM_BOOL);
$url = new moodle_url('/admin/tool/configkeeper/plan.php', ['id' => $id, 'mapid' => $mapid, 'mode' => $mode,
    'reverse' => $reverse]);
// Known before the login is checked, so that people are back here after a new login.
$PAGE->set_url($url);
admin_externalpage_setup('tool_configkeeper_dashboard', '', null, $url);
$context = context_system::instance();
require_capability('tool/configkeeper:apply', $context);

use tool_configkeeper\local\map_repository;
use tool_configkeeper\local\planner;
use tool_configkeeper\local\policy;
use tool_configkeeper\local\run_manager;
use tool_configkeeper\output\display;

$snap = $DB->get_record('tool_configkeeper_snap', ['id' => $id], '*', MUST_EXIST);
if (!in_array($mode, [policy::MODE_DETECTED, policy::MODE_LISTED, policy::MODE_ALL], true)) {
    $mode = policy::MODE_DETECTED;
}
$runner = new run_manager();

if (optional_param('apply', 0, PARAM_BOOL) && confirm_sesskey()) {
    // Each box has the id of the setting and a fingerprint of the two values that were shown.
    $seen = [];
    foreach (optional_param_array('ids', [], PARAM_ALPHANUMEXT) as $box) {
        [$itemid, $fingerprint] = explode('-', $box . '-');
        $seen[(int) $itemid] = $fingerprint;
    }
    $key = $SESSION->tool_configkeeper_key ?? '';
    $run = $runner->apply($id, $mapid, $mode, (bool) $reverse, array_keys($seen), $USER->id, true, $seen, $key);
    redirect(
        new moodle_url('/admin/tool/configkeeper/runs.php', ['id' => $run->id]),
        get_string('applied', 'tool_configkeeper', (object) ['applied' => $run->applied, 'failed' => $run->failed]),
        null,
        $run->failed ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_SUCCESS
    );
}

$rows = $runner->plan($id, $mapid, $mode, (bool) $reverse);
$summary = planner::summary($rows);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('plantitle', 'tool_configkeeper', s($snap->name)));
echo display::tabs('dashboard');
echo $OUTPUT->notification(get_string('plannote', 'tool_configkeeper'), \core\output\notification::NOTIFY_INFO);

// Options.
$maps = [0 => get_string('nomap', 'tool_configkeeper')];
foreach ((new map_repository())->all() as $map) {
    $maps[$map->id] = s($map->name);
}
$modes = [];
foreach ([policy::MODE_DETECTED, policy::MODE_LISTED, policy::MODE_ALL] as $m) {
    $modes[$m] = get_string('mode_' . $m, 'tool_configkeeper');
}
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out_omit_querystring(), 'class' => 'row g-2 mb-3']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $id]);
echo html_writer::div(html_writer::label(get_string('map', 'tool_configkeeper'), 'mapid')
    . html_writer::select($maps, 'mapid', $mapid, false, ['id' => 'mapid', 'class' => 'form-select']), 'col-md-3');
echo html_writer::div(html_writer::label(get_string('restoremode', 'tool_configkeeper'), 'mode')
    . html_writer::select($modes, 'mode', $mode, false, ['id' => 'mode', 'class' => 'form-select']), 'col-md-5');
$backwards = get_string('reversemap', 'tool_configkeeper');
echo html_writer::div(html_writer::checkbox('reverse', 1, (bool) $reverse, $backwards, ['class' => 'me-1'])
    . html_writer::tag('button', get_string('update'), ['class' => 'btn btn-secondary ms-2']), 'col-md-4 align-self-end');
echo html_writer::end_tag('form');

// Summary.
$badges = [];
foreach (planner::statuses() as $status) {
    if ($summary[$status]) {
        $badges[] = display::status($status) . ' ' . $summary[$status];
    }
}
echo html_writer::tag('p', implode(' &nbsp; ', $badges));

$changes = array_filter($rows, fn($r) => $r['status'] === planner::CHANGE);
if ($changes) {
    $SESSION->tool_configkeeper_key ??= random_string(32);
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out_omit_querystring()]);
    $hidden = ['id' => $id, 'mapid' => $mapid, 'mode' => $mode, 'reverse' => $reverse, 'sesskey' => sesskey(), 'apply' => 1];
    foreach ($hidden as $k => $v) {
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $k, 'value' => $v]);
    }
    $table = new html_table();
    $table->attributes['class'] = 'table table-sm';
    $table->head = ['', get_string('setting', 'tool_configkeeper'), get_string('currentvalue', 'tool_configkeeper'),
        get_string('afterrestore', 'tool_configkeeper')];
    foreach ($changes as $row) {
        $table->data[] = [
            html_writer::empty_tag('input', ['type' => 'checkbox', 'name' => 'ids[]',
                'value' => $row['id'] . '-' . run_manager::fingerprint($row, $SESSION->tool_configkeeper_key),
                'checked' => 'checked', 'aria-label' => $row['key']]),
            display::key($row['key']), display::value($row['current'], $row['issecret']),
            display::value($row['target'], $row['issecret']),
        ];
    }
    echo html_writer::table($table);
    echo html_writer::tag(
        'button',
        get_string('applychanges', 'tool_configkeeper', count($changes)),
        ['class' => 'btn btn-primary', 'type' => 'submit']
    );
    echo html_writer::end_tag('form');
} else {
    echo $OUTPUT->notification(get_string('nochanges', 'tool_configkeeper'), \core\output\notification::NOTIFY_SUCCESS);
}

// Everything that will not be written, grouped so it can be checked.
foreach (
    [planner::LOCKED, planner::GONE, planner::NOSECRET, planner::SKIPPED, planner::EXCLUDED, planner::DENIED,
        planner::OUTOFSCOPE, planner::SAME] as $status
) {
    $group = array_filter($rows, fn($r) => $r['status'] === $status);
    if (!$group) {
        continue;
    }
    $list = '';
    foreach ($group as $row) {
        $list .= html_writer::tag('li', display::key($row['key']) . ' ' . display::value($row['current'], $row['issecret']));
    }
    echo html_writer::tag(
        'details',
        html_writer::tag('summary', display::status($status) . ' ' . count($group) . ' - '
        . get_string('statushelp_' . $status, 'tool_configkeeper')) . html_writer::tag('ul', $list, ['class' => 'small']),
        ['class' => 'mt-2']
    );
}
echo $OUTPUT->footer();
