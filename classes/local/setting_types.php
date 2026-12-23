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
 * Finds out from the admin pages which settings hold a password and which ones hold a path on the server.
 *
 * The admin pages only list what the current user may configure, so the names Moodle itself uses for paths
 * are kept here as well. Passwords are recognised by name in the detector.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class setting_types {
    /** @var string[] Paths that Moodle does not let anybody change when preventexecpath is set. */
    private const PATHS = [
        'cfg:*/pathto*',
        'cfg:core/aspellpath',
        'cfg:core/geoipfile',
        'cfg:core/geoip2file',
        'cfg:analytics/modeloutputdir',
        'cfg:auth_shibboleth/convert_data',
        'cfg:editor_tiny/package_source_standalone_path',
        'cfg:enrol_flatfile/location',
        'cfg:filter_algebra/path*',
        'cfg:filter_tex/path*',
    ];

    /**
     * Settings that are entered in a password field.
     *
     * @return string[] keys
     */
    public static function secrets(): array {
        return self::keys_of([\admin_setting_configpasswordunmask::class, \admin_setting_encryptedpassword::class]);
    }

    /**
     * Settings that hold a program, a file or a directory on the server.
     *
     * @return string[] keys and patterns
     */
    public static function paths(): array {
        return array_merge(self::PATHS, self::keys_of([\admin_setting_configfile::class]));
    }

    /**
     * Collects the settings of certain classes from the admin pages.
     *
     * @param string[] $classes class names, subclasses count too
     * @return string[] keys
     */
    private static function keys_of(array $classes): array {
        global $CFG;
        // The admin pages of other plugins may not work yet while Moodle is being installed or upgraded.
        if (during_initial_install() || !empty($CFG->upgraderunning)) {
            return [];
        }
        require_once($CFG->libdir . '/adminlib.php');
        $keys = [];
        self::walk(admin_get_root(false, true), $classes, $keys);
        return $keys;
    }

    /**
     * Walks through one branch of the admin tree.
     *
     * @param object $node category or page
     * @param string[] $classes class names to look for
     * @param string[] $keys keys found so far
     */
    private static function walk(object $node, array $classes, array &$keys): void {
        if ($node instanceof \admin_category) {
            foreach ($node->get_children() as $child) {
                self::walk($child, $classes, $keys);
            }
            return;
        }
        if (!$node instanceof \admin_settingpage) {
            return;
        }
        foreach ($node->settings as $setting) {
            foreach ($classes as $class) {
                if ($setting instanceof $class) {
                    $keys[] = keys::make(keys::CFG, $setting->plugin ?: 'core', $setting->name);
                    break;
                }
            }
        }
    }
}
