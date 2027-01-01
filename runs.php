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
 * History of applied restores, with rollback.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = optional_param('id', 0, PARAM_INT);
$url = new moodle_url('/admin/tool/configkeeper/runs.php', $id ? ['id' => $id] : []);
// Known before the login is checked, so that people are back here after a new login.
$PAGE->set_url($url);
admin_externalpage_setup('tool_configkeeper_runs', '', null, $url);
$context = context_system::instance();
require_capability('tool/configkeeper:view', $context);

use tool_configkeeper\local\detector;
use tool_configkeeper\local\run_manager;
use tool_configkeeper\local\settings_reader;
use tool_configkeeper\output\display;

if ($id && optional_param('rollback', 0, PARAM_BOOL) && confirm_sesskey()) {
    require_capability('tool/configkeeper:apply', $context);
    $run = (new run_manager())->rollback($id, $USER->id);
    redirect($url, get_string('rolledback', 'tool_configkeeper', (object) ['restored' => $run->restored,
        'conflicts' => $run->conflicts]), null, $run->conflicts ? \core\output\notification::NOTIFY_WARNING
        : \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pluginname', 'tool_configkeeper'));
echo display::tabs('runs');

if ($id) {
    $run = $DB->get_record('tool_configkeeper_run', ['id' => $id], '*', MUST_EXIST);
    echo $OUTPUT->heading(get_string('runtitle', 'tool_configkeeper', $run->id), 3);
    echo html_writer::tag('p', get_string('runinfo', 'tool_configkeeper', (object) [
        'snapshot' => s($run->snapname), 'map' => s($run->mapname ?: '-'),
        'mode' => get_string('mode_' . $run->mode, 'tool_configkeeper'),
        'date' => userdate($run->timecreated), 'status' => get_string('runstatus_' . $run->status, 'tool_configkeeper'),
        'applied' => $run->applied, 'failed' => $run->failed,
    ]), ['class' => 'text-muted']);
    if ($run->status !== 'rolledback' && $run->applied && has_capability('tool/configkeeper:apply', $context)) {
        echo html_writer::tag(
            'form',
            html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $id])
            . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'rollback', 'value' => 1])
            . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()])
            . html_writer::tag('button', get_string('rollback', 'tool_configkeeper'), ['class' => 'btn btn-warning']),
            ['method' => 'post', 'action' => $url->out_omit_querystring(), 'class' => 'mb-3']
        );
    }
    $table = new html_table();
    $table->attributes['class'] = 'table table-sm';
    $table->head = [get_string('setting', 'tool_configkeeper'), get_string('before', 'tool_configkeeper'),
        get_string('after', 'tool_configkeeper'), get_string('status')];
    $policy = settings_reader::policy();
    foreach ($DB->get_records('tool_configkeeper_change', ['runid' => $id], 'itemkey') as $change) {
        $secret = $change->issecret || $policy->classify($change->itemkey, (string) $change->newvalue)[0]
            || detector::is_secret_value($change->oldvalue);
        $table->data[] = [display::key($change->itemkey), display::value($change->oldvalue, $secret),
            display::value($change->newvalue, $secret),
            get_string('changestatus_' . $change->status, 'tool_configkeeper')
                . ($change->message ? ': ' . s($change->message) : '')];
    }
    echo html_writer::table($table);
    echo html_writer::tag('p', html_writer::link(
        new moodle_url('/admin/tool/configkeeper/runs.php'),
        get_string('backtoruns', 'tool_configkeeper')
    ));
} else {
    $runs = $DB->get_records('tool_configkeeper_run', null, 'timecreated DESC, id DESC');
    if (!$runs) {
        echo $OUTPUT->notification(get_string('noruns', 'tool_configkeeper'), \core\output\notification::NOTIFY_INFO);
    } else {
        $table = new html_table();
        $table->attributes['class'] = 'table table-sm';
        $table->head = ['#', get_string('created', 'tool_configkeeper'), get_string('snapname', 'tool_configkeeper'),
            get_string('map', 'tool_configkeeper'), get_string('settingscount', 'tool_configkeeper'), get_string('status'), ''];
        foreach ($runs as $run) {
            $table->data[] = [$run->id, userdate($run->timecreated), s($run->snapname), s($run->mapname),
                $run->applied . ($run->failed ? ' (' . $run->failed . ' ' . get_string('failed', 'tool_configkeeper') . ')' : ''),
                get_string('runstatus_' . $run->status, 'tool_configkeeper'),
                html_writer::link(new moodle_url($url, ['id' => $run->id]), get_string('view'))];
        }
        echo html_writer::table($table);
    }
}
echo $OUTPUT->footer();
