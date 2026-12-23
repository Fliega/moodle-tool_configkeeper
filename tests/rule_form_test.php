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

use tool_configkeeper\form\rule_form;
use tool_configkeeper\local\map_repository;

/**
 * Tests for editing rules with a secret value. Needs a Moodle database.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tool_configkeeper\form\rule_form
 * @covers     \tool_configkeeper\local\map_repository
 */
final class rule_form_test extends \advanced_testcase {
    /**
     * Saves a map with one fixed value rule.
     *
     * @param bool $sensitive whether the value is a secret
     * @return array repository, map id, the rule as the repository returns it
     */
    private function rule(bool $sensitive): array {
        $repo = new map_repository();
        $mapid = $repo->save_map((object) ['name' => 'map']);
        $repo->save_rule((object) ['mapid' => $mapid, 'ruletype' => 'override', 'keypattern' => 'cfg:a/b',
            'replacevalue' => 'MYVALUE', 'sensitive' => $sensitive ? 1 : 0]);
        return [$repo, $mapid, $repo->rules($mapid)[0]];
    }

    /**
     * The form for a rule as HTML.
     *
     * @param int $mapid map id
     * @param \stdClass $rule the rule
     * @return string
     */
    private function render(int $mapid, \stdClass $rule): string {
        $form = new rule_form(new \moodle_url('/admin/tool/configkeeper/rule.php'), ['rule' => $rule]);
        $form->set_rule($mapid);
        return $form->render();
    }

    public function test_secret_is_not_sent_to_the_browser(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/admin/tool/configkeeper/rule.php');
        [, $mapid, $rule] = $this->rule(true);
        $html = $this->render($mapid, $rule);
        $this->assertStringNotContainsString('MYVALUE', $html);
        $this->assertStringContainsString(get_string('rulesecretkept', 'tool_configkeeper'), $html);
        [, $mapid, $rule] = $this->rule(false);
        $this->assertStringContainsString('MYVALUE', $this->render($mapid, $rule));
    }

    public function test_empty_field_keeps_the_secret(): void {
        $this->resetAfterTest();
        [$repo, $mapid, $rule] = $this->rule(true);
        $data = ['id' => $rule->id, 'mapid' => $mapid, 'ruletype' => 'override', 'keypattern' => 'cfg:a/c',
            'replacevalue' => '', 'sensitive' => 1];
        $repo->save_rule((object) $data);
        $this->assertSame('cfg:a/c', $repo->rules($mapid)[0]->keypattern);
        $this->assertSame('MYVALUE', $repo->rules($mapid)[0]->replacevalue);

        // Without the mark the stored value must not come back in readable form.
        $repo->save_rule((object) (['sensitive' => 0] + $data));
        $this->assertSame('', $repo->rules($mapid)[0]->replacevalue);
    }

    public function test_only_a_kept_secret_may_be_left_empty(): void {
        $this->resetAfterTest();
        [, $mapid, $rule] = $this->rule(true);
        $form = new rule_form(null, ['rule' => $rule]);
        $data = ['mapid' => $mapid, 'ruletype' => 'override', 'keypattern' => 'cfg:a/b', 'findvalue' => '',
            'replacevalue' => '', 'sensitive' => 1];
        $this->assertArrayNotHasKey('replacevalue', $form->validation($data, []));
        $this->assertArrayHasKey('replacevalue', $form->validation(['sensitive' => 0] + $data, []));
    }
}
