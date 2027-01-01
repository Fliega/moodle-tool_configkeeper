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
 * Saves, reads, exports and imports snapshots.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class snapshot_manager {
    /** @var live_target the system to read from */
    private live_target $target;

    /** @var policy|null the policy used to flag items, null until the configured one is needed */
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
     * Saves every setting of this system.
     *
     * @param string $name label of the snapshot
     * @param string $environment label of this system, for example live
     * @param string $note free text
     * @param int $userid who did it, 0 for the system
     * @param string $source capture or auto
     * @return \stdClass the snapshot record, with a warnings array
     */
    public function capture(
        string $name,
        string $environment = '',
        string $note = '',
        int $userid = 0,
        string $source = 'capture'
    ): \stdClass {
        global $DB, $CFG;
        $policy = $this->policy();
        $transaction = $DB->start_delegated_transaction();
        $snap = (object) [
            'name' => $name, 'environment' => $environment, 'wwwroot' => $CFG->wwwroot, 'moodlerelease' => $CFG->release ?? '',
            'source' => $source, 'itemcount' => 0, 'note' => $note, 'userid' => $userid, 'timecreated' => time(),
        ];
        $snap->id = $this->add($snap);
        $warnings = [];
        $batch = [];
        $known = [];
        $count = 0;
        foreach ($this->target->adapters() as $adapter) {
            foreach ($adapter->collect() as $key => $value) {
                if (\core_text::strlen($key) > snapshot_file::MAXKEY) {
                    $warnings[] = 'name too long, skipped: ' . $key;
                    continue;
                }
                if (isset($known[$this->fold($key)])) {
                    $warnings[] = 'the database takes the name for that of another setting, skipped: ' . $key;
                    continue;
                }
                $known[$this->fold($key)] = true;
                [$sensitive, $environmental] = $policy->classify($key, $value);
                $batch[] = (object) [
                    'snapid' => $snap->id, 'itemkey' => $key,
                    'value' => $sensitive ? vault::seal($value) : $value,
                    'issecret' => $sensitive ? 1 : 0, 'environmental' => $environmental ? 1 : 0,
                ];
                $count++;
                if (count($batch) >= 500) {
                    $DB->insert_records('tool_configkeeper_item', $batch);
                    $batch = [];
                }
            }
            $warnings = array_merge($warnings, $adapter->warnings());
        }
        if ($batch) {
            $DB->insert_records('tool_configkeeper_item', $batch);
        }
        $DB->set_field('tool_configkeeper_snap', 'itemcount', $count, ['id' => $snap->id]);
        $snap->itemcount = $count;
        $transaction->allow_commit();
        \tool_configkeeper\event\snapshot_created::create([
            'context' => \context_system::instance(), 'objectid' => $snap->id, 'other' => ['items' => $count],
        ])->trigger();
        $snap->warnings = array_values(array_unique($warnings));
        return $snap;
    }

    /**
     * The form in which the database compares a key. MySQL and MariaDB ignore case and accents in the unique index.
     *
     * @param string $key the key
     * @return string
     */
    private function fold(string $key): string {
        global $DB;
        if ($DB->get_dbfamily() !== 'mysql') {
            return $key;
        }
        return \core_text::strtolower(preg_match('~[^\x00-\x7f]~', $key) ? \core_text::specialtoascii($key) : $key);
    }

    /**
     * Saves the record of a snapshot. Its labels come from settings and files, so they are cut to what fits.
     *
     * @param \stdClass $snap
     * @return int
     */
    private function add(\stdClass $snap): int {
        global $DB;
        foreach (['name' => 255, 'environment' => 100, 'wwwroot' => 255, 'moodlerelease' => 100] as $field => $length) {
            $snap->$field = \core_text::substr($snap->$field, 0, $length);
        }
        return $DB->insert_record('tool_configkeeper_snap', $snap);
    }

    /**
     * Reads the items of a snapshot. Secrets are opened, those that cannot be opened come back as null.
     *
     * An item counts as a secret when it was saved as one, or when it is recognised as one today.
     *
     * @param int $snapid snapshot id
     * @return \stdClass[] items with id, itemkey, value, issecret, environmental
     */
    public function items(int $snapid): array {
        global $DB;
        $items = $DB->get_records('tool_configkeeper_item', ['snapid' => $snapid], 'itemkey');
        foreach ($items as $item) {
            if ($item->issecret) {
                $item->value = vault::open($item->value);
                continue;
            }
            // A snapshot of an earlier version may not know yet what is recognised now.
            [$secret, $environmental] = $this->policy()->classify($item->itemkey, (string) $item->value);
            $item->issecret = $secret ? 1 : 0;
            $item->environmental = $environmental || $item->environmental ? 1 : 0;
        }
        return $items;
    }

    /**
     * Encrypts stored values that are recognised as secrets now, but were not when they were saved.
     *
     * @return int how many rows were changed
     */
    public function protect_stored_secrets(): int {
        global $DB;
        $count = 0;
        $rs = $DB->get_recordset('tool_configkeeper_item', ['issecret' => 0], 'id', 'id, itemkey, value');
        foreach ($rs as $row) {
            if ($this->policy()->classify($row->itemkey, (string) $row->value)[0]) {
                $DB->update_record('tool_configkeeper_item', (object) [
                    'id' => $row->id, 'value' => $row->value === null ? null : vault::seal($row->value),
                    'issecret' => 1, 'environmental' => 1,
                ]);
                $count++;
            }
        }
        $rs->close();

        $secrets = [];
        foreach ($DB->get_records('tool_configkeeper_run', null, 'id', 'id, mapid') as $run) {
            $rules = $run->mapid ? (new map_repository())->rules((int) $run->mapid) : [];
            $secrets[$run->id] = array_column(
                array_filter($rules, fn($r) => $r->issecret && $r->replacevalue !== ''),
                'replacevalue'
            );
        }
        $rs = $DB->get_recordset('tool_configkeeper_change', ['issecret' => 0], 'id', 'id, runid, itemkey, oldvalue, newvalue');
        foreach ($rs as $row) {
            $secret = $this->policy()->classify($row->itemkey, (string) $row->newvalue)[0]
                || detector::is_secret_value($row->oldvalue);
            foreach ($secrets[$row->runid] ?? [] as $text) {
                $secret = $secret || strpos((string) $row->newvalue, $text) !== false;
            }
            if ($secret) {
                $DB->update_record('tool_configkeeper_change', (object) [
                    'id' => $row->id, 'issecret' => 1,
                    'oldvalue' => $row->oldvalue === null ? null : vault::seal($row->oldvalue),
                    'newvalue' => $row->newvalue === null ? null : vault::seal($row->newvalue),
                ]);
                $count++;
            }
        }
        $rs->close();
        return $count;
    }

    /**
     * Deletes a snapshot and its items. Applied runs keep their history.
     *
     * @param int $snapid snapshot id
     */
    public function delete(int $snapid): void {
        global $DB;
        $DB->delete_records('tool_configkeeper_item', ['snapid' => $snapid]);
        $DB->delete_records('tool_configkeeper_snap', ['id' => $snapid]);
    }

    /**
     * Keeps only the newest automatic snapshots.
     *
     * @param int $keep how many to keep
     * @return int how many were deleted
     */
    public function prune_auto(int $keep): int {
        global $DB;
        $ids = array_keys($DB->get_records('tool_configkeeper_snap', ['source' => 'auto'], 'timecreated DESC, id DESC', 'id'));
        $deleted = 0;
        foreach (array_slice($ids, max(1, $keep)) as $id) {
            $this->delete((int) $id);
            $deleted++;
        }
        return $deleted;
    }

    /**
     * The newest snapshot, or null.
     *
     * @return \stdClass|null
     */
    public function latest(): ?\stdClass {
        global $DB;
        $rows = $DB->get_records('tool_configkeeper_snap', null, 'timecreated DESC, id DESC', '*', 0, 1);
        return $rows ? reset($rows) : null;
    }

    /**
     * Builds the export file of a snapshot.
     *
     * @param int $snapid snapshot id
     * @param string|null $passphrase locks the secrets, without it secrets are left out
     * @param int $mapid map to include, 0 for none
     * @return string JSON
     */
    public function export(int $snapid, ?string $passphrase, int $mapid = 0): string {
        global $DB;
        $snap = $DB->get_record('tool_configkeeper_snap', ['id' => $snapid], '*', MUST_EXIST);
        $meta = [
            'name' => $snap->name, 'environment' => $snap->environment, 'wwwroot' => $snap->wwwroot,
            'release' => $snap->moodlerelease, 'created' => gmdate('c', $snap->timecreated),
            'generator' => 'tool_configkeeper', 'note' => $snap->note,
        ];
        $rules = [];
        if ($mapid) {
            $map = $DB->get_record('tool_configkeeper_map', ['id' => $mapid], '*', MUST_EXIST);
            $meta['map'] = $map->name;
            $rules = (new map_repository())->rules($mapid);
        }
        $json = snapshot_file::build($meta, $this->items($snapid), $rules, $passphrase);
        \tool_configkeeper\event\snapshot_exported::create([
            'context' => \context_system::instance(), 'objectid' => $snap->id,
            'other' => ['secrets' => $passphrase !== null && $passphrase !== ''],
        ])->trigger();
        return $json;
    }

    /**
     * Imports an export file as a new snapshot, and its map if it has one.
     *
     * @param string $json file content
     * @param string|null $passphrase passphrase to unlock secrets
     * @param string $name label, the one in the file when empty
     * @param int $userid who imported it
     * @return \stdClass snapshot record with mapid (0 when the file had no map) and locked flag
     * @throws file_exception when the file is not usable
     */
    public function import(string $json, ?string $passphrase, string $name = '', int $userid = 0): \stdClass {
        global $DB;
        $parsed = snapshot_file::parse($json, $passphrase);
        $policy = $this->policy();
        $meta = $parsed['meta'];
        $items = [];
        foreach ($parsed['items'] as $item) {
            // A file from a system with PostgreSQL can hold two names that are one for MySQL and MariaDB.
            $items[$this->fold($item->itemkey)] ??= $item;
        }
        $transaction = $DB->start_delegated_transaction();
        $snap = (object) [
            'name' => $name !== '' ? $name : ((string) ($meta['name'] ?? '')
                ?: get_string('importedsnapshot', 'tool_configkeeper')),
            'environment' => (string) ($meta['environment'] ?? ''), 'wwwroot' => (string) ($meta['wwwroot'] ?? ''),
            'moodlerelease' => (string) ($meta['release'] ?? ''), 'source' => 'import', 'itemcount' => count($items),
            'note' => (string) ($meta['note'] ?? ''), 'userid' => $userid, 'timecreated' => time(),
        ];
        $snap->id = $this->add($snap);
        $batch = [];
        foreach ($items as $item) {
            // The file may come from anywhere, so what this system knows to be a secret is one, whatever the file says.
            $sensitive = $item->issecret || $policy->classify($item->itemkey, (string) $item->value)[0];
            $batch[] = (object) [
                'snapid' => $snap->id, 'itemkey' => $item->itemkey,
                'value' => ($sensitive && $item->value !== null) ? vault::seal($item->value) : $item->value,
                'issecret' => $sensitive ? 1 : 0, 'environmental' => ($sensitive || $item->environmental) ? 1 : 0,
            ];
            if (count($batch) >= 500) {
                $DB->insert_records('tool_configkeeper_item', $batch);
                $batch = [];
            }
        }
        if ($batch) {
            $DB->insert_records('tool_configkeeper_item', $batch);
        }
        $snap->mapid = 0;
        if ($parsed['rules']) {
            $label = (string) ($meta['map'] ?? $snap->name);
            $snap->mapid = (new map_repository())->create_with_rules(
                $label . ' (' . userdate(time(), '%Y-%m-%d %H:%M') . ')',
                $parsed['rules']
            );
        }
        $transaction->allow_commit();
        \tool_configkeeper\event\snapshot_imported::create([
            'context' => \context_system::instance(), 'objectid' => $snap->id, 'other' => ['items' => $snap->itemcount],
        ])->trigger();
        $snap->locked = $parsed['locked'];
        return $snap;
    }
}
