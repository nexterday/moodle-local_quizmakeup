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

/**
 * What all pages of a quiz have in common.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * Opens a page of the plugin inside of a quiz.
 */
final class page {
    /**
     * Address of a page.
     *
     * @param string $name file name without ending
     * @param int $cmid course module of the quiz
     * @param array $params more parameters
     * @return \moodle_url
     */
    public static function url(string $name, int $cmid, array $params = []): \moodle_url {
        return new \moodle_url("/local/quizmakeup/$name.php", ['id' => $cmid] + $params);
    }

    /**
     * Prepares the page after the login. Stops when the plugin is switched off.
     *
     * @param string $name file name without ending
     * @param int $cmid course module of the quiz
     * @param string $title key of the title
     * @param array $params parameters that belong to the address
     * @return access
     */
    public static function open(string $name, int $cmid, string $title, array $params = []): access {
        global $PAGE;
        $access = access::from_cm($cmid);
        $PAGE->set_url(self::url($name, $cmid, $params));
        $PAGE->set_pagelayout('incourse');
        $PAGE->set_title(get_string($title, 'local_quizmakeup') . ': ' . format_string($access->quiz->name));
        $PAGE->set_heading(format_string($access->course->fullname));
        $PAGE->add_body_class('limitedwidth');
        $PAGE->activityheader->set_attrs(['description' => '', 'hidecompletion' => true]);
        if ($title !== 'requests') {
            // The list itself is there already, from the menu of the quiz.
            $PAGE->navbar->add(get_string($title, 'local_quizmakeup'));
        }
        if (!get_config('local_quizmakeup', 'enabled')) {
            throw new \moodle_exception('error_off', 'local_quizmakeup');
        }
        return $access;
    }
}
