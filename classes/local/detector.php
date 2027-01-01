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
 * Guesses which settings belong to the environment and which ones are secrets.
 *
 * It is a heuristic and says so. A setting is environment specific when its name sounds like an address,
 * credential or identifier, or when its value looks like a URL, host name, e-mail address or IP address,
 * or when it contains one of the host names of this system.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class detector {
    /** @var string Name fragments that mark a secret. */
    private const SECRET = '~(password|passwd|passphrase|secret|token|apikey|api_key|privatekey|private_key|'
        . 'signingkey|accesskey|credential|salt|(^|_)pw$|(?<!by|com|grade)pass$)~i';

    /** @var string Name fragments that say a "secret-looking" name is really a policy or a number. */
    private const NOT_SECRET = '~(policy|length|reuse|lockout|expir|lifetime|duration|timeout|limit|digits|'
        . 'upper|lower|nonalphanum|forgot|reset|change|required|enable|disable|show|display|endpoint)~i';

    /** @var string Name fragments that point at something tied to one environment. */
    private const NAME = '~(url|uri|endpoint|host|server|domain|baseurl|webhook|smtp|ldap|proxy|callback|redirect|'
        . 'clientid|client_id|tenant|bucket|region|sitekey|accountid|cdn|noreply|sender|replyto|mailbox|address)~i';

    /** @var string Names of what belongs to a secret: restored alone, a password or private key would not fit its other half. */
    private const COUNTERPART = '~(public_?key|consumer_?key|resourcekey|s3key|key_?id|(^|_)kid$|(?<!ios)app_?id$|bind_?dn$|'
        . 'db_?name$|db_?port$|(^|_|db|sql|house|scale|api|smtp|proxy|bind|auth)user(name)?$)~i';

    /** @var string Values that are secret whatever the setting is called: private keys, and addresses with a password. */
    private const SECRET_VALUE = '~-----BEGIN [A-Z ]*PRIVATE KEY-----|://[^\s/:@?#]*:[^\s/@?#]+@~';

    /** @var string File extensions that make a dotted value a file name and not a host. */
    private const FILEEXT = '~\.(php|html?|js|css|png|jpe?g|gif|svg|xml|json|txt|csv|zip|pdf|mp[34]|webp|ico|woff2?)$~i';

    /**
     * Does this setting name look like a secret?
     *
     * @param string $field the setting name
     * @return bool
     */
    public static function is_secret_name(string $field): bool {
        return preg_match(self::SECRET, $field) === 1 && preg_match(self::NOT_SECRET, $field) !== 1;
    }

    /**
     * Does the value give away a secret, although the name of the setting does not say so?
     *
     * @param string|null $value the value
     * @return bool
     */
    public static function is_secret_value(?string $value): bool {
        return $value !== null && preg_match(self::SECRET_VALUE, $value) === 1;
    }

    /**
     * Does the value look like something that differs between systems?
     *
     * @param string $value the value
     * @param string[] $hosts host names of this system, for example the host of wwwroot
     * @return bool
     */
    public static function value_looks_environmental(string $value, array $hosts = []): bool {
        $value = trim($value);
        foreach ($hosts as $host) {
            if ($host !== '' && stripos($value, $host) !== false) {
                return true;
            }
        }
        if ($value === '' || strlen($value) > 4000) {
            return false;
        }
        if (preg_match('~[a-z][a-z0-9+.-]*://[^\s/]+~i', $value)) {
            return true;
        }
        if (preg_match('~^[^@\s]+@[^@\s]+\.[a-z]{2,}$~i', $value)) {
            return true;
        }
        if (preg_match('~^\d{1,3}(\.\d{1,3}){3}(:\d+)?$~', $value)) {
            return true;
        }
        return preg_match('~^[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,24}(:\d+)?(/\S*)?$~i', $value) === 1
            && preg_match(self::FILEEXT, $value) !== 1;
    }

    /**
     * Combines name and value into the two flags stored with every item.
     *
     * @param string $field the setting name
     * @param string $value the current value
     * @param string[] $hosts host names of this system
     * @return bool[] sensitive, environmental
     */
    public static function classify(string $field, string $value, array $hosts = []): array {
        $sensitive = self::is_secret_name($field) || self::is_secret_value($value);
        $environmental = $sensitive
            || preg_match(self::NAME, $field) === 1
            || preg_match(self::COUNTERPART, $field) === 1
            || self::value_looks_environmental($value, $hosts);
        return [$sensitive, $environmental];
    }
}
