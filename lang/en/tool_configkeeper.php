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
 * Strings for component 'tool_configkeeper', language 'en'.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['addmap'] = 'Add map';
$string['addrule'] = 'Add rule';
$string['after'] = 'After';
$string['afterrestore'] = 'After restore';
$string['applied'] = 'Done. {$a->applied} settings written, {$a->failed} failed. You can undo this run below.';
$string['applychanges'] = 'Apply {$a} changes';
$string['autokeep'] = 'Automatic snapshots to keep';
$string['autokeep_desc'] = 'The nightly task keeps this many automatic snapshots and deletes older ones. Snapshots you saved yourself are never deleted.';
$string['autosnapshotname'] = 'Automatic {$a}';
$string['backtomaps'] = 'Back to the maps';
$string['backtoruns'] = 'Back to the history';
$string['before'] = 'Before';
$string['capture'] = 'Save snapshot';
$string['captured'] = 'Snapshot saved with {$a} settings.';
$string['capturehelp'] = 'Saves every setting of this system as it is right now. Do this before an upgrade or before you copy a database to another system.';
$string['capturetitle'] = 'Save a snapshot of this system';
$string['changestatus_applied'] = 'Written';
$string['changestatus_conflict'] = 'Left alone';
$string['changestatus_failed'] = 'Failed';
$string['changestatus_rolledback'] = 'Put back';
$string['cliusage'] = "Config Keeper command line\n\nUsage: php admin/tool/configkeeper/cli/keeper.php <command> [options]\n\nCommands:\n  capture    Save a snapshot of this system      [--name= --environment= --note=]\n  list       List snapshots\n  export     Write a snapshot to a file          --file= [--id=latest --passphrase-env=VAR --map=]\n  import     Read a file into a new snapshot     --file= [--passphrase-env=VAR --name=]\n  plan       Show what a restore would change    [--id=latest --map= --mode= --reverse --all]\n  apply      Write the changes                   [--id=latest --map= --mode= --reverse] --yes\n  rollback   Undo a run                          --run=\n  runs       List runs\n\nModes: detected (default), listed, all. Prefer --passphrase-env over --passphrase so the passphrase stays out of your shell history.\n";
$string['configkeeper:apply'] = 'Write settings back and roll a restore back';
$string['configkeeper:capture'] = 'Save snapshots, import and export files and edit maps';
$string['configkeeper:view'] = 'See snapshots, plans and history';
$string['confirmdelete'] = 'Delete this snapshot? Runs that used it keep their history.';
$string['confirmdeletemap'] = 'Delete the map "{$a}" with all its rules? Runs that used it keep their history.';
$string['created'] = 'Created';
$string['currentvalue'] = 'Now';
$string['dashboardintro'] = 'Save what this system looks like, move or upgrade, then put the environment specific settings back. Only the settings that were saved are touched, so everything new that an upgrade brought stays as it is.';
$string['deletemap'] = 'Delete this map';
$string['differentsystem'] = 'The newest snapshot, "{$a->snapshot}", was taken on {$a->wwwroot}, which is not this system. That is what you want after a migration. Plan a restore from it.';
$string['editrule'] = 'Edit rule';
$string['empty'] = '(empty)';
$string['enabled'] = 'Enabled';
$string['environment'] = 'Environment';
$string['environment_desc'] = 'A short label for this system, for example test, staging or live. It is stored in every snapshot and shown in lists.';
$string['environment_help'] = 'Free text. It only helps you recognise where a snapshot came from. It never changes what is restored.';
$string['error_alreadyrolledback'] = 'This run was already rolled back.';
$string['error_badregex'] = 'This is not a valid regular expression. Use delimiters, for example ~staging\\.example\\.com~i';
$string['error_badsecrets'] = 'The locked part of the file is damaged.';
$string['error_busy'] = 'Another restore or rollback is running at the moment. Nothing was written. Try again when it is complete.';
$string['error_changedplan'] = 'The setting or the map was changed after the plan was shown, so nothing was written';
$string['error_changedsince'] = 'The setting was changed after the run, so it was left alone';
$string['error_encrypt'] = 'Could not lock the secrets. The PHP openssl extension is required.';
$string['error_fileformat'] = 'This file was made by a newer version of the plugin and cannot be read.';
$string['error_nosuchissuer'] = 'There is no OAuth 2 service called {$a} on this system.';
$string['error_nosuchtool'] = 'There is no external tool called {$a} on this system.';
$string['error_notafile'] = 'This is not a Config Keeper export file.';
$string['error_notstored'] = 'The value was written but reading it back gave something else';
$string['error_notwritten'] = 'The file could not be written. Check the folder and its permissions.';
$string['error_protected'] = 'The setting is protected on this system, so it was left alone';
$string['error_unknownadapter'] = 'No handler for the setting {$a}.';
$string['error_unknownfield'] = 'Unknown field {$a}.';
$string['error_wrongpassphrase'] = 'Wrong passphrase, or the file was changed.';
$string['event_run_applied'] = 'Settings restored';
$string['event_run_rolledback'] = 'Restore rolled back';
$string['event_snapshot_created'] = 'Snapshot saved';
$string['event_snapshot_exported'] = 'Snapshot exported';
$string['event_snapshot_imported'] = 'Snapshot imported';
$string['excludepatterns'] = 'Never touch';
$string['excludepatterns_desc'] = 'One pattern per line, a star matches anything. Matching settings are saved in snapshots but never written back. Example: cfg:core/sitename. Lines starting with # are comments.';
$string['export'] = 'Download export file';
$string['exportfile'] = 'Export file';
$string['exporthelp'] = 'The file is plain JSON. Take it to the other system, or keep it somewhere safe until the migration is done. A database copy replaces the snapshots stored in the database, so the file is your safe copy.';
$string['exporttitle'] = 'Export this snapshot';
$string['failed'] = 'failed';
$string['findvalue'] = 'Find';
$string['findvalue_help'] = 'The text to look for. For "Replace text" this is a plain string and the match ignores upper and lower case, so a host name is enough. For "Replace by pattern" it is a regular expression with delimiters, for example ~https://[a-z]+\\.example\\.com~.';
$string['import'] = 'Import';
$string['imported'] = 'Snapshot imported with {$a} settings.';
$string['importedmap'] = 'Imported with a snapshot file';
$string['importedsnapshot'] = 'Imported snapshot';
$string['importhelp'] = 'Use this on the target system after a migration, with the file you exported before.';
$string['importlocked'] = 'The file holds locked secrets and no passphrase was given, so they are not available.';
$string['importname'] = 'Name';
$string['importname_help'] = 'Leave empty to use the name stored in the file.';
$string['importtitle'] = 'Import an export file';
$string['includemap'] = 'Include a map';
$string['includemap_help'] = 'Adds the rules of a map to the file. Use it when the database copy will replace your maps as well, so the rules travel with the snapshot.';
$string['includepatterns'] = 'Always include';
$string['includepatterns_desc'] = 'One pattern per line, a star matches anything. Matching settings count as environment specific even when they do not look like it. In the "listed" mode only these are restored. Example: cfg:local_myplugin/*';
$string['keypattern'] = 'Applies to settings';
$string['keypattern_help'] = 'A key pattern. Keys look like cfg:auth_oidc/clientsecret, oauth2:Microsoft/baseurl or lti:My tool/baseurl. A star matches anything. Use * for every setting, cfg:auth_oidc/* for one plugin.';
$string['leftout'] = 'The snapshot is saved, but these settings could not be included:';
$string['map'] = 'Map';
$string['mapname'] = 'Map name';
$string['mapsintro'] = 'A map is a list of rules that translate saved values while they are restored, for example staging.example.com to www.example.com. You only need one when the target system has other addresses than the system the snapshot came from.';
$string['mode_all'] = 'Everything that is not on a never-touch list (use with care)';
$string['mode_detected'] = 'Environment specific settings only (recommended)';
$string['mode_listed'] = 'Only settings on the include list';
$string['nochanges'] = 'Nothing to change. This system already matches the snapshot.';
$string['nomap'] = 'No map';
$string['nomaps'] = 'There are no maps yet. Without a map, values are restored exactly as they were saved.';
$string['noruns'] = 'Nothing has been applied yet.';
$string['nosnapshots'] = 'No snapshots yet. Save one before you upgrade or migrate.';
$string['note'] = 'Note';
$string['novalue'] = '(not available)';
$string['passphrase'] = 'Passphrase';
$string['passphraseexport'] = 'Passphrase';
$string['passphraseexport_help'] = 'Secrets such as client secrets and tokens are only written to the file when you give a passphrase, and then they are locked with it (AES-256-GCM). Without a passphrase the secrets are left out and have to be entered again on the other system, or supplied by an override rule. Remember the passphrase. Nobody can recover it.';
$string['passphraseimport'] = 'Passphrase';
$string['passphraseimport_help'] = 'Only needed when the file was exported with a passphrase. Without it the settings are imported but the secrets are not.';
$string['plannote'] = 'This page only shows what would happen. Nothing is written until you press the button at the bottom.';
$string['planrestore'] = 'Plan restore';
$string['plantitle'] = 'Restore plan for {$a}';
$string['pluginname'] = 'Config Keeper';
$string['privacy:metadata:run'] = 'Which administrator applied a restore, and when';
$string['privacy:metadata:run:status'] = 'The outcome of the run';
$string['privacy:metadata:run:timecreated'] = 'When the run was applied';
$string['privacy:metadata:run:userid'] = 'The administrator who applied the run';
$string['privacy:metadata:snap'] = 'Which administrator saved or imported a snapshot, and when';
$string['privacy:metadata:snap:name'] = 'The name given to the snapshot';
$string['privacy:metadata:snap:note'] = 'The note written with the snapshot';
$string['privacy:metadata:snap:timecreated'] = 'When the snapshot was saved';
$string['privacy:metadata:snap:userid'] = 'The administrator who saved or imported the snapshot';
$string['purgeafter'] = 'Purge caches after a restore';
$string['purgeafter_desc'] = 'Settings are cached in several places. Purging makes the restored values take effect at once.';
$string['replacevalue'] = 'Replace with';
$string['restoremode'] = 'Which settings to restore';
$string['restoremode_desc'] = 'The default for new plans. "Environment specific" is the safe choice: it restores addresses, credentials and identifiers, and leaves ordinary options alone so that new defaults from an upgrade are kept.';
$string['reversemap'] = 'Apply the map backwards';
$string['rollback'] = 'Roll this run back';
$string['rolledback'] = 'Rolled back. {$a->restored} settings put back, {$a->conflicts} left alone because they changed since.';
$string['rulecount'] = 'Rules';
$string['rulesecretkept'] = 'A secret is stored for this rule. Leave the field empty to keep it.';
$string['rulesensitive'] = 'Treat the value as a secret';
$string['rulesensitive_help'] = 'The value is stored encrypted, never shown, and only written to export files when you give a passphrase.';
$string['ruletype'] = 'Type';
$string['ruletype_help'] = '**Replace text** swaps a piece of text inside the saved value. **Replace by pattern** does the same with a regular expression. **Set a fixed value** ignores the saved value and writes yours, which is the way to supply a secret that was left out of a file. **Leave alone** never touches the matching settings. When rules overlap, "leave alone" wins, then "fixed value", then the text rules run one after another in their order.';
$string['ruletype_override'] = 'Set a fixed value';
$string['ruletype_regex'] = 'Replace by pattern';
$string['ruletype_replace'] = 'Replace text';
$string['ruletype_skip'] = 'Leave alone';
$string['runinfo'] = 'Snapshot: {$a->snapshot}. Map: {$a->map}. Restore mode: {$a->mode}. {$a->date}. Status: {$a->status}. Written: {$a->applied}, failed: {$a->failed}.';
$string['runstatus_applied'] = 'Applied';
$string['runstatus_partial'] = 'Partly rolled back';
$string['runstatus_rolledback'] = 'Rolled back';
$string['runtitle'] = 'Run {$a}';
$string['saved'] = 'Saved.';
$string['secret'] = 'secret';
$string['secretpatterns'] = 'Extra secrets';
$string['secretpatterns_desc'] = 'One pattern per line. Matching settings are treated as secrets even when their name does not say so: encrypted in the database, never shown, left out of export files unless you give a passphrase.';
$string['setting'] = 'Setting';
$string['settings'] = 'Settings';
$string['settingscount'] = 'Settings';
$string['show_all'] = 'All';
$string['show_env'] = 'Environment specific';
$string['show_secret'] = 'Secrets';
$string['snapinfo'] = 'Environment: {$a->environment}. Address: {$a->wwwroot}. Moodle {$a->release}. {$a->count} settings. Saved {$a->date}.';
$string['snapname'] = 'Name';
$string['snapnamedefault'] = 'Before upgrade {$a}';
$string['snapshots'] = 'Snapshots';
$string['source'] = 'Source';
$string['source_auto'] = 'Automatic';
$string['source_capture'] = 'Saved here';
$string['source_import'] = 'Imported';
$string['status_change'] = 'Will change';
$string['status_denied'] = 'Never touched';
$string['status_excluded'] = 'Excluded';
$string['status_gone'] = 'Gone';
$string['status_locked'] = 'Locked';
$string['status_nosecret'] = 'Secret missing';
$string['status_outofscope'] = 'Not in scope';
$string['status_same'] = 'Matches';
$string['status_skipped'] = 'Skipped';
$string['statushelp_denied'] = 'Version numbers, cache revisions, the list of site administrators, default roles and similar. They belong to this system, so they are never touched.';
$string['statushelp_excluded'] = 'On your "never touch" list.';
$string['statushelp_gone'] = 'The setting does not exist on this system any more, for example because a plugin was removed or renamed.';
$string['statushelp_locked'] = 'Fixed in config.php, or a path on the server while config.php forbids changing those (preventexecpath).';
$string['statushelp_nosecret'] = 'The snapshot or a rule of the map does not hold the secret, for example because the file was exported without a passphrase. Supply it with a "fixed value" rule.';
$string['statushelp_outofscope'] = 'Not environment specific, so left as the upgrade made it. Choose another restore mode to include these.';
$string['statushelp_same'] = 'Already has the value the snapshot would write.';
$string['statushelp_skipped'] = 'A "leave alone" rule of the map applies.';
$string['tab_dashboard'] = 'Snapshots';
$string['tab_maps'] = 'Maps';
$string['tab_runs'] = 'History';
$string['task_autocapture'] = 'Save an automatic snapshot';
$string['thissystem'] = 'This system';
$string['truncated'] = 'Only the first {$a} settings are shown. Use the search to narrow the list.';
$string['value'] = 'Value';
$string['wwwroot'] = 'wwwroot address';
