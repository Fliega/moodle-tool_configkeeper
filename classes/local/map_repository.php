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
 * Stores maps and their rules.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <http://fliega.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class map_repository {
    /**
     * All maps, newest first.
     *
     * @return \stdClass[]
     */
    public function all(): array {
        global $DB;
        return $DB->get_records('tool_configkeeper_map', null, 'name');
    }

    /**
     * The rules of a map in the order they run. Secret replacement values are opened.
     *
     * @param int $mapid map id
     * @return \stdClass[] rules with type, keypattern, findvalue, replacevalue, issecret, enabled
     */
    public function rules(int $mapid): array {
        global $DB;
        $out = [];
        foreach ($DB->get_records('tool_configkeeper_rule', ['mapid' => $mapid], 'sortorder, id') as $row) {
            $out[] = (object) [
                'id' => $row->id, 'type' => $row->ruletype, 'keypattern' => $row->keypattern,
                'findvalue' => (string) $row->findvalue,
                'replacevalue' => $row->issecret ? (string) vault::open($row->replacevalue) : (string) $row->replacevalue,
                'issecret' => $row->issecret, 'enabled' => $row->enabled,
            ];
        }
        return $out;
    }

    /**
     * Creates or updates a map.
     *
     * @param \stdClass $data name, description and optionally id
     * @return int map id
     */
    public function save_map(\stdClass $data): int {
        global $DB;
        $now = time();
        if (!empty($data->id)) {
            $DB->update_record('tool_configkeeper_map', (object) [
                'id' => $data->id, 'name' => $data->name, 'description' => $data->description ?? '', 'timemodified' => $now,
            ]);
            return (int) $data->id;
        }
        return $DB->insert_record('tool_configkeeper_map', (object) [
            'name' => $data->name, 'description' => $data->description ?? '', 'timecreated' => $now, 'timemodified' => $now,
        ]);
    }

    /**
     * Deletes a map and its rules.
     *
     * @param int $mapid map id
     */
    public function delete_map(int $mapid): void {
        global $DB;
        $DB->delete_records('tool_configkeeper_rule', ['mapid' => $mapid]);
        $DB->delete_records('tool_configkeeper_map', ['id' => $mapid]);
    }

    /**
     * Creates or updates a rule. Secret replacement values are sealed before they are stored.
     *
     * When a rule stays secret and comes without a replacement value, the stored one is kept.
     *
     * @param \stdClass $data mapid, ruletype, keypattern, findvalue, replacevalue, issecret, enabled, optionally id
     * @return int rule id
     */
    public function save_rule(\stdClass $data): int {
        global $DB;
        $record = (object) [
            'mapid' => $data->mapid, 'ruletype' => $data->ruletype, 'keypattern' => trim($data->keypattern) ?: '*',
            'findvalue' => $data->findvalue ?? '',
            'replacevalue' => !empty($data->issecret) && ($data->replacevalue ?? '') !== ''
                ? vault::seal($data->replacevalue) : ($data->replacevalue ?? ''),
            'issecret' => !empty($data->issecret) ? 1 : 0, 'enabled' => isset($data->enabled) ? (int) (bool) $data->enabled : 1,
        ];
        // A rule that somebody else has deleted in the meantime is added again, else the text of the form would be lost.
        if (!empty($data->id) && $DB->record_exists('tool_configkeeper_rule', ['id' => $data->id, 'mapid' => $data->mapid])) {
            $record->id = $data->id;
            if ($record->issecret && $record->replacevalue === '') {
                $old = $DB->get_record('tool_configkeeper_rule', ['id' => $data->id], 'id, replacevalue, issecret', MUST_EXIST);
                $record->replacevalue = $old->issecret ? $old->replacevalue : '';
            }
            $DB->update_record('tool_configkeeper_rule', $record);
            return (int) $data->id;
        }
        $record->sortorder = (int) $DB->get_field_sql('SELECT COALESCE(MAX(sortorder), 0) + 1 FROM {tool_configkeeper_rule}
            WHERE mapid = ?', [$data->mapid]);
        return $DB->insert_record('tool_configkeeper_rule', $record);
    }

    /**
     * Deletes a rule.
     *
     * @param int $ruleid rule id
     */
    public function delete_rule(int $ruleid): void {
        global $DB;
        $DB->delete_records('tool_configkeeper_rule', ['id' => $ruleid]);
    }

    /**
     * Creates a map from parsed rules, for example from an import.
     *
     * @param string $name map name
     * @param \stdClass[] $rules rules with type, keypattern, findvalue, replacevalue, issecret, enabled
     * @return int map id
     */
    public function create_with_rules(string $name, array $rules): int {
        $mapid = $this->save_map((object) [
            'name' => \core_text::substr($name, 0, 255), 'description' => get_string('importedmap', 'tool_configkeeper'),
        ]);
        foreach ($rules as $rule) {
            $this->save_rule((object) [
                'mapid' => $mapid, 'ruletype' => $rule->type, 'keypattern' => $rule->keypattern,
                'findvalue' => $rule->findvalue, 'replacevalue' => $rule->replacevalue,
                'issecret' => $rule->issecret, 'enabled' => $rule->enabled,
            ]);
        }
        return $mapid;
    }
}
