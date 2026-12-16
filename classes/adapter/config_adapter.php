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

namespace tool_configkeeper\adapter;

use tool_configkeeper\local\keys;

/**
 * Site settings (config) and plugin settings (config_plugins). This is where nearly everything lives.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class config_adapter implements adapter {
    /** @var string The scope used for the config table. */
    public const CORE = 'core';

    #[\Override]
    public function id(): string {
        return keys::CFG;
    }

    #[\Override]
    public function collect(): \Generator {
        global $DB;
        $rs = $DB->get_recordset('config', null, 'name', 'id, name, value');
        foreach ($rs as $row) {
            yield keys::make(keys::CFG, self::CORE, $row->name) => (string) $row->value;
        }
        $rs->close();
        $rs = $DB->get_recordset('config_plugins', null, 'plugin, name', 'id, plugin, name, value');
        foreach ($rs as $row) {
            yield keys::make(keys::CFG, $row->plugin, $row->name) => (string) $row->value;
        }
        $rs->close();
    }

    #[\Override]
    public function get(string $scope, string $field): ?string {
        global $DB;
        if ($scope === self::CORE) {
            $value = $DB->get_field('config', 'value', ['name' => $field], IGNORE_MISSING);
        } else {
            $value = $DB->get_field('config_plugins', 'value', ['plugin' => $scope, 'name' => $field], IGNORE_MISSING);
        }
        return $value === false ? null : (string) $value;
    }

    #[\Override]
    public function set(string $scope, string $field, string $value): void {
        if ($scope === self::CORE) {
            set_config($field, $value);
        } else {
            set_config($field, $value, $scope);
        }
    }

    #[\Override]
    public function is_locked(string $scope, string $field): bool {
        global $CFG;
        if ($scope === self::CORE) {
            return isset($CFG->config_php_settings) && array_key_exists($field, $CFG->config_php_settings);
        }
        return isset($CFG->forced_plugin_settings[$scope]) && array_key_exists($field, $CFG->forced_plugin_settings[$scope]);
    }

    #[\Override]
    public function warnings(): array {
        return [];
    }
}
