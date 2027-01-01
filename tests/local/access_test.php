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
 * Tests of rights and groups.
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
 * Who may do what, and whose data comes back.
 */
#[CoversClass(\local_quizmakeup\local\access::class)]
final class access_test extends makeup_testcase {
    /**
     * With separate groups everybody sees the own groups only, and nobody without a group.
     */
    public function test_separate_groups(): void {
        $quiz = $this->create_quiz(['groupmode' => SEPARATEGROUPS]);
        $own = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $other = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $hidden = $this->getDataGenerator()->create_group(['courseid' => $this->course->id, 'participation' => 0]);
        [$ada, $bob, $eve] = [$this->create_person('student', $own), $this->create_person('student', $other),
            $this->create_person('student', $hidden)];
        $tutor = $this->create_person('teacher', $own);
        groups_add_member($hidden, $tutor);
        $lost = $this->create_person('teacher');
        $teacher = $this->create_person('editingteacher');
        $expected = [
            [$tutor, [true, false, false]], [$lost, [false, false, false]], [$teacher, [true, true, true]],
        ];
        foreach ($expected as [$viewer, $sees]) {
            $this->setUser($viewer);
            $access = access::from_cm((int) $quiz->cmid);
            $seen = array_map(fn($user) => $access->can_see_person((int) $user->id), [$ada, $bob, $eve]);
            $this->assertSame($sees, $seen);
            [$sql, $params] = $access->get_people_sql('u.id');
            global $DB;
            $found = $DB->get_fieldset_sql("SELECT u.id FROM {user} u WHERE $sql", $params);
            $this->assertSame($sees, array_map(fn($user) => in_array($user->id, $found), [$ada, $bob, $eve]));
        }
        $this->setUser($tutor);
        $this->expectExceptionMessage(get_string('error_othergroup', 'local_quizmakeup'));
        access::from_cm((int) $quiz->cmid)->require_person((int) $bob->id);
    }

    /**
     * A suspended teacher keeps the role, and guest access lets the person into the course again. Nothing may open.
     */
    public function test_suspended_staff(): void {
        global $DB;
        $quiz = $this->create_quiz();
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['courseid' => $this->course->id, 'enrol' => 'guest']);
        $teacher = $this->create_person('editingteacher');
        $this->assertTrue(access::from_cm((int) $quiz->cmid)->can('decide', (int) $teacher->id));
        $enrolid = $DB->get_field('enrol', 'id', ['courseid' => $this->course->id, 'enrol' => 'manual']);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['enrolid' => $enrolid, 'userid' => $teacher->id]);
        $this->assertFalse(access::from_cm((int) $quiz->cmid)->can('decide', (int) $teacher->id));
        // A manager of the site is enrolled nowhere and stays in.
        $manager = $this->getDataGenerator()->create_user();
        role_assign($DB->get_field('role', 'id', ['shortname' => 'manager']), $manager->id, \context_system::instance());
        $this->assertTrue(access::from_cm((int) $quiz->cmid)->can('decide', (int) $manager->id));
    }

    /**
     * The own right does nothing without the right of the quiz.
     */
    public function test_needs_right_of_quiz(): void {
        global $DB;
        $quiz = $this->create_quiz();
        $teacher = $this->create_person('editingteacher');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        $context = \context_module::instance($quiz->cmid);
        assign_capability('mod/quiz:manageoverrides', CAP_PROHIBIT, $roleid, $context->id, true);
        $access = access::from_cm((int) $quiz->cmid);
        $this->assertFalse($access->can('decide', (int) $teacher->id));
        $this->assertFalse($access->can('managesittings', (int) $teacher->id));
        $this->assertTrue($access->can('viewreasons', (int) $teacher->id));
        $this->setUser($teacher);
        $this->expectException(\required_capability_exception::class);
        $access->require('decide');
    }

    /**
     * A new date is for students who take part at the moment.
     */
    public function test_is_student(): void {
        $quiz = $this->create_quiz();
        $access = access::from_cm((int) $quiz->cmid);
        $this->assertTrue($access->is_student((int) $this->create_person()->id));
        $this->assertFalse($access->is_student((int) $this->create_person('editingteacher')->id));
        $this->assertFalse($access->is_student((int) $this->getDataGenerator()->create_user()->id));
        $this->assertFalse($access->is_student((int) guest_user()->id));
    }
}
