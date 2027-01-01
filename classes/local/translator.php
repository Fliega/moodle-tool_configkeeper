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
 * Applies the rules of a map to one value.
 *
 * Rule types: replace swaps text (case-insensitive), regex swaps by pattern, override sets a fixed value,
 * skip leaves the setting alone. Skip beats override, override beats the text rules, and the text rules
 * run one after another in their order. PHP-serialised values are translated string by string so that
 * their length prefixes stay correct, and JSON values also get the escaped-slash form of every pair.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class translator {
    /** @var string Text swap. */
    public const REPLACE = 'replace';

    /** @var string Pattern swap. */
    public const REGEX = 'regex';

    /** @var string Fixed value. */
    public const OVERRIDE = 'override';

    /** @var string Leave alone. */
    public const SKIP = 'skip';

    /** @var string Result: leave the setting alone. */
    public const ACT_SKIP = 'skip';

    /** @var string Result: a fixed value was forced. */
    public const ACT_OVERRIDE = 'override';

    /** @var string Result: the value, possibly rewritten by text rules. */
    public const ACT_KEEP = 'keep';

    /**
     * All rule types.
     *
     * @return string[]
     */
    public static function types(): array {
        return [self::REPLACE, self::REGEX, self::OVERRIDE, self::SKIP];
    }

    /**
     * Is the string a usable, delimited regular expression?
     *
     * @param string $pattern for example ~staging\.example\.com~i
     * @return bool
     */
    public static function valid_regex(string $pattern): bool {
        if ($pattern === '' || ctype_alnum($pattern[0]) || $pattern[0] === '\\') {
            return false;
        }
        return self::quietly(fn() => preg_match($pattern, '')) !== false;
    }

    /**
     * Runs a callable with PHP warnings muted, whatever error handler is installed.
     *
     * @param callable $fn the callable
     * @return mixed what the callable returned
     */
    private static function quietly(callable $fn) {
        set_error_handler(static fn() => true);
        try {
            return $fn();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Runs the rules over a value.
     *
     * @param string $key the key of the setting
     * @param string|null $value value in the snapshot, null when it is not available
     * @param array $rules rule objects or arrays with type, keypattern, findvalue, replacevalue, enabled
     * @param bool $reverse swap replace rules, ignore regex and override rules
     * @return array with action, value, rule (index of the rule that decided, or null) and issecret (a rule that
     *               is marked as secret had a part in the value)
     */
    public static function apply(string $key, ?string $value, array $rules, bool $reverse = false): array {
        $rules = array_values(array_map(fn($r) => (array) $r, $rules));
        $active = [];
        foreach ($rules as $i => $rule) {
            if (isset($rule['enabled']) && !$rule['enabled']) {
                continue;
            }
            if (!keys::matches($rule['keypattern'] ?? '*', $key)) {
                continue;
            }
            $active[$i] = $rule;
        }
        foreach ($active as $i => $rule) {
            if ($rule['type'] === self::SKIP) {
                return ['action' => self::ACT_SKIP, 'value' => $value, 'rule' => $i, 'issecret' => false];
            }
        }
        if (!$reverse) {
            foreach ($active as $i => $rule) {
                if ($rule['type'] === self::OVERRIDE) {
                    return ['action' => self::ACT_OVERRIDE,
                        'value' => self::lacks_secret($rule) ? null : (string) ($rule['replacevalue'] ?? ''), 'rule' => $i,
                        'issecret' => !empty($rule['issecret'])];
                }
            }
        }
        $decided = null;
        $sensitive = false;
        if ($value !== null) {
            foreach ($active as $i => $rule) {
                $new = self::text_rule($rule, $value, $reverse);
                if ($new !== $value) {
                    if (!$reverse && self::lacks_secret($rule)) {
                        return ['action' => self::ACT_KEEP, 'value' => null, 'rule' => $i, 'issecret' => true];
                    }
                    $value = $new;
                    $decided = $i;
                    $sensitive = $sensitive || !empty($rule['issecret']);
                }
            }
        }
        return ['action' => self::ACT_KEEP, 'value' => $value, 'rule' => $decided, 'issecret' => $sensitive];
    }

    /**
     * Is the value of a secret rule missing, because it was left out of a file or cannot be opened any more?
     *
     * Writing nothing in its place would delete the password of this system.
     *
     * @param array $rule the rule
     * @return bool
     */
    private static function lacks_secret(array $rule): bool {
        return !empty($rule['issecret']) && (string) ($rule['replacevalue'] ?? '') === '';
    }

    /**
     * Applies one text or regex rule.
     *
     * @param array $rule the rule
     * @param string $value the value
     * @param bool $reverse swap direction
     * @return string
     */
    private static function text_rule(array $rule, string $value, bool $reverse): string {
        $find = (string) ($rule['findvalue'] ?? '');
        $replace = (string) ($rule['replacevalue'] ?? '');
        if ($find === '') {
            return $value;
        }
        if ($rule['type'] === self::REGEX) {
            if ($reverse || !self::valid_regex($find)) {
                return $value;
            }
            $swap = fn(string $text): string => self::quietly(fn() => preg_replace($find, $replace, $text)) ?? $text;
            return self::replace_serialised($swap, $value) ?? $swap($value);
        }
        if ($rule['type'] !== self::REPLACE) {
            return $value;
        }
        if ($reverse) {
            [$find, $replace] = [$replace, $find];
            if ($find === '') {
                return $value;
            }
        }
        return self::replace_text($find, $replace, $value);
    }

    /**
     * Swaps text inside plain, JSON or serialised values.
     *
     * @param string $find text to find
     * @param string $replace text to put in
     * @param string $value the value
     * @return string
     */
    public static function replace_text(string $find, string $replace, string $value): string {
        $out = self::replace_serialised(fn(string $text): string => str_ireplace($find, $replace, $text), $value);
        if ($out !== null) {
            return $out;
        }
        $out = str_ireplace($find, $replace, $value);
        $first = ltrim($value)[0] ?? '';
        if (($first === '{' || $first === '[') && strpos($find, '/') !== false && json_decode($value) !== null) {
            $out = str_ireplace(str_replace('/', '\/', $find), str_replace('/', '\/', $replace), $out);
        }
        return $out;
    }

    /**
     * Swaps text in the strings of a serialised value, which stores the length of each string.
     *
     * @param callable $swap changes one string
     * @param string $value the value
     * @return string|null null if the value is not serialised
     */
    private static function replace_serialised(callable $swap, string $value): ?string {
        if (!preg_match('~^[abOsid]:~', $value) && $value !== 'N;') {
            return null;
        }
        // Classes are never loaded, and values with objects are left alone below.
        // phpcs:ignore moodle.PHP.ForbiddenFunctions.Found
        $data = self::quietly(fn() => unserialize($value, ['allowed_classes' => false]));
        if ($data === false && $value !== 'b:0;') {
            return null;
        }
        return self::has_object($data) ? $value : serialize(self::walk($data, $swap));
    }

    /**
     * Walks a structure and swaps text in every string, keys included.
     *
     * @param mixed $data the data
     * @param callable $swap changes one string
     * @return mixed
     */
    private static function walk($data, callable $swap) {
        if (is_string($data)) {
            return $swap($data);
        }
        if (is_array($data)) {
            $out = [];
            foreach ($data as $k => $v) {
                $out[is_string($k) ? $swap($k) : $k] = self::walk($v, $swap);
            }
            return $out;
        }
        return $data;
    }

    /**
     * Does the structure contain an object, which we refuse to rewrite?
     *
     * @param mixed $data the data
     * @return bool
     */
    private static function has_object($data): bool {
        if (is_object($data)) {
            return true;
        }
        if (is_array($data)) {
            foreach ($data as $v) {
                if (self::has_object($v)) {
                    return true;
                }
            }
        }
        return false;
    }
}
