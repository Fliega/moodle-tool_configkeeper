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
use tool_configkeeper\local\setting_types;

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

    /** @var string[]|null Keys and patterns of settings that hold a path on the server, null until needed. */
    private ?array $paths = null;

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
            $row = $DB->get_record('config', ['name' => $field], 'id, name, value');
        } else {
            $row = $DB->get_record('config_plugins', ['plugin' => $scope, 'name' => $field], 'id, plugin, name, value');
        }
        // Some databases ignore case, accents and trailing spaces. Only the exact name is the same setting.
        if (!$row || $row->name !== $field || ($row->plugin ?? self::CORE) !== $scope) {
            return null;
        }
        return (string) $row->value;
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
        if (!empty($CFG->preventexecpath)) {
            $this->paths ??= setting_types::paths();
            if (keys::matches_any($this->paths, keys::make(keys::CFG, $scope, $field))) {
                return true;
            }
        }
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
