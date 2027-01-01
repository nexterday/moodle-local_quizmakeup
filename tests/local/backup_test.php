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
 * Tests of backup, copy, reset and deleted accounts.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

use local_quizmakeup\tests\makeup_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * What comes along, what stays behind, and what an edited file cannot do.
 */
#[CoversClass(\local_quizmakeup\local\restorer::class)]
#[CoversClass(\local_quizmakeup\local\life::class)]
#[CoversClass(\local_quizmakeup\observer::class)]
#[CoversClass(\backup_local_quizmakeup_plugin::class)]
#[CoversClass(\restore_local_quizmakeup_plugin::class)]
final class backup_test extends makeup_testcase {
    /**
     * Backs the course up and restores it as a new one.
     *
     * @param bool $users whether the data of people is part of it
     * @param int $shift days by which the new course starts later
     * @return access the quiz in the new course
     */
    private function copy_course(bool $users, int $shift = 0): access {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $backup = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $backup->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $backup->get_plan()->get_setting('users')->set_value($users);
        $id = $backup->get_backupid();
        $backup->execute_plan();
        $backup->destroy();
        $courseid = \restore_dbops::create_new_course('Copy', 'COPY' . random_string(4), $this->course->category);
        $restore = new \restore_controller(
            $id,
            $courseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $restore->get_plan()->get_setting('users')->set_value($users);
        $start = $restore->get_plan()->get_setting('course_startdate');
        $start->set_value($this->course->startdate + $shift * DAYSECS);
        $restore->execute_precheck();
        $restore->execute_plan();
        $restore->destroy();
        $quizzes = get_fast_modinfo($courseid)->get_instances_of('quiz');
        return access::from_cm((int) reset($quizzes)->id);
    }

    /**
     * A quiz with one granted and one waiting request.
     *
     * @return array the quiz, the two requests, the sitting
     */
    private function create_requests(): array {
        $access = $this->switch_on($this->create_quiz(), ['documents' => 'upload', 'askafter' => 33]);
        $open = self::NOW + 2 * DAYSECS;
        $sittingid = sittings::save($access, 0, [
            'timeopen' => $open, 'timeclose' => $open + HOURSECS, 'places' => 4, 'room' => 'Lab <1>', 'note' => '',
        ]);
        $values = ['reason' => '@ill', 'reasontext' => 'p<0.05 & more'];
        $case = cases::open($access, (int) $this->create_person()->id, 'missed', $values);
        documents::mark($access, $case, true);
        $date = ['timeopen' => $open, 'timeclose' => $open + HOURSECS, 'sittingid' => $sittingid];
        $case = grants::grant($access, (int) $case->id, $date);
        $waits = cases::open($access, (int) $this->create_person()->id, 'missed', $values);
        return [$access, $case, $waits, $sittingid];
    }

    /**
     * With users everything comes along except the document, and the undo still works.
     */
    public function test_with_users(): void {
        global $DB;
        [, $case, , $sittingid] = $this->create_requests();
        $DB->delete_records('task_adhoc');
        $copy = $this->copy_course(true, 7);
        $this->assertSame(33, $copy->settings()->get('askafter'));
        $found = array_values($DB->get_records('local_quizmakeup_case', ['quizid' => $copy->quiz->id], 'id'));
        $this->assertSame(['granted', 'sent'], array_column($found, 'state'));
        $this->assertSame([documents::REMOVED, documents::MISSING], array_column($found, 'docstate'));
        $this->assertSame(['p<0.05 & more', $case->userid], [$found[0]->reasontext, $found[0]->userid]);
        $this->assertEquals([$copy->course->id, $case->decidedby], [$found[0]->courseid, $found[0]->decidedby]);
        $sitting = sittings::get($copy, (int) $found[0]->sittingid);
        $this->assertNotEquals($sittingid, $sitting->id);
        $this->assertEquals(['Lab <1>', self::NOW + 9 * DAYSECS], [$sitting->room, $sitting->timeopen]);
        $this->assertSame(1, $DB->count_records('local_quizmakeup_seat', ['sittingid' => $sitting->id]));
        $this->assertSame(4, $DB->count_records('local_quizmakeup_log', ['quizid' => $copy->quiz->id]));
        $override = $DB->get_record('quiz_overrides', ['quiz' => $copy->quiz->id]);
        $grant = $DB->get_record('local_quizmakeup_grant', ['quizid' => $copy->quiz->id]);
        $this->assertSame([$override->id, $found[0]->id], [$grant->overrideid, $grant->caseid]);
        $this->assertFalse($DB->record_exists('task_adhoc', ['component' => 'local_quizmakeup']));
        $this->assertTrue(grants::undo($copy, (int) $found[0]->id)[1]);
        $this->assertFalse($DB->record_exists('quiz_overrides', ['quiz' => $copy->quiz->id]));
    }

    /**
     * Without users, and for a duplicated quiz, only the settings.
     */
    public function test_without_users(): void {
        global $DB;
        [$access] = $this->create_requests();
        $copy = $this->copy_course(false);
        // From 5.2 on the course format does it.
        $second = method_exists(\core_courseformat\local\cmactions::class, 'duplicate')
            ? \core_courseformat\formatactions::cm($this->course)->duplicate((int) $access->cm->id)
            : duplicate_module($this->course, $access->cm);
        $double = access::from_cm((int) $second->id);
        foreach ([$copy, $double] as $one) {
            $this->assertSame([33, true], [$one->settings()->get('askafter'), $one->is_on()]);
            foreach (['_case', '_sitting', '_grant', '_log'] as $table) {
                $this->assertFalse($DB->record_exists("local_quizmakeup$table", ['quizid' => $one->quiz->id]), $table);
            }
        }
    }

    /**
     * Rows from a file somebody has edited.
     */
    public function test_edited_file(): void {
        global $DB;
        $quiz = $this->create_quiz();
        $ann = $this->create_person();
        $case = ['id' => 1, 'userid' => 7, 'kind' => 'missed', 'state' => 'granted', 'reason' => '<script>', 'docstate' => 'here',
            'openedby' => 99, 'decidedby' => 0, 'sittingid' => 55, 'revision' => '-4', 'timecreated' => 'x', 'misses' => 1e9];
        $rows = [
            'quiz' => [['id' => 1, 'enabled' => 'yes', 'preset' => '../x', 'settings' => '{"askafter":1e12,"evil":1}']],
            'sitting' => [['id' => 5, 'timeopen' => 9, 'timeclose' => 3], ['id' => 6]],
            'case' => [$case, ['id' => 2, 'userid' => 8] + $case, ['id' => 3, 'state' => '../'] + $case, ['id' => 4,
                'kind' => 'evil'] + $case, ['id' => 5]],
            'seat' => [['id' => 1, 'caseid' => 1, 'sittingid' => 5, 'userid' => 7]],
            'grant' => [
                ['id' => 1, 'caseid' => 1, 'valuesset' => '{"timeclose":"x","timeopen":50,"id":3,"userid":2}', 'overrideid' => 4],
                ['id' => 2, 'caseid' => 1, 'valuesset' => 'broken'], ['id' => 3, 'caseid' => 2, 'valuesset' => '{}'],
            ],
            'log' => [['id' => 1, 'caseid' => 1, 'action' => 'granted', 'userid' => 99, 'details' => '7'],
                ['id' => 2, 'caseid' => 1, 'action' => '../../x'], ['id' => 3, 'caseid' => 77, 'action' => 'sent']],
        ];
        $map = fn(string $item, int $old): int => $item === 'user' && $old === 7 ? (int) $ann->id : 0;
        (new restorer((int) $quiz->id, (int) $this->course->id, $map, 100))->run($rows);
        $row = repository::get_row((int) $quiz->id);
        $this->assertSame(['x', 365], [$row->preset, settings::from_json($row->settings)->get('askafter')]);
        $this->assertSame(0, $DB->count_records('local_quizmakeup_sitting') + $DB->count_records('local_quizmakeup_seat'));
        $saved = $DB->get_record('local_quizmakeup_case', [], '*', MUST_EXIST);
        $this->assertEquals([$ann->id, life::UNKNOWN, 0, null, 1, 0, 999], [$saved->userid, $saved->openedby, $saved->decidedby,
            $saved->sittingid, $saved->revision, $saved->timecreated, $saved->misses]);
        $grant = $DB->get_record('local_quizmakeup_grant', [], '*', MUST_EXIST);
        $this->assertSame('{"timeopen":150,"timeclose":null}', $grant->valuesset);
        $log = $DB->get_record('local_quizmakeup_log', [], '*', MUST_EXIST);
        $this->assertEquals([life::UNKNOWN, null], [$log->userid, $log->details]);
    }

    /**
     * A reset that deletes the exceptions of people deletes the requests too. One that only moves dates moves the sittings.
     */
    public function test_reset(): void {
        global $DB;
        [$access, , , $sittingid] = $this->create_requests();
        $reset = ['id' => $this->course->id, 'reset_start_date' => $this->course->startdate + DAYSECS,
            'reset_start_date_old' => $this->course->startdate, 'reset_end_date_old' => 0];
        reset_course_userdata((object) $reset);
        $this->assertEquals(self::NOW + 3 * DAYSECS, sittings::get($access, $sittingid)->timeopen);
        $this->assertSame(2, $DB->count_records('local_quizmakeup_case'));
        reset_course_userdata((object) ['id' => $this->course->id, 'reset_quiz_user_overrides' => 1]);
        foreach (['_case', '_sitting', '_seat', '_grant', '_log'] as $table) {
            $this->assertSame(0, $DB->count_records("local_quizmakeup$table"), $table);
        }
        $this->assertTrue(access::from_quiz((int) $access->quiz->id)->is_on());
    }

    /**
     * A deleted account leaves nothing behind.
     */
    public function test_deleted_account(): void {
        global $DB;
        [, $case, $waits] = $this->create_requests();
        delete_user(\core_user::get_user($case->userid));
        $this->assertSame([(int) $waits->id], array_map('intval', array_keys($DB->get_records('local_quizmakeup_case'))));
        $this->assertSame(0, $DB->count_records('local_quizmakeup_seat'));
    }
}
