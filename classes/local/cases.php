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
 * Requests: how they begin, change and end.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * The only place that changes a request.
 *
 * Every change runs under a lock for the person and the quiz, looks at the row again, writes an entry into the log and
 * sends an event. So two people who decide at the same moment cannot both succeed.
 *
 * Rights are checked before, in the page or task that calls this class.
 */
final class cases {
    /** @var string waits for a decision */
    public const SENT = 'sent';

    /** @var string the reason is accepted, the date is still missing */
    public const CHECKED = 'checked';

    /** @var string there is a new date */
    public const GRANTED = 'granted';

    /** @var string no new date */
    public const DECLINED = 'declined';

    /** @var string taken back by the student */
    public const WITHDRAWN = 'withdrawn';

    /** @var string[] states that wait for somebody */
    public const OPEN = [self::SENT, self::CHECKED];

    /** @var int longest text of a student or of an answer */
    public const TEXT_LIMIT = 1000;

    /**
     * A request of a quiz. An id from another quiz is refused.
     *
     * @param access $access the quiz
     * @param int $caseid the request
     * @return \stdClass
     */
    public static function get(access $access, int $caseid): \stdClass {
        global $DB;
        $params = ['id' => $caseid, 'quizid' => $access->quiz->id];
        return $DB->get_record('local_quizmakeup_case', $params) ?: throw new \moodle_exception('error_nocase', 'local_quizmakeup');
    }

    /**
     * All requests of a person in a quiz, the newest first.
     *
     * @param int $quizid the quiz
     * @param int $userid the person
     * @return \stdClass[]
     */
    public static function of_person(int $quizid, int $userid): array {
        global $DB;
        $params = ['quizid' => $quizid, 'userid' => $userid];
        return array_values($DB->get_records('local_quizmakeup_case', $params, 'timecreated DESC, id DESC'));
    }

    /**
     * Begins a request.
     *
     * @param access $access the quiz
     * @param int $userid the student
     * @param string $kind one of the kinds of eligibility
     * @param array $values reason, and if wanted reasontext, wanted (a time), nodocument and batch
     * @param int|null $openedby who does it, the student if left out
     * @return \stdClass the request
     */
    public static function open(access $access, int $userid, string $kind, array $values, ?int $openedby = null): \stdClass {
        $openedby ??= $userid;
        if (!isset(reasons::choices()[$values['reason'] ?? ''])) {
            throw new \moodle_exception('error_reason', 'local_quizmakeup');
        }
        $case = self::locked((int) $access->quiz->id, $userid, function () use ($access, $userid, $kind, $values, $openedby) {
            global $DB;
            foreach (self::of_person((int) $access->quiz->id, $userid) as $old) {
                if (in_array($old->state, self::OPEN, true)) {
                    throw new \moodle_exception('error_open', 'local_quizmakeup');
                }
            }
            if ($openedby === $userid && !eligibility::for_student($access, $userid)->kind) {
                throw new \moodle_exception('error_notnow', 'local_quizmakeup');
            }
            $settings = $access->settings();
            $needsdocument = $settings->get('documents') !== settings::DOC_NONE && empty($values['nodocument']);
            $now = util::now();
            $text = util::clean_text((string) ($values['reasontext'] ?? ''), self::TEXT_LIMIT);
            $case = (object) [
                'quizid' => $access->quiz->id, 'courseid' => $access->course->id, 'userid' => $userid, 'kind' => $kind,
                'reason' => $values['reason'], 'reasontext' => $text === '' ? null : $text,
                'wanted' => $values['wanted'] ?? null, 'state' => self::SENT, 'openedby' => $openedby,
                'docstate' => $needsdocument ? 'missing' : 'none',
                'docdue' => $needsdocument ? $now + $settings->get('docdays') * DAYSECS : null,
                'docreminded' => 0, 'misses' => 0, 'reminded' => 0, 'staffreminded' => 0, 'revision' => 1,
                'timecreated' => $now, 'timemodified' => $now,
            ];
            $case->id = $DB->insert_record('local_quizmakeup_case', $case);
            self::log($case, 'sent', $openedby, array_intersect_key($values, ['batch' => 0]));
            return self::get($access, (int) $case->id);
        });
        \local_quizmakeup\event\request_sent::from_case($access, $case, $openedby)->trigger();
        self::tell($access, $case, 'sent');
        return $case;
    }

