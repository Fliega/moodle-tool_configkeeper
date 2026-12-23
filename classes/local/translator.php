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
 * @copyright  2026 Fliega <https://github.com/Fliega>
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
     * @return array with action, value, rule (index of the rule that decided, or null) and sensitive (a rule that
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
                return ['action' => self::ACT_SKIP, 'value' => $value, 'rule' => $i, 'sensitive' => false];
            }
        }
        if (!$reverse) {
            foreach ($active as $i => $rule) {
                if ($rule['type'] === self::OVERRIDE) {
                    return ['action' => self::ACT_OVERRIDE, 'value' => (string) ($rule['replacevalue'] ?? ''), 'rule' => $i,
                        'sensitive' => !empty($rule['sensitive'])];
                }
            }
        }
        $decided = null;
        $sensitive = false;
        if ($value !== null) {
            foreach ($active as $i => $rule) {
                $new = self::text_rule($rule, $value, $reverse);
                if ($new !== $value) {
                    $value = $new;
                    $decided = $i;
                    $sensitive = $sensitive || !empty($rule['sensitive']);
                }
            }
        }
        return ['action' => self::ACT_KEEP, 'value' => $value, 'rule' => $decided, 'sensitive' => $sensitive];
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
            $out = self::quietly(fn() => preg_replace($find, $replace, $value));
            return $out === null ? $value : $out;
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
        if (preg_match('~^[abOsid]:~', $value) || $value === 'N;') {
            // Classes are never loaded, and values with objects are left alone below.
            // phpcs:ignore moodle.PHP.ForbiddenFunctions.Found
            $data = self::quietly(fn() => unserialize($value, ['allowed_classes' => false]));
            if ($data !== false || $value === 'b:0;') {
                if (self::has_object($data)) {
                    return $value;
                }
                return serialize(self::walk($data, $find, $replace));
            }
        }
        $out = str_ireplace($find, $replace, $value);
        $first = ltrim($value)[0] ?? '';
        if (($first === '{' || $first === '[') && strpos($find, '/') !== false && json_decode($value) !== null) {
            $out = str_ireplace(str_replace('/', '\/', $find), str_replace('/', '\/', $replace), $out);
        }
        return $out;
    }

    /**
     * Walks a structure and swaps text in every string, keys included.
     *
     * @param mixed $data the data
     * @param string $find text to find
     * @param string $replace text to put in
     * @return mixed
     */
    private static function walk($data, string $find, string $replace) {
        if (is_string($data)) {
            return str_ireplace($find, $replace, $data);
        }
        if (is_array($data)) {
            $out = [];
            foreach ($data as $k => $v) {
                $out[is_string($k) ? str_ireplace($find, $replace, $k) : $k] = self::walk($v, $find, $replace);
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
