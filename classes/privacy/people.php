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
 * Where people appear in the tables.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\privacy;

/**
 * Builds the queries of the privacy provider from one list of columns.
 */
final class people {
    /** @var array table => columns with a student */
    public const STUDENTS = [
        'local_quizmakeup_case' => ['userid'], 'local_quizmakeup_seat' => ['userid'], 'local_quizmakeup_grant' => ['userid'],
        'local_quizmakeup_log' => ['relateduserid'],
    ];

    /** @var array table => columns with somebody who did something */
    public const STAFF = [
        'local_quizmakeup' => ['usermodified'],
        'local_quizmakeup_case' => ['openedby', 'checkedby', 'decidedby'],
        'local_quizmakeup_sitting' => ['usermodified'],
        'local_quizmakeup_seat' => ['markedby'],
        'local_quizmakeup_grant' => ['usermodified', 'undoneby'],
        'local_quizmakeup_log' => ['userid'],
    ];

    /**
     * Queries that find people together with their quiz, one for each column.
     *
     * @return string[] queries with the columns quizid and personid
     */
    public static function get_queries(): array {
        $queries = [];
        foreach ([self::STUDENTS, self::STAFF] as $list) {
            foreach ($list as $table => $columns) {
                foreach ($columns as $column) {
                    $queries[] = $table === 'local_quizmakeup_seat'
                        ? "SELECT s.quizid, t.$column AS personid
                             FROM {{$table}} t
                             JOIN {local_quizmakeup_sitting} s ON s.id = t.sittingid"
                        : "SELECT t.quizid, t.$column AS personid FROM {{$table}} t";
                }
            }
        }
        return $queries;
    }

    /**
     * Forgets who did something in a quiz. What was done stays, because it belongs to the student.
     *
     * @param int $quizid the quiz
     * @param int[]|null $userids these people, null for all
     */
    public static function forget_staff(int $quizid, ?array $userids): void {
        global $DB;
        foreach (self::STAFF as $table => $columns) {
            $quiz = $table === 'local_quizmakeup_seat'
                ? 'sittingid IN (SELECT id FROM {local_quizmakeup_sitting} WHERE quizid = :quizid)' : 'quizid = :quizid';
            foreach ($columns as $column) {
                [$in, $params] = $userids === null
                    ? ['> 0', []] : $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'person');
                $params += ['quizid' => $quizid, 'unknown' => \local_quizmakeup\local\life::UNKNOWN];
                $DB->execute("UPDATE {{$table}} SET $column = :unknown WHERE $quiz AND $column $in", $params);
            }
        }
    }
}
