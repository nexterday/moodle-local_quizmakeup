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
 * Decisions: accept a reason, grant, decline, undo.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * What staff decide. Rights are checked by the page or task that calls this class.
 */
final class grants {
    /** @var string[] what somebody can grant */
    private const FIELDS = ['timeopen', 'timeclose', 'timelimit', 'attempts'];

    /**
     * Accepts the reason, the first of two steps.
     *
     * @param access $access the quiz
     * @param int $caseid the request
     * @param int|null $revision what the person has seen
     * @param int|null $by who does it, the present person if left out
     * @return \stdClass the request
     */
    public static function check(access $access, int $caseid, ?int $revision = null, ?int $by = null): \stdClass {
        global $USER;
        $by ??= (int) $USER->id;
        $fields = fn(): array => ['state' => cases::CHECKED, 'checkedby' => $by, 'timechecked' => util::now()];
        $case = cases::change($access, $caseid, [cases::SENT], 'checked', $fields, $by, $revision);
        \local_quizmakeup\event\reason_checked::from_case($access, $case, $by)->trigger();
        return self::announce($access, $case, 'checked');
    }

    /**
     * States from which a date can be granted. One that exists already can be changed.
     *
     * @param access $access the quiz
     * @return string[]
     */
    public static function grantable(access $access): array {
        $first = $access->settings()->is_on('twosteps') ? [] : [cases::SENT];
        return [...$first, cases::CHECKED, cases::GRANTED];
    }

    /**
     * Grants a new date, or changes one that was granted.
     *
     * @param access $access the quiz
     * @param int $caseid the request
     * @param array $values timeopen, timeclose, timelimit, attempts as far as they change, and sittingid
     * @param int|null $revision what the person has seen
     * @param int|null $by who does it, the present person if left out, 0 for a rule
     * @param string|null $batch name of a group of grants
     * @return \stdClass the request
     */
    public static function grant(
        access $access,
        int $caseid,
        array $values,
        ?int $revision = null,
        ?int $by = null,
        ?string $batch = null
    ): \stdClass {
        global $USER;
        $by ??= (int) $USER->id;
        $sittingid = $values['sittingid'] ?? null;
        $changes = array_map('intval', array_intersect_key($values, array_flip(self::FIELDS)));
        $ismove = cases::get($access, $caseid)->state === cases::GRANTED;
        $work = function (\stdClass $case) use ($access, $changes, $sittingid, $by, $batch): array {
            global $DB;
            self::require_possible($access, $case, $changes);
            sittings::seat($access, $case, $sittingid);
            $written = (new override_writer((int) $access->quiz->id))->write((int) $case->userid, $changes);
            $DB->insert_record('local_quizmakeup_grant', [
                'caseid' => $case->id, 'quizid' => $case->quizid, 'userid' => $case->userid,
                'overrideid' => $written['overrideid'],
                'valuesbefore' => $written['before'] === null ? null : json_encode($written['before'], JSON_THROW_ON_ERROR),
                'valuesset' => json_encode($written['set'], JSON_THROW_ON_ERROR), 'batch' => $batch,
                'usermodified' => $by, 'timecreated' => util::now(),
            ]);
            return [
                'state' => cases::GRANTED, 'decidedby' => $by, 'timedecided' => util::now(), 'answer' => null,
                'sittingid' => $sittingid, 'reminded' => 0,
            ];
        };
        $action = $ismove ? 'moved' : 'granted';
        $save = fn(): \stdClass =>
            cases::change($access, $caseid, self::grantable($access), $action, $work, $by, $revision);
        // Held until everything is saved, else two people could get the last place.
        $case = $sittingid ? util::locked("sitting-$sittingid", $save) : $save();
        \local_quizmakeup\event\request_granted::from_case($access, $case, $by)->trigger();
        return self::announce($access, $case, $action);
    }

    /**
     * Declines a request.
     *
     * @param access $access the quiz
     * @param int $caseid the request
     * @param string $answer what the student reads
     * @param int|null $revision what the person has seen
     * @return \stdClass the request
     */
    public static function decline(access $access, int $caseid, string $answer, ?int $revision = null): \stdClass {
        global $USER;
        $answer = util::clean_text($answer, cases::TEXT_LIMIT);
        if ($answer === '') {
            throw new \moodle_exception('error_answer', 'local_quizmakeup');
        }
        $by = (int) $USER->id;
        $fields = fn(): array => [
            'state' => cases::DECLINED, 'decidedby' => $by, 'timedecided' => util::now(), 'answer' => $answer,
        ];
        $case = cases::change($access, $caseid, cases::OPEN, 'declined', $fields, $by, $revision);
        \local_quizmakeup\event\request_declined::from_case($access, $case, $by)->trigger();
        return self::announce($access, $case, 'declined');
    }

