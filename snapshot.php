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
 * One snapshot: its settings, and the export form.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

$id = required_param('id', PARAM_INT);
$show = optional_param('show', 'env', PARAM_ALPHA);
$search = optional_param('q', '', PARAM_RAW_TRIMMED);
$url = new moodle_url('/admin/tool/configkeeper/snapshot.php', ['id' => $id]);
// Known before the login is checked, so that people are back here after a new login.
$PAGE->set_url($url);
admin_externalpage_setup('tool_configkeeper_dashboard', '', null, $url);
$context = context_system::instance();
require_capability('tool/configkeeper:view', $context);

use tool_configkeeper\form\export_form;
use tool_configkeeper\local\snapshot_manager;
use tool_configkeeper\output\display;

$snap = $DB->get_record('tool_configkeeper_snap', ['id' => $id], '*', MUST_EXIST);
$manager = new snapshot_manager();

$exportform = new export_form($url, null, 'post');
$exportform->set_data(['id' => $id]);
if (has_capability('tool/configkeeper:capture', $context) && ($data = $exportform->get_data())) {
    $content = $manager->export($id, $data->passphrase !== '' ? $data->passphrase : null, (int) $data->mapid);
    $name = clean_filename('configkeeper-' . ($snap->environment ?: 'snapshot') . '-' . date('Ymd-His', $snap->timecreated)
        . '.json');
    send_file($content, $name, 0, 0, true, true, 'application/json');
}

echo $OUTPUT->header();
echo $OUTPUT->heading(s($snap->name));
echo display::tabs('dashboard');
echo html_writer::tag('p', get_string('snapinfo', 'tool_configkeeper', (object) [
    'environment' => s($snap->environment ?: '-'), 'wwwroot' => s($snap->wwwroot ?: '-'),
    'release' => s($snap->moodlerelease ?: '-'),
    'count' => $snap->itemcount, 'date' => userdate($snap->timecreated),
]), ['class' => 'text-muted']);
if (has_capability('tool/configkeeper:apply', $context)) {
    echo html_writer::tag('p', html_writer::link(
        new moodle_url('/admin/tool/configkeeper/plan.php', ['id' => $id]),
        get_string('planrestore', 'tool_configkeeper'),
        ['class' => 'btn btn-primary']
    ));
}

$items = $manager->items($id);
$counts = ['all' => count($items), 'env' => 0, 'secret' => 0];
foreach ($items as $item) {
    $counts['env'] += $item->environmental ? 1 : 0;
    $counts['secret'] += $item->issecret ? 1 : 0;
}
$filters = [];
foreach (['env', 'secret', 'all'] as $f) {
    $label = get_string('show_' . $f, 'tool_configkeeper') . ' (' . $counts[$f] . ')';
    $filters[] = $f === $show ? html_writer::tag('strong', $label)
        : html_writer::link(new moodle_url($url, ['show' => $f, 'q' => $search]), $label);
}
echo html_writer::tag('p', implode(' · ', $filters));
echo html_writer::tag('form', html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $id])
    . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'show', 'value' => $show])
    . html_writer::empty_tag('input', ['type' => 'search', 'name' => 'q', 'value' => $search,
        'class' => 'form-control d-inline w-auto',
        'placeholder' => get_string('search'), 'aria-label' => get_string('search')]) . ' ' . html_writer::tag(
            'button',
            get_string('search'),
            ['class' => 'btn btn-secondary']
        ), ['method' => 'get', 'action' => $url->out_omit_querystring(), 'class' => 'mb-3']);

$table = new html_table();
$table->head = [get_string('setting', 'tool_configkeeper'), get_string('value', 'tool_configkeeper'), ''];
$table->attributes['class'] = 'table table-sm';
$shown = 0;
foreach ($items as $item) {
    if (($show === 'env' && !$item->environmental) || ($show === 'secret' && !$item->issecret)) {
        continue;
    }
    $inkey = stripos($item->itemkey, $search) !== false;
    $invalue = !$item->issecret && stripos((string) $item->value, $search) !== false;
    if ($search !== '' && !$inkey && !$invalue) {
        continue;
    }
    $table->data[] = [display::key($item->itemkey), display::value($item->value, (bool) $item->issecret),
        $item->issecret ? get_string('secret', 'tool_configkeeper') : ''];
    if (++$shown >= 1500) {
        break;
    }
}
echo html_writer::table($table);
if ($shown >= 1500) {
    echo $OUTPUT->notification(get_string('truncated', 'tool_configkeeper', 1500), \core\output\notification::NOTIFY_INFO);
}

if (has_capability('tool/configkeeper:capture', $context)) {
    echo $OUTPUT->heading(get_string('exporttitle', 'tool_configkeeper'), 3);
    echo html_writer::tag('p', get_string('exporthelp', 'tool_configkeeper'), ['class' => 'text-muted']);
    $exportform->display();
}
echo $OUTPUT->footer();
