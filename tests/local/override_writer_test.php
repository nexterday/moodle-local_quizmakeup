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
 * Tests of the exceptions in the quiz.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

use local_quizmakeup\tests\makeup_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A new date must reach the student, and nothing that was granted before may get lost.
 */
#[CoversClass(\local_quizmakeup\local\override_writer::class)]
final class override_writer_test extends makeup_testcase {
    /** @var array the dates that are granted in most tests */
    private const DATES = ['timeopen' => self::NOW + DAYSECS, 'timeclose' => self::NOW + DAYSECS + HOURSECS];

    /**
     * Somebody without any exception gets one, and it goes away completely.
     */
    public function test_grant_and_undo(): void {
        $quiz = $this->create_quiz();
        $user = $this->create_person();
        $writer = new override_writer((int) $quiz->id);
        $grant = $writer->write((int) $user->id, self::DATES);
        $this->assertNull($grant['before']);
        $real = $this->get_real($quiz, (int) $user->id);
        $this->assertEquals(self::DATES, array_intersect_key((array) $real, self::DATES));
        $this->assertEquals(1800, $real->timelimit);

        $this->assertTrue($writer->undo((int) $user->id, $grant['before'], $grant['set']));
        $this->assertNull($writer->get_row((int) $user->id));
        $this->assertEquals($quiz->timeclose, $this->get_real($quiz, (int) $user->id)->timeclose);
    }

    /**
     * Proof: the manager of Moodle empties what is not mentioned. The writer sends it back.
     */
    public function test_extra_time_survives(): void {
        $quiz = $this->create_quiz();
        $extra = ['timelimit' => 2700, 'timeclose' => $quiz->timeclose + 900, 'password' => 'lamp', 'attempts' => 2];
        $naive = $this->create_person();
        $id = $this->create_override($quiz, ['userid' => $naive->id] + $extra);
        $this->create_override($quiz, ['id' => $id, 'userid' => $naive->id] + self::DATES);
        $this->assertEquals(1800, $this->get_real($quiz, (int) $naive->id)->timelimit);

        $user = $this->create_person();
        $this->create_override($quiz, ['userid' => $user->id] + $extra);
        $writer = new override_writer((int) $quiz->id);
        $this->assertSame(900, $writer->get_extra_window((int) $user->id));
        $grant = $writer->write((int) $user->id, self::DATES);
        $real = $this->get_real($quiz, (int) $user->id);
        $this->assertEquals([2700, 'lamp', 2], [$real->timelimit, $real->password, $real->attempts]);
        $this->assertEquals(self::DATES['timeclose'], $real->timeclose);

        // The undo brings back the closing time of the extra time, not that of the quiz.
        $this->assertTrue($writer->undo((int) $user->id, $grant['before'], $grant['set']));
        $real = $this->get_real($quiz, (int) $user->id);
        $this->assertEquals([2700, $quiz->timeclose + 900, 2], [$real->timelimit, $real->timeclose, $real->attempts]);
    }

