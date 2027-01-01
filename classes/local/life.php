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
 * Deletes what nobody needs any more.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * End of the data: with the quiz, the course or the person.
 */
final class life {
    /** @var int stands for somebody whose account or data was deleted */
    public const UNKNOWN = -1;

    /**
     * Deletes requests with everything that belongs to them. The override in the quiz stays.
     *
     * @param \stdClass[] $cases requests by id
     */
    public static function delete_cases(array $cases): void {
        global $DB;
        foreach (array_chunk(array_keys($cases), 500) as $ids) {
            self::delete_documents($ids);
            [$in, $params] = $DB->get_in_or_equal($ids);
            foreach (['_seat', '_grant', '_log'] as $table) {
                $DB->delete_records_select('local_quizmakeup' . $table, "caseid $in", $params);
            }
            $DB->delete_records_select('local_quizmakeup_case', "id $in", $params);
        }
    }

    /**
     * Deletes the documents of requests, in whatever quiz they are.
     *
     * @param int[] $caseids ids of the requests
     */
    public static function delete_documents(array $caseids): void {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal($caseids);
        $sql = "SELECT DISTINCT f.contextid, f.itemid FROM {files} f
                 WHERE f.component = ? AND f.filearea = ? AND f.itemid $in";
        $found = $DB->get_recordset_sql($sql, ['local_quizmakeup', documents::AREA, ...$params]);
        foreach ($found as $area) {
            documents::delete_files((int) $area->contextid, [(int) $area->itemid]);
        }
        $found->close();
    }

    /**
     * Deletes the requests of a person in all quizzes.
     *
     * @param int $userid the person
     */
    public static function delete_person(int $userid): void {
        global $DB;
        self::delete_cases($DB->get_records('local_quizmakeup_case', ['userid' => $userid], '', 'id'));
    }

    /**
     * Follows a reset of a course.
     *
     * @param int $courseid the course
     * @param bool $delete whether the exceptions of people were deleted, which the requests have led to
     * @param int $shift seconds by which the dates of the course have moved
     */
    public static function reset_course(int $courseid, bool $delete, int $shift): void {
        global $DB;
        if ($delete) {
            self::delete_cases($DB->get_records('local_quizmakeup_case', ['courseid' => $courseid], '', 'id'));
            $DB->delete_records('local_quizmakeup_sitting', ['courseid' => $courseid]);
        } else if ($shift) {
            $sql = 'UPDATE {local_quizmakeup_sitting} SET timeopen = timeopen + ?, timeclose = timeclose + ? WHERE courseid = ?';
            $DB->execute($sql, [$shift, $shift, $courseid]);
        }
    }

    /**
     * Deletes everything about a quiz.
     *
     * @param int $quizid the quiz
     */
    public static function delete_quiz(int $quizid): void {
        global $DB;
        $DB->delete_records_select('local_quizmakeup_seat', 'sittingid IN (
            SELECT id FROM {local_quizmakeup_sitting} WHERE quizid = ?)', [$quizid]);
        foreach (['_sitting', '_grant', '_log', '_case', ''] as $table) {
            $DB->delete_records('local_quizmakeup' . $table, ['quizid' => $quizid]);
        }
    }
}
