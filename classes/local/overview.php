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
 * Requests of many courses.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * What an office sees: requests of a category or the whole site, never the reasons.
 */
final class overview {
    /** @var string the right that is needed */
    public const RIGHT = 'local/quizmakeup:viewoverview';

    /** @var int[] ages in days to choose from, 0 for all */
    public const AGES = [0, 3, 7, 14];

    /** @var \stdClass[]|null courses the present person may see */
    private ?array $courses = null;

    /** @var int number of courses that are left out */
    private int $hidden = 0;

    /**
     * Prepares the overview. The page checks the right in this context.
     *
     * @param \context $context a category or the site
     */
    public function __construct(
        /** @var \context a category or the site */
        private readonly \context $context
    ) {
    }

    /**
     * Courses with requests. The right can be taken away in a single course, and groups count there as everywhere.
     *
     * @return \stdClass[] id, fullname, shortname, and "opens" when the person can open a request there
     */
    public function get_courses(): array {
        global $DB;
        if ($this->courses !== null) {
            return $this->courses;
        }
        $fields = \context_helper::get_preload_record_columns_sql('ctx');
        $sql = "SELECT c.id, c.fullname, c.shortname, c.visible, $fields
                  FROM {course} c
                  JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = :level
                 WHERE " . $DB->sql_like('ctx.path', ':path') . "
                   AND EXISTS (SELECT 1 FROM {local_quizmakeup_case} k WHERE k.courseid = c.id)
              ORDER BY c.fullname, c.id";
        $params = ['level' => CONTEXT_COURSE, 'path' => $this->context->path . '/%'];
        $this->courses = [];
        foreach ($DB->get_records_sql($sql, $params) as $course) {
            \context_helper::preload_from_record($course);
            $context = \context_course::instance($course->id);
            $needed = [self::RIGHT, 'moodle/site:accessallgroups'];
            if (!$course->visible) {
                $needed[] = 'moodle/course:viewhiddencourses';
            }
            if (has_all_capabilities($needed, $context)) {
                $course->opens = has_any_capability(['local/quizmakeup:decide', 'local/quizmakeup:checkreason'], $context);
                $this->courses[$course->id] = $course;
            } else {
                $this->hidden++;
            }
        }
        return $this->courses;
    }

    /**
     * Number of courses with requests that the person may not see completely.
     *
     * @return int
     */
    public function count_hidden(): int {
        $this->get_courses();
        return $this->hidden;
    }

