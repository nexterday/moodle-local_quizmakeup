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
 * Makeup sittings of a quiz.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * Dates with a room and a number of places, set up before anybody asks.
 */
final class sittings {
    /**
     * All sittings of a quiz with the number of people expected, in the order of time.
     *
     * @param int $quizid the quiz
     * @return \stdClass[] rows with "taken"
     */
    public static function get_all(int $quizid): array {
        global $DB;
        $sql = 'SELECT s.*, (SELECT COUNT(1) FROM {local_quizmakeup_seat} t WHERE t.sittingid = s.id) AS taken
                  FROM {local_quizmakeup_sitting} s
                 WHERE s.quizid = ?
              ORDER BY s.timeopen, s.id';
        return $DB->get_records_sql($sql, [$quizid]);
    }

    /**
     * One sitting of a quiz. An id from another quiz is refused.
     *
     * @param access $access the quiz
     * @param int $sittingid the sitting
     * @return \stdClass
     */
    public static function get(access $access, int $sittingid): \stdClass {
        return self::get_all((int) $access->quiz->id)[$sittingid]
            ?? throw new \moodle_exception('error_nositting', 'local_quizmakeup');
    }

    /**
     * Sittings that are not over and have a free place.
     *
     * @param access $access the quiz
     * @return \stdClass[]
     */
    public static function get_free(access $access): array {
        \core\di::get(\core\hook\manager::class)->dispatch(new \local_quizmakeup\hook\collect_sittings($access));
        $isfree = fn(\stdClass $sitting): bool => $sitting->timeopen > util::now()
            && (!$sitting->places || $sitting->taken < $sitting->places);
        return array_filter(self::get_all((int) $access->quiz->id), $isfree);
    }

    /**
     * Saves a sitting. People who are expected already move with it, in the background.
     *
     * @param access $access the quiz
     * @param int $sittingid the sitting, 0 for a new one
     * @param array $values timeopen, timeclose, places, room, note
     * @return int id of the sitting
     */
    public static function save(access $access, int $sittingid, array $values): int {
        global $DB, $USER;
        $row = [
            'timeopen' => (int) $values['timeopen'], 'timeclose' => (int) $values['timeclose'],
            'places' => max(0, min(100000, (int) $values['places'])), 'room' => util::clean_text((string) $values['room'], 255),
            'note' => util::clean_text((string) $values['note'], cases::TEXT_LIMIT), 'usermodified' => $USER->id,
            'timemodified' => util::now(),
        ];
        if ($row['timeclose'] <= $row['timeopen']) {
            throw new \moodle_exception('error_times', 'local_quizmakeup');
        }
        if (!$sittingid) {
            $row += ['quizid' => $access->quiz->id, 'courseid' => $access->course->id, 'timecreated' => util::now()];
            return $DB->insert_record('local_quizmakeup_sitting', $row);
        }
        $old = self::get($access, $sittingid);
        $DB->update_record('local_quizmakeup_sitting', ['id' => $old->id] + $row);
        $ismoved = $old->timeopen != $row['timeopen'] || $old->timeclose != $row['timeclose'];
        if ($old->taken && ($ismoved || $old->room !== $row['room'])) {
            \local_quizmakeup\task\move_sitting::queue($access, $sittingid);
        }
        return $sittingid;
    }

    /**
     * Deletes a sitting nobody is expected at.
     *
     * @param access $access the quiz
     * @param int $sittingid the sitting
     */
    public static function delete(access $access, int $sittingid): void {
        util::locked("sitting-$sittingid", function () use ($access, $sittingid) {
            global $DB;
            if (self::get($access, $sittingid)->taken) {
                throw new \moodle_exception('error_sittingused', 'local_quizmakeup');
            }
            $DB->delete_records('local_quizmakeup_sitting', ['id' => $sittingid]);
        });
    }

    /**
     * Gives a person a place, and takes away the one the same request had before.
     *
     * The caller holds the lock of the sitting until the change is saved, else two people could get the last place.
     *
     * @param access $access the quiz
     * @param \stdClass $case the request
     * @param int|null $sittingid the sitting, null for none
     */
    public static function seat(access $access, \stdClass $case, ?int $sittingid): void {
        global $DB;
        // A sitting that is over and was marked stays in the list of that day.
        $DB->delete_records_select('local_quizmakeup_seat', 'caseid = ? AND came IS NULL', [$case->id]);
        if (!$sittingid) {
            return;
        }
        $sitting = self::get($access, $sittingid);
        if ($sitting->places && $sitting->taken >= $sitting->places) {
            throw new \moodle_exception('error_full', 'local_quizmakeup');
        }
        $DB->insert_record('local_quizmakeup_seat', [
            'sittingid' => $sittingid, 'caseid' => $case->id, 'userid' => $case->userid, 'timecreated' => util::now(),
        ]);
    }

    /**
     * A sitting in one line.
     *
     * @param \stdClass $sitting row with "taken"
     * @return string not escaped
     */
    public static function label(\stdClass $sitting): string {
        $left = $sitting->places ? get_string('places_left', 'local_quizmakeup', max(0, $sitting->places - $sitting->taken)) : '';
        $parts = [util::range((int) $sitting->timeopen, (int) $sitting->timeclose), (string) $sitting->room, $left];
        return implode(', ', array_filter($parts));
    }
}
