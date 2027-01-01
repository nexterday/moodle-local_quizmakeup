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
 * What the plugin knows about people.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_quizmakeup\local\documents;
use local_quizmakeup\local\life;
use local_quizmakeup\local\reasons;

/**
 * Describes, exports and deletes personal data.
 *
 * A request belongs to the student. Staff appear in it only as the ones who did something, so deleting their data keeps
 * the request and forgets the name.
 */
final class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_quizmakeup', [
            'usermodified' => 'privacy:metadata:usermodified',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:quiz');
        $collection->add_database_table('local_quizmakeup_case', [
            'userid' => 'privacy:metadata:case:userid',
            'kind' => 'privacy:metadata:case:kind',
            'reason' => 'privacy:metadata:case:reason',
            'reasontext' => 'privacy:metadata:case:reasontext',
            'wanted' => 'privacy:metadata:case:wanted',
            'state' => 'privacy:metadata:case:state',
            'openedby' => 'privacy:metadata:case:openedby',
            'checkedby' => 'privacy:metadata:case:checkedby',
            'timechecked' => 'privacy:metadata:case:timechecked',
            'decidedby' => 'privacy:metadata:case:decidedby',
            'timedecided' => 'privacy:metadata:case:timedecided',
            'answer' => 'privacy:metadata:case:answer',
            'docstate' => 'privacy:metadata:case:docstate',
            'docdue' => 'privacy:metadata:case:docdue',
            'misses' => 'privacy:metadata:case:misses',
            'timecreated' => 'privacy:metadata:case:timecreated',
        ], 'privacy:metadata:case');
        $collection->add_database_table('local_quizmakeup_sitting', [
            'usermodified' => 'privacy:metadata:sitting:usermodified',
        ], 'privacy:metadata:sitting');
        $collection->add_database_table('local_quizmakeup_seat', [
            'userid' => 'privacy:metadata:seat:userid',
            'came' => 'privacy:metadata:seat:came',
            'markedby' => 'privacy:metadata:seat:markedby',
            'timemarked' => 'privacy:metadata:seat:timemarked',
        ], 'privacy:metadata:seat');
        $collection->add_database_table('local_quizmakeup_grant', [
            'userid' => 'privacy:metadata:grant:userid',
            'valuesbefore' => 'privacy:metadata:grant:valuesbefore',
            'valuesset' => 'privacy:metadata:grant:valuesset',
            'usermodified' => 'privacy:metadata:grant:usermodified',
            'timecreated' => 'privacy:metadata:grant:timecreated',
            'timeundone' => 'privacy:metadata:grant:timeundone',
            'undoneby' => 'privacy:metadata:grant:undoneby',
        ], 'privacy:metadata:grant');
        $collection->add_database_table('local_quizmakeup_log', [
            'userid' => 'privacy:metadata:log:userid',
            'relateduserid' => 'privacy:metadata:log:relateduserid',
            'action' => 'privacy:metadata:log:action',
            'details' => 'privacy:metadata:log:details',
            'timecreated' => 'privacy:metadata:log:timecreated',
        ], 'privacy:metadata:log');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:files');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:messages');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        foreach (people::get_queries() as $query) {
            $sql = "SELECT ctx.id
                      FROM {context} ctx
                      JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
                      JOIN {modules} m ON m.id = cm.module AND m.name = :module
                      JOIN ($query) p ON p.quizid = cm.instance
                     WHERE p.personid = :userid";
            $list->add_from_sql($sql, ['level' => CONTEXT_MODULE, 'module' => 'quiz', 'userid' => $userid]);
        }
        return $list;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist) {
        $quizid = self::get_quizid($userlist->get_context());
        foreach ($quizid ? people::get_queries() : [] as $query) {
            $sql = "SELECT p.personid FROM ($query) p WHERE p.quizid = :quizid AND p.personid > 0";
            $userlist->add_from_sql('personid', $sql, ['quizid' => $quizid]);
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist) {
        $userid = (int) $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $quizid = self::get_quizid($context);
            if ($quizid) {
                self::export_requests($context, $quizid, $userid);
                self::export_work($context, $quizid, $userid);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        $quizid = self::get_quizid($context);
        if ($quizid) {
            life::delete_cases($DB->get_records('local_quizmakeup_case', ['quizid' => $quizid], '', 'id'));
            people::forget_staff($quizid, null);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_people($context, [(int) $contextlist->get_user()->id]);
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::delete_people($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Deletes requests of people, and forgets what they did in those of others.
     *
     * @param \context $context the quiz
     * @param int[] $userids the people
     */
    private static function delete_people(\context $context, array $userids): void {
        global $DB;
        $quizid = self::get_quizid($context);
        if ($quizid && $userids) {
            [$in, $params] = $DB->get_in_or_equal($userids);
            $select = "quizid = ? AND userid $in";
            life::delete_cases($DB->get_records_select('local_quizmakeup_case', $select, [$quizid, ...$params], '', 'id'));
            people::forget_staff($quizid, $userids);
        }
    }

    /**
     * Exports the requests of a student, without the names of staff.
     *
     * @param \context $context the quiz
     * @param int $quizid the quiz
     * @param int $userid the student
     */
    private static function export_requests(\context $context, int $quizid, int $userid): void {
        global $DB;
        $date = fn($time): ?string => $time ? transform::datetime($time) : null;
        foreach ($DB->get_records('local_quizmakeup_case', ['quizid' => $quizid, 'userid' => $userid], 'id') as $case) {
            $path = [get_string('requests', 'local_quizmakeup'), $case->id];
            $history = array_map(fn(\stdClass $entry): array => [
                'time' => $date($entry->timecreated), 'what' => get_string('log_' . $entry->action, 'local_quizmakeup'),
                'byyou' => transform::yesno((int) $entry->userid === $userid),
            ], array_values($DB->get_records('local_quizmakeup_log', ['caseid' => $case->id], 'id')));
            $seats = array_map(fn(\stdClass $seat): array => [
                'came' => $seat->came === null ? null : transform::yesno($seat->came), 'noted' => $date($seat->timemarked),
            ], array_values($DB->get_records('local_quizmakeup_seat', ['caseid' => $case->id], 'id')));
            $grants = array_map(fn(\stdClass $grant): array => [
                'time' => $date($grant->timecreated), 'before' => self::get_dates($grant->valuesbefore),
                'set' => self::get_dates($grant->valuesset), 'undone' => $date($grant->timeundone),
            ], array_values($DB->get_records('local_quizmakeup_grant', ['caseid' => $case->id], 'id')));
            writer::with_context($context)->export_data($path, (object) [
                'kind' => get_string('case_' . $case->kind, 'local_quizmakeup'), 'reason' => reasons::label($case->reason),
                'text' => $case->reasontext, 'wanted' => $date($case->wanted), 'answer' => $case->answer,
                'state' => get_string('state_' . $case->state . '_short', 'local_quizmakeup'), 'sent' => $date($case->timecreated),
                'reasonchecked' => $date($case->timechecked), 'decided' => $date($case->timedecided),
                'document' => $case->docstate, 'documentdue' => $date($case->docdue), 'timesabsent' => $case->misses,
                'history' => $history, 'sittings' => $seats, 'dates' => $grants,
            ])->export_area_files($path, 'local_quizmakeup', documents::AREA, $case->id);
        }
    }

    /**
     * Exports what somebody did as staff, without the students.
     *
     * @param \context $context the quiz
     * @param int $quizid the quiz
     * @param int $userid the member of staff
     */
    private static function export_work(\context $context, int $quizid, int $userid): void {
        global $DB;
        $select = 'quizid = ? AND userid = ? AND relateduserid <> ?';
        $actions = array_map(fn(\stdClass $entry): array => [
            'time' => transform::datetime($entry->timecreated),
            'what' => get_string('log_' . $entry->action, 'local_quizmakeup'),
        ], array_values($DB->get_records_select('local_quizmakeup_log', $select, [$quizid, $userid, $userid], 'id')));
        $params = ['quizid' => $quizid, 'usermodified' => $userid];
        $time = fn(string $table): array => array_map(
            [transform::class, 'datetime'],
            array_values($DB->get_records_menu($table, $params, 'id', 'id, timemodified'))
        );
        $data = ['actions' => $actions, 'settings' => $time('local_quizmakeup'), 'sittings' => $time('local_quizmakeup_sitting')];
        if (array_filter($data)) {
            writer::with_context($context)->export_data([get_string('privacy:work', 'local_quizmakeup')], (object) $data);
        }
    }

    /**
     * Values of an override in a form people can read.
     *
     * @param string|null $json the stored values
     * @return array|null
     */
    private static function get_dates(?string $json): ?array {
        $values = json_decode((string) $json, true);
        if (!is_array($values)) {
            return null;
        }
        // The password of a quiz is no data about the person.
        unset($values['password']);
        foreach (['timeopen', 'timeclose', 'duedate'] as $name) {
            if (!empty($values[$name])) {
                $values[$name] = transform::datetime($values[$name]);
            }
        }
        return $values;
    }

    /**
     * The quiz of a context.
     *
     * @param \context $context any context
     * @return int 0 when it is no quiz
     */
    private static function get_quizid(\context $context): int {
        $cm = $context->contextlevel === CONTEXT_MODULE ? get_coursemodule_from_id('quiz', $context->instanceid) : null;
        return $cm ? (int) $cm->instance : 0;
    }
}
