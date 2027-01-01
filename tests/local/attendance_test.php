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
 * Tests of the list of a sitting.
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
 * Who came, who did not, and what follows.
 */
#[CoversClass(\local_quizmakeup\local\attendance::class)]
final class attendance_test extends makeup_testcase {
    /**
     * A sitting in two days with some people.
     *
     * @param access $access the quiz
     * @param \stdClass[] $people the students
     * @return array the sitting, then the seat of each person
     */
    private function create_sitting(access $access, array $people): array {
        $open = self::NOW + 2 * DAYSECS;
        $id = sittings::save($access, 0, [
            'timeopen' => $open, 'timeclose' => $open + HOURSECS, 'places' => 0, 'room' => '', 'note' => '',
        ]);
        foreach ($people as $user) {
            $case = cases::open($access, (int) $user->id, 'missed', ['reason' => '@ill']);
            grants::grant($access, (int) $case->id, suggestion::get($access, $case));
        }
        $seats = array_column(attendance::get_list($access, $id), null, 'userid');
        return [sittings::get($access, $id), ...array_map(fn($user) => (int) $seats[$user->id]->id, $people)];
    }

    /**
     * Whoever did not come waits for a new decision. A mistake can be corrected.
     */
    public function test_absent(): void {
        global $DB;
        $quiz = $this->create_quiz();
        $access = $this->switch_on($quiz);
        [$ann, $bob, $eve] = [$this->create_person(), $this->create_person(), $this->create_person()];
        [$sitting, $one, $two, $three] = $this->create_sitting($access, [$ann, $bob, $eve]);
        $this->assertSame('error_notbegun', $this->get_error(fn() => attendance::save($access, $sitting, [$one => 1])));
        $this->clock->bump(2 * DAYSECS + 600);
        $this->create_attempt($quiz, $eve);
        $marks = [$one => 1, $two => 0, $three => 0];
        $this->assertSame([2, 1], attendance::save($access, $sitting, $marks));
        $state = fn(\stdClass $user): array => array_values(array_intersect_key(
            (array) cases::of_person((int) $quiz->id, (int) $user->id)[0],
            ['state' => 1, 'misses' => 1]
        ));
        $this->assertEquals([['granted', 0], ['sent', 1], ['granted', 0]], array_map($state, [$ann, $bob, $eve]));
        // The same list again changes nothing.
        $this->assertSame([0, 1], attendance::save($access, $sitting, $marks));
        $this->assertSame([1, 0], attendance::save($access, $sitting, [$two => 1]));
        $this->assertEquals(['granted', 0], $state($bob));
        $this->assertSame([1, 0], attendance::save($access, $sitting, [$two => 0]));
        // The next sitting: the old place stays in the list of that day.
        $case = cases::of_person((int) $quiz->id, (int) $bob->id)[0];
        $next = sittings::save($access, 0, [
            'timeopen' => util::now() + 900, 'timeclose' => util::now() + 9000, 'places' => 0, 'room' => '', 'note' => '',
        ]);
        grants::grant($access, (int) $case->id, suggestion::get($access, $case));
        $this->assertSame(1, $DB->count_records('local_quizmakeup_seat', ['sittingid' => $next]));
        $this->assertSame('0', (string) $DB->get_field('local_quizmakeup_seat', 'came', ['id' => $two]));
        // He was there after all: only the list changes, the new date stays.
        attendance::save($access, $sitting, [$two => 1]);
        $this->assertEquals($next, cases::get($access, (int) $case->id)->sittingid);
    }

    /**
     * A tutor sees and marks only the own group.
     */
    public function test_groups(): void {
        global $DB;
        $quiz = $this->create_quiz(['groupmode' => SEPARATEGROUPS]);
        $access = $this->switch_on($quiz);
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        [$near, $far] = [$this->create_person('student', $group), $this->create_person()];
        [$sitting, $one, $two] = $this->create_sitting($access, [$near, $far]);
        $this->clock->bump(3 * DAYSECS);
        $this->setUser($this->create_person('teacher', $group));
        $this->assertEquals([$one], array_keys(attendance::get_list($access, (int) $sitting->id)));
        $this->assertSame([1, 0], attendance::save($access, $sitting, [$one => 0, $two => 0]));
        $this->assertNull($DB->get_field('local_quizmakeup_seat', 'came', ['id' => $two]));
        $this->setUser($this->create_person('teacher'));
        $this->assertSame([], attendance::get_list($access, (int) $sitting->id));
    }
}
