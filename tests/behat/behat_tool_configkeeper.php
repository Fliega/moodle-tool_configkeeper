<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

use Behat\Gherkin\Node\TableNode;
use Behat\Mink\Exception\ExpectationException;
use tool_configkeeper\local\map_repository;
use tool_configkeeper\local\snapshot_manager;

/**
 * Steps for the pages of Config Keeper.
 *
 * @package    tool_configkeeper
 * @category   test
 * @copyright  2026 Fliega
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_tool_configkeeper extends behat_base {
    /** @var string Output of the last command. */
    private string $output = '';

    /** @var int Exit code of the last command. */
    private int $exitcode = 0;

    /** @var string[] Files made by the commands of a scenario. */
    private array $files = [];

    /**
     * Addresses of the pages.
     *
     * @param string $page Snapshots, Maps or History.
     * @return moodle_url
     */
    protected function resolve_page_url(string $page): moodle_url {
        $files = ['snapshots' => 'index', 'maps' => 'maps', 'history' => 'runs'];
        $file = $files[strtolower($page)] ?? throw new Exception("Unknown page: $page");
        return new moodle_url("/admin/tool/configkeeper/$file.php");
    }

    /**
     * Addresses of the pages of one snapshot or map.
     *
     * @param string $type Snapshot, Plan or Map.
     * @param string $identifier Name.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        global $DB;
        $pages = ['snapshot' => ['snapshot', 'snap'], 'plan' => ['plan', 'snap'], 'map' => ['maps', 'map']];
        [$file, $table] = $pages[strtolower($type)] ?? throw new Exception("Unknown page: $type");
        $id = $DB->get_field('tool_configkeeper_' . $table, 'id', ['name' => $identifier], MUST_EXIST);
        return new moodle_url("/admin/tool/configkeeper/$file.php", ['id' => $id]);
    }

    /**
     * Save a snapshot of the site as it is now.
     *
     * @Given a Config Keeper snapshot :name exists
     * @param string $name
     */
    public function a_snapshot_exists(string $name): void {
        \core\session\manager::set_user(get_admin());
        (new snapshot_manager())->capture($name, 'staging', '', (int)get_admin()->id);
    }

    /**
     * Save a map with rules.
     *
     * @Given a Config Keeper map :name exists with rules:
     * @param string $name
     * @param TableNode $rules Columns type, find and replace.
     */
    public function a_map_exists(string $name, TableNode $rules): void {
        $maps = new map_repository();
        $id = $maps->save_map((object)['id' => 0, 'name' => $name, 'description' => '']);
        foreach ($rules->getHash() as $rule) {
            $maps->save_rule((object)[
                'id' => 0, 'mapid' => $id, 'ruletype' => $rule['type'], 'keypattern' => $rule['settings'] ?? '',
                'findvalue' => $rule['find'], 'replacevalue' => $rule['replace'], 'issecret' => 0, 'enabled' => 1,
            ]);
        }
    }

    /**
     * Ends the session of a user, as after a long break.
     *
     * @When the session of :username ends for Config Keeper
     * @param string $username
     */
    public function the_session_ends(string $username): void {
        global $DB;
        \core\session\manager::destroy_user_sessions($DB->get_field('user', 'id', ['username' => $username], MUST_EXIST));
    }

    /**
     * Check that somebody is refused.
     *
     * @Then I should not be able to open the :page page of Config Keeper
     * @param string $page
     */
    public function i_should_be_refused(string $page): void {
        $this->getSession()->visit($this->locate_path($this->resolve_page_url($page)->out_as_local_url(false)));
        $text = $this->getSession()->getPage()->getText();
        // Leave the page, because Behat takes every message of an error for a failed step.
        $this->getSession()->visit($this->locate_path('/'));
        if (!str_contains($text, get_string('accessdenied', 'admin'))) {
            throw new ExpectationException("The page $page was not refused", $this->getSession());
        }
    }

    /**
     * Compare a setting of the site.
     *
     * @Then the site setting :name should be :value
     * @param string $name
     * @param string $value
     */
    public function the_setting_should_be(string $name, string $value): void {
        global $DB;
        $now = (string)$DB->get_field('config', 'value', ['name' => $name]);
        if ($now !== $value) {
            throw new ExpectationException("The setting $name is \"$now\", not \"$value\"", $this->getSession());
        }
    }

    /**
     * Run the command line tool on the test site. A word in square brackets is a file in the temporary folder.
     *
     * @When I run the Config Keeper command :arguments
     * @param string $arguments
     */
    public function i_run_the_command(string $arguments): void {
        $words = preg_split('/\s+/', trim($arguments));
        foreach ($words as &$word) {
            $word = escapeshellarg(preg_replace_callback('/\[(\w+)\]/', fn(array $match): string => $this->file($match[1]), $word));
        }
        $script = escapeshellarg(dirname(__DIR__, 2) . '/cli/keeper.php');
        exec('BEHAT_CLI=1 ' . escapeshellarg(PHP_BINARY) . " $script " . implode(' ', $words) . ' 2>&1', $lines, $this->exitcode);
        $this->output = implode("\n", $lines);
    }

    /**
     * Path of a file in the temporary folder.
     *
     * @param string $name
     * @return string
     */
    private function file(string $name): string {
        return $this->files[$name] ??= make_temp_directory('configkeeper_behat') . "/$name-" . random_string(8) . '.json';
    }

    /**
     * Check what the command printed.
     *
     * @Then the command should end with code :code and print :text
     * @param int $code
     * @param string $text
     */
    public function the_command_should_print(int $code, string $text): void {
        if ($this->exitcode !== $code || !str_contains($this->output, $text)) {
            throw new ExpectationException("Code $this->exitcode, output:\n$this->output", $this->getSession());
        }
    }

    /**
     * Check that the command did not print something, such as a secret.
     *
     * @Then the command should not print :text
     * @param string $text
     */
    public function the_command_should_not_print(string $text): void {
        if (str_contains($this->output, $text)) {
            throw new ExpectationException("Found in the output: $text", $this->getSession());
        }
    }

    /**
     * Check a file that the command wrote.
     *
     * @Then the file :name should not contain :text
     * @param string $name
     * @param string $text
     */
    public function the_file_should_not_contain(string $name, string $text): void {
        $file = $this->file($name);
        if (!is_readable($file) || str_contains(file_get_contents($file), $text)) {
            throw new ExpectationException("The file is missing or contains: $text", $this->getSession());
        }
    }

    /**
     * Remove the files of the commands.
     *
     * @AfterScenario @tool_configkeeper
     */
    public function remove_files(): void {
        array_map(fn(string $file): bool => !is_file($file) || unlink($file), $this->files);
        $this->files = [];
    }
}
