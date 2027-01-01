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
 * OAuth 2 services: issuer address, client id and secret, and every endpoint.
 *
 * Issuers are matched by name, because their ids differ between systems.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class oauth2_adapter implements adapter {
    /** @var string[] Issuer columns that are managed. */
    private const FIELDS = ['baseurl', 'clientid', 'clientsecret'];

    /** @var string Prefix that marks an endpoint in a field name. */
    private const ENDPOINT = 'endpoint:';

    /** @var string[] Warnings found while collecting. */
    private array $warnings = [];

    #[\Override]
    public function id(): string {
        return keys::OAUTH2;
    }

    /**
     * Finds the issuer ids by name. Names used twice are left out and reported.
     *
     * @return int[] name => id
     */
    private function issuers(): array {
        global $DB;
        $names = [];
        $dupes = [];
        foreach ($DB->get_records('oauth2_issuer', null, 'id', 'id, name') as $issuer) {
            if (isset($names[$issuer->name])) {
                $dupes[$issuer->name] = true;
                continue;
            }
            $names[$issuer->name] = (int) $issuer->id;
        }
        foreach (array_keys($dupes) as $name) {
            unset($names[$name]);
            $this->warnings[] = 'oauth2: more than one issuer is called "' . $name . '", skipped';
        }
        return $names;
    }

    #[\Override]
    public function collect(): \Generator {
        global $DB;
        foreach ($this->issuers() as $name => $id) {
            $issuer = $DB->get_record('oauth2_issuer', ['id' => $id], implode(',', self::FIELDS));
            foreach (self::FIELDS as $field) {
                yield keys::make(keys::OAUTH2, $name, $field) => (string) $issuer->$field;
            }
            $endpoints = $DB->get_records('oauth2_endpoint', ['issuerid' => $id], 'name', 'id, name, url');
            $counts = array_count_values(array_column($endpoints, 'name'));
            foreach ($endpoints as $endpoint) {
                if ($counts[$endpoint->name] > 1) {
                    $this->warnings[] = 'oauth2: "' . $name . '" has more than one endpoint ' . $endpoint->name . ', skipped';
                    continue;
                }
                yield keys::make(keys::OAUTH2, $name, self::ENDPOINT . $endpoint->name) => (string) $endpoint->url;
            }
        }
    }

    #[\Override]
    public function get(string $scope, string $field): ?string {
        global $DB;
        $id = $this->issuers()[$scope] ?? null;
        if ($id === null) {
            return null;
        }
        if (strpos($field, self::ENDPOINT) === 0) {
            $urls = $DB->get_records_menu(
                'oauth2_endpoint',
                ['issuerid' => $id, 'name' => substr($field, strlen(self::ENDPOINT))],
                '',
                'id, url'
            );
            // Two with the same name cannot be told apart, so neither is written.
            $value = count($urls) === 1 ? reset($urls) : false;
        } else if (in_array($field, self::FIELDS, true)) {
            $value = $DB->get_field('oauth2_issuer', $field, ['id' => $id]);
        } else {
            return null;
        }
        return $value === false ? null : (string) $value;
    }

    #[\Override]
    public function set(string $scope, string $field, string $value): void {
        global $DB;
        $id = $this->issuers()[$scope] ?? null;
        if ($id === null) {
            throw new \moodle_exception('error_nosuchissuer', 'tool_configkeeper', '', $scope);
        }
        if (strpos($field, self::ENDPOINT) === 0) {
            $DB->set_field(
                'oauth2_endpoint',
                'url',
                $value,
                ['issuerid' => $id, 'name' => substr($field, strlen(self::ENDPOINT))]
            );
            $DB->set_field(
                'oauth2_endpoint',
                'timemodified',
                time(),
                ['issuerid' => $id, 'name' => substr($field, strlen(self::ENDPOINT))]
            );
        } else if (in_array($field, self::FIELDS, true)) {
            $DB->set_field('oauth2_issuer', $field, $value, ['id' => $id]);
            $DB->set_field('oauth2_issuer', 'timemodified', time(), ['id' => $id]);
        } else {
            throw new \moodle_exception('error_unknownfield', 'tool_configkeeper', '', $field);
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