    /**
     * Takes a grant back, with all changes of its date. The request then waits again.
     *
     * @param access $access the quiz
     * @param int $caseid the request
     * @param int|null $revision what the person has seen
     * @param string|null $batch name of the group of grants, when the whole group is taken back
     * @return array the request, and whether everything is as it was before
     */
    public static function undo(access $access, int $caseid, ?int $revision = null, ?string $batch = null): array {
        global $USER;
        $by = (int) $USER->id;
        $complete = true;
        $work = function (\stdClass $case) use ($access, $by, $batch, &$complete): array {
            global $DB;
            if (!self::can_undo($access, $case)) {
                throw new \moodle_exception('error_undo', 'local_quizmakeup');
            }
            $writer = new override_writer((int) $access->quiz->id);
            $params = ['caseid' => $case->id, 'timeundone' => null];
            // The newest first, so that each finds the values it has written.
            foreach ($DB->get_records('local_quizmakeup_grant', $params, 'id DESC') as $grant) {
                $before = $grant->valuesbefore === null ? null : json_decode($grant->valuesbefore, true);
                $set = json_decode($grant->valuesset, true);
                $complete = $writer->undo((int) $case->userid, $before, $set) && $complete;
                $DB->update_record('local_quizmakeup_grant', [
                    'id' => $grant->id, 'timeundone' => util::now(), 'undoneby' => $by,
                ]);
            }
            sittings::seat($access, $case, null);
            // Nobody has asked for what came with the group of grants, so nobody waits for a decision either.
            $sent = ['caseid' => $case->id, 'action' => 'sent'];
            $details = (array) json_decode((string) $DB->get_field('local_quizmakeup_log', 'details', $sent), true);
            $isown = $batch !== null && ($details['batch'] ?? '') === $batch;
            $waits = $case->checkedby ? cases::CHECKED : cases::SENT;
            return [
                'state' => $isown ? cases::WITHDRAWN : $waits, 'decidedby' => null, 'timedecided' => null,
                'sittingid' => null,
            ];
        };
        $case = cases::change($access, $caseid, [cases::GRANTED], 'undone', $work, $by, $revision);
        \local_quizmakeup\event\grant_undone::from_case($access, $case, $by)->trigger();
        $type = $case->state === cases::WITHDRAWN ? 'takenback' : 'undone';
        return [self::announce($access, $case, $type), $complete];
    }

    /**
     * Whether a grant can be taken back: nobody has begun since, and there is no later request.
     *
     * @param access $access the quiz
     * @param \stdClass $case the request
     * @return bool
     */
    public static function can_undo(access $access, \stdClass $case): bool {
        global $DB;
        if ($case->state !== cases::GRANTED || cases::of_person((int) $case->quizid, (int) $case->userid)[0]->id != $case->id) {
            return false;
        }
        $params = ['caseid' => $case->id, 'timeundone' => null];
        $first = $DB->get_field('local_quizmakeup_grant', 'MIN(timecreated)', $params);
        $select = "quiz = ? AND userid = ? AND preview = 0 AND state <> 'notstarted' AND timestart >= ?";
        return $first && !$DB->record_exists_select('quiz_attempts', $select, [$case->quizid, $case->userid, $first]);
    }

    /**
     * Stops when a grant makes no sense or would harm.
     *
     * @param access $access the quiz
     * @param \stdClass $case the request
     * @param array $changes what is going to be written
     */
    public static function require_possible(access $access, \stdClass $case, array $changes): void {
        $userid = (int) $case->userid;
        $stop = fn(string $why) => throw new \moodle_exception($why, 'local_quizmakeup');
        $times = $access->overrides()->get_effective($userid);
        $after = array_merge($times, $changes);
        $settings = $access->settings();
        match (true) {
            !$access->is_student($userid) => $stop('error_notstudent'),
            empty($changes['timeclose']) || $changes['timeclose'] <= util::now() => $stop('error_past'),
            $after['timeopen'] >= $after['timeclose'] => $stop('error_times'),
            // A running attempt would get the new end at once.
            $case->kind !== eligibility::LATER && eligibility::has_attempt($access, $userid, ['inprogress', 'overdue'])
                => $stop('error_running'),
            isset($changes['timelimit']) && !$settings->is_on('settimelimit') => $stop('error_notallowed'),
            isset($changes['attempts']) && !$settings->is_on('setattempt') => $stop('error_notallowed'),
            (bool) suggestion::get_attempts($access, $userid, $after) => $stop('error_attempts'),
            default => null,
        };
    }

    /**
     * Tells the student, the next person in line and other systems.
     *
     * @param access $access the quiz
     * @param \stdClass $case the request
     * @param string $action what has happened
     * @return \stdClass the request
     */
    private static function announce(access $access, \stdClass $case, string $action): \stdClass {
        messages::queue($action, $case);
        cases::tell($access, $case, $action === 'takenback' ? 'undone' : $action);
        return $case;
    }
}
