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
 * Tests of automatic grants.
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
 * When a request is granted without a person, and when not.
 */
#[CoversClass(\local_quizmakeup\local\rules::class)]
#[CoversClass(\local_quizmakeup\local\warnings::class)]
final class rules_test extends makeup_testcase {
    /** @var array a quiz in three days */
    private const AHEAD = ['timeopen' => self::NOW + 3 * DAYSECS, 'timeclose' => self::NOW + 3 * DAYSECS + HOURSECS];

    #[\Override]
    protected function create_quiz(array $values = []): \stdClass {
        global $DB;
        $quiz = parent::create_quiz($values);
        // The generator always shows everything after the quiz has closed.
        $fields = ['reviewattempt', 'reviewcorrectness', 'reviewrightanswer', 'reviewspecificfeedback', 'reviewgeneralfeedback'];
        $DB->update_record('quiz', ['id' => $quiz->id] + array_intersect_key($values, array_flip($fields))
            + array_fill_keys($fields, 0));
        return $quiz;
    }

    /**
     * A student asks.
     *
     * @param access $access the quiz
     * @param \stdClass $user the student
     * @param string $kind kind of the request
     * @return \stdClass|null the granted request
     */
    private function ask(access $access, \stdClass $user, string $kind = 'ahead'): ?\stdClass {
        $this->setUser($user);
        $case = cases::open($access, (int) $user->id, $kind, ['reason' => '@otherexam']);
        return rules::apply($access, (int) $case->id);
    }

    /**
     * Off by default. Switched on, the date counts at once, nobody is named as the one who decided, and staff can undo it.
     */
    public function test_granted(): void {
        global $DB;
        $quiz = $this->create_quiz(self::AHEAD);
        $ann = $this->create_person();
        $this->assertNull($this->ask($this->switch_on($quiz), $ann));
        $access = $this->switch_on($quiz, ['autogrant' => 1]);
        $bob = $this->create_person();
        $case = $this->ask($access, $bob);
        $this->assertEquals([cases::GRANTED, 0], [$case->state, $case->decidedby]);
        $this->assertEquals(self::NOW + 10 * DAYSECS, $this->get_real($quiz, (int) $bob->id)->timeopen);
        $entry = $DB->get_record('local_quizmakeup_log', ['caseid' => $case->id, 'action' => 'granted']);
        $this->assertEquals(0, $entry->userid);
        $this->setAdminUser();
        $this->assertTrue(grants::undo($access, (int) $case->id)[1]);
        // Taken back means that a person looks at it from now on.
        $this->assertSame(cases::SENT, cases::get($access, (int) $case->id)->state);
    }

    /**
     * Asking again in another quiz of the course, after a withdrawal too, does not help.
     */
    public function test_used_again(): void {
        $first = $this->switch_on($this->create_quiz(self::AHEAD), ['autogrant' => 1]);
        $second = $this->switch_on($this->create_quiz(self::AHEAD), ['autogrant' => 1]);
        $third = $this->switch_on($this->create_quiz(['timeclose' => self::NOW + 4 * DAYSECS] + self::AHEAD), ['autogrant' => 1,
            'autolimit' => 3]);
        $ann = $this->create_person();
        $this->setUser($ann);
        $case = cases::open($first, (int) $ann->id, 'ahead', ['reason' => '@otherexam']);
        cases::withdraw($first, (int) $case->id);
        $this->assertNull($this->ask($second, $ann));
        $this->assertNotNull($this->ask($third, $ann));
    }

    /**
     * Everything that needs a second look waits.
     */
    public function test_left_to_people(): void {
        $on = ['autogrant' => 1];
        $grants = fn(array $quiz, array $settings, string $kind = 'ahead'): bool =>
            (bool) $this->ask($this->switch_on($this->create_quiz($quiz), $settings), $this->create_person(), $kind);
        $missed = ['timeopen' => self::NOW - DAYSECS, 'timeclose' => self::NOW - 80000] + self::AHEAD;
        $this->assertTrue($grants(self::AHEAD, $on));
        $this->assertFalse($grants(self::AHEAD, $on + ['twosteps' => 1]));
        $this->assertFalse($grants(self::AHEAD, $on + ['documents' => 'person']));
        $this->assertFalse($grants(self::AHEAD, $on + ['autodays' => 5]));
        $this->assertFalse($grants($missed, $on, 'missed'));
        $this->assertTrue($grants($missed, $on + ['autoahead' => 0], 'missed'));
        // Others could read the questions before the new date.
        $this->assertFalse($grants(['reviewattempt' => 0x00010] + self::AHEAD, $on));
        $this->assertFalse($grants(['visible' => 0] + self::AHEAD, $on));
        // Opened by staff: a person is there anyway.
        $this->setAdminUser();
        $access = $this->switch_on($this->create_quiz(self::AHEAD), $on);
        $case = cases::open($access, (int) $this->create_person()->id, 'ahead', ['reason' => '@otherexam'], (int) get_admin()->id);
        $this->assertNull(rules::apply($access, (int) $case->id));
    }

    /**
     * With sittings in use only a free place is granted.
     */
    public function test_sittings(): void {
        $access = $this->switch_on($this->create_quiz(self::AHEAD), ['autogrant' => 1]);
        $open = self::NOW + 5 * DAYSECS;
        $id = sittings::save($access, 0, [
            'timeopen' => $open, 'timeclose' => $open + HOURSECS, 'places' => 1, 'room' => '', 'note' => '',
        ]);
        $this->assertEquals($id, $this->ask($access, $this->create_person())->sittingid);
        $this->assertNull($this->ask($access, $this->create_person()));
    }

    /**
     * Another quiz at the new date.
     */
    public function test_clash(): void {
        $access = $this->switch_on($this->create_quiz(self::AHEAD), ['autogrant' => 1]);
        $open = self::NOW + 10 * DAYSECS;
        $this->create_quiz(['timeopen' => $open, 'timeclose' => $open + HOURSECS]);
        $this->assertNull($this->ask($access, $this->create_person()));
    }

    /**
     * More days while others have handed in already.
     */
    public function test_later(): void {
        $quiz = $this->create_quiz(['timeopen' => self::NOW - DAYSECS, 'timeclose' => self::NOW + DAYSECS] + self::AHEAD);
        $access = $this->switch_on($quiz, ['autogrant' => 1]);
        $this->create_attempt($quiz, $this->create_person(), true);
        $this->assertNotNull($this->ask($access, $this->create_person(), 'later'));
    }
}
