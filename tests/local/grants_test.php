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
 * Tests of decisions.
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
 * Granting, declining, undoing, and who may do it.
 */
#[CoversClass(\local_quizmakeup\local\grants::class)]
#[CoversClass(\local_quizmakeup\local\desk::class)]
#[CoversClass(\local_quizmakeup\local\case_list::class)]
#[CoversClass(\local_quizmakeup\hook\request_changed::class)]
#[CoversClass(\local_quizmakeup\event\request_granted::class)]
#[CoversClass(\local_quizmakeup\event\request_declined::class)]
#[CoversClass(\local_quizmakeup\event\reason_checked::class)]
#[CoversClass(\local_quizmakeup\event\grant_undone::class)]
final class grants_test extends makeup_testcase {
    /** @var array a date that is always possible */
    private const DATE = ['timeopen' => self::NOW + DAYSECS, 'timeclose' => self::NOW + DAYSECS + HOURSECS];

    /**
     * From the request to the new date and back again.
     */
    public function test_grant_change_undo(): void {
        global $DB;
        $quiz = $this->create_quiz();
        $access = $this->switch_on($quiz);
        $user = $this->create_person();
        $teacher = $this->create_person('editingteacher');
        $this->create_override($quiz, ['userid' => $user->id, 'timelimit' => 2700]);
        $actions = [];
        $this->redirectHook(\local_quizmakeup\hook\request_changed::class, function ($hook) use (&$actions): void {
            $actions[] = $hook->action;
        });
        $case = cases::open($access, (int) $user->id, 'missed', ['reason' => '@ill']);
        $this->setUser($teacher);
        $case = grants::grant($access, (int) $case->id, self::DATE);
        $this->assertEquals(['granted', $teacher->id], [$case->state, $case->decidedby]);
        $real = $this->get_real($quiz, (int) $user->id);
        $this->assertEquals([self::DATE['timeclose'], 2700], [$real->timeclose, $real->timelimit]);
        // A second grant changes the date, the undo goes back to the beginning.
        $case = grants::grant($access, (int) $case->id, ['timeclose' => self::NOW + 3 * DAYSECS] + self::DATE);
        $this->assertEquals(self::NOW + 3 * DAYSECS, $this->get_real($quiz, (int) $user->id)->timeclose);
        [$case, $complete] = grants::undo($access, (int) $case->id);
        $this->assertSame(['sent', true], [$case->state, $complete]);
        $real = $this->get_real($quiz, (int) $user->id);
        $this->assertEquals([$quiz->timeclose, 2700], [$real->timeclose, $real->timelimit]);
        $this->assertSame(['sent', 'granted', 'moved', 'undone'], $actions);
        $this->assertSame($actions, $DB->get_fieldset_select('local_quizmakeup_log', 'action', '1 = 1 ORDER BY id'));
        $this->assertSame(0, $DB->count_records('local_quizmakeup_grant', ['timeundone' => null]));
    }

    /**
     * Two people decide at the same moment: the second one is told that something has changed.
     */
    public function test_two_decide(): void {
        $access = $this->switch_on($this->create_quiz());
        $case = cases::open($access, (int) $this->create_person()->id, 'missed', ['reason' => '@ill']);
        $desk = new desk($access);
        $this->assertSame('done_granted', $desk->act($case, 'grant', 1, self::DATE));
        $this->assertSame('error_changed', $this->get_error(fn() => $desk->act($case, 'decline', 1, ['answer' => 'No'])));
        $this->assertSame('error_changed', $this->get_error(fn() => $desk->act($case, 'grant', 1, self::DATE)));
        $this->assertSame('error_changed', $this->get_error(fn() => $desk->act($case, 'check', 1)));
        $this->assertSame('done_undone', $desk->act($case, 'undo', 2));
        $this->assertSame('error_answer', $this->get_error(fn() => $desk->act($case, 'decline', 3, ['answer' => " \n "])));
        $this->assertSame('done_declined', $desk->act($case, 'decline', 3, ['answer' => 'Too late, p<0.05']));
        $this->assertSame('Too late, p<0.05', cases::get($access, (int) $case->id)->answer);
    }

