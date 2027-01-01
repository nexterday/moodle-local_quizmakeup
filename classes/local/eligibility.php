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
 * Whether a student can ask for a new date at the moment.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * The answer to "can this student ask now, and for what".
 *
 * All times are those that apply to this person. Somebody whose quiz closes later has more time to ask, and a granted date
 * that was missed again can be asked for again.
 */
final class eligibility {
    /** @var string the quiz is over and the person has no attempt */
    public const MISSED = 'missed';

    /** @var string the person knows before the date that it is not possible */
    public const AHEAD = 'ahead';

    /** @var string more days while the quiz is open */
    public const LATER = 'later';

    /** @var string[] states of an attempt that count as "has handed in" */
    private const DONE = ['submitted', 'finished'];

    /** @var string[] states that count as "was there" */
    private const BEGUN = ['inprogress', 'overdue', 'submitted', 'finished'];

    /**
     * Use for_student() instead.
     *
     * @param string|null $kind what the person can ask for, null for nothing
     * @param int $until last moment to ask
     * @param string $why key of the text that says why nothing is possible
     * @param array $times what applies to the person now, field => value
     */
    private function __construct(
        /** @var string|null what the person can ask for, null for nothing */
        public readonly ?string $kind,
        /** @var int last moment to ask */
        public readonly int $until,
        /** @var string key of the text that says why nothing is possible */
        public readonly string $why,
        /** @var array what applies to the person now, field => value */
        public readonly array $times
    ) {
    }

    /**
     * Works out what a student can ask for.
     *
     * @param access $access the quiz
     * @param int $userid the student
     * @return self
     */
    public static function for_student(access $access, int $userid): self {
        global $DB;
        $times = (new override_writer((int) $access->quiz->id))->get_effective($userid);
        $settings = $access->settings();
        $no = fn(string $why): self => new self(null, 0, $why, $times);
        if (!$access->is_on() || !$settings->is_on('studentform') || !$access->can_request($userid)) {
            return $no('why_off');
        }
        if (!$times['timeclose']) {
            return $no('why_nodate');
        }
        [$kind, $until] = self::get_kind($settings, $times, util::now());
        if (!$kind) {
            return $no('why_late');
        }
        if (self::has_attempt($access, $userid, $kind === self::LATER ? self::DONE : self::BEGUN)) {
            return $no('why_attempt');
        }
        $own = ['quizid' => $access->quiz->id, 'userid' => $userid, 'openedby' => $userid];
        if ($DB->count_records('local_quizmakeup_case', $own) >= $settings->get('maxrequests')) {
            return $no('why_toomany');
        }
        return new self($kind, $until, '', $times);
    }

    /**
     * What fits to the present moment, when everything is allowed.
     *
     * @param array $times what applies to the person
     * @return string
     */
    public static function kind_now(array $times): string {
        $now = util::now();
        return match (true) {
            $times['timeclose'] && $times['timeclose'] <= $now => self::MISSED,
            $times['timeopen'] > $now => self::AHEAD,
            default => self::LATER,
        };
    }

    /**
     * Whether a person has a real attempt in one of some states.
     *
     * An abandoned attempt does not count: the person was there, but nothing was handed in.
     *
     * @param access $access the quiz
     * @param int $userid the person
     * @param string[] $states states of an attempt
     * @return bool
     */
    public static function has_attempt(access $access, int $userid, array $states = self::BEGUN): bool {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal($states);
        $select = "quiz = ? AND userid = ? AND preview = 0 AND state $in";
        return $DB->record_exists_select('quiz_attempts', $select, [$access->quiz->id, $userid, ...$params]);
    }

    /**
     * Finds the kind the settings allow now.
     *
     * @param settings $settings settings of the quiz
     * @param array $times what applies to the person
     * @param int $now the present time
     * @return array kind (null for none) and last moment to ask
     */
    private static function get_kind(settings $settings, array $times, int $now): array {
        $kind = self::kind_now($times);
        if ($kind === self::MISSED) {
            $until = $times['timeclose'] + $settings->get('askafter') * DAYSECS;
            return $until > $now ? [$kind, $until] : [null, 0];
        }
        if ($kind === self::LATER && !$settings->is_on('later')) {
            // The day has begun, and the person cannot come after all.
            $kind = self::AHEAD;
        }
        return $kind === self::AHEAD && !$settings->is_on('askahead') ? [null, 0] : [$kind, $times['timeclose']];
    }
}
