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
 * Other quizzes and assignments of a person at the same time.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * Finds what else a person has at a new date.
 *
 * Only things with a fixed time count: a quiz that is open for a short time, and the deadline of an assignment. A quiz that
 * is open for a week is no clash.
 */
final class clashes {
    /** @var int a quiz open for longer than this has no fixed time */
    private const LONGEST = 12 * HOURSECS;

    /** @var array|null what the person has: course, course module, name, begin and end */
    private ?array $entries = null;

    /**
     * Prepares the search.
     *
     * @param int $userid the student
     * @param int $quizid the quiz that gets a new date, which is no clash with itself
     */
    public function __construct(
        /** @var int the student */
        private readonly int $userid,
        /** @var int the quiz that gets a new date */
        private readonly int $quizid
    ) {
    }

    /**
     * What overlaps with a new date, as texts for the person who decides.
     *
     * Of an activity the viewer may not see, only "busy" is said.
     *
     * @param int $from begin of the new date
     * @param int $to its end
     * @return string[] not escaped
     */
    public function get_texts(int $from, int $to): array {
        $texts = [];
        foreach ($this->find($from, $to) as $entry) {
            $a = ['name' => $this->get_name($entry), 'date' => util::range($entry->from, $entry->to)];
            $texts[] = get_string($a['name'] === '' ? 'clash_busy' : 'clash_named', 'local_quizmakeup', $a);
        }
        return $texts;
    }

    /**
     * What overlaps with a new date.
     *
     * @param int $from begin of the new date
     * @param int $to its end
     * @return \stdClass[]
     */
    public function find(int $from, int $to): array {
        if (!$from || !$to || $to - $from > self::LONGEST) {
            return [];
        }
        $this->entries ??= [...$this->get_quizzes(), ...$this->get_assignments()];
        return array_values(array_filter($this->entries, fn($entry): bool => $entry->from < $to && $entry->to > $from));
    }

    /**
     * Name of an activity with its course, if the viewer may see it.
     *
     * @param \stdClass $entry what find() has found
     * @return string empty when it must not be named
     */
    private function get_name(\stdClass $entry): string {
        try {
            $course = get_course($entry->course);
            $cm = get_fast_modinfo($course)->instances[$entry->module][$entry->instance] ?? null;
            if (!$cm || !can_access_course($course, null, '', true) || !$cm->uservisible) {
                return '';
            }
            $options = ['context' => $cm->context, 'escape' => false];
            return format_string($cm->name, true, $options) . ' (' . format_string($course->shortname, true, $options) . ')';
        } catch (\moodle_exception $e) {
            return '';
        }
    }

    /**
     * Quizzes with a short window, with the times that apply to the person.
     *
     * @return \stdClass[]
     */
    private function get_quizzes(): array {
        $rows = $this->get_rows('quiz', 'timeopen', 'timeclose', 'quiz_overrides', 'quiz');
        $entries = [];
        foreach ($rows as $row) {
            $isfixed = $row->from && $row->to && $row->to - $row->from <= self::LONGEST;
            if ($isfixed && $row->instance != $this->quizid) {
                $entries[] = $row;
            }
        }
        return $entries;
    }

    /**
     * Deadlines of assignments. The last hour before counts as taken.
     *
     * @return \stdClass[]
     */
    private function get_assignments(): array {
        global $DB;
        $entries = [];
        $rows = $this->get_rows('assign', 'duedate', 'duedate', 'assign_overrides', 'assignid');
        $extensions = $DB->get_records_menu('assign_user_flags', ['userid' => $this->userid], '', 'assignment, extensionduedate');
        foreach ($rows as $row) {
            $row->to = max($row->to, (int) ($extensions[$row->instance] ?? 0));
            $row->from = $row->to - HOURSECS;
            if ($row->to) {
                $entries[] = $row;
            }
        }
        return $entries;
    }

    /**
     * Reads the activities of all courses of the person, with overrides.
     *
     * @param string $module name of the activity and its table
     * @param string $from column with the begin
     * @param string $to column with the end
     * @param string $overrides table with the overrides
     * @param string $key its column with the activity
     * @return \stdClass[]
     */
    private function get_rows(string $module, string $from, string $to, string $overrides, string $key): array {
        global $DB;
        $courses = array_keys(enrol_get_all_users_courses($this->userid, true, 'id'));
        if (!$courses) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($courses, SQL_PARAMS_NAMED);
        // An override of the person wins. Of the groups, the later end counts.
        $own = fn(string $column): string => "(SELECT MAX(o.$column)
            FROM {{$overrides}} o WHERE o.$key = a.id AND o.userid = :u$column)";
        $group = fn(string $column, string $which): string => "(SELECT $which(o.$column) FROM {{$overrides}} o
            JOIN {groups_members} m ON m.groupid = o.groupid WHERE o.$key = a.id AND m.userid = :g$column)";
        $ends = "COALESCE({$own($to)}, {$group($to, 'MAX')}, a.$to) AS timeto";
        $begins = $from === $to ? '0 AS timefrom' : "COALESCE({$own($from)}, {$group($from, 'MIN')}, a.$from) AS timefrom";
        $params += ["u$to" => $this->userid, "g$to" => $this->userid, 'module' => $module];
        $params += $from === $to ? [] : ["u$from" => $this->userid, "g$from" => $this->userid];
        $sql = "SELECT a.id, a.course, $begins, $ends
                  FROM {{$module}} a
                  JOIN {course_modules} cm ON cm.instance = a.id AND cm.visible = 1 AND cm.deletioninprogress = 0
                  JOIN {modules} md ON md.id = cm.module AND md.name = :module
                 WHERE a.course $in";
        return array_map(fn(\stdClass $row): \stdClass => (object) [
            'module' => $module, 'instance' => (int) $row->id, 'course' => (int) $row->course,
            'from' => (int) $row->timefrom, 'to' => (int) $row->timeto,
        ], array_values($DB->get_records_sql($sql, $params)));
    }
}
