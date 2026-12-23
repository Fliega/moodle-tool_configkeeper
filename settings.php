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
 * Admin menu entries and settings.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $ADMIN->add('server', new admin_category('tool_configkeeper', get_string('pluginname', 'tool_configkeeper')));

    $pages = [
        'dashboard' => ['index.php', 'tool/configkeeper:view'],
        'maps' => ['maps.php', 'tool/configkeeper:view'],
        'runs' => ['runs.php', 'tool/configkeeper:view'],
    ];
    foreach ($pages as $name => [$file, $capability]) {
        $ADMIN->add('tool_configkeeper', new admin_externalpage(
            'tool_configkeeper_' . $name,
            get_string('tab_' . $name, 'tool_configkeeper'),
            new moodle_url('/admin/tool/configkeeper/' . $file),
            $capability
        ));
    }

    $settings = new admin_settingpage(
        'tool_configkeeper_settings',
        get_string('settings', 'tool_configkeeper'),
        'tool/configkeeper:capture'
    );
    $settings->add(new admin_setting_configtext(
        'tool_configkeeper/environment',
        get_string('environment', 'tool_configkeeper'),
        get_string('environment_desc', 'tool_configkeeper'),
        '',
        PARAM_TEXT
    ));
    $settings->add(new admin_setting_configselect(
        'tool_configkeeper/defaultmode',
        get_string('restoremode', 'tool_configkeeper'),
        get_string('restoremode_desc', 'tool_configkeeper'),
        'detected',
        [
            'detected' => get_string('mode_detected', 'tool_configkeeper'),
            'listed' => get_string('mode_listed', 'tool_configkeeper'),
            'all' => get_string('mode_all', 'tool_configkeeper'),
        ]
    ));
    $settings->add(new admin_setting_configtextarea(
        'tool_configkeeper/includepatterns',
        get_string('includepatterns', 'tool_configkeeper'),
        get_string('includepatterns_desc', 'tool_configkeeper'),
        '',
        PARAM_RAW
    ));
    $settings->add(new admin_setting_configtextarea(
        'tool_configkeeper/excludepatterns',
        get_string('excludepatterns', 'tool_configkeeper'),
        get_string('excludepatterns_desc', 'tool_configkeeper'),
        '',
        PARAM_RAW
    ));
    $settings->add(new admin_setting_configtextarea(
        'tool_configkeeper/secretpatterns',
        get_string('secretpatterns', 'tool_configkeeper'),
        get_string('secretpatterns_desc', 'tool_configkeeper'),
        '',
        PARAM_RAW
    ));
    $settings->add(new admin_setting_configcheckbox(
        'tool_configkeeper/purgeafter',
        get_string('purgeafter', 'tool_configkeeper'),
        get_string('purgeafter_desc', 'tool_configkeeper'),
        1
    ));
    $settings->add(new admin_setting_configtext(
        'tool_configkeeper/autokeep',
        get_string('autokeep', 'tool_configkeeper'),
        get_string('autokeep_desc', 'tool_configkeeper'),
        7,
        PARAM_INT
    ));
    $ADMIN->add('tool_configkeeper', $settings);
}
