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

use tool_configkeeper\adapter\config_adapter;

/**
 * Applies a plan to this system and rolls it back again.
 *
 * Every write is read back, and every value that was replaced is kept so that the whole run can be undone.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class run_manager {
    /** @var int Seconds to wait for another restore. */
    private const PATIENCE = 5;

    /** @var live_target the system to write to */
    private live_target $target;

    /** @var policy|null the policy, null until the configured one is needed */
    private ?policy $policy;

    /**
     * Constructor.
     *
     * @param live_target|null $target the system, this one when null
     * @param policy|null $policy the policy, the configured one when null
     */
    public function __construct(?live_target $target = null, ?policy $policy = null) {
        // The settings of all plugins together can need more than the usual limit of a web page.
        raise_memory_limit(MEMORY_HUGE);
        \core_php_time_limit::raise();
        $this->target = $target ?? new live_target();
        $this->policy = $policy;
    }

    /**
     * The policy in use.
     *
     * @return policy
     */
    private function policy(): policy {
        return $this->policy ??= settings_reader::policy();
    }

    /**
     * Builds the plan for a snapshot against this system.
     *
     * @param int $snapid snapshot id
     * @param int $mapid map id, 0 for none
     * @param string $mode policy mode
     * @param bool $reverse apply the map backwards
     * @return array plan rows, see planner::plan()
     */
    public function plan(int $snapid, int $mapid, string $mode, bool $reverse = false): array {
        global $DB;
        // Without the map, values of the other system would be written as they are.
        $DB->get_record('tool_configkeeper_snap', ['id' => $snapid], 'id', MUST_EXIST);
        if ($mapid) {
            $DB->get_record('tool_configkeeper_map', ['id' => $mapid], 'id', MUST_EXIST);
        }
        $items = (new snapshot_manager($this->target, $this->policy()))->items($snapid);
        $rules = $mapid ? (new map_repository())->rules($mapid) : [];
        return planner::plan($items, $this->target, $rules, $this->policy(), $mode, $reverse);
    }

    /**
     * Writes the planned changes.
     *
     * The plan is built again here, so nothing the browser sent is trusted except which items to include.
     *
     * @param int $snapid snapshot id
     * @param int $mapid map id, 0 for none
     * @param string $mode policy mode
     * @param bool $reverse apply the map backwards
     * @param int[]|null $itemids snapshot item ids to include, null for every change in the plan
     * @param int $userid who does it
     * @param bool $purge purge caches afterwards
     * @param string[]|null $seen fingerprints of the rows as they were shown, by item id. Rows that look different now are not
     *                            written. Null if nobody has seen them
     * @param string $secret the secret of the fingerprints
     * @return \stdClass the run record
     */
    public function apply(
        int $snapid,
        int $mapid,
        string $mode,
        bool $reverse,
        ?array $itemids,
        int $userid,
        bool $purge = true,
        ?array $seen = null,
        string $secret = ''
    ): \stdClass {
        return $this->alone(
            fn() => $this->write($snapid, $mapid, $mode, $reverse, $itemids, $userid, $purge, $seen, $secret)
        );
    }

    /**
     * Stands for the two values of a row, without giving them away. Shows whether the plan is still what somebody has seen.
     *
     * @param array $row row of a plan
     * @param string $secret a secret that the browser does not know
     * @return string
     */
    public static function fingerprint(array $row, string $secret): string {
        return substr(hash_hmac('sha256', json_encode([$row['current'], $row['target']]), $secret), 0, 16);
    }

    /**
     * Runs something while no other restore or rollback writes.
     *
     * @param callable $work
     * @return \stdClass what the work returned
     */
    private function alone(callable $work): \stdClass {
        $lock = \core\lock\lock_config::get_lock_factory('tool_configkeeper')->get_lock('restore', self::PATIENCE);
        if (!$lock) {
            throw new \moodle_exception('error_busy', 'tool_configkeeper');
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }

    /**
     * Writes the planned changes, see apply().
     *
     * @param int $snapid
     * @param int $mapid
     * @param string $mode
     * @param bool $reverse
     * @param int[]|null $itemids
     * @param int $userid
     * @param bool $purge
     * @param string[]|null $seen
     * @param string $secret
     * @return \stdClass
     */
    private function write(
        int $snapid,
        int $mapid,
        string $mode,
        bool $reverse,
        ?array $itemids,
        int $userid,
        bool $purge,
        ?array $seen,
        string $secret
    ): \stdClass {
        global $DB;
        $rows = array_filter($this->plan($snapid, $mapid, $mode, $reverse), function ($row) use ($itemids) {
            return $row['status'] === planner::CHANGE && ($itemids === null || in_array((int) $row['id'], $itemids, true));
        });
        $snap = $DB->get_record('tool_configkeeper_snap', ['id' => $snapid]);
        $map = $mapid ? $DB->get_record('tool_configkeeper_map', ['id' => $mapid]) : null;
        $run = (object) [
            'snapid' => $snapid, 'snapname' => $snap ? $snap->name : '', 'mapid' => $mapid,
            'mapname' => $map ? $map->name : '', 'mode' => $mode, 'reverse' => $reverse ? 1 : 0, 'status' => 'applied',
            'applied' => 0, 'failed' => 0, 'userid' => $userid, 'timecreated' => time(),
        ];
        $run->id = $DB->insert_record('tool_configkeeper_run', $run);
        foreach ($rows as $row) {
            $change = (object) [
                'runid' => $run->id, 'itemkey' => $row['key'], 'issecret' => $row['issecret'] ? 1 : 0,
                'oldvalue' => $this->store($row['current'], $row['issecret']),
                'newvalue' => $this->store($row['target'], $row['issecret']), 'status' => 'applied', 'message' => '',
            ];
            // Noted before it is written: if PHP is stopped here, the history still has the old value.
            $change->id = $DB->insert_record('tool_configkeeper_change', $change);
            $DB->set_field('tool_configkeeper_run', 'applied', ++$run->applied, ['id' => $run->id]);
            $problem = $seen !== null && ($seen[$row['id']] ?? '') !== self::fingerprint($row, $secret)
                ? get_string('error_changedplan', 'tool_configkeeper') : $this->set($row);
            if ($problem !== null) {
                $change->status = 'failed';
                $change->message = \core_text::substr($problem, 0, 250);
                $DB->update_record('tool_configkeeper_change', $change);
                $run->applied--;
                $run->failed++;
            }
        }
        $DB->update_record('tool_configkeeper_run', $run);
        if ($purge && $run->applied && $this->purge_wanted()) {
            purge_all_caches();
        }
        \tool_configkeeper\event\run_applied::create([
            'context' => \context_system::instance(), 'objectid' => $run->id,
            'other' => ['applied' => $run->applied, 'failed' => $run->failed],
        ])->trigger();
        return $run;
    }

    /**
     * Writes one setting. A value that the system stores differently does not stay.
     *
     * @param array $row row of the plan
     * @return string|null what went wrong, null if it was written
     */
    private function set(array $row): ?string {
        try {
            $this->target->set($row['key'], $row['target']);
            $now = $this->target->get($row['key']);
            if ($now === $row['target']) {
                $this->log_change($row['key'], $row['current'], $row['target'], $row['issecret']);
                return null;
            }
            if ($now !== $row['current']) {
                $this->target->set($row['key'], $row['current']);
            }
            return get_string('error_notstored', 'tool_configkeeper');
        } catch (\Throwable $e) {
            return $e->getMessage();
        }
    }

    /**
     * Puts the old values back.
     *
     * A setting is only restored while it still holds the value the run wrote. If someone changed it
     * since, it is reported as a conflict and left alone. The same goes for settings that may not be written
     * at all.
     *
     * @param int $runid run id
     * @param int $userid who does it
     * @param bool $purge purge caches afterwards
     * @return \stdClass the run record, with a conflicts count
     */
    public function rollback(int $runid, int $userid, bool $purge = true): \stdClass {
        return $this->alone(fn() => $this->undo($runid, $purge));
    }

    /**
     * Puts the old values back, see rollback().
     *
     * @param int $runid
     * @param bool $purge
     * @return \stdClass
     */
    private function undo(int $runid, bool $purge): \stdClass {
        global $DB;
        $run = $DB->get_record('tool_configkeeper_run', ['id' => $runid], '*', MUST_EXIST);
        if ($run->status === 'rolledback') {
            throw new \moodle_exception('error_alreadyrolledback', 'tool_configkeeper');
        }
        // What was left alone the first time is tried again.
        $select = "runid = ? AND status IN ('applied', 'conflict')";
        $changes = $DB->get_records_select('tool_configkeeper_change', $select, [$runid], 'id DESC');
        $conflicts = 0;
        $restored = 0;
        foreach ($changes as $change) {
            $expected = $this->fetch($change->newvalue, $change->issecret);
            $old = $this->fetch($change->oldvalue, $change->issecret);
            if ($this->policy()->denial($change->itemkey) === 'denied' || $this->target->is_locked($change->itemkey)) {
                $change->status = 'conflict';
                $change->message = get_string('error_protected', 'tool_configkeeper');
                $conflicts++;
            } else if ($old !== null && $this->target->get($change->itemkey) === $old) {
                // It has the old value already: somebody put it back, or the run was stopped before it was written.
                $change->status = 'rolledback';
                $change->message = '';
                $restored++;
            } else if ($this->target->get($change->itemkey) !== $expected || $old === null) {
                $change->status = 'conflict';
                $change->message = get_string('error_changedsince', 'tool_configkeeper');
                $conflicts++;
            } else {
                try {
                    $this->target->set($change->itemkey, $old);
                    $change->status = 'rolledback';
                    $change->message = '';
                    $restored++;
                    $this->log_change($change->itemkey, $expected, $old, (bool) $change->issecret);
                } catch (\Throwable $e) {
                    $change->status = 'conflict';
                    $change->message = \core_text::substr($e->getMessage(), 0, 250);
                    $conflicts++;
                }
            }
            $DB->update_record('tool_configkeeper_change', $change);
        }
        $run->status = $conflicts ? 'partial' : 'rolledback';
        $DB->update_record('tool_configkeeper_run', $run);
        if ($purge && $restored && $this->purge_wanted()) {
            purge_all_caches();
        }
        \tool_configkeeper\event\run_rolledback::create([
            'context' => \context_system::instance(), 'objectid' => $run->id,
            'other' => ['restored' => $restored, 'conflicts' => $conflicts],
        ])->trigger();
        $run->conflicts = $conflicts;
        $run->restored = $restored;
        return $run;
    }

    /**
     * Has the admin switched cache purging off?
     *
     * @return bool
     */
    private function purge_wanted(): bool {
        return get_config('tool_configkeeper', 'purgeafter') !== '0';
    }

    /**
     * Adds a written site or plugin setting to Moodle's list of configuration changes. Secrets are masked.
     *
     * @param string $key the key
     * @param string|null $old the value before
     * @param string $new the value written
     * @param bool $sensitive whether it is a secret
     */
    private function log_change(string $key, ?string $old, string $new, bool $sensitive): void {
        [$adapter, $scope, $field] = keys::parse($key);
        if ($adapter !== keys::CFG) {
            return;
        }
        $mask = fn($value) => $sensitive && $value !== null && $value !== '' ? '********' : $value;
        add_to_config_log($field, $mask($old), $mask($new), $scope === config_adapter::CORE ? null : $scope);
    }

    /**
     * Prepares a value for the change table.
     *
     * @param string|null $value the value
     * @param bool $sensitive whether to seal it
     * @return string|null
     */
    private function store(?string $value, bool $sensitive): ?string {
        return ($sensitive && $value !== null) ? vault::seal($value) : $value;
    }

    /**
     * Reads a value from the change table.
     *
     * @param string|null $value the stored value
     * @param int|bool $sensitive whether it is sealed
     * @return string|null
     */
    private function fetch(?string $value, $sensitive): ?string {
        return $sensitive ? vault::open($value) : $value;
    }
}
