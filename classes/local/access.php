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
 * Who may see and do what.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * The only place that decides about rights and groups.
 *
 * A right alone answers "may this person do this here". Whose data it is and whether the row belongs to this quiz is
 * answered here too. Every page, service and task goes through this class.
 */
final class access {
    /** @var array right of this plugin => right of Moodle that is needed as well */
    private const CORE = [
        'decide' => 'mod/quiz:manageoverrides',
        'managesittings' => 'mod/quiz:manageoverrides',
    ];

    /** @var array groups whose members a person sees, null for everybody; by person */
    private array $groups = [];

    /** @var override_writer|null reads what applies to a person */
    private ?override_writer $overrides = null;

    /** @var settings|null the settings, read when they are needed */
    private ?settings $settings = null;

    /**
     * Use from_cm() or from_quiz() instead.
     *
     * @param \stdClass $course the course
     * @param \cm_info $cm the quiz as activity
     * @param \stdClass $quiz row of the quiz, without any override
     * @param \stdClass|null $row row with the settings, null when there is none
     */
    private function __construct(
        /** @var \stdClass the course */
        public readonly \stdClass $course,
        /** @var \cm_info the quiz as activity */
        public readonly \cm_info $cm,
        /** @var \stdClass row of the quiz, without any override */
        public readonly \stdClass $quiz,
        /** @var \stdClass|null row with the settings, null when there is none */
        public readonly ?\stdClass $row
    ) {
    }

    /**
     * Loads everything that belongs to a quiz.
     *
     * @param int $cmid course module of the quiz
     * @return self
     */
    public static function from_cm(int $cmid): self {
        global $DB;
        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
        $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
        return new self($course, $cm, $quiz, repository::get_row((int) $quiz->id));
    }

    /**
     * Loads everything that belongs to a quiz.
     *
     * @param int $quizid the quiz
     * @return self
     */
    public static function from_quiz(int $quizid): self {
        [, $cm] = get_course_and_cm_from_instance($quizid, 'quiz');
        return self::from_cm((int) $cm->id);
    }

    /**
     * Context of the quiz.
     *
     * @return \context_module
     */
    public function context(): \context_module {
        return \context_module::instance($this->cm->id);
    }

    /**
     * Whether requests are switched on for this quiz.
     *
     * @return bool
     */
    public function is_on(): bool {
        return repository::is_on($this->row, $this->course);
    }

    /**
     * Settings of the quiz.
     *
     * @return settings
     */
    public function settings(): settings {
        return $this->settings ??= settings::from_json($this->row->settings ?? null);
    }

    /**
     * Whether somebody takes part in the course at the moment.
     *
     * A suspended person keeps the role, so the right alone would still say yes, and a course open to guests lets the
     * person in again. People with a role and no enrolment, such as a manager of the category, stay in.
     *
     * @param int $userid the person
     * @return bool
     */
    public function is_active(int $userid): bool {
        $context = \context_course::instance($this->course->id);
        return is_enrolled($context, $userid, '', true) || (!is_enrolled($context, $userid) && !isguestuser($userid));
    }

    /**
     * Whether somebody of the staff has a right here.
     *
     * @param string $right last part of the name, for example "decide"
     * @param int|null $userid the person, the present one if left out
     * @return bool
     */
    public function can(string $right, ?int $userid = null): bool {
        global $USER;
        $userid ??= (int) $USER->id;
        $context = $this->context();
        return has_capability('local/quizmakeup:' . $right, $context, $userid)
            && (!isset(self::CORE[$right]) || has_capability(self::CORE[$right], $context, $userid))
            && $this->is_active($userid);
    }

    /**
     * Stops when somebody of the staff lacks a right.
     *
     * @param string $right last part of the name
     */
    public function require(string $right): void {
        if (!$this->can($right)) {
            throw new \required_capability_exception($this->context(), 'local/quizmakeup:' . $right, 'nopermissions', '');
        }
    }

    /**
     * Whether a person is somebody a new date can be granted to: enrolled at the moment and allowed to take the quiz.
     *
     * @param int $userid the person
     * @return bool
     */
    public function is_student(int $userid): bool {
        return is_enrolled(\context_course::instance($this->course->id), $userid, 'mod/quiz:attempt', true)
            && has_capability('mod/quiz:attempt', $this->context(), $userid, false);
    }

