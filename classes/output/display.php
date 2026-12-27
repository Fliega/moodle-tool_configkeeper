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

namespace tool_configkeeper\output;

use tool_configkeeper\local\planner;

/**
 * Small helpers that the pages share: tabs, status badges and safe value display.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega <https://github.com/Fliega>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class display {
    /** @var int Values longer than this are cut for display. */
    private const MAXLEN = 110;

    /**
     * The tab bar at the top of every page.
     *
     * @param string $active dashboard, maps or runs
     * @return string HTML
     */
    public static function tabs(string $active): string {
        $items = [
            'dashboard' => ['index.php', 'tab_dashboard'],
            'maps' => ['maps.php', 'tab_maps'],
            'runs' => ['runs.php', 'tab_runs'],
        ];
        $out = '';
        foreach ($items as $id => [$file, $string]) {
            $link = \html_writer::link(
                new \moodle_url('/admin/tool/configkeeper/' . $file),
                get_string($string, 'tool_configkeeper'),
                ['class' => 'nav-link' . ($id === $active ? ' active' : '')] + ($id === $active ? ['aria-current' => 'page'] : [])
            );
            $out .= \html_writer::tag('li', $link, ['class' => 'nav-item']);
        }
        return \html_writer::tag('ul', $out, ['class' => 'nav nav-tabs mb-3']);
    }

    /**
     * Shows a value. Secrets are never shown, only whether one is set.
     *
     * @param string|null $value the value
     * @param bool $sensitive whether it is a secret
     * @return string HTML
     */
    public static function value(?string $value, bool $sensitive): string {
        if ($value === null) {
            return \html_writer::span(get_string('novalue', 'tool_configkeeper'), 'text-muted');
        }
        if ($sensitive) {
            return \html_writer::span(
                $value === '' ? get_string('empty', 'tool_configkeeper') : '••••••••',
                'text-muted'
            );
        }
        if ($value === '') {
            return \html_writer::span(get_string('empty', 'tool_configkeeper'), 'text-muted');
        }
        return \html_writer::tag('code', s(\core_text::strlen($value) > self::MAXLEN
            ? \core_text::substr($value, 0, self::MAXLEN) . '…' : $value), ['class' => 'tool_configkeeper-value']);
    }

    /**
     * A coloured label for a plan status.
     *
     * @param string $status planner status
     * @return string HTML
     */
    public static function status(string $status): string {
        $colours = [
            planner::CHANGE => 'bg-primary text-white', planner::SAME => 'bg-success text-white',
            planner::LOCKED => 'bg-warning text-dark',
            planner::GONE => 'bg-warning text-dark', planner::NOSECRET => 'bg-warning text-dark',
            planner::SKIPPED => 'bg-secondary text-dark', planner::OUTOFSCOPE => 'bg-secondary text-dark',
            planner::EXCLUDED => 'bg-secondary text-dark',
            planner::DENIED => 'bg-dark text-white',
        ];
        return \html_writer::span(
            get_string('status_' . $status, 'tool_configkeeper'),
            'badge ' . ($colours[$status] ?? 'bg-secondary text-dark')
        );
    }

    /**
     * A key split into a dim adapter and scope and a bold field, so long lists stay readable.
     *
     * @param string $key the key
     * @return string HTML
     */
    public static function key(string $key): string {
        $pos = strrpos($key, '/');
        if ($pos === false) {
            return s($key);
        }
        return \html_writer::span(s(substr($key, 0, $pos + 1)), 'text-muted') . \html_writer::tag(
            'strong',
            s(substr($key, $pos + 1))
        );
    }
}