    /**
     * Numbers of every course: waiting, granted, closed, and since when the oldest waits.
     *
     * @return array id of the course => tab => number, and "oldest"
     */
    public function get_numbers(): array {
        global $DB;
        [$in, $params] = $this->get_course_sql(0);
        $sql = "SELECT MIN(c.id) AS id, c.courseid, c.state, COUNT(1) AS number, MIN(c.timecreated) AS oldest
                  FROM {local_quizmakeup_case} c
                  JOIN {user} u ON u.id = c.userid AND u.deleted = 0
                 WHERE $in
              GROUP BY c.courseid, c.state";
        $numbers = [];
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $numbers[$row->courseid] ??= array_fill_keys([...array_keys(case_list::TABS), 'oldest'], 0);
            foreach (case_list::TABS as $tab => $states) {
                $numbers[$row->courseid][$tab] += in_array($row->state, $states, true) ? (int) $row->number : 0;
            }
            if (in_array($row->state, cases::OPEN, true)) {
                $oldest = $numbers[$row->courseid]['oldest'] ?: PHP_INT_MAX;
                $numbers[$row->courseid]['oldest'] = min($oldest, (int) $row->oldest);
            }
        }
        return $numbers;
    }

    /**
     * Number of requests in the list.
     *
     * @param string $tab one of case_list::TABS
     * @param int $courseid only this course, 0 for all
     * @param int $days only those at least as old, for waiting requests
     * @return int
     */
    public function count(string $tab, int $courseid, int $days): int {
        global $DB;
        [$from, $params] = $this->get_list_sql($tab, $courseid, $days);
        return $DB->count_records_sql("SELECT COUNT(1) $from", $params);
    }

    /**
     * Requests, those that wait longest first.
     *
     * @param string $tab one of case_list::TABS
     * @param int $courseid only this course, 0 for all
     * @param int $days only those at least as old, for waiting requests
     * @param int $page number of the page from 0, -1 for everything
     * @return \moodle_recordset rows without the reason; has to be closed
     */
    public function get(string $tab, int $courseid, int $days, int $page): \moodle_recordset {
        global $DB;
        [$from, $params] = $this->get_list_sql($tab, $courseid, $days);
        $names = \core_user\fields::for_identity($this->context, false)->with_name()->get_sql('u')->selects;
        $sort = $tab === 'open' ? 'c.timecreated, c.id' : 'c.timemodified DESC, c.id DESC';
        $sql = "SELECT c.id, c.courseid, c.quizid, c.kind, c.state, c.misses, c.timecreated, c.timemodified, c.timedecided,
                       q.name AS quizname, cm.id AS cmid, o.timeopen, o.timeclose $names
                 $from ORDER BY $sort";
        $limit = $page < 0 ? 0 : case_list::PAGE;
        return $DB->get_recordset_sql($sql, $params, max(0, $page) * $limit, $limit);
    }

    /**
     * Sends the list as a file.
     *
     * @param string $tab one of case_list::TABS
     * @param int $courseid only this course, 0 for all
     * @param int $days only those at least as old
     */
    public function download(string $tab, int $courseid, int $days): void {
        global $CFG;
        require_once($CFG->libdir . '/csvlib.class.php');
        $file = new \csv_export_writer();
        $file->set_filename('makeup-requests-' . $tab);
        $number = 0;
        foreach ($this->get_lines($tab, $courseid, $days) as $line) {
            $file->add_data($line);
            $number++;
        }
        \local_quizmakeup\event\overview_exported::create([
            'context' => $this->context, 'other' => ['tab' => $tab, 'number' => $number - 1],
        ])->trigger();
        $file->download_file();
    }

    /**
     * Lines of the file, the first with the names of the columns.
     *
     * @param string $tab one of case_list::TABS
     * @param int $courseid only this course, 0 for all
     * @param int $days only those at least as old
     * @return \Generator of string[]
     */
    public function get_lines(string $tab, int $courseid, int $days): \Generator {
        $identity = \core_user\fields::get_identity_fields($this->context, false);
        $columns = ['col_course', 'col_quiz', 'student'];
        $more = ['col_what', 'col_state', 'col_sent', 'col_decided', 'col_opens', 'col_closes', 'col_misses'];
        $label = fn(string $key): string => get_string($key, 'local_quizmakeup');
        $fields = array_map([\core_user\fields::class, 'get_display_name'], $identity);
        yield [...array_map($label, $columns), ...$fields, ...array_map($label, $more)];
        $courses = $this->get_courses();
        $date = fn($time): string => $time ? userdate($time, '%Y-%m-%d %H:%M', 99, false, false) : '';
        $rows = $this->get($tab, $courseid, $days, -1);
        foreach ($rows as $row) {
            $isgranted = $row->state === cases::GRANTED;
            yield array_map([self::class, 'neutralise'], [
                self::plain($courses[$row->courseid]->fullname), self::plain($row->quizname), fullname($row),
                ...array_map(fn(string $field): string => (string) $row->$field, $identity),
                get_string('case_' . $row->kind, 'local_quizmakeup'),
                get_string('state_' . $row->state . '_short', 'local_quizmakeup'), $date($row->timecreated),
                $date($row->timedecided), $date($isgranted ? $row->timeopen : 0), $date($isgranted ? $row->timeclose : 0),
                (string) $row->misses,
            ]);
        }
        $rows->close();
    }

    /**
     * A name without HTML signs, for a file.
     *
     * @param string $name name of a course or quiz
     * @return string
     */
    private static function plain(string $name): string {
        return format_string($name, true, ['context' => \context_system::instance(), 'escape' => false]);
    }

    /**
     * Keeps a spreadsheet from running a name as a formula.
     *
     * @param string $value content of a cell
     * @return string
     */
    private static function neutralise(string $value): string {
        return preg_match('/^\s*[=+\-@\t\r]/u', $value) ? "'" . $value : $value;
    }

    /**
     * The part of the query that the list and its number share.
     *
     * @param string $tab one of case_list::TABS
     * @param int $courseid only this course, 0 for all
     * @param int $days only those at least as old
     * @return array from and where, values
     */
    private function get_list_sql(string $tab, int $courseid, int $days): array {
        global $DB;
        [$courses, $params] = $this->get_course_sql($courseid);
        [$states, $more] = $DB->get_in_or_equal(case_list::TABS[$tab], SQL_PARAMS_NAMED, 'state');
        $params += $more + ['module' => 'quiz'];
        $age = '';
        if ($days && $tab === 'open') {
            $age = 'AND c.timecreated <= :age';
            $params['age'] = util::now() - $days * DAYSECS;
        }
        return ["FROM {local_quizmakeup_case} c
                 JOIN {user} u ON u.id = c.userid AND u.deleted = 0
                 JOIN {quiz} q ON q.id = c.quizid
                 JOIN {modules} m ON m.name = :module
                 JOIN {course_modules} cm ON cm.instance = q.id AND cm.module = m.id
            LEFT JOIN {quiz_overrides} o ON o.quiz = c.quizid AND o.userid = c.userid
                WHERE $courses AND c.state $states $age", $params];
    }

    /**
     * Condition for the courses the person may see.
     *
     * @param int $courseid only this one, 0 for all
     * @return array condition, values
     */
    private function get_course_sql(int $courseid): array {
        global $DB;
        $ids = array_keys($this->get_courses());
        $ids = $courseid ? array_intersect($ids, [$courseid]) : $ids;
        if (!$ids) {
            return ['1 = 0', []];
        }
        [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'course');
        return ["c.courseid $in", $params];
    }
}
