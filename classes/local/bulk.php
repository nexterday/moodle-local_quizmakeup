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
 * The same new date for many people at once.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * Plans, carries out and takes back a group of grants, for example after a bus strike.
 */
final class bulk {
    /** @var int most people at once */
    public const MOST = 2000;

    /**
     * Students who have missed the quiz: it is over for them, and they have no attempt.
     *
     * @param access $access the quiz
     * @param array $students users by id
     * @return int[] ids
     */
    public static function find_missed(access $access, array $students): array {
        global $DB;
        $select = "quiz = ? AND preview = 0 AND state IN ('inprogress', 'overdue', 'submitted', 'finished')";
        $there = $DB->get_fieldset_select('quiz_attempts', 'DISTINCT userid', $select, [$access->quiz->id]);
        $writer = $access->overrides();
        $ismissed = function (int $userid) use ($writer): bool {
            return eligibility::kind_now($writer->get_effective($userid)) === eligibility::MISSED;
        };
        return array_values(array_filter(array_diff(array_keys($students), $there), $ismissed));
    }

    /**
     * What would happen to each person. Nothing is changed.
     *
     * @param access $access the quiz
     * @param int[] $userids the students
     * @param array $values timeopen and timeclose, or sittingid
     * @return array userid => now, new, note, problem (both texts, not escaped)
     */
    public static function plan(access $access, array $userids, array $values): array {
        $writer = $access->overrides();
        $plan = [];
        $free = self::get_places($access, (int) ($values['sittingid'] ?? 0));
        foreach ($userids as $userid) {
            $times = $writer->get_effective($userid);
            $own = self::get_values($access, $userid, $values);
            $problem = '';
            try {
                $case = (object) ['userid' => $userid, 'kind' => eligibility::kind_now($times)];
                grants::require_possible($access, $case, array_diff_key($own, ['sittingid' => 0]));
                if (--$free < 0) {
                    throw new \moodle_exception('error_full', 'local_quizmakeup');
                }
            } catch (\moodle_exception $e) {
                $problem = $e->getMessage();
            }
            $extra = suggestion::get_extra($access, $userid);
            $notes = (new clashes($userid, (int) $access->quiz->id))->get_texts($own['timeopen'], $own['timeclose']);
            if ($extra) {
                array_unshift($notes, get_string('extra_included', 'local_quizmakeup', format_time($extra)));
            }
            $plan[$userid] = [
                'now' => util::range($times['timeopen'], $times['timeclose']),
                'new' => util::range($own['timeopen'], $own['timeclose']),
                'note' => implode(' ', $notes), 'problem' => $problem,
            ];
        }
        return $plan;
    }

    /**
     * Free places of a sitting.
     *
     * @param access $access the quiz
     * @param int $sittingid the sitting, 0 for an own date
     * @return int a very high number when there is no limit
     */
    private static function get_places(access $access, int $sittingid): int {
        $sitting = $sittingid ? sittings::get($access, $sittingid) : null;
        return $sitting && $sitting->places ? max(0, $sitting->places - $sitting->taken) : PHP_INT_MAX;
    }

    /**
     * The values for one person: the common date plus the own extra time.
     *
     * @param access $access the quiz
     * @param int $userid the student
     * @param array $values timeopen and timeclose, or sittingid
     * @return array values for a grant
     */
    private static function get_values(access $access, int $userid, array $values): array {
        $extra = suggestion::get_extra($access, $userid);
        $times = $access->overrides()->get_effective($userid);
        $attempts = suggestion::get_attempts($access, $userid, $times);
        if (!empty($values['sittingid'])) {
            return suggestion::from_sitting(sittings::get($access, (int) $values['sittingid']), $extra) + $attempts;
        }
        $own = ['timeopen' => (int) $values['timeopen'], 'timeclose' => (int) $values['timeclose'] + $extra];
        return $own + ['sittingid' => null] + $attempts;
    }

    /**
     * Grants the date to one person. Done again after an interruption, it changes nothing.
     *
     * @param access $access the quiz
     * @param int $userid the student
     * @param array $values timeopen and timeclose, or sittingid
     * @param string $reason the reason
     * @param int $by who does it
     * @param string $batch name of the group of grants
     */
    public static function grant_one(access $access, int $userid, array $values, string $reason, int $by, string $batch): void {
        global $DB;
        $params = ['quizid' => $access->quiz->id, 'userid' => $userid, 'batch' => $batch];
        if ($DB->record_exists('local_quizmakeup_grant', $params)) {
            return;
        }
        $own = self::get_values($access, $userid, $values);
        $kind = eligibility::kind_now($access->overrides()->get_effective($userid));
        // Look first: a request that cannot be granted must not stay behind as a waiting one.
        $person = (object) ['userid' => $userid, 'kind' => $kind];
        grants::require_possible($access, $person, array_diff_key($own, ['sittingid' => 0]));
        $case = cases::of_person((int) $access->quiz->id, $userid)[0] ?? null;
        if (!$case || !in_array($case->state, cases::OPEN, true)) {
            // Nobody has to prove that the bus did not come.
            $values = ['reason' => $reason, 'nodocument' => true, 'batch' => $batch];
            $case = cases::open($access, $userid, $kind, $values, $by);
        }
        if (!in_array($case->state, grants::grantable($access), true)) {
            $case = grants::check($access, (int) $case->id, null, $by);
        }
        grants::grant($access, (int) $case->id, $own, null, $by, $batch);
    }

    /**
     * People of a group of grants, as far as the viewer may see them.
     *
     * @param access $access the quiz
     * @param string $batch name of the group of grants
     * @return \stdClass[] grants with the fields of the name
     */
    public static function get_batch(access $access, string $batch): array {
        global $DB;
        [$people, $params] = $access->get_people_sql('g.userid');
        $names = \core_user\fields::for_name()->get_sql('u')->selects;
        $sql = "SELECT g.* $names
                  FROM {local_quizmakeup_grant} g
                  JOIN {user} u ON u.id = g.userid
                 WHERE g.quizid = :quizid AND g.batch = :batch AND $people
              ORDER BY u.lastname, u.firstname, g.id";
        return $DB->get_records_sql($sql, $params + ['quizid' => $access->quiz->id, 'batch' => $batch]);
    }
}
