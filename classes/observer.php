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
 * Reacts to events of Moodle.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup;

use local_quizmakeup\local\life;

/**
 * Keeps the data in step with quizzes and courses.
 */
final class observer {
    /**
     * An activity was deleted.
     *
     * @param \core\event\course_module_deleted $event the event
     */
    public static function module_deleted(\core\event\course_module_deleted $event): void {
        if ($event->other['modulename'] === 'quiz') {
            life::delete_quiz((int) $event->other['instanceid']);
        }
    }

    /**
     * The content of a course was deleted. Its activities send no event of their own then.
     *
     * @param \core\event\course_content_deleted $event the event
     */
    public static function course_content_deleted(\core\event\course_content_deleted $event): void {
        global $DB;
        $sql = 'SELECT quizid FROM {local_quizmakeup} WHERE courseid = ?
                 UNION SELECT quizid FROM {local_quizmakeup_case} WHERE courseid = ?
                 UNION SELECT quizid FROM {local_quizmakeup_sitting} WHERE courseid = ?';
        foreach ($DB->get_fieldset_sql($sql, [$event->objectid, $event->objectid, $event->objectid]) as $quizid) {
            life::delete_quiz((int) $quizid);
        }
    }

    /**
     * A course was reset.
     *
     * @param \core\event\course_reset_ended $event the event
     */
    public static function course_reset(\core\event\course_reset_ended $event): void {
        $options = (array) ($event->other['reset_options'] ?? []);
        // Moodle fills the event before it works out how far the dates move.
        $start = (int) ($options['reset_start_date'] ?? 0);
        $shift = $start ? $start - (int) ($options['reset_start_date_old'] ?? $start) : 0;
        life::reset_course((int) $event->courseid, !empty($options['reset_quiz_user_overrides']), $shift);
    }

    /**
     * An account was deleted.
     *
     * @param \core\event\user_deleted $event the event
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        life::delete_person((int) $event->objectid);
    }
}
