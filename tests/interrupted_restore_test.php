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

namespace tool_configkeeper;

use tool_configkeeper\adapter\config_adapter;
use tool_configkeeper\local\live_target;
use tool_configkeeper\local\map_repository;
use tool_configkeeper\local\policy;
use tool_configkeeper\local\run_manager;
use tool_configkeeper\local\snapshot_manager;

/**
 * Restores that stop half way, fail in part, or meet a second administrator. Needs a Moodle database.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_configkeeper\local\run_manager
 * @covers     \tool_configkeeper\local\map_repository
 */
final class interrupted_restore_test extends \advanced_testcase {
    /**
     * Saves three settings, then changes them.
     *
     * @return int snapshot id
     */
    private function snapshot(): int {
        foreach (['aurl', 'burl', 'curl'] as $name) {
            set_config($name, "https://old.example.com/$name", 'local_keepertest');
        }
        $snapid = (int) (new snapshot_manager())->capture('Old')->id;
        foreach (['aurl', 'burl', 'curl'] as $name) {
            set_config($name, "https://new.example.com/$name", 'local_keepertest');
        }
        return $snapid;
    }

    /**
     * A site on which writing one setting goes wrong.
     *
     * @param string $field the setting
     * @param callable $fault what happens instead of writing, gets the value
     * @return live_target
     */
    private function faulty(string $field, callable $fault): live_target {
        return new live_target([new class ($field, $fault) extends config_adapter {
            /** @var bool Whether it has gone wrong already. */
            private bool $isover = false;

            /**
             * Constructor.
             *
             * @param string $field
             * @param \Closure $fault
             */
            public function __construct(
                /** @var string The setting. */
                private string $field,
                /** @var \Closure What happens instead. */
                private \Closure $fault
            ) {
            }

            #[\Override]
            public function set(string $scope, string $field, string $value): void {
                if ($field === $this->field && !$this->isover) {
                    $this->isover = true;
                    ($this->fault)($value);
                    return;
                }
                parent::set($scope, $field, $value);
            }
        }]);
    }

    /**
     * The values of the three settings.
     *
     * @return string[]
     */
    private function hosts(): array {
        global $DB;
        $values = $DB->get_records_menu('config_plugins', ['plugin' => 'local_keepertest'], 'name', 'name, value');
        return array_values(array_map(fn($value) => parse_url($value, PHP_URL_HOST), $values));
    }

    /**
     * Applies the snapshot.
     *
     * @param int $snapid
     * @param live_target|null $target
     * @return \stdClass
     */
    private function apply(int $snapid, ?live_target $target = null): \stdClass {
        return (new run_manager($target))->apply($snapid, 0, policy::MODE_DETECTED, false, null, 2, false);
    }

    /**
     * The history knows every setting that was written, even if PHP was stopped before the restore was complete.
     */
    public function test_a_restore_that_was_stopped_can_be_rolled_back(): void {
        global $DB;
        $this->resetAfterTest();
        $snapid = $this->snapshot();
        $seen = [];
        $target = $this->faulty('burl', function () use (&$seen): void {
            global $DB;
            // What the database holds at the moment of the stop.
            $seen = [
                $DB->get_record('tool_configkeeper_run', []),
                array_values($DB->get_records('tool_configkeeper_change', null, 'id')),
            ];
        });
        $this->apply($snapid, $target);
        [$run, $changes] = $seen;
        $this->assertSame(['cfg:local_keepertest/aurl', 'cfg:local_keepertest/burl'], array_column($changes, 'itemkey'));
        $this->assertGreaterThan(0, $run->applied, 'Without a number, the page has no button to roll back');

        // The same state again: a is written, b is noted but not written, c was never reached.
        $DB->delete_records('tool_configkeeper_change');
        foreach ($changes as $change) {
            $DB->insert_record('tool_configkeeper_change', $change);
        }
        $DB->update_record('tool_configkeeper_run', $run);
        foreach (['burl', 'curl'] as $name) {
            set_config($name, "https://new.example.com/$name", 'local_keepertest');
        }
        $this->assertSame(['old.example.com', 'new.example.com', 'new.example.com'], $this->hosts());
        $result = (new run_manager())->rollback((int) $run->id, 2, false);
        $this->assertSame([2, 0, 'rolledback'], [$result->restored, $result->conflicts, $result->status]);
        $this->assertSame(['new.example.com', 'new.example.com', 'new.example.com'], $this->hosts());
    }

