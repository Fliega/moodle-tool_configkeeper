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
 * Command line access: capture, export, import, plan, apply and roll back.
 *
 * This is the tool to use during a migration. It does not need the web interface to be reachable, which
 * is exactly the situation right after a database was copied to a system with another address.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

// Moodle changes to the folder of this script, so remember where the command was given.
define('TOOL_CONFIGKEEPER_STARTDIR', getcwd());

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use tool_configkeeper\local\file_exception;
use tool_configkeeper\local\planner;
use tool_configkeeper\local\policy;
use tool_configkeeper\local\run_manager;
use tool_configkeeper\local\settings_reader;
use tool_configkeeper\local\snapshot_file;
use tool_configkeeper\local\snapshot_manager;

$commands = ['capture', 'list', 'export', 'import', 'plan', 'apply', 'rollback', 'runs'];
$command = $argv[1] ?? '';
if (!in_array($command, $commands, true)) {
    echo get_string('cliusage', 'tool_configkeeper');
    exit($command === '' || $command === '--help' ? 0 : 1);
}
array_splice($argv, 1, 1);
$_SERVER['argv'] = $argv;

[$options, $unrecognised] = cli_get_params([
    'help' => false, 'id' => '', 'name' => '', 'environment' => '', 'note' => '', 'file' => '', 'passphrase' => '',
    'passphrase-env' => '', 'all' => false, 'map' => '', 'mode' => '', 'reverse' => false, 'yes' => false, 'run' => '',
], ['h' => 'help']);
if ($options['help'] || $unrecognised) {
    echo get_string('cliusage', 'tool_configkeeper');
    exit($unrecognised ? 1 : 0);
}

// Thousands of settings do not fit into the memory that PHP often allows by default.
raise_memory_limit(MEMORY_HUGE);

// The admin pages, which tell what kind of setting something is, are only complete for an administrator.
\core\session\manager::set_user(get_admin());

$passphrase = $options['passphrase'] !== '' ? $options['passphrase'] : null;
if ($options['passphrase-env'] !== '') {
    $passphrase = getenv($options['passphrase-env']) ?: null;
    if ($passphrase === null) {
        cli_error('Environment variable ' . $options['passphrase-env'] . ' is empty.');
    }
}
$manager = new snapshot_manager();
// A relative path belongs to the folder where the command was given, not to this one, which the web server may serve.
if ($options['file'] !== '') {
    $options['file'] = snapshot_file::absolute_path($options['file'], TOOL_CONFIGKEEPER_STARTDIR);
}

/**
 * Finds a snapshot id from an id, or the word latest.
 *
 * @param string $value the --id value
 * @return int
 */
function tool_configkeeper_snapshot_id(string $value): int {
    global $manager;
    if ($value === 'latest' || $value === '') {
        $latest = $manager->latest();
        if (!$latest) {
            cli_error('There is no snapshot yet.');
        }
        return (int) $latest->id;
    }
    return (int) $value;
}

/**
 * Finds a map id from an id or a name.
 *
 * @param string $value the --map value
 * @return int 0 for none
 */
function tool_configkeeper_map_id(string $value): int {
    global $DB;
    if ($value === '') {
        return 0;
    }
    if (ctype_digit($value)) {
        return (int) $value;
    }
    $map = $DB->get_record('tool_configkeeper_map', ['name' => $value]);
    if (!$map) {
        cli_error('No map called "' . $value . '".');
    }
    return (int) $map->id;
}

/**
 * Prints the plan as a table.
 *
 * @param array $rows plan rows
 * @param bool $all print every row, not only the changes
 */
function tool_configkeeper_print_plan(array $rows, bool $all): void {
    foreach ($rows as $row) {
        if (!$all && $row['status'] !== planner::CHANGE) {
            continue;
        }
        $mask = fn($v) => $v === null ? '(none)' : ($row['issecret'] ? '********' : $v);
        echo str_pad($row['status'], 11) . $row['key'];
        if ($row['status'] === planner::CHANGE) {
            echo "\n            " . $mask($row['current']) . "\n         -> " . $mask($row['target']);
        }
        echo "\n";
    }
    $sum = planner::summary($rows);
    $parts = [];
    foreach ($sum as $status => $count) {
        if ($count) {
            $parts[] = $status . ' ' . $count;
        }
    }
    echo "\n" . implode(', ', $parts) . "\n";
}

