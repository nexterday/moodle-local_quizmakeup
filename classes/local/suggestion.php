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
 * The date that is suggested for a request.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * Works out a new date that somebody only has to confirm.
 */
final class suggestion {
    /** @var int a quiz open for longer than this is no exam at a fixed hour */
    private const LONGEST_EXAM = DAYSECS;

    /**
     * Suggests values for the override.
     *
     * @param access $access the quiz
     * @param \stdClass $case the request
     * @return array timeopen, timeclose and attempts as far as they change, sittingid (null for none)
     */
    public static function get(access $access, \stdClass $case): array {
        $userid = (int) $case->userid;
        $writer = new override_writer((int) $access->quiz->id);
        $times = $writer->get_effective($userid);
        $attempts = self::get_attempts($access, $userid, $times);
        $days = (int) $access->settings()->get('suggestdays');
        if ($case->kind === eligibility::LATER) {
            $close = $case->wanted ?: self::add_days(max((int) $times['timeclose'], util::now()), $days);
            return ['timeclose' => (int) $close, 'sittingid' => null] + $attempts;
        }
        $extra = self::get_extra($access, $userid);
        $sitting = self::find_sitting($access, $userid, $extra);
        if ($sitting) {
            return self::from_sitting($sitting, $extra) + $attempts;
        }
        // The same hour some days from now, for as long as the quiz was open for this person.
        $length = $times['timeopen'] && $times['timeclose'] ? $times['timeclose'] - $times['timeopen'] : 0;
        if ($length <= 0 || $length > self::LONGEST_EXAM) {
            $now = util::now();
            return ['timeopen' => $now, 'timeclose' => self::add_days($now, $days), 'sittingid' => null] + $attempts;
        }
        $open = $times['timeopen'];
        $ahead = (int) ceil(max(0, util::now() - $open) / DAYSECS) + $days;
        $open = self::add_days($open, $ahead);
        return ['timeopen' => $open, 'timeclose' => $open + $length, 'sittingid' => null] + $attempts;
    }

    /**
     * Values for the override from a sitting. Extra time keeps the quiz open for longer.
     *
     * @param \stdClass $sitting the sitting
     * @param int $extra seconds of extra time
     * @return array timeopen, timeclose, sittingid
     */
    public static function from_sitting(\stdClass $sitting, int $extra): array {
        return [
            'timeopen' => (int) $sitting->timeopen, 'timeclose' => (int) $sitting->timeclose + $extra,
            'sittingid' => (int) $sitting->id,
        ];
    }

    /**
     * Seconds a person gets on top of a sitting because of extra time.
     *
     * @param access $access the quiz
     * @param int $userid the student
     * @return int
     */
    public static function get_extra(access $access, int $userid): int {
        global $DB;
        // After a grant the closing time of the override is the new date. What it was before is in the first grant.
        $params = ['quizid' => $access->quiz->id, 'userid' => $userid, 'timeundone' => null];
        $grants = $DB->get_records('local_quizmakeup_grant', $params, 'id', 'id, valuesbefore', 0, 1);
        $before = $grants ? (array) json_decode((string) reset($grants)->valuesbefore, true) : null;
        return (new override_writer((int) $access->quiz->id))->get_extra_window($userid, $before);
    }

    /**
     * The number of attempts that lets the person begin again, if all are used.
     *
     * @param access $access the quiz
     * @param int $userid the student
     * @param array $times what applies to the person
     * @return array attempts, or nothing when it needs no change or the settings do not allow it
     */
    public static function get_attempts(access $access, int $userid, array $times): array {
        global $DB;
        $select = "quiz = ? AND userid = ? AND preview = 0 AND state <> 'notstarted'";
        $used = $DB->count_records_select('quiz_attempts', $select, [$access->quiz->id, $userid]);
        $isused = $times['attempts'] && $used >= $times['attempts'];
        return $isused && $access->settings()->is_on('setattempt') ? ['attempts' => $used + 1] : [];
    }

    /**
     * The next sitting with a free place, if possible one at which the person has nothing else.
     *
     * @param access $access the quiz
     * @param int $userid the student
     * @param int $extra seconds of extra time
     * @return \stdClass|null
     */
    private static function find_sitting(access $access, int $userid, int $extra): ?\stdClass {
        $free = sittings::get_free($access);
        $clashes = new clashes($userid, (int) $access->quiz->id);
        foreach ($free as $sitting) {
            if (!$clashes->find((int) $sitting->timeopen, (int) $sitting->timeclose + $extra)) {
                return $sitting;
            }
        }
        return reset($free) ?: null;
    }

    /**
     * Some days later at the same hour, also when summer time begins in between.
     *
     * @param int $time the moment
     * @param int $days number of days
     * @return int
     */
    private static function add_days(int $time, int $days): int {
        $date = new \DateTime('@' . $time);
        $date->setTimezone(\core_date::get_server_timezone_object());
        return $date->modify("+$days days")->getTimestamp();
    }
}
