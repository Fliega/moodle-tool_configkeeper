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
 * Compares a snapshot with the system as it is now and says what a restore would do.
 *
 * Only settings that are in the snapshot are ever looked at. Settings that appeared after the snapshot,
 * for example from an upgrade, are not in it and therefore are never touched.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class planner {
    /** @var string The value differs and will be written. */
    public const CHANGE = 'change';

    /** @var string Nothing to do, the value already matches. */
    public const SAME = 'same';

    /** @var string The setting no longer exists on this system. */
    public const GONE = 'gone';

    /** @var string The setting is fixed in config.php, or config.php forbids changing it. */
    public const LOCKED = 'locked';

    /** @var string On the built-in never-touch list. */
    public const DENIED = 'denied';

    /** @var string On the admin's exclude list. */
    public const EXCLUDED = 'excluded';

    /** @var string A skip rule of the map applies. */
    public const SKIPPED = 'skipped';

    /** @var string Not environment specific, so not part of this restore. */
    public const OUTOFSCOPE = 'outofscope';

    /** @var string A secret that the snapshot does not hold, for example an export without passphrase. */
    public const NOSECRET = 'nosecret';

    /**
     * Status values in the order they are shown.
     *
     * @return string[]
     */
    public static function statuses(): array {
        return [self::CHANGE, self::LOCKED, self::GONE, self::NOSECRET, self::SAME, self::SKIPPED,
            self::OUTOFSCOPE, self::EXCLUDED, self::DENIED];
    }

    /**
     * Builds the plan.
     *
     * @param array $items snapshot items with id, itemkey, value (null if unknown), issecret, environmental
     * @param target $target the system to compare with
     * @param array $rules map rules
     * @param policy $policy never-touch and scope rules
     * @param string $mode one of the policy MODE constants
     * @param bool $reverse apply the map backwards
     * @return array rows with id, key, status, current, target, original, rule, issecret, environmental
     */
    public static function plan(
        array $items,
        target $target,
        array $rules,
        policy $policy,
        string $mode,
        bool $reverse = false
    ): array {
        $rows = [];
        foreach ($items as $item) {
            $item = (object) $item;
            $row = [
                'id' => $item->id ?? 0,
                'key' => $item->itemkey,
                'status' => self::SAME,
                'current' => null,
                'target' => null,
                'original' => $item->value,
                'rule' => null,
                'issecret' => !empty($item->issecret) || $policy->classify($item->itemkey, (string) $item->value)[0],
                'environmental' => !empty($item->environmental),
            ];
            $row['status'] = self::decide($row, $item, $target, $rules, $policy, $mode, $reverse);
            $rows[] = $row;
        }
        $order = array_flip(self::statuses());
        usort($rows, fn($a, $b) => [$order[$a['status']], $a['key']] <=> [$order[$b['status']], $b['key']]);
        return $rows;
    }

    /**
     * Decides the status of one item and fills in the current and target values.
     *
     * @param array $row the row, updated in place
     * @param \stdClass $item the snapshot item
     * @param target $target the system
     * @param array $rules map rules
     * @param policy $policy policy
     * @param string $mode mode
     * @param bool $reverse reverse
     * @return string the status
     */
    private static function decide(
        array &$row,
        \stdClass $item,
        target $target,
        array $rules,
        policy $policy,
        string $mode,
        bool $reverse
    ): string {
        $denial = $policy->denial($item->itemkey);
        if ($denial !== null) {
            return $denial;
        }
        $result = translator::apply($item->itemkey, $item->value, $rules, $reverse);
        $row['rule'] = $result['rule'];
        $row['issecret'] = $row['issecret'] || $result['issecret'];
        if ($result['action'] === translator::ACT_SKIP) {
            return self::SKIPPED;
        }
        $forced = $result['action'] === translator::ACT_OVERRIDE;
        if (!$forced && !$policy->in_scope($mode, $item->itemkey, !empty($item->environmental))) {
            return self::OUTOFSCOPE;
        }
        if ($result['value'] === null) {
            return self::NOSECRET;
        }
        $row['target'] = $result['value'];
        $row['current'] = $target->get($item->itemkey);
        // The value of today is shown next to the new one, and can hold a password that the snapshot does not have.
        $row['issecret'] = $row['issecret'] || detector::is_secret_value($row['current'])
            || detector::is_secret_value($row['target']);
        if ($row['current'] === null) {
            return self::GONE;
        }
        if ($target->is_locked($item->itemkey)) {
            return self::LOCKED;
        }
        return $row['current'] === $row['target'] ? self::SAME : self::CHANGE;
    }

    /**
     * Counts rows per status.
     *
     * @param array $rows rows from plan()
     * @return int[] status => count, every status present
     */
    public static function summary(array $rows): array {
        $out = array_fill_keys(self::statuses(), 0);
        foreach ($rows as $row) {
            $out[$row['status']]++;
        }
        return $out;
    }
}