try {
    switch ($command) {
        case 'capture':
            $name = $options['name'] !== '' ? $options['name']
                : get_string('snapnamedefault', 'tool_configkeeper', date('Y-m-d H:i'));
            $env = $options['environment'] !== '' ? $options['environment'] : settings_reader::environment();
            $snap = $manager->capture($name, $env, $options['note'], 0);
            echo "Saved snapshot {$snap->id} ({$snap->itemcount} settings).\n";
            foreach ($snap->warnings as $warning) {
                echo "Warning: $warning\n";
            }
            break;

        case 'list':
            foreach ($DB->get_records('tool_configkeeper_snap', null, 'timecreated DESC, id DESC') as $snap) {
                echo str_pad($snap->id, 5) . str_pad(userdate($snap->timecreated, '%Y-%m-%d %H:%M'), 18)
                    . str_pad($snap->environment, 12) . str_pad($snap->itemcount, 7) . $snap->name . "\n";
            }
            break;

        case 'export':
            if ($options['file'] === '') {
                cli_error('--file is required.');
            }
            $json = $manager->export(
                tool_configkeeper_snapshot_id($options['id']),
                $passphrase,
                tool_configkeeper_map_id($options['map'])
            );
            snapshot_file::write($options['file'], $json);
            echo 'Wrote ' . $options['file'] . ($passphrase === null ? ' (secrets were left out)' : ' (secrets are locked)') . "\n";
            break;

        case 'import':
            if ($options['file'] === '' || !is_readable($options['file'])) {
                cli_error('--file must point to a readable export file.');
            }
            $snap = $manager->import(file_get_contents($options['file']), $passphrase, $options['name'], 0);
            echo "Imported as snapshot {$snap->id} ({$snap->itemcount} settings)";
            echo $snap->mapid ? ", map {$snap->mapid} created.\n" : ".\n";
            if ($snap->locked) {
                echo "Warning: the file holds locked secrets and no passphrase was given. They are not available.\n";
            }
            break;

        case 'plan':
        case 'apply':
            $mode = $options['mode'] !== '' ? $options['mode'] : settings_reader::default_mode();
            if (!in_array($mode, [policy::MODE_DETECTED, policy::MODE_LISTED, policy::MODE_ALL], true)) {
                cli_error('--mode must be detected, listed or all.');
            }
            $snapid = tool_configkeeper_snapshot_id($options['id']);
            $mapid = tool_configkeeper_map_id($options['map']);
            $runner = new run_manager();
            $rows = $runner->plan($snapid, $mapid, $mode, (bool) $options['reverse']);
            tool_configkeeper_print_plan($rows, $command === 'plan' && $options['all']);
            if ($command === 'plan') {
                echo "Nothing was changed. Use apply to write these changes.\n";
                break;
            }
            if (!$options['yes']) {
                echo "\nRun again with --yes to write the changes above.\n";
                break;
            }
            $run = $runner->apply($snapid, $mapid, $mode, (bool) $options['reverse'], null, 0);
            echo "Run {$run->id}: {$run->applied} applied, {$run->failed} failed. Undo with: rollback --run={$run->id}\n";
            exit($run->failed ? 2 : 0);

        case 'rollback':
            $run = (new run_manager())->rollback((int) $options['run'], 0);
            echo "Run {$run->id}: {$run->restored} restored, {$run->conflicts} left alone because they changed since.\n";
            exit($run->conflicts ? 2 : 0);

        case 'runs':
            foreach ($DB->get_records('tool_configkeeper_run', null, 'id DESC') as $run) {
                echo str_pad($run->id, 5) . str_pad(userdate($run->timecreated, '%Y-%m-%d %H:%M'), 18)
                    . str_pad($run->status, 12) . str_pad($run->applied, 6) . $run->snapname . "\n";
            }
            break;
    }
} catch (file_exception $e) {
    cli_error(get_string($e->getMessage(), 'tool_configkeeper'));
} catch (dml_missing_record_exception $e) {
    cli_error($e->getMessage());
}
exit(0);
