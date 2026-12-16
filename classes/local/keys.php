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
 * Setting keys and the wildcard patterns that match them.
 *
 * Every setting has one key that looks like adapter:scope/field, for example
 * cfg:auth_oidc/clientsecret or oauth2:Microsoft/endpoint:token_endpoint. The key never contains a
 * database id, because ids differ from system to system and keys must not.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class keys {
    /** @var string Adapter id for the config and config_plugins tables. */
    public const CFG = 'cfg';

    /** @var string Adapter id for OAuth 2 issuers and endpoints. */
    public const OAUTH2 = 'oauth2';

    /** @var string Adapter id for external tool (LTI) definitions. */
    public const LTI = 'lti';

    /**
     * Builds a key.
     *
     * @param string $adapter adapter id
     * @param string $scope plugin, issuer or tool name
     * @param string $field setting name
     * @return string
     */
    public static function make(string $adapter, string $scope, string $field): string {
        return $adapter . ':' . $scope . '/' . $field;
    }

    /**
     * Splits a key into adapter, scope and field.
     *
     * @param string $key the key
     * @return string[] adapter, scope, field
     * @throws \InvalidArgumentException when the key has no valid shape
     */
    public static function parse(string $key): array {
        if (!preg_match('~^([a-z0-9]+):(.*)/([^/]*)$~s', $key, $m)) {
            throw new \InvalidArgumentException('Not a valid key: ' . $key);
        }
        return [$m[1], $m[2], $m[3]];
    }

    /**
     * Tests a key against one wildcard pattern. A star matches any run of characters, case is ignored.
     *
     * @param string $pattern pattern, for example one that starts with cfg:auth_ and ends with a star
     * @param string $key the key
     * @return bool
     */
    public static function matches(string $pattern, string $key): bool {
        $parts = array_map(fn($p) => preg_quote($p, '~'), explode('*', $pattern));
        return (bool) preg_match('~^' . implode('.*', $parts) . '$~is', $key);
    }

    /**
     * Tests a key against several patterns.
     *
     * @param string[] $patterns patterns
     * @param string $key the key
     * @return bool true when at least one pattern matches
     */
    public static function matches_any(array $patterns, string $key): bool {
        foreach ($patterns as $pattern) {
            if (self::matches($pattern, $key)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Turns the text of a settings box into a list of patterns. Blank lines and lines starting with # are dropped.
     *
     * @param string $text one pattern per line
     * @return string[]
     */
    public static function patterns_from_text(string $text): array {
        $out = [];
        foreach (preg_split('~\R~', $text) as $line) {
            $line = trim($line);
            if ($line !== '' && $line[0] !== '#') {
                $out[] = $line;
            }
        }
        return $out;
    }
}
