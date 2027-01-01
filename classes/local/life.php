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
    /**
     * Deletes everything that belongs to a quiz.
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
