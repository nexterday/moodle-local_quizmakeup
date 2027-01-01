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
 * Who came to a sitting.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * The list of a sitting. Whoever did not come needs a new decision.
 */
final class attendance {
    /**
     * People who are expected, as far as the viewer may see them.
     *
     * @param access $access the quiz
     * @param int $sittingid the sitting
     * @return \stdClass[] seats with the name and "begun", the start of an attempt since the sitting has opened
     */
    public static function get_list(access $access, int $sittingid): array {
        global $DB;
        [$people, $params] = $access->get_people_sql('t.userid');
        $names = \core_user\fields::for_name()->get_sql('u')->selects;
        $sql = "SELECT t.*, (SELECT MAX(a.timestart)
                               FROM {quiz_attempts} a
                              WHERE a.quiz = s.quizid AND a.userid = t.userid AND a.preview = 0
                                AND a.state <> 'notstarted' AND a.timestart >= s.timeopen) AS begun $names
                  FROM {local_quizmakeup_seat} t
                  JOIN {local_quizmakeup_sitting} s ON s.id = t.sittingid
                  JOIN {user} u ON u.id = t.userid
                 WHERE s.quizid = :quizid AND s.id = :sittingid AND $people
              ORDER BY u.lastname, u.firstname, t.id";
        return $DB->get_records_sql($sql, $params + ['quizid' => $access->quiz->id, 'sittingid' => $sittingid]);
    }

    /**
     * Notes who came. Only what has changed is saved.
     *
     * @param access $access the quiz
     * @param \stdClass $sitting the sitting
     * @param array $marks id of a seat => 1 came, 0 did not come
     * @return int[] number saved, number that was not possible
     */
    public static function save(access $access, \stdClass $sitting, array $marks): array {
        if ($sitting->timeopen > util::now()) {
            throw new \moodle_exception('error_notbegun', 'local_quizmakeup');
        }
        $count = [0, 0];
        foreach (array_intersect_key(self::get_list($access, (int) $sitting->id), $marks) as $seat) {
            $came = $marks[$seat->id] ? 1 : 0;
            if ($seat->came === null || (int) $seat->came !== $came) {
                // Somebody with an attempt was there, whatever the list says.
                $done = ($came || !$seat->begun) && self::mark($access, $seat, (bool) $came);
                $count[$done ? 0 : 1]++;
            }
        }
        return $count;
    }

    /**
     * Notes one person.
     *
     * @param access $access the quiz
     * @param \stdClass $seat the seat
     * @param bool $came whether the person came
     * @return bool false when the request has moved on since
     */
    private static function mark(access $access, \stdClass $seat, bool $came): bool {
        global $USER;
        $work = function (\stdClass $case) use ($seat, $came, $USER): array {
            global $DB;
            $DB->update_record('local_quizmakeup_seat', [
                'id' => $seat->id, 'came' => (int) $came, 'markedby' => $USER->id, 'timemarked' => util::now(),
            ]);
            if (!$came && (int) $case->sittingid === (int) $seat->sittingid) {
                return [
                    'state' => $case->checkedby ? cases::CHECKED : cases::SENT, 'misses' => $case->misses + 1, 'sittingid' => null,
                    'staffreminded' => 0,
                ];
            }
            if ($came && $seat->came !== null && $case->misses > 0 && in_array($case->state, cases::OPEN, true)) {
                // A correction: the decision of before applies again.
                return ['state' => cases::GRANTED, 'misses' => $case->misses - 1, 'sittingid' => $seat->sittingid];
            }
            return [];
        };
        $states = $came ? [...cases::OPEN, cases::GRANTED] : [cases::GRANTED];
        try {
            $case = cases::change($access, (int) $seat->caseid, $states, $came ? 'came' : 'absent', $work);
        } catch (\dml_exception $e) {
            throw $e;
        } catch (\moodle_exception) {
            return false;
        }
        if (!$came) {
            messages::queue('absent', $case);
        }
        cases::tell($access, $case, $came ? 'came' : 'absent');
        return true;
    }
}
