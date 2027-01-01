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
 * Tests of the same date for many people.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

use local_quizmakeup\task\grant_many;
use local_quizmakeup\tests\makeup_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Plan, work in the background, interruption and undo.
 */
#[CoversClass(\local_quizmakeup\local\bulk::class)]
#[CoversClass(\local_quizmakeup\task\grant_many::class)]
final class bulk_test extends makeup_testcase {
    /** @var array the common date */
    private const DATE = ['timeopen' => self::NOW + DAYSECS, 'timeclose' => self::NOW + DAYSECS + HOURSECS, 'sittingid' => 0];

    /**
     * Runs the background tasks and gives back what they say.
     *
     * @return string
     */
    private function run_tasks(): string {
        ob_start();
        $this->runAdhocTasks(grant_many::class);
        return ob_get_clean();
    }

    /**
     * Everybody who has missed it gets the date, extra time included. Who has begun does not.
     */
    public function test_plan_and_grant(): void {
        global $DB;
        $quiz = $this->create_quiz(['timeclose' => self::NOW + 600]);
        $access = $this->switch_on($quiz);
        $people = array_map(fn() => $this->create_person(), range(1, 4));
        [$plain, $long, $there, $asked] = array_map(fn($user) => (int) $user->id, $people);
        $this->create_override($quiz, ['userid' => $long, 'timelimit' => 2700]);
        $this->create_attempt($quiz, $people[2]);
        $waiting = cases::open($access, $asked, 'ahead', ['reason' => '@ill']);
        $this->clock->bump(700);
        $missed = bulk::find_missed($access, $access->get_students());
        $this->assertEqualsCanonicalizing([$plain, $long, $asked], $missed);

        $plan = bulk::plan($access, [$plain, $long, $there], self::DATE);
        $this->assertSame(['', ''], [$plan[$plain]['problem'], $plan[$plain]['note']]);
        $this->assertStringContainsString('15 mins extra time', $plan[$long]['note']);
        $this->assertNotSame('', $plan[$there]['problem']);
        $this->assertSame(1, $DB->count_records('local_quizmakeup_case'));

        $data = ['userids' => [$plain, $there, $long, $asked], 'values' => self::DATE, 'reason' => '@technical'];
        grant_many::queue($access, 'strike', $data);
        $this->assertTrue(grant_many::is_running('strike'));
        $sink = $this->redirectMessages();
        $this->assertStringContainsString('3 done, 1 not possible', $this->run_tasks());
        $this->assertFalse(grant_many::is_running('strike'));
        $this->assertStringContainsString('3 new dates granted, 1 not possible', $sink->get_messages()[0]->subject);
        $this->assertCount(3, bulk::get_batch($access, 'strike'));
        $this->assertEquals(self::DATE['timeclose'] + 900, $this->get_real($quiz, $long)->timeclose);
        // The own request is used, with its own reason. Nobody who was there has one now.
        $this->assertSame(['@ill', 'granted'], array_values(array_intersect_key(
            (array) cases::get($access, (int) $waiting->id),
            ['state' => 1, 'reason' => 1]
        )));
        $this->assertSame([], cases::of_person((int) $quiz->id, $there));
    }

    /**
     * Stopped in the middle and started again: everybody has one grant.
     */
    public function test_interrupted(): void {
        global $DB;
        $access = $this->switch_on($this->create_quiz());
        $ids = array_map(fn() => (int) $this->create_person()->id, range(1, 4));
        // The last one has asked before the strike was known.
        cases::open($access, $ids[3], 'missed', ['reason' => '@ill']);
        foreach ([$ids[0], $ids[1]] as $userid) {
            bulk::grant_one($access, $userid, self::DATE, '@technical', 2, 'net');
        }
        grant_many::queue($access, 'net', ['userids' => $ids, 'values' => self::DATE, 'reason' => '@technical']);
        $this->run_tasks();
        $this->assertSame(4, $DB->count_records('local_quizmakeup_grant'));
        $this->assertSame(4, $DB->count_records('local_quizmakeup_case', ['state' => 'granted']));
        $this->clock->bump(60);
        grant_many::queue($access, 'net');
        $this->assertStringContainsString('4 done, 0 not possible', $this->run_tasks());
        $this->assertSame(0, $DB->count_records('quiz_overrides'));
        // Only who has asked waits for a decision.
        $this->assertEquals([$ids[3]], $DB->get_fieldset('local_quizmakeup_case', 'userid', ['state' => 'sent']));
        $this->assertSame(3, $DB->count_records('local_quizmakeup_case', ['state' => 'withdrawn']));
        $state = new \local_quizmakeup\output\request_state($access, cases::of_person((int) $access->quiz->id, $ids[0]));
        $this->assertSame('The new date was taken back', $state->get_summary()['title']);
    }

    /**
     * The list says beforehand who finds no place at the sitting.
     */
    public function test_places(): void {
        $access = $this->switch_on($this->create_quiz());
        $ids = array_map(fn() => (int) $this->create_person()->id, range(1, 3));
        $sittingid = sittings::save($access, 0, self::DATE + ['places' => 2, 'room' => '', 'note' => '']);
        $plan = bulk::plan($access, $ids, ['sittingid' => $sittingid]);
        $this->assertSame(['', '', 'This sitting has no free place.'], array_column($plan, 'problem'));
    }

    /**
     * The right counts when the work is done, not when it was queued. Other groups stay out.
     */
    public function test_rights_at_run_time(): void {
        global $DB;
        $access = $this->switch_on($this->create_quiz(['groupmode' => SEPARATEGROUPS]));
        $own = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $near = $this->create_person('student', $own);
        $far = $this->create_person();
        $teacher = $this->create_person('editingteacher', $own);
        $roleid = $this->get_role('editingteacher');
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $roleid, \context_system::instance(), true);
        $this->setUser($teacher);
        $data = ['userids' => [$near->id, $far->id], 'values' => self::DATE, 'reason' => '@technical'];
        grant_many::queue($access, 'one', $data);
        $this->assertStringContainsString('1 done, 1 not possible', $this->run_tasks());
        $this->assertEquals([$near->id], array_column(bulk::get_batch($access, 'one'), 'userid'));
        $this->setUser($teacher);
        grant_many::queue($access, 'two', $data);
        role_unassign($roleid, $teacher->id, \context_course::instance($this->course->id)->id);
        $this->assertStringContainsString('stopped', $this->run_tasks());
        $this->assertSame(0, $DB->count_records('local_quizmakeup_grant', ['batch' => 'two']));
    }
}
