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
 * Who has to be reminded.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * Finds new dates that come closer, missing documents and requests that wait for long.
 */
final class reminders {
    /** @var int longest time before a date at which the settings can remind, in seconds */
    private const LONGEST = 168 * HOURSECS;

    /** @var int a missing document is mentioned this long before its last day */
    private const DOCUMENT = 3 * DAYSECS;

    /** @var access[] the quizzes of this run */
    private array $quizzes = [];

    /**
     * Queues all reminders that are due.
     *
     * @return int number of reminders
     */
    public function run(): int {
        return $this->remind_dates() + $this->remind_documents() + $this->remind_staff();
    }

    /**
     * The new date comes closer.
     *
     * @return int
     */
    private function remind_dates(): int {
        global $DB;
        // A grant always leaves an override of the person, so its dates are enough to find the few that are near.
        $sql = "SELECT c.*
                  FROM {local_quizmakeup_case} c
                  JOIN {quiz} q ON q.id = c.quizid
                  JOIN {quiz_overrides} o ON o.quiz = c.quizid AND o.userid = c.userid
                 WHERE c.state = :state AND c.reminded = 0
                   AND CASE WHEN c.kind = :later THEN COALESCE(o.timeclose, q.timeclose)
                            ELSE COALESCE(o.timeopen, q.timeopen) END BETWEEN :from AND :until
              ORDER BY c.quizid, c.id";
        $now = util::now();
        $params = ['state' => cases::GRANTED, 'later' => eligibility::LATER, 'from' => $now, 'until' => $now + self::LONGEST];
        return $this->each($sql, $params, function (access $access, \stdClass $case) use ($now): bool {
            $times = (new override_writer((int) $case->quizid))->get_effective((int) $case->userid);
            $date = $case->kind === eligibility::LATER ? $times['timeclose'] : $times['timeopen'];
            $begin = $date - $access->settings()->get('remindhours') * HOURSECS;
            if ($begin > $now || $date === $begin) {
                return false;
            }
            self::note($case, 'reminded');
            // Whoever has heard of the date only just now needs no reminder, and nobody does after the work is done.
            $states = $case->kind === eligibility::LATER ? eligibility::DONE : eligibility::BEGUN;
            if ($case->timedecided > $begin || eligibility::has_attempt($access, (int) $case->userid, $states)) {
                return false;
            }
            messages::queue('remind', $case);
            return true;
        });
    }

    /**
     * A document is still missing.
     *
     * @return int
     */
    private function remind_documents(): int {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal([...cases::OPEN, cases::GRANTED], SQL_PARAMS_NAMED);
        $sql = "SELECT c.* FROM {local_quizmakeup_case} c
                 WHERE c.state $in AND c.docstate = :missing AND c.docreminded = 0 AND c.docdue < :until ORDER BY c.quizid, c.id";
        $params += ['missing' => documents::MISSING, 'until' => util::now() + self::DOCUMENT];
        return $this->each($sql, $params, function (access $access, \stdClass $case): bool {
            if ($access->settings()->get('documents') === settings::DOC_NONE) {
                return false;
            }
            self::note($case, 'docreminded');
            messages::queue('docmissing', $case);
            return true;
        });
    }

    /**
     * Requests wait for longer than the quiz allows. Each member of staff gets one message per quiz.
     *
     * @return int
     */
    private function remind_staff(): int {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal(cases::OPEN, SQL_PARAMS_NAMED);
        $sql = "SELECT c.* FROM {local_quizmakeup_case} c
                 WHERE c.state $in AND c.timemodified < :changed AND c.staffreminded < :told ORDER BY c.quizid, c.id";
        $limit = util::now() - DAYSECS;
        $waiting = [];
        $this->each($sql, $params + ['changed' => $limit, 'told' => $limit], function ($access, $case) use (&$waiting): bool {
            $days = $access->settings()->get('staffdays');
            if (!$days || max($case->timemodified, $case->staffreminded) > util::now() - $days * DAYSECS) {
                return false;
            }
            foreach (messages::get_staff($access, $case) as $user) {
                $waiting[$case->quizid][$user->id] = ($waiting[$case->quizid][$user->id] ?? 0) + 1;
            }
            self::note($case, 'staffreminded');
            return true;
        });
        foreach ($waiting as $quizid => $users) {
            foreach ($users as $userid => $number) {
                messages::queue_waiting((int) $quizid, (int) $userid, $number);
            }
        }
        return array_sum(array_map('count', $waiting));
    }

    /**
     * Goes through requests. One quiz with a fault does not stop the others.
     *
     * @param string $sql finds the requests
     * @param array $params values for it
     * @param callable $work what to do, true when somebody is reminded
     * @return int number of reminders
     */
    private function each(string $sql, array $params, callable $work): int {
        global $DB;
        $number = 0;
        $cases = $DB->get_recordset_sql($sql, $params);
        foreach ($cases as $case) {
            try {
                $access = $this->quizzes[$case->quizid] ??= access::from_quiz((int) $case->quizid);
                $number += $access->is_on() && $work($access, $case) ? 1 : 0;
            } catch (\dml_missing_record_exception $e) {
                mtrace("quiz $case->quizid: " . $e->getMessage());
            }
        }
        $cases->close();
        return $number;
    }

    /**
     * Notes that somebody was reminded. Pages that are open stay valid.
     *
     * @param \stdClass $case the request
     * @param string $field name of the field
     */
    private static function note(\stdClass $case, string $field): void {
        global $DB;
        $DB->set_field('local_quizmakeup_case', $field, util::now(), ['id' => $case->id]);
    }
}
