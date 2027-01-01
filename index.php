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
 * Dashboard: capture, import, and the list of snapshots.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('tool_configkeeper_dashboard');
$context = context_system::instance();
require_capability('tool/configkeeper:view', $context);
$cancapture = has_capability('tool/configkeeper:capture', $context);

use tool_configkeeper\form\capture_form;
use tool_configkeeper\form\import_form;
use tool_configkeeper\local\file_exception;
use tool_configkeeper\local\settings_reader;
use tool_configkeeper\local\snapshot_manager;
use tool_configkeeper\output\display;

$url = new moodle_url('/admin/tool/configkeeper/index.php');
$manager = new snapshot_manager();

$delete = optional_param('delete', 0, PARAM_INT);
if ($delete && $cancapture) {
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        $manager->delete($delete);
        redirect($url, get_string('deleted'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('confirmdelete', 'tool_configkeeper'),
        new moodle_url($url, ['delete' => $delete, 'confirm' => 1, 'sesskey' => sesskey()]),
        $url
    );
    echo $OUTPUT->footer();
    exit;
}

$captureform = new capture_form($url);
$importform = new import_form($url);
if ($cancapture && ($data = $captureform->get_data())) {
    $snap = $manager->capture($data->name, $data->environment, $data->note, $USER->id);
    if ($snap->warnings) {
        \core\notification::warning(get_string('leftout', 'tool_configkeeper')
            . html_writer::alist(array_map('s', array_slice($snap->warnings, 0, 20))));
    }
    $message = get_string('captured', 'tool_configkeeper', $snap->itemcount);
    redirect(
        new moodle_url('/admin/tool/configkeeper/snapshot.php', ['id' => $snap->id]),
        $message,
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}
if ($cancapture && ($data = $importform->get_data())) {
    try {
        $snap = $manager->import(
            $importform->get_file_content('snapfile'),
            $data->passphrase !== '' ? $data->passphrase : null,
            $data->name ?? '',
            $USER->id
        );
        $message = get_string('imported', 'tool_configkeeper', $snap->itemcount);
        if ($snap->locked) {
            $message .= ' ' . get_string('importlocked', 'tool_configkeeper');
        }
        redirect(
            new moodle_url('/admin/tool/configkeeper/snapshot.php', ['id' => $snap->id]),
            $message,
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    } catch (file_exception $e) {
        $problem = get_string($e->getMessage(), 'tool_configkeeper');
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('pluginname', 'tool_configkeeper'));
echo display::tabs('dashboard');
if (!empty($problem)) {
    echo $OUTPUT->notification($problem, \core\output\notification::NOTIFY_ERROR);
}
echo html_writer::tag('p', get_string('dashboardintro', 'tool_configkeeper'), ['class' => 'lead']);

$latest = $manager->latest();
$env = settings_reader::environment();
echo html_writer::tag(
    'div',
    html_writer::tag('strong', get_string('thissystem', 'tool_configkeeper')) . ': ' . s($CFG->wwwroot)
    . ($env !== '' ? ' (' . s($env) . ')' : '') . ' · Moodle ' . s($CFG->release),
    ['class' => 'alert alert-info']
);
if ($latest && $latest->wwwroot !== '' && rtrim($latest->wwwroot, '/') !== rtrim($CFG->wwwroot, '/')) {
    echo $OUTPUT->notification(
        get_string(
            'differentsystem',
            'tool_configkeeper',
            (object) ['snapshot' => s($latest->name), 'wwwroot' => s($latest->wwwroot)]
        ),
        \core\output\notification::NOTIFY_WARNING
    );
}

if ($cancapture) {
    echo html_writer::start_div('row');
    echo html_writer::div($OUTPUT->heading(get_string('capturetitle', 'tool_configkeeper'), 3)
        . html_writer::tag('p', get_string('capturehelp', 'tool_configkeeper'), ['class' => 'text-muted'])
        . $captureform->render(), 'col-lg-6');
    echo html_writer::div($OUTPUT->heading(get_string('importtitle', 'tool_configkeeper'), 3)
        . html_writer::tag('p', get_string('importhelp', 'tool_configkeeper'), ['class' => 'text-muted'])
        . $importform->render(), 'col-lg-6');
    echo html_writer::end_div();
}

echo $OUTPUT->heading(get_string('snapshots', 'tool_configkeeper'), 3, 'mt-5');
$snaps = $DB->get_records('tool_configkeeper_snap', null, 'timecreated DESC, id DESC');
if (!$snaps) {
    echo $OUTPUT->notification(get_string('nosnapshots', 'tool_configkeeper'), \core\output\notification::NOTIFY_INFO);
} else {
    $table = new html_table();
    $table->head = [get_string('snapname', 'tool_configkeeper'), get_string('environment', 'tool_configkeeper'),
        get_string('wwwroot', 'tool_configkeeper'), 'Moodle', get_string('settingscount', 'tool_configkeeper'),
        get_string('source', 'tool_configkeeper'), get_string('created', 'tool_configkeeper'), ''];
    $table->attributes['class'] = 'table table-sm';
    foreach ($snaps as $snap) {
        $links = [html_writer::link(
            new moodle_url('/admin/tool/configkeeper/snapshot.php', ['id' => $snap->id]),
            get_string('view')
        )];
        if (has_capability('tool/configkeeper:apply', $context)) {
            $links[] = html_writer::link(
                new moodle_url('/admin/tool/configkeeper/plan.php', ['id' => $snap->id]),
                get_string('planrestore', 'tool_configkeeper')
            );
        }
        if ($cancapture) {
            $links[] = html_writer::link(new moodle_url($url, ['delete' => $snap->id]), get_string('delete'));
        }
        $table->data[] = [
            html_writer::link(
                new moodle_url('/admin/tool/configkeeper/snapshot.php', ['id' => $snap->id]),
                s($snap->name)
            ),
            s($snap->environment), s($snap->wwwroot), s($snap->moodlerelease), $snap->itemcount,
            get_string('source_' . $snap->source, 'tool_configkeeper'), userdate($snap->timecreated),
            implode(' · ', $links),
        ];
    }
    echo html_writer::table($table);
}
echo $OUTPUT->footer();
