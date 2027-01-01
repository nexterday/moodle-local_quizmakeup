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
 * Tests of the messages.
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
 * The right people hear about it, and no message says too much.
 */
#[CoversClass(\local_quizmakeup\local\messages::class)]
#[CoversClass(\local_quizmakeup\task\send_message::class)]
final class messages_test extends makeup_testcase {
    /**
     * Sends a request, runs the task and gives back the messages.
     *
     * @param access $access the quiz
     * @param \stdClass $student who asks
     * @param callable|null $between what happens before the task runs
     * @return \stdClass[] the messages by receiver
     */
    private function send(access $access, \stdClass $student, ?callable $between = null): array {
        $case = cases::open($access, (int) $student->id, 'missed', ['reason' => '@ill', 'reasontext' => 'Migraine']);
        messages::queue('sent', $case);
        if ($between) {
            $between($case);
        }
        $sink = $this->redirectMessages();
        ob_start();
        $this->runAdhocTasks(\local_quizmakeup\task\send_message::class);
        ob_end_clean();
        return array_column($sink->get_messages(), null, 'useridto');
    }

    /**
     * Teachers of the course hear about it, those of other groups and managers from outside do not.
     */
    public function test_receivers(): void {
        global $DB;
        $quiz = $this->create_quiz(['groupmode' => SEPARATEGROUPS, 'name' => 'Waves & optics <1>']);
        $own = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $access = $this->switch_on($quiz);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $roleid, \context_system::instance(), true);
        [$near, $far, $tutor] = [$this->create_person('editingteacher', $own), $this->create_person('editingteacher'),
            $this->create_person('teacher', $own)];
        $manager = $this->getDataGenerator()->create_user();
        role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $manager->id, \context_system::instance());
        $messages = $this->send($access, $this->create_person('student', $own, '<b>Ann</b>'));
        $this->assertEquals([$near->id], array_keys($messages));
        $message = reset($messages);
        $this->assertStringContainsString('"Waves & optics', $message->fullmessage);
        $this->assertStringContainsString('"Physics A & B"', $message->fullmessage);
        $this->assertStringContainsString('&lt;b&gt;Ann&lt;/b&gt;', $message->fullmessagehtml);
        foreach (['ill', 'Migraine'] as $private) {
            $this->assertDoesNotMatchRegularExpression("/\\b$private\\b/", $message->subject . $message->fullmessagehtml);
        }
    }

    /**
     * With two steps the office hears first, although nobody there is enrolled.
     */
    public function test_two_steps(): void {
        global $DB;
        $access = $this->switch_on($this->create_quiz(), ['twosteps' => 1]);
        $this->create_person('editingteacher');
        $office = $this->getDataGenerator()->create_user();
        role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $office->id, \context_system::instance());
        $this->assertEquals([$office->id], array_keys($this->send($access, $this->create_person())));
    }

    /**
     * Nothing is sent about a request that was taken back, or a quiz that is gone.
     */
    public function test_outdated(): void {
        $quiz = $this->create_quiz();
        $access = $this->switch_on($quiz);
        $this->create_person('editingteacher');
        $withdraw = fn(\stdClass $case) => cases::withdraw($access, (int) $case->id);
        $this->assertSame([], $this->send($access, $this->create_person(), $withdraw));
        $this->assertSame([], $this->send($access, $this->create_person(), fn() => life::delete_quiz((int) $quiz->id)));
        $this->assertCount(1, $this->send($this->switch_on($quiz), $this->create_person()));
    }
}
