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
 * Tests of sittings, suggestions, clashes and warnings.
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
 * The date that is suggested has to be one that works.
 */
#[CoversClass(\local_quizmakeup\local\sittings::class)]
#[CoversClass(\local_quizmakeup\local\suggestion::class)]
#[CoversClass(\local_quizmakeup\local\clashes::class)]
#[CoversClass(\local_quizmakeup\local\warnings::class)]
#[CoversClass(\local_quizmakeup\hook\collect_sittings::class)]
#[CoversClass(\local_quizmakeup\task\move_sitting::class)]
final class sittings_test extends makeup_testcase {
    /**
     * Creates a sitting of one hour.
     *
     * @param access $access the quiz
     * @param int $days days from now
     * @param int $places number of places
     * @return int id
     */
    private function create_sitting(access $access, int $days, int $places = 0): int {
        $open = self::NOW + $days * DAYSECS;
        return sittings::save($access, 0, [
            'timeopen' => $open, 'timeclose' => $open + HOURSECS, 'places' => $places, 'room' => 'HG F 1', 'note' => '',
        ]);
    }

    /**
     * The next one with a place is suggested; the last place is given only once.
     */
    public function test_places(): void {
        $access = $this->switch_on($this->create_quiz());
        $this->create_sitting($access, -1);
        $second = $this->create_sitting($access, 4);
        $first = $this->create_sitting($access, 2, 1);
        [$ada, $bob] = [
            cases::open($access, (int) $this->create_person()->id, 'missed', ['reason' => '@ill']),
            cases::open($access, (int) $this->create_person()->id, 'missed', ['reason' => '@ill']),
        ];
        $values = suggestion::get($access, $ada);
        $this->assertSame([$first, suggestion::get($access, $bob)], [$values['sittingid'], $values]);
        $ada = grants::grant($access, (int) $ada->id, $values);
        $this->assertSame('error_full', $this->get_error(fn() => grants::grant($access, (int) $bob->id, $values)));
        $this->assertSame('sent', cases::get($access, (int) $bob->id)->state);
        $this->assertSame($second, suggestion::get($access, $bob)['sittingid']);
        $this->assertSame('error_sittingused', $this->get_error(fn() => sittings::delete($access, $first)));
        // Whoever moves to another sitting frees the place.
        grants::grant($access, (int) $ada->id, suggestion::from_sitting(sittings::get($access, $second), 0));
        sittings::delete($access, $first);
        $other = $this->switch_on($this->create_quiz());
        $this->assertSame('error_nositting', $this->get_error(fn() => sittings::get($other, $second)));
    }

    /**
     * Extra time goes on top of a sitting, once, also when the sitting is moved later.
     */
    public function test_extra_time_and_move(): void {
        $quiz = $this->create_quiz();
        $access = $this->switch_on($quiz);
        [$long, $plain] = [$this->create_person(), $this->create_person()];
        $this->create_override($quiz, ['userid' => $long->id, 'timelimit' => 2700, 'timeclose' => $quiz->timeclose + 900]);
        $sittingid = $this->create_sitting($access, 2);
        foreach ([$long, $plain] as $user) {
            $case = cases::open($access, (int) $user->id, 'missed', ['reason' => '@ill']);
            grants::grant($access, (int) $case->id, suggestion::get($access, $case));
        }
        $end = self::NOW + 2 * DAYSECS + HOURSECS;
        $this->assertEquals([$end + 900, 2700], [
            $this->get_real($quiz, (int) $long->id)->timeclose, $this->get_real($quiz, (int) $long->id)->timelimit,
        ]);
        $values = ['places' => 2, 'room' => 'ML D 28', 'note' => 'Bring a card.'];
        $moved = ['timeopen' => $end, 'timeclose' => $end + HOURSECS];
        sittings::save($access, $sittingid, $moved + $values);
        $sink = $this->redirectMessages();
        ob_start();
        $this->runAdhocTasks();
        ob_end_clean();
        $this->assertEquals($end + HOURSECS + 900, $this->get_real($quiz, (int) $long->id)->timeclose);
        $this->assertEquals($end + HOURSECS, $this->get_real($quiz, (int) $plain->id)->timeclose);
        $texts = array_column($sink->get_messages(), 'fullmessage');
        $this->assertStringContainsString('Room: ML D 28.', end($texts));
        $this->assertEquals(2, sittings::get($access, $sittingid)->taken);
    }

    /**
     * Without a sitting: the same hour some days later, also over the change to summer time.
     */
    public function test_own_date(): void {
        $this->setTimezone('Europe/Zurich', 'Europe/Zurich');
        // Two days before the change of 2027-03-28.
        $open = make_timestamp(2027, 3, 26, 9);
        $this->clock->set_to($open + DAYSECS);
        $access = $this->switch_on($this->create_quiz(['timeopen' => $open, 'timeclose' => $open + 5400]), ['suggestdays' => 7]);
        $case = cases::open($access, (int) $this->create_person()->id, 'missed', ['reason' => '@ill']);
        $values = suggestion::get($access, $case);
        $this->assertSame('2027-04-03 09:00', userdate($values['timeopen'], '%Y-%m-%d %H:%M', 99, false));
        $this->assertSame(5400, $values['timeclose'] - $values['timeopen']);
        // A quiz that was open for weeks has no fixed hour. A later deadline keeps the beginning.
        $access = $this->switch_on($this->create_quiz(['timeopen' => 0]), []);
        $case->quizid = $access->quiz->id;
        $this->assertSame(util::now(), suggestion::get($access, $case)['timeopen']);
        $case->kind = 'later';
        $case->wanted = $open + 9 * DAYSECS;
        $this->assertSame(['timeclose' => $open + 9 * DAYSECS, 'sittingid' => null], suggestion::get($access, $case));
    }

