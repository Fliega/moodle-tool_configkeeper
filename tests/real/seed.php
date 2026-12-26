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
 * Creates the data for the test plan on a test site: settings, OAuth 2 services, external tools and a map.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use tool_configkeeper\local\map_repository;

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unknown] = cli_get_params(['settings' => 3000, 'live' => false, 'remove' => false, 'help' => false], ['h' => 'help']);
if ($unknown) {
    cli_error(get_string('cliunknowoption', 'admin', implode(PHP_EOL, $unknown)));
}
if ($options['help']) {
    cli_writeln('Creates test data for Config Keeper. For test sites only.

--settings=3000   Number of settings of the made-up plugin local_keepertest, 100 to 50000
--live            Gives the same settings, services and tools the values of the live system
--remove          Deletes them, as if the plugin was uninstalled');
    exit(0);
}
if (!$CFG->debugdeveloper) {
    cli_error('This script needs a test site with the debugging level DEVELOPER.');
}
\core\session\manager::set_user(get_admin());
$plugin = 'local_keepertest';
$names = ['Campus login', 'Files / archive'];
$tools = ['Library & media', 'Video "studio"'];

if ($options['remove']) {
    unset_all_config_for_plugin($plugin);
    foreach ($names as $name) {
        foreach ($DB->get_records('oauth2_issuer', ['name' => $name]) as $issuer) {
            \core\oauth2\api::delete_issuer($issuer->id);
        }
    }
    foreach ($tools as $name) {
        foreach ($DB->get_records('lti_types', ['name' => $name]) as $type) {
            $DB->delete_records('lti_types_config', ['typeid' => $type->id]);
            $DB->delete_records('lti_types', ['id' => $type->id]);
        }
    }
    cli_writeln('Removed.');
    exit(0);
}

$host = $options['live'] ? 'www.example.com' : 'staging.example.com';
$secret = $options['live'] ? 'live-key-7' : 'staging-key-3';
$count = min(50000, max(100, (int) $options['settings']));

// Every kind of value that a plugin may store.
$values = [
    'serviceurl' => "https://{$host}/api/v2?a=1&b=2",
    'servicesecret' => $secret,
    'contact' => "help@{$host}",
    'serialised' => serialize(['url' => "https://{$host}/a", 'nested' => ['host' => $host, 'n' => 5], 'ok' => true]),
    'json' => json_encode(['url' => "https://{$host}/b", 'list' => [1, 2, 3]]),
    'html' => "<p>Zürich &amp; <a href=\"https://{$host}/help\">help</a> p<0.05</p>",
    'unicode' => $options['live'] ? 'Grüße, 東京 🎓' : 'Grüezi, 東京 🎒',
    'long' => str_repeat('A long text for the front page. ', 1500) . $host,
    'zero' => $options['live'] ? '0' : '1',
    'empty' => $options['live'] ? '' : 'filled',
    'lines' => $options['live'] ? " first\r\nsecond \n" : "first\nsecond",
];
for ($i = count($values); $i < $count; $i++) {
    $values[sprintf('option%05d', $i)] = $i % 10 ? 'value ' . $i : "https://{$host}/item/{$i}";
}
$transaction = $DB->start_delegated_transaction();
foreach ($values as $name => $value) {
    set_config($name, $value, $plugin);
}
$transaction->allow_commit();

foreach ($names as $name) {
    // Not through the API, which would ask the made-up host for its addresses.
    $issuer = \core\oauth2\issuer::get_record(['name' => $name]) ?: new \core\oauth2\issuer(0, (object) ['name' => $name]);
    $issuer->set_many(['image' => '', 'baseurl' => "https://{$host}/oauth", 'clientid' => "client-{$host}",
        'clientsecret' => $secret, 'loginscopes' => 'openid', 'loginscopesoffline' => 'openid', 'showonloginpage' => 0]);
    $issuer->save();
    $issuerid = $issuer->get('id');
    $DB->delete_records('oauth2_endpoint', ['issuerid' => $issuerid]);
    foreach (['authorization_endpoint', 'token_endpoint', 'userinfo_endpoint'] as $endpoint) {
        \core\oauth2\api::create_endpoint((object) [
            'issuerid' => $issuerid, 'name' => $endpoint, 'url' => "https://{$host}/oauth/{$endpoint}",
        ]);
    }
}

if ($DB->get_manager()->table_exists('lti_types')) {
    require_once($CFG->dirroot . '/mod/lti/locallib.php');
    foreach ($tools as $name) {
        $config = (object) ['lti_typename' => $name, 'lti_toolurl' => "https://{$host}/lti/launch", 'lti_ltiversion' => 'LTI-1p0',
            'lti_resourcekey' => "key-{$host}", 'lti_password' => $secret, 'lti_coursevisible' => 1];
        $type = $DB->get_record('lti_types', ['name' => $name]);
        if ($type) {
            lti_load_type_if_cartridge($config);
            lti_update_type($type, $config);
        } else {
            lti_add_type((object) ['state' => LTI_TOOL_STATE_CONFIGURED, 'course' => SITEID], $config);
        }
    }
}

if (!$DB->record_exists('tool_configkeeper_map', ['name' => 'Staging & live'])) {
    $repository = new map_repository();
    $mapid = $repository->save_map((object) ['name' => 'Staging & live', 'description' => 'For the test plan.']);
    $rules = [
        ['replace', '*', 'staging.example.com', 'www.example.com', 0],
        ['override', "cfg:{$plugin}/servicesecret", '', 'live-key-7', 1],
        ['skip', "cfg:{$plugin}/contact", '', '', 0],
    ];
    foreach ($rules as [$type, $pattern, $find, $replace, $issecret]) {
        $repository->save_rule((object) ['mapid' => $mapid, 'ruletype' => $type, 'keypattern' => $pattern,
            'findvalue' => $find, 'replacevalue' => $replace, 'issecret' => $issecret]);
    }
}
cli_writeln("Settings of {$plugin}: {$count}, host {$host}");
cli_writeln('OAuth 2 services: ' . count($names) . ', external tools: ' . count($tools));
