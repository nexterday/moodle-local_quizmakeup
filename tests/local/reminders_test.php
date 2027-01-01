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
 * Tests of reminders and deletion.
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
 * What the scheduled tasks do.
 */
#[CoversClass(\local_quizmakeup\local\reminders::class)]
#[CoversClass(\local_quizmakeup\local\retention::class)]
#[CoversClass(\local_quizmakeup\local\life::class)]
#[CoversClass(\local_quizmakeup\task\remind::class)]
#[CoversClass(\local_quizmakeup\task\clean_up::class)]
final class reminders_test extends makeup_testcase {
    /**
     * Runs the reminders, then sends what is queued.
     *
     * @return string[] "name of the user: subject", sorted
     */
    private function run_reminders(): array {
        global $DB;
        // What earlier steps of the test have queued does not count.
        $DB->delete_records('task_adhoc');
        ob_start();
        (new \local_quizmakeup\task\remind())->execute();
        $sink = $this->redirectMessages();
        $this->runAdhocTasks();
        ob_end_clean();
        $texts = array_map(fn(\stdClass $message): string =>
            \core_user::get_user($message->useridto)->username . ': ' . $message->subject, $sink->get_messages());
        sort($texts);
        return $texts;
    }

    /**
     * One reminder before the date, none for those who know it since today or have begun.
     */
    public function test_dates(): void {
        $quiz = $this->create_quiz(['name' => 'Optics']);
        $access = $this->switch_on($quiz, ['remindhours' => 24, 'setattempt' => 0]);
        $grant = function (string $name, int $open) use ($access): \stdClass {
            $user = $this->create_person();
            \core_user::get_user($user->id);
            $GLOBALS['DB']->set_field('user', 'username', $name, ['id' => $user->id]);
            $case = cases::open($access, (int) $user->id, 'missed', ['reason' => '@ill']);
            grants::grant($access, (int) $case->id, ['timeopen' => $open, 'timeclose' => $open + HOURSECS]);
            return $user;
        };
        $grant('ann', self::NOW + 3 * DAYSECS);
        $grant('bob', self::NOW + 9 * DAYSECS);
        $grant('eve', self::NOW + 3600);
        $this->assertSame([], $this->run_reminders());
        $this->clock->bump(2 * DAYSECS + 60);
        $this->assertSame(['ann: Reminder: Optics'], $this->run_reminders());
        $this->assertSame([], $this->run_reminders());
        $this->clock->bump(7 * DAYSECS - 3600);
        repository::save($access, true, new settings(['remindhours' => 0]), null);
        $this->assertSame([], $this->run_reminders());
    }

    /**
     * A later deadline is reminded of before its end.
     */
    public function test_later(): void {
        $quiz = $this->create_quiz(['name' => 'Worksheet', 'timeclose' => self::NOW + 600]);
        $access = $this->switch_on($quiz);
        $user = $this->create_person();
        $case = cases::open($access, (int) $user->id, 'later', ['reason' => '@else', 'wanted' => self::NOW + 3 * DAYSECS]);
        grants::grant($access, (int) $case->id, suggestion::get($access, $case));
        $this->clock->bump(DAYSECS);
        $this->assertSame([], $this->run_reminders());
        $this->clock->bump(DAYSECS + 60);
        $this->assertCount(1, $this->run_reminders());
    }

    /**
     * A missing document once, waiting requests again after each period, one message per person.
     */
    public function test_documents_and_staff(): void {
        $access = $this->switch_on($this->create_quiz(['name' => 'Optics']), ['documents' => 'person', 'docdays' => 7,
            'staffdays' => 2]);
        $teacher = $this->create_person('editingteacher');
        foreach ([1, 2] as $number) {
            cases::open($access, (int) $this->create_person()->id, 'missed', ['reason' => '@ill']);
        }
        $this->clock->bump(2 * DAYSECS + 60);
        $this->assertSame(["$teacher->username: Requests wait: Optics"], $this->run_reminders());
        $this->clock->bump(DAYSECS);
        $this->assertSame([], $this->run_reminders());
        $this->clock->bump(DAYSECS + 60);
        $found = $this->run_reminders();
        $this->assertCount(3, $found);
        $this->assertCount(2, preg_grep('/Document missing: Optics/', $found));
        $this->clock->bump(60);
        $this->assertSame([], $this->run_reminders());
    }

    /**
     * Document, reason and request are deleted one after the other. The date in the quiz stays.
     */
    public function test_deletion(): void {
        global $DB;
        set_config('keep_documents', 10, 'local_quizmakeup');
        set_config('keep_reasons', 20, 'local_quizmakeup');
        set_config('keep_cases', 30, 'local_quizmakeup');
        $quiz = $this->create_quiz();
        $access = $this->switch_on($quiz, ['documents' => 'upload']);
        $values = ['reason' => '@ill', 'reasontext' => 'Fever'];
        $case = cases::open($access, (int) $this->create_person()->id, 'missed', $values);
        $waits = cases::open($access, (int) $this->create_person()->id, 'missed', $values);
        $file = ['contextid' => $access->context()->id, 'component' => 'local_quizmakeup', 'filearea' => 'document',
            'filepath' => '/', 'filename' => 'note.pdf'];
        foreach ([$case, $waits] as $one) {
            get_file_storage()->create_file_from_string($file + ['itemid' => $one->id], 'x');
            documents::mark($access, $one, true);
        }
        grants::grant($access, (int) $case->id, ['timeopen' => self::NOW + 9, 'timeclose' => self::NOW + DAYSECS]);
        $this->assertSame([0, 0, 0], retention::run());
        $this->clock->bump(12 * DAYSECS);
        $this->assertSame([1, 0, 0], retention::run());
        $this->assertSame([], documents::get_files($access, $case));
        $this->assertCount(1, documents::get_files($access, $waits));
        $this->clock->bump(10 * DAYSECS);
        $this->assertSame([1, 2, 0], retention::run());
        $row = cases::get($access, (int) $case->id);
        $this->assertSame(['@removed', null, 'removed'], [$row->reason, $row->reasontext, $row->docstate]);
        $this->assertSame('No longer stored', reasons::label($row->reason));
        $this->assertSame([0, 0, 0], retention::run());
        $this->clock->bump(10 * DAYSECS);
        $this->assertSame([0, 0, 2], retention::run());
        foreach (['_case', '_grant', '_log', '_seat'] as $table) {
            $this->assertSame(0, $DB->count_records("local_quizmakeup$table"));
        }
        $this->assertSame(1, $DB->count_records('quiz_overrides'));
    }

    /**
     * A date far ahead is not old, however long ago it was granted. 0 keeps everything.
     */
    public function test_kept(): void {
        $access = $this->switch_on($this->create_quiz());
        $case = cases::open($access, (int) $this->create_person()->id, 'missed', ['reason' => '@ill']);
        $open = self::NOW + 1000 * DAYSECS;
        grants::grant($access, (int) $case->id, ['timeopen' => $open, 'timeclose' => $open + 60]);
        $this->clock->bump(900 * DAYSECS);
        $this->assertSame([0, 0, 0], retention::run());
        $this->clock->bump(900 * DAYSECS);
        foreach (array_keys(retention::DEFAULTS) as $name) {
            set_config($name, 0, 'local_quizmakeup');
        }
        $this->assertSame([0, 0, 0], retention::run());
        unset_config('keep_cases', 'local_quizmakeup');
        $this->assertSame([0, 0, 1], retention::run());
    }
}