    /**
     * The student takes the request back.
     *
     * @param access $access the quiz
     * @param int $caseid the request
     * @return \stdClass the request
     */
    public static function withdraw(access $access, int $caseid): \stdClass {
        $case = self::change($access, $caseid, self::OPEN, 'withdrawn', function (\stdClass $case) use ($access): array {
            // Nobody needs the document any more.
            documents::delete_files($access->context()->id, [(int) $case->id]);
            return ['state' => self::WITHDRAWN]
                + ($case->docstate === documents::HERE ? ['docstate' => documents::REMOVED] : []);
        });
        \local_quizmakeup\event\request_withdrawn::from_case($access, $case, (int) $case->userid)->trigger();
        self::tell($access, $case, 'withdrawn');
        return $case;
    }

    /**
     * Tells other systems about a change.
     *
     * @param access $access the quiz
     * @param \stdClass $case the request
     * @param string $action what has happened
     */
    public static function tell(access $access, \stdClass $case, string $action): void {
        $hook = new \local_quizmakeup\hook\request_changed($access, (int) $case->id, (int) $case->userid, $action);
        \core\di::get(\core\hook\manager::class)->dispatch($hook);
    }

    /**
     * Changes a request, if it still is in one of the given states.
     *
     * @param access $access the quiz
     * @param int $caseid the request
     * @param string[] $states states from which this is possible
     * @param string $action name for the log
     * @param callable $work gets the fresh row, returns the fields to change
     * @param int|null $by who does it, the present person if left out, 0 for a rule or a task
     * @param int|null $revision what the person has seen; something newer is refused
     * @return \stdClass the changed request
     */
    public static function change(
        access $access,
        int $caseid,
        array $states,
        string $action,
        callable $work,
        ?int $by = null,
        ?int $revision = null
    ): \stdClass {
        global $USER;
        $by ??= (int) $USER->id;
        $userid = (int) self::get($access, $caseid)->userid;
        $change = function () use ($access, $caseid, $states, $action, $work, $by, $revision) {
            global $DB;
            $case = self::get($access, $caseid);
            if (!in_array($case->state, $states, true) || ($revision !== null && (int) $case->revision !== $revision)) {
                throw new \moodle_exception('error_changed', 'local_quizmakeup');
            }
            $transaction = $DB->start_delegated_transaction();
            try {
                $fields = $work($case);
                $fields += ['revision' => $case->revision + 1, 'timemodified' => util::now()];
                $DB->update_record('local_quizmakeup_case', ['id' => $case->id] + $fields);
                self::log($case, $action, $by);
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                $transaction->rollback($e);
            }
            return self::get($access, $caseid);
        };
        return self::locked((int) $access->quiz->id, $userid, $change);
    }

    /**
     * Notes who did what. Reasons never go into the log.
     *
     * @param \stdClass $case the request
     * @param string $action what was done
     * @param int $by who did it, 0 for a rule or a task
     * @param array $details figures and dates, no free text
     */
    public static function log(\stdClass $case, string $action, int $by, array $details = []): void {
        global $DB;
        $DB->insert_record('local_quizmakeup_log', [
            'caseid' => $case->id, 'quizid' => $case->quizid, 'courseid' => $case->courseid, 'userid' => $by,
            'relateduserid' => $case->userid, 'action' => $action,
            'details' => $details ? json_encode($details, JSON_THROW_ON_ERROR) : null, 'timecreated' => util::now(),
        ]);
    }

    /**
     * Works on the requests of one person in one quiz while nobody else does.
     *
     * @param int $quizid the quiz
     * @param int $userid the person
     * @param callable $work what to do
     * @return mixed
     */
    private static function locked(int $quizid, int $userid, callable $work): mixed {
        return util::locked("case-$quizid-$userid", $work);
    }
}
