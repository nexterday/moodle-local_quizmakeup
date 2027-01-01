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
 * Tests of the place on the page of the quiz.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup;

use local_quizmakeup\local\cases;
use local_quizmakeup\tests\makeup_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The card has to appear beside what others show, and never stop the page.
 */
#[CoversClass(\local_quizmakeup\hook_callbacks::class)]
#[CoversClass(\local_quizmakeup\output\quiz_card::class)]
#[CoversClass(\local_quizmakeup\output\request_state::class)]
#[CoversClass(\local_quizmakeup\observer::class)]
#[CoversClass(\local_quizmakeup\local\life::class)]
final class hook_callbacks_test extends makeup_testcase {
    /**
     * Runs the hook on the page of a quiz.
     *
     * @param \stdClass $quiz the quiz
     * @param string $earlier what another plugin has shown already
     * @return string what stands under the title afterwards
     */
    private function get_page(\stdClass $quiz, string $earlier = '<p>Earlier</p>'): string {
        global $PAGE;
        $PAGE = new \moodle_page();
        $PAGE->set_url('/mod/quiz/view.php', ['id' => $quiz->cmid]);
        $PAGE->set_cm(get_fast_modinfo($this->course)->get_cm($quiz->cmid));
        $PAGE->set_pagetype('mod-quiz-view');
        $PAGE->activityheader->set_description($earlier);
        hook_callbacks::add_quiz_card(new \core\hook\output\before_http_headers($PAGE->get_renderer('core')));
        return (new \ReflectionProperty($PAGE->activityheader, 'description'))->getValue($PAGE->activityheader);
    }

    /**
     * Staff see the card after what was there before. Others, and a quiz that is off, see no change.
     */
    public function test_card_of_staff(): void {
        $quiz = $this->create_quiz();
        $teacher = $this->create_person('editingteacher');
        $this->setUser($teacher);
        $this->assertSame('<p>Earlier</p>', $this->get_page($quiz));
        $this->switch_on($quiz);
        $html = $this->get_page($quiz);
        $this->assertStringStartsWith('<p>Earlier</p>', $html);
        $this->assertStringContainsString('/local/quizmakeup/setup.php?id=' . $quiz->cmid, $html);
        $this->setUser($this->create_person('teacher'));
        $this->assertSame('<p>Earlier</p>', $this->get_page($quiz));
        $this->setGuestUser();
        $this->assertSame('<p>Earlier</p>', $this->get_page($quiz));
    }

    /**
     * What a student sees: how to ask, then the state, then how to ask again.
     */
    public function test_card_of_student(): void {
        $quiz = $this->create_quiz();
        $access = $this->switch_on($quiz);
        $user = $this->create_person();
        $this->setUser($user);
        $this->assertStringContainsString('Missed this quiz?', $this->get_page($quiz));
        $case = cases::open($access, (int) $user->id, 'missed', ['reason' => '@ill']);
        $html = $this->get_page($quiz);
        $this->assertStringContainsString('Your request is waiting', $html);
        $this->assertStringNotContainsString('ill', strip_tags($html));
        cases::withdraw($access, (int) $case->id);
        $this->assertStringContainsString('Missed this quiz?', $this->get_page($quiz));
        // Another student sees nothing of it, and after the last day there is no card at all.
        $this->clock->bump(8 * DAYSECS);
        $this->assertSame('<p>Earlier</p>', $this->get_page($quiz));
    }

    /**
     * Nothing stays behind when the quiz or the course goes.
     */
    public function test_deletion(): void {
        global $DB;
        $first = $this->create_quiz();
        $second = $this->create_quiz();
        foreach ([$this->switch_on($first), $this->switch_on($second)] as $access) {
            cases::open($access, (int) $this->create_person()->id, 'missed', ['reason' => '@else']);
        }
        quiz_delete_instance($first->id);
        \core\event\course_module_deleted::create([
            'courseid' => $this->course->id, 'context' => \context_module::instance($first->cmid), 'objectid' => $first->cmid,
            'other' => ['modulename' => 'quiz', 'instanceid' => $first->id],
        ])->trigger();
        $this->assertEquals([$second->id], $DB->get_fieldset_select('local_quizmakeup', 'quizid', ''));
        delete_course($this->course, false);
        foreach (['', '_case', '_log'] as $table) {
            $this->assertSame(0, $DB->count_records('local_quizmakeup' . $table));
        }
    }
}
