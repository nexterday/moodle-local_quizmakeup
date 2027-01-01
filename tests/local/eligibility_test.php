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
 * Tests of the question who can ask when.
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
 * Times, attempts and the number of requests.
 */
#[CoversClass(\local_quizmakeup\local\eligibility::class)]
final class eligibility_test extends makeup_testcase {
    /**
     * Times of a quiz, settings, and what has to come out.
     *
     * @return array
     */
    public static function times_provider(): array {
        $now = self::NOW;
        $missed = ['timeopen' => $now - DAYSECS, 'timeclose' => $now - HOURSECS];
        $open = ['timeopen' => $now - HOURSECS, 'timeclose' => $now + DAYSECS];
        $coming = ['timeopen' => $now + HOURSECS, 'timeclose' => $now + DAYSECS];
        return [
            'missed' => [$missed, [], 'missed', ''],
            'missed in this second' => [['timeclose' => $now] + $missed, [], 'missed', ''],
            'last second to ask' => [['timeopen' => 0, 'timeclose' => $now - 7 * DAYSECS + 1], [], 'missed', ''],
            'one second too late' => [['timeopen' => 0, 'timeclose' => $now - 7 * DAYSECS], [], null, 'why_late'],
            'never afterwards' => [$missed, ['askafter' => 0], null, 'why_late'],
            'open' => [$open, [], 'later', ''],
            'open, no later deadline' => [$open, ['later' => 0], 'ahead', ''],
            'coming' => [$coming, [], 'ahead', ''],
            'coming, not before' => [$coming, ['askahead' => 0], null, 'why_late'],
            'no date at all' => [['timeopen' => 0, 'timeclose' => 0], [], null, 'why_nodate'],
            'no form' => [$missed, ['studentform' => 0], null, 'why_off'],
        ];
    }

    /**
     * The kind follows from the times and the settings.
     *
     * @dataProvider times_provider
     * @param array $times times of the quiz
     * @param array $settings settings of the quiz
     * @param string|null $kind what can be asked for
     * @param string $why key of the reason when nothing is possible
     */
    #[DataProvider('times_provider')]
    public function test_kind(array $times, array $settings, ?string $kind, string $why): void {
        $quiz = $this->create_quiz($times);
        $possible = eligibility::for_student($this->switch_on($quiz, $settings), (int) $this->create_person()->id);
        $this->assertSame([$kind, $why], [$possible->kind, $possible->why]);
        if ($why) {
            $this->assertTrue(get_string_manager()->string_exists($why, 'local_quizmakeup'));
        }
    }

    /**
     * What counts is when the quiz closes for this person, also after a grant.
     */
    public function test_own_times(): void {
        $quiz = $this->create_quiz();
        $access = $this->switch_on($quiz);
        $user = $this->create_person();
        $this->create_override($quiz, ['userid' => $user->id, 'timeclose' => self::NOW + 600]);
        $this->assertSame('later', eligibility::for_student($access, (int) $user->id)->kind);
        $this->clock->bump(700);
        $possible = eligibility::for_student($access, (int) $user->id);
        $this->assertSame(['missed', self::NOW + 600 + 7 * DAYSECS], [$possible->kind, $possible->until]);
    }

    /**
     * Whoever has begun was there. An abandoned attempt and a preview do not count.
     */
    public function test_attempts(): void {
        global $DB;
        $quiz = $this->create_quiz(['timeclose' => self::NOW + 300]);
        $access = $this->switch_on($quiz);
        $user = $this->create_person();
        $attempt = $this->create_attempt($quiz, $user);
        $expected = [
            'inprogress' => ['later', null], 'overdue' => ['later', null], 'submitted' => [null, null],
            'finished' => [null, null], 'abandoned' => ['later', 'missed'], 'notstarted' => ['later', 'missed'],
        ];
        foreach ($expected as $state => [$open, $closed]) {
            $DB->set_field('quiz_attempts', 'state', $state, ['id' => $attempt->id]);
            $this->clock->set_to(self::NOW);
            $this->assertSame($open, eligibility::for_student($access, (int) $user->id)->kind, $state);
            $this->clock->set_to(self::NOW + 400);
            $this->assertSame($closed, eligibility::for_student($access, (int) $user->id)->kind, $state);
        }
        $DB->set_field('quiz_attempts', 'state', 'finished', ['id' => $attempt->id]);
        $DB->set_field('quiz_attempts', 'preview', 1, ['id' => $attempt->id]);
        $this->assertSame('missed', eligibility::for_student($access, (int) $user->id)->kind);
    }

    /**
     * Staff, guests and suspended people cannot ask.
     */
    public function test_people(): void {
        global $DB;
        $access = $this->switch_on($this->create_quiz());
        $user = $this->create_person();
        $this->assertSame('missed', eligibility::for_student($access, (int) $user->id)->kind);
        $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $user->id]);
        $teacher = $this->create_person('editingteacher');
        $outside = [$user, $teacher, guest_user(), get_admin(), $this->getDataGenerator()->create_user()];
        foreach ($outside as $person) {
            $this->assertSame('why_off', eligibility::for_student($access, (int) $person->id)->why);
        }
    }
}
