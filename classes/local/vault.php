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

/**
 * Seals secrets before they are stored in the database, with Moodle's own encryption.
 *
 * What it seals can only be opened on the same system. Anything that travels goes through an
 * export file with a passphrase instead.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class vault {
    /**
     * Seals a value.
     *
     * @param string $plain the value
     * @return string
     */
    public static function seal(string $plain): string {
        return \core\encryption::encrypt($plain);
    }

    /**
     * Opens a sealed value.
     *
     * @param string|null $sealed what seal() returned
     * @return string|null null when it cannot be opened, for example after the encryption key changed
     */
    public static function open(?string $sealed): ?string {
        if ($sealed === null || $sealed === '') {
            return $sealed;
        }
        try {
            return \core\encryption::decrypt($sealed);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