    /**
     * Whether a student has the right to ask for a new date. Whether it is possible now is up to eligibility.
     *
     * @param int $userid the person
     * @return bool
     */
    public function can_request(int $userid): bool {
        return $this->is_student($userid) && has_capability('local/quizmakeup:request', $this->context(), $userid, false);
    }

    /**
     * Whether somebody works on requests here, in any step.
     *
     * @return bool
     */
    public function is_staff(): bool {
        return $this->can('decide') || $this->can('checkreason');
    }

    /**
     * Stops when somebody does not work on requests here.
     */
    public function require_staff(): void {
        if (!$this->is_staff()) {
            $this->require('decide');
        }
    }

    /**
     * Students the present person may see, in the order of their names.
     *
     * @param int $groupid only this group, 0 for all
     * @return \stdClass[] users with id and the fields of the name
     */
    public function get_students(int $groupid = 0): array {
        global $DB;
        $context = \context_course::instance($this->course->id);
        [$where, $params] = $this->get_people_sql('u.id');
        [$enrolled, $more] = get_enrolled_sql($context, 'mod/quiz:attempt', $groupid, true);
        [$sort, $sortparams] = users_order_by_sql('u');
        $names = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $sql = "SELECT u.id, $names FROM {user} u JOIN ($enrolled) e ON e.id = u.id WHERE $where ORDER BY $sort";
        return $DB->get_records_sql($sql, $params + $more + $sortparams);
    }

    /**
     * Reads what applies to a person. Shared, because a list of people asks for it many times.
     *
     * For writing use an own one: the quiz may have changed since this one was made.
     *
     * @return override_writer
     */
    public function overrides(): override_writer {
        return $this->overrides ??= new override_writer((int) $this->quiz->id);
    }

    /**
     * Groups whose members a person may see.
     *
     * @param int|null $userid the person who looks, the present one if left out
     * @return int[]|null null means everybody, an empty list means nobody
     */
    public function get_groups(?int $userid = null): ?array {
        global $USER;
        $userid ??= (int) $USER->id;
        if (!array_key_exists($userid, $this->groups)) {
            $separate = (int) groups_get_activity_groupmode($this->cm, $this->course) === SEPARATEGROUPS;
            $limited = $separate && !has_capability('moodle/site:accessallgroups', $this->context(), $userid);
            $this->groups[$userid] = $limited ? array_map('intval', array_keys(
                groups_get_all_groups($this->course->id, $userid, $this->cm->groupingid, 'g.*', false, true)
            )) : null;
        }
        return $this->groups[$userid];
    }

    /**
     * Condition for a query that leaves only people the present person may see.
     *
     * @param string $column column with the person, for example "c.userid"
     * @return array condition, values (named)
     */
    public function get_people_sql(string $column): array {
        global $DB;
        static $number = 0;
        $groups = $this->get_groups();
        if ($groups === null) {
            return ['1 = 1', []];
        }
        if (!$groups) {
            // In no group means nobody. An empty list must never switch the condition off.
            return ['1 = 0', []];
        }
        [$in, $params] = $DB->get_in_or_equal($groups, SQL_PARAMS_NAMED, 'qmg' . (++$number) . 'x');
        return ["EXISTS (SELECT 1 FROM {groups_members} qmgm WHERE qmgm.userid = $column AND qmgm.groupid $in)", $params];
    }

    /**
     * Whether somebody may see data of a student.
     *
     * @param int $userid the student
     * @param int|null $viewerid the person who looks, the present one if left out
     * @return bool
     */
    public function can_see_person(int $userid, ?int $viewerid = null): bool {
        global $DB;
        $groups = $this->get_groups($viewerid);
        if (!$groups) {
            return $groups === null;
        }
        [$in, $params] = $DB->get_in_or_equal($groups);
        return $DB->record_exists_select('groups_members', "userid = ? AND groupid $in", [$userid, ...$params]);
    }

    /**
     * Stops when the present person may not see data of a student.
     *
     * @param int $userid the student
     */
    public function require_person(int $userid): void {
        if (!$this->can_see_person($userid)) {
            throw new \moodle_exception('error_othergroup', 'local_quizmakeup');
        }
    }
}
