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
 * External tools (LTI): the tool's base URL and every row of its configuration, such as toolurl,
 * clientid, publickeyset or initiatelogin.
 *
 * Tools are matched by name, because their ids differ between systems.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lti_adapter implements adapter {
    /** @var string Prefix that marks a configuration row in a field name. */
    private const CFG = 'cfg:';

    /** @var string[] Warnings found while collecting. */
    private array $warnings = [];

    #[\Override]
    public function id(): string {
        return keys::LTI;
    }

    /**
     * Finds the tool ids by name. Names used twice are left out and reported.
     *
     * @return int[] name => id
     */
    private function types(): array {
        global $DB;
        // The activity "External tool" can be uninstalled.
        if (!$DB->get_manager()->table_exists('lti_types')) {
            return [];
        }
        $names = [];
        $dupes = [];
        foreach ($DB->get_records('lti_types', null, 'id', 'id, name') as $type) {
            if (isset($names[$type->name])) {
                $dupes[$type->name] = true;
                continue;
            }
            $names[$type->name] = (int) $type->id;
        }
        foreach (array_keys($dupes) as $name) {
            unset($names[$name]);
            $this->warnings[] = 'lti: more than one external tool is called "' . $name . '", skipped';
        }
        return $names;
    }

    #[\Override]
    public function collect(): \Generator {
        global $DB;
        foreach ($this->types() as $name => $id) {
            yield keys::make(keys::LTI, $name, 'baseurl') => (string) $DB->get_field('lti_types', 'baseurl', ['id' => $id]);
            $rows = $DB->get_records('lti_types_config', ['typeid' => $id], 'name', 'id, name, value');
            $counts = array_count_values(array_column($rows, 'name'));
            foreach ($rows as $row) {
                if ($counts[$row->name] > 1) {
                    $this->warnings[] = 'lti: "' . $name . '" has more than one setting ' . $row->name . ', skipped';
                    continue;
                }
                yield keys::make(keys::LTI, $name, self::CFG . $row->name) => (string) $row->value;
            }
        }
    }

    #[\Override]
    public function get(string $scope, string $field): ?string {
        global $DB;
        $id = $this->types()[$scope] ?? null;
        if ($id === null) {
            return null;
        }
        if ($field === 'baseurl') {
            $value = $DB->get_field('lti_types', 'baseurl', ['id' => $id]);
        } else if (strpos($field, self::CFG) === 0) {
            $values = $DB->get_records_menu(
                'lti_types_config',
                ['typeid' => $id, 'name' => substr($field, strlen(self::CFG))],
                '',
                'id, value'
            );
            // Two with the same name cannot be told apart, so neither is written.
            $value = count($values) === 1 ? (string) reset($values) : false;
        } else {
            return null;
        }
        return $value === false ? null : (string) $value;
    }

    #[\Override]
    public function set(string $scope, string $field, string $value): void {
        global $DB;
        $id = $this->types()[$scope] ?? null;
        if ($id === null) {
            throw new \moodle_exception('error_nosuchtool', 'tool_configkeeper', '', $scope);
        }
        if ($field === 'baseurl') {
            $this->move_domain($id, $value);
            $DB->set_field('lti_types', 'baseurl', $value, ['id' => $id]);
            $DB->set_field('lti_types', 'timemodified', time(), ['id' => $id]);
        } else if (strpos($field, self::CFG) === 0) {
            $DB->set_field(
                'lti_types_config',
                'value',
                $value,
                ['typeid' => $id, 'name' => substr($field, strlen(self::CFG))]
            );
        } else {
            throw new \moodle_exception('error_unknownfield', 'tool_configkeeper', '', $field);
        }
    }

    /**
     * Changes the domain by which Moodle finds the tool for an address, if it comes from the address of the tool.
     *
     * @param int $id the tool
     * @param string $url its new address
     */
    private function move_domain(int $id, string $url): void {
        global $CFG, $DB;
        if (!is_readable($CFG->dirroot . '/mod/lti/locallib.php')) {
            return;
        }
        require_once($CFG->dirroot . '/mod/lti/locallib.php');
        $type = $DB->get_record('lti_types', ['id' => $id], 'baseurl, tooldomain', MUST_EXIST);
        if ((string) $type->tooldomain === (string) lti_get_domain_from_url($type->baseurl)) {
            $DB->set_field('lti_types', 'tooldomain', (string) lti_get_domain_from_url($url), ['id' => $id]);
        }
    }

    #[\Override]
    public function is_locked(string $scope, string $field): bool {
        return false;
    }

    #[\Override]
    public function warnings(): array {
        return $this->warnings;
    }
}