    /**
     * A grant that makes no sense is refused, and nothing stays behind.
     */
    public function test_refused(): void {
        global $DB;
        $quiz = $this->create_quiz(['timeclose' => self::NOW + 600]);
        $access = $this->switch_on($quiz, ['settimelimit' => 0]);
        $user = $this->create_person();
        $case = cases::open($access, (int) $user->id, 'ahead', ['reason' => '@otherexam']);
        $try = fn(array $values): string => $this->get_error(fn() => grants::grant($access, (int) $case->id, $values));
        $this->assertSame('error_past', $try(['timeopen' => 0, 'timeclose' => self::NOW]));
        $this->assertSame('error_past', $try(['timeopen' => self::NOW + 9]));
        $this->assertSame('error_times', $try(['timeopen' => self::NOW + 99, 'timeclose' => self::NOW + 99]));
        $this->assertSame('error_notallowed', $try(['timelimit' => 60] + self::DATE));
        $this->assertSame('error_nositting', $try(['sittingid' => 77] + self::DATE));
        $attempt = $this->create_attempt($quiz, $user);
        $this->assertSame('error_running', $try(self::DATE));
        $DB->set_field('quiz_attempts', 'state', 'abandoned', ['id' => $attempt->id]);
        $this->assertSame('error_attempts', $try(self::DATE));
        $this->assertSame(0, $DB->count_records('local_quizmakeup_grant') + $DB->count_records('quiz_overrides'));
        $this->assertSame('', $try(['attempts' => 2] + self::DATE));
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $user->id]);
        $this->assertSame('error_notstudent', $try(['attempts' => 2] + self::DATE));
    }

    /**
     * After the start nothing is taken away, and a later request protects the older grant.
     */
    public function test_cannot_undo(): void {
        $quiz = $this->create_quiz(['timeclose' => self::NOW + 600]);
        $access = $this->switch_on($quiz);
        $user = $this->create_person();
        $case = cases::open($access, (int) $user->id, 'later', ['reason' => '@else']);
        $case = grants::grant($access, (int) $case->id, ['timeclose' => self::NOW + 900]);
        $this->assertTrue(grants::can_undo($access, $case));
        $this->clock->bump(1000);
        $second = cases::open($access, (int) $user->id, 'missed', ['reason' => '@else']);
        $this->assertSame('error_undo', $this->get_error(fn() => grants::undo($access, (int) $case->id)));
        $second = grants::grant($access, (int) $second->id, ['timeclose' => self::NOW + 9000]);
        $this->create_attempt($quiz, $user);
        $this->assertSame('error_undo', $this->get_error(fn() => grants::undo($access, (int) $second->id)));
    }

    /**
     * With two steps nobody skips the first one.
     */
    public function test_two_steps(): void {
        global $DB;
        $access = $this->switch_on($this->create_quiz(), ['twosteps' => 1]);
        $case = cases::open($access, (int) $this->create_person()->id, 'missed', ['reason' => '@ill']);
        $teacher = $this->create_person('editingteacher');
        $office = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        assign_capability('local/quizmakeup:checkreason', CAP_ALLOW, $roleid, \context_system::instance());
        role_assign($roleid, $office->id, \context_system::instance());
        $desk = new desk($access);
        $list = new case_list($access);
        $this->setUser($teacher);
        $this->assertSame([0, null], [$list->count_mine(), $list->get_next()]);
        $this->assertSame('nopermissions', $this->get_error(fn() => $desk->act($case, 'check', 1)));
        $this->assertSame('nopermissions', $this->get_error(fn() => $desk->act($case, 'grant', 1, self::DATE)));
        $this->assertSame('error_changed', $this->get_error(fn() => grants::grant($access, (int) $case->id, self::DATE)));
        $this->setUser($office);
        $this->assertSame(1, $list->count_mine());
        $this->assertSame('done_checked', $desk->act($case, 'check', 1));
        $case = cases::get($access, (int) $case->id);
        $this->assertSame('nopermissions', $this->get_error(fn() => $desk->act($case, 'grant', 2, self::DATE)));
        $this->setUser($teacher);
        $this->assertSame((int) $case->id, $list->get_next());
        $this->assertSame('done_granted', $desk->act($case, 'grant', 2, self::DATE));
        // The undo goes back behind the date, not behind the accepted reason.
        $this->assertSame('checked', grants::undo($access, (int) $case->id)[0]->state);
        $this->assertEquals($office->id, $DB->get_field('local_quizmakeup_case', 'checkedby', ['id' => $case->id]));
    }

    /**
     * Lists, counts and single requests stay within the own groups.
     */
    public function test_groups(): void {
        $access = $this->switch_on($this->create_quiz(['groupmode' => SEPARATEGROUPS]));
        $own = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $near = cases::open($access, (int) $this->create_person('student', $own)->id, 'missed', ['reason' => '@ill']);
        $far = cases::open($access, (int) $this->create_person()->id, 'missed', ['reason' => '@ill']);
        $tutor = $this->create_person('teacher', $own);
        $context = $access->context();
        foreach (['local/quizmakeup:decide', 'mod/quiz:manageoverrides'] as $right) {
            assign_capability($right, CAP_ALLOW, $this->get_role('teacher'), $context, true);
        }
        $this->setUser($tutor);
        $list = new case_list($access);
        $this->assertEquals([$near->id], array_keys($list->get('open', 0)));
        $this->assertSame(['open' => 1, 'granted' => 0, 'closed' => 0], $list->count());
        $this->assertNull($list->get_next((int) $near->id));
        $this->assertEquals([$near->userid], array_keys($access->get_students()));
        $act = fn() => (new desk($access))->act($far, 'decline', 1, ['answer' => 'No']);
        $this->assertSame('error_othergroup', $this->get_error($act));
        $this->setUser($this->create_person('teacher'));
        $this->assertSame([], (new case_list($access))->get('open', 0));
        $this->assertSame([], $access->get_students());
    }
}