    /**
     * Proof: the manager drops a value that equals the quiz, and the group wins. The writer moves it by a second.
     */
    public function test_group_cannot_win(): void {
        $quiz = $this->create_quiz(['timeopen' => 0, 'timeclose' => self::NOW + 3 * DAYSECS]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->create_override($quiz, ['groupid' => $group->id, 'timeclose' => self::NOW - DAYSECS]);
        $naive = $this->create_person('student', $group);
        $this->create_override($quiz, ['userid' => $naive->id, 'timeclose' => $quiz->timeclose, 'timelimit' => 60]);
        $this->assertEquals(self::NOW - DAYSECS, $this->get_real($quiz, (int) $naive->id)->timeclose);

        $user = $this->create_person('student', $group);
        $writer = new override_writer((int) $quiz->id);
        $writer->write((int) $user->id, ['timeclose' => (int) $quiz->timeclose]);
        $this->assertEquals($quiz->timeclose + 1, $this->get_real($quiz, (int) $user->id)->timeclose);
    }

    /**
     * Attempts cannot be moved by a second, so this has to be said instead of granting something else.
     */
    public function test_group_with_fewer_attempts(): void {
        $quiz = $this->create_quiz(['attempts' => 2]);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $this->create_override($quiz, ['groupid' => $group->id, 'attempts' => 1]);
        $user = $this->create_person('student', $group);
        $writer = new override_writer((int) $quiz->id);
        try {
            $writer->write((int) $user->id, self::DATES + ['attempts' => 2]);
            $this->fail('Nothing was said.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_groupoverride', $e->errorcode);
        }
        $this->assertNull($writer->get_row((int) $user->id));
        $writer->write((int) $user->id, self::DATES + ['attempts' => 3]);
        $this->assertEquals(3, $this->get_real($quiz, (int) $user->id)->attempts);
    }

    /**
     * Settings of two groups, and what they have to give.
     *
     * @return array
     */
    public static function groups_provider(): array {
        $now = self::NOW;
        return [
            'none' => [[], []],
            'one group' => [['timeclose' => $now + 100, 'timelimit' => 900], []],
            'the later one counts' => [['timeclose' => $now + 100], ['timeclose' => $now + 200, 'timeopen' => $now - 5]],
            'the earlier opening counts' => [['timeopen' => $now - 9], ['timeopen' => $now - 5, 'attempts' => 4]],
            'unlimited attempts win' => [['attempts' => 3], ['attempts' => 0]],
            'first password' => [['password' => 'one'], ['password' => 'two']],
        ];
    }

    /**
     * The writer works out the same as Moodle, in every version.
     *
     * @dataProvider groups_provider
     * @param array $first override of the first group
     * @param array $second override of the second group
     */
    #[DataProvider('groups_provider')]
    public function test_same_as_moodle(array $first, array $second): void {
        $quiz = $this->create_quiz();
        $user = $this->create_person();
        foreach (array_filter([$first, $second]) as $values) {
            $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
            groups_add_member($group, $user);
            $this->create_override($quiz, ['groupid' => $group->id] + $values);
        }
        $writer = new override_writer((int) $quiz->id);
        $real = (array) $this->get_real($quiz, (int) $user->id);
        $mine = $writer->get_effective((int) $user->id);
        $this->assertEquals(array_intersect_key($real, $mine), $mine);
        $this->create_override($quiz, ['userid' => $user->id, 'timeclose' => self::NOW + 50, 'timelimit' => 77]);
        $real = (array) $this->get_real($quiz, (int) $user->id);
        $this->assertEquals(array_intersect_key($real, $mine), $writer->get_effective((int) $user->id));
    }

    /**
     * Whatever somebody else changes after the grant is not taken back with it.
     */
    public function test_undo_leaves_changes_of_others(): void {
        $quiz = $this->create_quiz();
        $user = $this->create_person();
        $writer = new override_writer((int) $quiz->id);
        $grant = $writer->write((int) $user->id, self::DATES);
        $id = (int) $writer->get_row((int) $user->id)->id;
        // Extra time arrives, and a teacher moves the end by hand.
        $this->create_override($quiz, [
            'id' => $id, 'userid' => $user->id, 'timeopen' => self::DATES['timeopen'],
            'timeclose' => self::DATES['timeclose'] + 600, 'timelimit' => 2700,
        ]);
        $this->assertFalse($writer->undo((int) $user->id, $grant['before'], $grant['set']));
        $row = $writer->get_row((int) $user->id);
        $this->assertNull($row->timeopen);
        $this->assertEquals([self::DATES['timeclose'] + 600, 2700], [$row->timeclose, $row->timelimit]);
        $this->assertFalse($writer->undo(-1, null, $grant['set']));
    }

    /**
     * The due date of 5.3 moves along, else the work would be late before it has begun.
     */
    public function test_due_date(): void {
        $quiz = $this->create_quiz();
        $user = $this->create_person();
        if (!property_exists($quiz, 'duedate')) {
            $grant = (new override_writer((int) $quiz->id))->write((int) $user->id, self::DATES);
            $this->assertArrayNotHasKey('duedate', $grant['set']);
            return;
        }
        $quiz = $this->create_quiz(['duedate' => self::NOW - DAYSECS + HOURSECS - 600]);
        $writer = new override_writer((int) $quiz->id);
        $grant = $writer->write((int) $user->id, self::DATES);
        $this->assertEquals(self::DATES['timeclose'] - 600, $this->get_real($quiz, (int) $user->id)->duedate);
        $writer->undo((int) $user->id, $grant['before'], $grant['set']);
        $this->assertEquals($quiz->duedate, $this->get_real($quiz, (int) $user->id)->duedate);
    }

    /**
     * A running attempt follows the new end.
     */
    public function test_running_attempt(): void {
        global $DB;
        $quiz = $this->create_quiz(['timeclose' => self::NOW + 300, 'timelimit' => 0]);
        $user = $this->create_person();
        $attempt = $this->create_attempt($quiz, $user);
        (new override_writer((int) $quiz->id))->write((int) $user->id, ['timeclose' => self::NOW + 9000]);
        $this->assertEquals(self::NOW + 9000, $DB->get_field('quiz_attempts', 'timecheckstate', ['id' => $attempt->id]));
    }
}