    /**
     * Another system adds its sittings, and asking twice does not double them.
     */
    public function test_hook(): void {
        $access = $this->switch_on($this->create_quiz());
        $this->redirectHook(\local_quizmakeup\hook\collect_sittings::class, function ($hook): void {
            $hook->add_sitting(self::NOW + DAYSECS, self::NOW + DAYSECS + 60, 3, 'Exam hall');
        });
        sittings::get_free($access);
        $this->assertSame(['Exam hall'], array_column(sittings::get_free($access), 'room'));
    }

    /**
     * Another quiz or deadline is named only to somebody who may see it.
     */
    public function test_clashes(): void {
        global $DB;
        $quiz = $this->create_quiz();
        $user = $this->create_person();
        $teacher = $this->create_person('editingteacher');
        $generator = $this->getDataGenerator();
        $second = $generator->create_course(['shortname' => 'IT2', 'fullname' => 'Networks']);
        $generator->enrol_user($user->id, $second->id, 'student');
        $from = self::NOW + DAYSECS;
        $fixed = ['course' => $second->id, 'timeopen' => $from, 'timeclose' => $from + HOURSECS];
        $generator->create_module('quiz', ['name' => 'Secret quiz'] + $fixed);
        $generator->create_module('quiz', ['name' => 'Hidden quiz', 'visible' => 0] + $fixed);
        $generator->create_module('quiz', ['name' => 'Week', 'course' => $second->id, 'timeopen' => 0, 'timeclose' => $from + 60]);
        $group = $generator->create_group(['courseid' => $this->course->id]);
        groups_add_member($group, $user);
        $assign = $generator->create_module('assign', ['course' => $this->course->id, 'name' => 'Lab & report', 'duedate' => 5]);
        $DB->insert_record('assign_overrides', ['assignid' => $assign->id, 'groupid' => $group->id, 'duedate' => $from + 600]);
        $this->setUser($teacher);
        $texts = (new clashes((int) $user->id, (int) $quiz->id))->get_texts($from, $from + 1800);
        $this->assertCount(2, $texts);
        $this->assertStringContainsString('Another quiz or deadline', $texts[0]);
        $this->assertStringNotContainsString('Secret', implode($texts));
        $this->assertStringContainsString('Lab & report (PHY1)', $texts[1]);
        $this->setAdminUser();
        $texts = (new clashes((int) $user->id, (int) $quiz->id))->get_texts($from, $from + 1800);
        $this->assertStringContainsString('Secret quiz (IT2)', $texts[0]);
        // Right after it there is no clash, and a date without a fixed hour has none at all.
        $clashes = new clashes((int) $user->id, (int) $quiz->id);
        $this->assertSame([], $clashes->find($from + HOURSECS, $from + 2 * HOURSECS));
        $this->assertSame([], $clashes->find($from - 9 * DAYSECS, $from + DAYSECS));
        // A sitting without a clash is better than an earlier one with a clash.
        $access = $this->switch_on($quiz);
        $this->create_sitting($access, 1);
        $free = $this->create_sitting($access, 3);
        $case = cases::open($access, (int) $user->id, 'missed', ['reason' => '@ill']);
        $this->assertSame($free, suggestion::get($access, $case)['sittingid']);
    }

    /**
     * Warnings appear when they are true, and the links only for those who can follow them.
     */
    public function test_warnings(): void {
        global $DB;
        $quiz = $this->create_quiz();
        $access = $this->switch_on($quiz);
        $user = $this->create_person();
        $values = ['timeclose' => self::NOW + DAYSECS];
        $fields = ['reviewattempt', 'reviewcorrectness', 'reviewrightanswer', 'reviewspecificfeedback', 'reviewgeneralfeedback'];
        foreach ($fields as $field) {
            $DB->set_field('quiz', $field, 0, ['id' => $quiz->id]);
        }
        $get = fn(): array => array_column(warnings::get(access::from_cm((int) $quiz->cmid), (int) $user->id, $values), 'text');
        $this->assertSame([], $get());
        $DB->set_field('quiz', 'reviewrightanswer', 0x00010, ['id' => $quiz->id]);
        $this->assertCount(1, $get());
        $this->setUser($user);
        $this->assertSame('', warnings::get(access::from_cm((int) $quiz->cmid), (int) $user->id, $values)[0]['url']);
        $this->setAdminUser();
        $DB->set_field('quiz', 'timeclose', self::NOW + 600, ['id' => $quiz->id]);
        $this->create_attempt($quiz, $this->create_person(), true);
        $this->assertCount(2, $get());
        set_coursemodule_visible($quiz->cmid, 0);
        $this->assertCount(3, $get());
    }
}
