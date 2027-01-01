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
 * Whole ways through the plugin.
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
 * Each preset from the request to the new date, and changes that happen on the way.
 */
#[CoversClass(\local_quizmakeup\local\desk::class)]
#[CoversClass(\local_quizmakeup\local\suggestion::class)]
#[CoversClass(\local_quizmakeup\local\cases::class)]
#[CoversClass(\local_quizmakeup\local\grants::class)]
final class flow_test extends makeup_testcase {
    /**
     * Lets a person carry out a step on the newest request of a student.
     *
     * @param access $access the quiz
     * @param \stdClass $by who does it
     * @param \stdClass $student the student
     * @param string $action the step
     * @return \stdClass the request afterwards
     */
    private function step(access $access, \stdClass $by, \stdClass $student, string $action): \stdClass {
        $this->setUser($by);
        // As on a new page: nothing is remembered from the person before.
        $fresh = access::from_cm((int) $access->cm->id);
        $case = cases::of_person((int) $access->quiz->id, (int) $student->id)[0];
        $input = $action === 'grant' ? suggestion::get($fresh, $case) : [];
        (new desk($fresh))->act($case, $action, (int) $case->revision, $input);
        return cases::of_person((int) $access->quiz->id, (int) $student->id)[0];
    }

    /**
     * One teacher decides.
     */
    public function test_simple(): void {
        $quiz = $this->create_quiz();
        $access = $this->switch_on($quiz, settings::PRESETS['simple']);
        [$ann, $teacher] = [$this->create_person(), $this->create_person('editingteacher')];
        $this->setUser($ann);
        cases::open($access, (int) $ann->id, eligibility::for_student($access, (int) $ann->id)->kind, ['reason' => '@ill']);
        $case = $this->step($access, $teacher, $ann, 'grant');
        $this->assertSame(cases::GRANTED, $case->state);
        $this->assertGreaterThan(self::NOW, $this->get_real($quiz, (int) $ann->id)->timeclose);
    }

    /**
     * The office looks at the document and the reason, then the teacher sets the date.
     */
    public function test_office(): void {
        $access = $this->switch_on($this->create_quiz(), settings::PRESETS['office']);
        [$ann, $teacher, $office] = [
            $this->create_person(), $this->create_person('editingteacher'), $this->create_person('manager'),
        ];
        $this->setUser($ann);
        cases::open($access, (int) $ann->id, 'missed', ['reason' => '@ill']);
        try {
            $this->step($access, $teacher, $ann, 'grant');
            $this->fail('The reason was not checked yet.');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        $this->assertSame(documents::HERE, $this->step($access, $office, $ann, 'docseen')->docstate);
        $this->assertSame(cases::CHECKED, $this->step($access, $office, $ann, 'check')->state);
        $this->assertSame(cases::GRANTED, $this->step($access, $teacher, $ann, 'grant')->state);
    }

    /**
     * Parents call, and staff open the case.
     */
    public function test_school(): void {
        $access = $this->switch_on($this->create_quiz(), settings::PRESETS['school']);
        [$ann, $teacher] = [$this->create_person(), $this->create_person('editingteacher')];
        $this->assertSame('why_off', eligibility::for_student($access, (int) $ann->id)->why);
        $this->setUser($teacher);
        cases::open($access, (int) $ann->id, 'missed', ['reason' => '@family'], (int) $teacher->id);
        $this->assertSame(cases::GRANTED, $this->step($access, $teacher, $ann, 'grant')->state);
    }

    /**
     * Two steps are switched on while somebody waits, and off again after the first step.
     */
    public function test_settings_change_on_the_way(): void {
        $quiz = $this->create_quiz();
        $access = $this->switch_on($quiz);
        [$ann, $teacher, $office] = [
            $this->create_person(), $this->create_person('editingteacher'), $this->create_person('manager'),
        ];
        cases::open($access, (int) $ann->id, 'missed', ['reason' => '@ill']);
        $this->setAdminUser();
        $this->switch_on($quiz, ['twosteps' => 1]);
        $this->assertSame(cases::CHECKED, $this->step($access, $office, $ann, 'check')->state);
        $this->setAdminUser();
        $this->switch_on($quiz, ['twosteps' => 0]);
        $this->assertSame(cases::GRANTED, $this->step($access, $teacher, $ann, 'grant')->state);
    }

    /**
     * Somebody is suspended after the grant: no new date, but the old one can be taken back.
     */
    public function test_suspended_after_grant(): void {
        global $DB;
        $access = $this->switch_on($this->create_quiz());
        [$ann, $teacher] = [$this->create_person(), $this->create_person('editingteacher')];
        cases::open($access, (int) $ann->id, 'missed', ['reason' => '@ill']);
        $this->step($access, $teacher, $ann, 'grant');
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $ann->id]);
        \context_course::instance($this->course->id)->mark_dirty();
        try {
            $this->step($access, $teacher, $ann, 'grant');
            $this->fail('A suspended person got a date.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_notstudent', $e->errorcode);
        }
        $this->assertSame(cases::SENT, $this->step($access, $teacher, $ann, 'undo')->state);
        $this->assertFalse($DB->record_exists('quiz_overrides', ['userid' => $ann->id]));
    }

    /**
     * A quiz on Friday at nine, and the clocks change on Sunday: the suggested date is at nine too.
     */
    public function test_summer_time(): void {
        $this->setTimezone('Europe/Zurich');
        $open = make_timestamp(2027, 3, 26, 9, 0, 0, 'Europe/Zurich');
        $this->clock->set_to($open + 3 * HOURSECS);
        $access = $this->switch_on($this->create_quiz(['timeopen' => $open, 'timeclose' => $open + HOURSECS]));
        $values = suggestion::get($access, (object) ['userid' => $this->create_person()->id, 'kind' => 'missed']);
        $this->assertSame('09:00', userdate($values['timeopen'], '%H:%M', 'Europe/Zurich', false, false));
        $this->assertSame(HOURSECS, $values['timeclose'] - $values['timeopen']);
        $this->assertGreaterThan(make_timestamp(2027, 3, 28, 12, 0, 0, 'Europe/Zurich'), $values['timeopen']);
    }
}
