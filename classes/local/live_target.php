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

namespace tool_configkeeper\local;

use tool_configkeeper\adapter\adapter;
use tool_configkeeper\adapter\config_adapter;
use tool_configkeeper\adapter\lti_adapter;
use tool_configkeeper\adapter\oauth2_adapter;

/**
 * This Moodle system as a target. It hands every key to the adapter that owns it.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class live_target implements target {
    /** @var adapter[] adapters by id */
    private array $adapters = [];

    /**
     * Constructor.
     *
     * @param adapter[]|null $adapters adapters to use, all built-in ones when null
     */
    public function __construct(?array $adapters = null) {
        foreach ($adapters ?? [new config_adapter(), new oauth2_adapter(), new lti_adapter()] as $adapter) {
            $this->adapters[$adapter->id()] = $adapter;
        }
    }

    /**
     * The adapters in use.
     *
     * @return adapter[]
     */
    public function adapters(): array {
        return $this->adapters;
    }

    /**
     * Finds the adapter for a key.
     *
     * @param string $key the key
     * @return array adapter (or null), scope, field
     */
    private function resolve(string $key): array {
        [$id, $scope, $field] = keys::parse($key);
        return [$this->adapters[$id] ?? null, $scope, $field];
    }

    #[\Override]
    public function get(string $key): ?string {
        [$adapter, $scope, $field] = $this->resolve($key);
        return $adapter ? $adapter->get($scope, $field) : null;
    }

    #[\Override]
    public function is_locked(string $key): bool {
        [$adapter, $scope, $field] = $this->resolve($key);
        return $adapter ? $adapter->is_locked($scope, $field) : true;
    }

    #[\Override]
    public function set(string $key, string $value): void {
        [$adapter, $scope, $field] = $this->resolve($key);
        if (!$adapter) {
            throw new \moodle_exception('error_unknownadapter', 'tool_configkeeper', '', $key);
        }
        $adapter->set($scope, $field, $value);
    }
}
