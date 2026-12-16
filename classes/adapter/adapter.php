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

/**
 * One place in the database where environment specific settings live.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface adapter {
    /**
     * The id used as the first part of every key.
     *
     * @return string
     */
    public function id(): string;

    /**
     * Lists every setting this adapter knows about.
     *
     * @return \Generator yields key => value, values are always strings
     */
    public function collect(): \Generator;

    /**
     * Reads one setting.
     *
     * @param string $scope plugin, issuer or tool name
     * @param string $field setting name
     * @return string|null null when it does not exist
     */
    public function get(string $scope, string $field): ?string;

    /**
     * Writes one setting that exists.
     *
     * @param string $scope plugin, issuer or tool name
     * @param string $field setting name
     * @param string $value new value
     */
    public function set(string $scope, string $field, string $value): void;

    /**
     * Is the setting fixed in config.php?
     *
     * @param string $scope plugin, issuer or tool name
     * @param string $field setting name
     * @return bool
     */
    public function is_locked(string $scope, string $field): bool;

    /**
     * Problems found while collecting, for example two issuers with the same name.
     *
     * @return string[]
     */
    public function warnings(): array;
}