    /**
     * One setting that cannot be written does not stop the others, and the page says which one it was.
     */
    public function test_one_failure_does_not_stop_the_others(): void {
        global $DB;
        $this->resetAfterTest();
        $run = $this->apply($this->snapshot(), $this->faulty('burl', fn() => throw new \RuntimeException('No space left')));
        $this->assertSame([2, 1], [$run->applied, $run->failed]);
        $this->assertSame(['old.example.com', 'new.example.com', 'old.example.com'], $this->hosts());
        $change = $DB->get_record('tool_configkeeper_change', ['runid' => $run->id, 'status' => 'failed'], '*', MUST_EXIST);
        $this->assertSame(['cfg:local_keepertest/burl', 'No space left'], [$change->itemkey, $change->message]);
        $this->assertSame(2, (new run_manager())->rollback((int) $run->id, 2, false)->restored);
    }

    /**
     * A value that was stored in another form is counted as failed, so it may not stay: nothing could undo it.
     */
    public function test_a_value_that_was_stored_differently_is_put_back(): void {
        $this->resetAfterTest();
        $run = $this->apply($this->snapshot(), $this->faulty(
            'burl',
            fn(string $value) => set_config('burl', substr($value, 0, 12), 'local_keepertest')
        ));
        $this->assertSame([2, 1], [$run->applied, $run->failed]);
        $this->assertSame('https://new.example.com/burl', get_config('local_keepertest', 'burl'));
    }

    /**
     * Somebody has already put a value back by hand.
     */
    public function test_a_value_that_is_back_already_is_no_conflict(): void {
        $this->resetAfterTest();
        $run = $this->apply($this->snapshot());
        set_config('burl', 'https://new.example.com/burl', 'local_keepertest');
        $result = (new run_manager())->rollback((int) $run->id, 2, false);
        $this->assertSame([0, 'rolledback'], [$result->conflicts, $result->status]);
    }

    /**
     * Two administrators never write at the same time.
     */
    public function test_only_one_restore_at_a_time(): void {
        global $CFG;
        $this->resetAfterTest();
        $CFG->lock_factory = '\core\lock\db_record_lock_factory';
        $snapid = $this->snapshot();
        $run = $this->apply($snapid);
        $lock = \core\lock\lock_config::get_lock_factory('tool_configkeeper')->get_lock('restore', 0);
        $manager = new run_manager();
        foreach ([fn() => $this->apply($snapid), fn() => $manager->rollback((int) $run->id, 2, false)] as $second) {
            try {
                $second();
                $this->fail('Both would write');
            } catch (\moodle_exception $e) {
                $this->assertSame('error_busy', $e->errorcode);
            }
        }
        $lock->release();
        $this->assertSame(0, $manager->rollback((int) $run->id, 2, false)->conflicts);
    }

    /**
     * Another administrator changed a setting, or a rule of the map, after the plan was shown.
     */
    public function test_only_what_the_plan_has_shown_is_written(): void {
        global $DB;
        $this->resetAfterTest();
        $snapid = $this->snapshot();
        $manager = new run_manager();
        $shown = [];
        foreach ($manager->plan($snapid, 0, policy::MODE_DETECTED) as $row) {
            if ($row['status'] === 'change') {
                $shown[(int) $row['id']] = run_manager::fingerprint($row, 'key');
            }
        }
        set_config('burl', 'https://third.example.com/burl', 'local_keepertest');
        $run = $manager->apply($snapid, 0, policy::MODE_DETECTED, false, array_keys($shown), 2, false, $shown, 'key');
        $this->assertSame([2, 1], [$run->applied, $run->failed]);
        $this->assertSame(['old.example.com', 'third.example.com', 'old.example.com'], $this->hosts());
        $message = $DB->get_field('tool_configkeeper_change', 'message', ['runid' => $run->id, 'status' => 'failed']);
        $this->assertSame(get_string('error_changedplan', 'tool_configkeeper'), $message);

        // What the page sends with it does not tell anything about the value.
        $row = ['current' => 'tulip', 'target' => 'rose'];
        $this->assertNotSame(run_manager::fingerprint($row, 'one'), run_manager::fingerprint($row, 'two'));
    }

    /**
     * A rule is saved while another administrator deletes it: the text of the form is not lost without a word.
     */
    public function test_a_rule_that_was_deleted_meanwhile_is_saved_again(): void {
        $this->resetAfterTest();
        $repo = new map_repository();
        $mapid = $repo->save_map((object) ['name' => 'Map']);
        $rule = (object) ['mapid' => $mapid, 'ruletype' => 'replace', 'keypattern' => '*',
            'findvalue' => 'a', 'replacevalue' => 'b'];
        $rule->id = $repo->save_rule($rule);
        $repo->delete_rule($rule->id);
        $rule->replacevalue = 'c';
        $repo->save_rule($rule);
        $this->assertSame(['c'], array_column($repo->rules($mapid), 'replacevalue'));
    }
}
