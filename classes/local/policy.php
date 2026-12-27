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
 * Decides which settings are never touched and which ones are in scope for a restore.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class policy {
    /** @var string Only settings that look environment specific, plus the include list. */
    public const MODE_DETECTED = 'detected';

    /** @var string Only settings that match the include list. */
    public const MODE_LISTED = 'listed';

    /** @var string Every setting that is not denied. */
    public const MODE_ALL = 'all';

    /** @var string[] Settings that belong to a server, but have a name that says nothing about it. */
    private const ENVIRONMENTAL = ['cfg:auth_db/name', 'cfg:search_solr/*indexname'];

    /**
     * @var string[] Settings that must never be restored. Restoring them would break upgrades or caches, or
     *               hand the system to somebody else: user, role and host ids mean something different elsewhere.
     */
    public const DENY = [
        'cfg:*/version',
        'cfg:*/release',
        'cfg:core/branch',
        'cfg:core/allversionshash',
        'cfg:core/allcomponenthash',
        'cfg:core/siteidentifier',
        'cfg:core/themerev',
        'cfg:theme_*/themerev',
        'cfg:core/jsrev',
        'cfg:core/langrev',
        'cfg:core/templaterev',
        'cfg:core/localcachedirpurged',
        'cfg:core/scheduledtaskreset',
        'cfg:core/upgraderunning',
        'cfg:core/adminsetuppending',
        'cfg:core/installedlangs',
        'cfg:core/registrationpending',
        'cfg:core/siteadmins',
        'cfg:core/siteguest',
        'cfg:core/guestroleid',
        'cfg:core/notloggedinroleid',
        'cfg:core/defaultuserroleid',
        'cfg:core/defaultfrontpageroleid',
        'cfg:core/creatornewroleid',
        'cfg:core/restorernewroleid',
        'cfg:core/profileroles',
        'cfg:core/gradebookroles',
        'cfg:core/coursecontact',
        'cfg:core/mnet_localhost_id',
        'cfg:core/mnet_all_hosts_id',
        'cfg:core/preventexecpath',
        'cfg:core/lastcron',
        'cfg:*/*lastrun*',
        'cfg:*/*timestamp',
        'cfg:*/*lastcheck*',
        'cfg:*/*lastsync*',
    ];

    /** @var string[] Patterns the admin added to the include list. */
    private array $include;

    /** @var string[] Patterns the admin added to the exclude list. */
    private array $exclude;

    /** @var string[] Extra patterns that mark a secret. */
    private array $secret;

    /** @var string[] Host names of this system. */
    private array $hosts;

    /**
     * Constructor.
     *
     * @param string[] $include always in scope (and the only ones in listed mode)
     * @param string[] $exclude never touched
     * @param string[] $secret extra secret patterns
     * @param string[] $hosts host names of this system
     */
    public function __construct(array $include = [], array $exclude = [], array $secret = [], array $hosts = []) {
        $this->include = $include;
        $this->exclude = $exclude;
        $this->secret = $secret;
        $this->hosts = $hosts;
    }

    /**
     * Is the key off limits, and why?
     *
     * @param string $key the key
     * @return string|null 'denied' for the built-in list, 'excluded' for the admin list, null when allowed
     */
    public function denial(string $key): ?string {
        if (keys::matches_any(self::DENY, $key)) {
            return 'denied';
        }
        return keys::matches_any($this->exclude, $key) ? 'excluded' : null;
    }

    /**
     * Works out the two flags stored with an item.
     *
     * @param string $key the key
     * @param string $value the current value
     * @return bool[] sensitive, environmental
     */
    public function classify(string $key, string $value): array {
        [, , $field] = keys::parse($key);
        [$sensitive, $environmental] = detector::classify($field, $value, $this->hosts);
        if (keys::matches_any($this->secret, $key)) {
            $sensitive = $environmental = true;
        }
        if (keys::matches_any([...self::ENVIRONMENTAL, ...$this->include], $key)) {
            $environmental = true;
        }
        return [$sensitive, $environmental];
    }

    /**
     * Is the item inside the scope of the chosen mode?
     *
     * @param string $mode one of the MODE constants
     * @param string $key the key
     * @param bool $environmental the flag stored with the item
     * @return bool
     */
    public function in_scope(string $mode, string $key, bool $environmental): bool {
        $listed = keys::matches_any($this->include, $key);
        switch ($mode) {
            case self::MODE_ALL:
                return true;
            case self::MODE_LISTED:
                return $listed;
            default:
                return $environmental || $listed;
        }
    }
}
