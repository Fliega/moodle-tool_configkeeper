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
 * Reads and writes the export file: plain JSON you can diff, with secrets either left out or locked.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class snapshot_file {
    /** @var int File format version. */
    public const FORMAT = 1;

    /**
     * Writes the file.
     *
     * @param array $meta label, environment, wwwroot, release, created and so on
     * @param array $items items with itemkey, value, sensitive, environmental
     * @param array $rules map rules with type, keypattern, findvalue, replacevalue, sensitive, enabled
     * @param string|null $passphrase locks secrets when given, otherwise secrets are left out
     * @param int $iterations key derivation rounds, only tests lower it
     * @return string JSON
     */
    public static function build(
        array $meta,
        array $items,
        array $rules,
        ?string $passphrase,
        int $iterations = export_crypto::ITERATIONS
    ): string {
        $secrets = [];
        $out = [];
        foreach ($items as $item) {
            $item = (object) $item;
            $entry = ['key' => $item->itemkey, 'sensitive' => !empty($item->sensitive),
                'environmental' => !empty($item->environmental)];
            if (!empty($item->sensitive)) {
                if ($passphrase !== null && $passphrase !== '' && $item->value !== null) {
                    $secrets['item:' . $item->itemkey] = $item->value;
                }
            } else {
                $entry['value'] = $item->value;
            }
            $out[] = $entry;
        }
        $outrules = [];
        foreach (array_values($rules) as $n => $rule) {
            $rule = (array) $rule;
            $entry = [
                'type' => $rule['type'],
                'keypattern' => $rule['keypattern'] ?? '*',
                'find' => $rule['findvalue'] ?? '',
                'sensitive' => !empty($rule['sensitive']),
                'enabled' => !isset($rule['enabled']) || !empty($rule['enabled']),
            ];
            if (!empty($rule['sensitive'])) {
                if ($passphrase !== null && $passphrase !== '') {
                    $secrets['rule:' . $n] = (string) ($rule['replacevalue'] ?? '');
                }
            } else {
                $entry['replace'] = $rule['replacevalue'] ?? '';
            }
            $outrules[] = $entry;
        }
        $doc = ['format' => self::FORMAT, 'meta' => $meta, 'items' => $out, 'rules' => $outrules];
        if ($secrets) {
            $doc['secrets'] = export_crypto::encrypt(json_encode($secrets), $passphrase, $iterations);
        }
        return json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
    }

    /**
     * Reads the file.
     *
     * @param string $json the file content
     * @param string|null $passphrase passphrase to unlock secrets
     * @return array meta, items (itemkey, value, sensitive, environmental), rules, locked (bool, secrets present
     *               but not unlocked)
     * @throws file_exception when the file is not usable
     */
    public static function parse(string $json, ?string $passphrase): array {
        $doc = json_decode($json, true);
        if (!is_array($doc) || !isset($doc['format'], $doc['items']) || !is_array($doc['items'])) {
            throw new file_exception('error_notafile');
        }
        if ((int) $doc['format'] !== self::FORMAT) {
            throw new file_exception('error_fileformat');
        }
        $secrets = [];
        $locked = false;
        if (!empty($doc['secrets'])) {
            if ($passphrase === null || $passphrase === '') {
                $locked = true;
            } else {
                $secrets = json_decode(export_crypto::decrypt($doc['secrets'], $passphrase), true) ?: [];
            }
        }
        $items = [];
        foreach ($doc['items'] as $entry) {
            if (!isset($entry['key']) || !is_string($entry['key'])) {
                throw new file_exception('error_notafile');
            }
            try {
                keys::parse($entry['key']);
            } catch (\InvalidArgumentException $e) {
                throw new file_exception('error_notafile');
            }
            $sensitive = !empty($entry['sensitive']);
            $value = $sensitive ? ($secrets['item:' . $entry['key']] ?? null) : ($entry['value'] ?? null);
            $items[] = (object) ['itemkey' => $entry['key'], 'value' => $value === null ? null : (string) $value,
                'sensitive' => $sensitive ? 1 : 0, 'environmental' => !empty($entry['environmental']) ? 1 : 0];
        }
        $rules = [];
        foreach (($doc['rules'] ?? []) as $n => $entry) {
            $type = $entry['type'] ?? '';
            if (!in_array($type, translator::types(), true)) {
                throw new file_exception('error_notafile');
            }
            $sensitive = !empty($entry['sensitive']);
            $replace = $sensitive ? ($secrets['rule:' . $n] ?? '') : ($entry['replace'] ?? '');
            $rules[] = (object) ['type' => $type, 'keypattern' => (string) ($entry['keypattern'] ?? '*'),
                'findvalue' => (string) ($entry['find'] ?? ''), 'replacevalue' => (string) $replace,
                'sensitive' => $sensitive ? 1 : 0, 'enabled' => !isset($entry['enabled']) || !empty($entry['enabled']) ? 1 : 0];
        }
        return ['meta' => (array) ($doc['meta'] ?? []), 'items' => $items, 'rules' => $rules, 'locked' => $locked];
    }
}
