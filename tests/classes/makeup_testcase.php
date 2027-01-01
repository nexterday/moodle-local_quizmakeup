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
 * Base of the tests: a course with a quiz and people.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\tests;

use local_quizmakeup\local\access;
use local_quizmakeup\local\repository;
use local_quizmakeup\local\settings;

/**
 * Creates what most tests need.
 */
abstract class makeup_testcase extends \advanced_testcase {
    /** @var int a Monday, 9:00 UTC */
    protected const NOW = 1803891600;

    /** @var \stdClass the course */
    protected \stdClass $course;

    /** @var \core\clock the frozen clock */
    protected $clock;

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $this->resetAfterTest();
        // Refused changes roll back, which would end the transaction that PHPUnit puts around each test.
        $this->preventResetByRollback();
        $this->setAdminUser();
        $this->clock = $this->mock_clock_with_frozen(self::NOW);
        set_config('enabled', 1, 'local_quizmakeup');
        $this->course = $this->getDataGenerator()->create_course(['shortname' => 'PHY1', 'fullname' => 'Physics A & B']);
    }

    /**
     * Creates a quiz with one question.
     *
     * @param array $values fields of the quiz
     * @return \stdClass
     */
    protected function create_quiz(array $values = []): \stdClass {
        $quiz = $this->getDataGenerator()->create_module('quiz', $values + [
            'course' => $this->course->id, 'name' => 'Mechanics', 'grade' => 10, 'sumgrades' => 1,
            'timeopen' => self::NOW - DAYSECS, 'timeclose' => self::NOW - DAYSECS + HOURSECS,
            'timelimit' => 1800, 'attempts' => 1,
        ]);
        $questions = $this->getDataGenerator()->get_plugin_generator('core_question');
        $context = \context_module::instance($quiz->cmid);
        $category = $questions->create_question_category(['contextid' => $context->id]);
        $question = $questions->create_question('truefalse', null, ['category' => $category->id]);
        quiz_add_quiz_question($question->id, $quiz);
        \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        return $quiz;
    }

    /**
     * Switches requests on for a quiz.
     *
     * @param \stdClass $quiz the quiz
     * @param array $settings what differs from the defaults
     * @return access
     */
    protected function switch_on(\stdClass $quiz, array $settings = []): access {
        repository::save(access::from_cm((int) $quiz->cmid), true, new settings($settings), null);
        return access::from_cm((int) $quiz->cmid);
    }

    /**
     * Creates a person in the course.
     *
     * @param string $role short name of the role
     * @param \stdClass|null $group a group the person joins
     * @param string $name first name
     * @return \stdClass
     */
    protected function create_person(string $role = 'student', ?\stdClass $group = null, string $name = 'Ada'): \stdClass {
        global $DB;
        $user = $this->getDataGenerator()->create_user(['lastname' => 'Example']);
        // Written directly: a name with HTML can come from an old site or an outside directory.
        $DB->set_field('user', 'firstname', $name, ['id' => $user->id]);
        $user->firstname = $name;
        $this->getDataGenerator()->enrol_user($user->id, $this->course->id, $role);
        if ($group) {
            groups_add_member($group, $user);
        }
        return $user;
    }

    /**
     * Runs something that has to stop, and gives back why.
     *
     * @param callable $work what to do
     * @return string code of the error, empty when it did not stop
     */
    protected function get_error(callable $work): string {
        try {
            $work();
        } catch (\moodle_exception $e) {
            return $e->errorcode;
        }
        return '';
    }

    /**
     * Id of a role.
     *
     * @param string $name short name
     * @return int
     */
    protected function get_role(string $name): int {
        global $DB;
        return (int) $DB->get_field('role', 'id', ['shortname' => $name], MUST_EXIST);
    }

    /**
     * Creates an exception in the quiz, as the form of Moodle does.
     *
     * @param \stdClass $quiz the quiz
     * @param array $values its fields, with userid or groupid
     * @return int
     */
    protected function create_override(\stdClass $quiz, array $values): int {
        return \mod_quiz\quiz_settings::create($quiz->id)->get_override_manager()->save_override($values + ['quiz' => $quiz->id]);
    }

    /**
     * What Moodle itself applies to a person.
     *
     * @param \stdClass $quiz the quiz
     * @param int $userid the person
     * @return \stdClass
     */
    protected function get_real(\stdClass $quiz, int $userid): \stdClass {
        global $DB;
        return quiz_update_effective_access($DB->get_record('quiz', ['id' => $quiz->id]), $userid);
    }

    /**
     * Starts an attempt.
     *
     * @param \stdClass $quiz the quiz
     * @param \stdClass $user the person
     * @param bool $finish whether it is handed in as well
     * @return \stdClass row of the attempt
     */
    protected function create_attempt(\stdClass $quiz, \stdClass $user, bool $finish = false): \stdClass {
        global $DB;
        $before = $GLOBALS['USER'];
        $this->setUser($user);
        $settings = \mod_quiz\quiz_settings::create($quiz->id, $user->id);
        $attempt = quiz_prepare_and_start_new_attempt($settings, 1, null);
        // The quiz uses the real time here, not the one of the test.
        $DB->set_field('quiz_attempts', 'timestart', \local_quizmakeup\local\util::now(), ['id' => $attempt->id]);
        if ($finish) {
            \mod_quiz\quiz_attempt::create($attempt->id)->process_submit(self::NOW, false);
            \mod_quiz\quiz_attempt::create($attempt->id)->process_grade_submission(self::NOW);
        }
        $this->setUser($before);
        return $DB->get_record('quiz_attempts', ['id' => $attempt->id]);
    }
}
