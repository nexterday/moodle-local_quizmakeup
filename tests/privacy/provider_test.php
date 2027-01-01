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
 * Tests of the privacy provider.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_quizmakeup\local\cases;
use local_quizmakeup\local\grants;
use local_quizmakeup\local\life;
use local_quizmakeup\local\sittings;
use local_quizmakeup\tests\makeup_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Everything about people has to be declared.
 */
#[CoversClass(\local_quizmakeup\privacy\provider::class)]
#[CoversClass(\local_quizmakeup\privacy\people::class)]
final class provider_test extends makeup_testcase {
    /** @var string[] columns that say nothing about a person */
    private const TECHNICAL = [
        'local_quizmakeup' => ['id', 'quizid', 'courseid', 'enabled', 'preset', 'settings'],
        'local_quizmakeup_case' => [
            'id', 'quizid', 'courseid', 'sittingid', 'reminded', 'docreminded', 'staffreminded', 'revision', 'timemodified',
        ],
        'local_quizmakeup_sitting' => [
            'id', 'quizid', 'courseid', 'timeopen', 'timeclose', 'places', 'room', 'note', 'timecreated', 'timemodified',
        ],
        'local_quizmakeup_seat' => ['id', 'sittingid', 'caseid', 'timecreated'],
        'local_quizmakeup_grant' => ['id', 'caseid', 'quizid', 'overrideid', 'batch'],
        'local_quizmakeup_log' => ['id', 'caseid', 'quizid', 'courseid'],
    ];

    /**
     * Compares the tables with the declaration, and looks up every text.
     */
    public function test_metadata_covers_all_columns(): void {
        global $DB;
        $declared = [];
        $texts = [];
        foreach (provider::get_metadata(new collection('local_quizmakeup'))->get_collection() as $item) {
            $declared[$item->get_name()] = array_keys($item->get_privacy_fields() ?? []);
            $texts = [...$texts, $item->get_summary(), ...array_values($item->get_privacy_fields() ?? [])];
        }
        foreach ($texts as $text) {
            $this->assertTrue(get_string_manager()->string_exists($text, 'local_quizmakeup'), $text);
        }
        foreach ($DB->get_tables() as $table) {
            if (str_starts_with($table, 'local_quizmakeup')) {
                $known = [...($declared[$table] ?? []), ...(self::TECHNICAL[$table] ?? [])];
                $this->assertEqualsCanonicalizing(array_keys($DB->get_columns($table)), $known, $table);
            }
        }
    }

    /**
     * Two students with a granted request each, and the teacher who has decided.
     *
     * @return array the quiz, Ann, Bob, the teacher, the two requests
     */
    private function create_requests(): array {
        $quiz = $this->create_quiz();
        $access = $this->switch_on($quiz, ['documents' => 'upload']);
        [$ann, $bob] = [$this->create_person('student', null, 'Ann'), $this->create_person('student', null, 'Bob')];
        $teacher = $this->create_person('editingteacher', null, 'Tess');
        $this->setUser($teacher);
        $open = self::NOW + DAYSECS;
        $sittingid = sittings::save($access, 0, [
            'timeopen' => $open, 'timeclose' => $open + HOURSECS, 'places' => 0, 'room' => '', 'note' => '',
        ]);
        $found = [];
        foreach ([$ann, $bob] as $user) {
            $values = ['reason' => '@ill', 'reasontext' => "Text of $user->firstname"];
            $case = cases::open($access, (int) $user->id, 'missed', $values, (int) $user->id);
            get_file_storage()->create_file_from_string([
                'contextid' => $access->context()->id, 'component' => 'local_quizmakeup', 'filearea' => 'document',
                'itemid' => $case->id, 'filepath' => '/', 'filename' => 'note.pdf',
            ], 'x');
            $date = ['timeopen' => $open, 'timeclose' => $open + HOURSECS, 'sittingid' => $sittingid];
            $found[] = grants::grant($access, (int) $case->id, $date);
        }
        $this->setAdminUser();
        return [$access, $ann, $bob, $teacher, ...$found];
    }

    /**
     * Everybody is found, students and staff.
     */
    public function test_people_are_found(): void {
        [$access, $ann, $bob, $teacher] = $this->create_requests();
        $stranger = $this->create_person();
        foreach ([$ann, $bob, $teacher] as $user) {
            $contexts = provider::get_contexts_for_userid((int) $user->id)->get_contextids();
            $this->assertEquals([$access->context()->id], $contexts, $user->firstname);
        }
        $this->assertEmpty(provider::get_contexts_for_userid((int) $stranger->id)->get_contextids());
        $list = new userlist($access->context(), 'local_quizmakeup');
        provider::get_users_in_context($list);
        $expected = [$ann->id, $bob->id, $teacher->id, get_admin()->id];
        $this->assertEqualsCanonicalizing($expected, $list->get_userids());
        $elsewhere = new userlist(\context_course::instance($this->course->id), 'local_quizmakeup');
        provider::get_users_in_context($elsewhere);
        $this->assertEmpty($elsewhere->get_userids());
    }

    /**
     * A student gets everything of the own request and no name of anybody else. Staff get what they did.
     */
    public function test_export(): void {
        [$access, $ann, , $teacher, $case] = $this->create_requests();
        $ids = [$access->context()->id];
        provider::export_user_data(new approved_contextlist($ann, 'local_quizmakeup', $ids));
        $writer = writer::with_context($access->context());
        $path = [get_string('requests', 'local_quizmakeup'), $case->id];
        $data = $writer->get_data($path);
        $this->assertSame(['Text of Ann', 'Granted'], [$data->text, $data->state]);
        $this->assertCount(2, $data->history);
        $this->assertCount(1, $data->dates);
        $this->assertCount(1, $writer->get_files($path));
        foreach (['Bob', 'Tess', $teacher->lastname . 'x'] as $name) {
            $this->assertStringNotContainsString($name, json_encode($data));
        }
        writer::reset();
        provider::export_user_data(new approved_contextlist($teacher, 'local_quizmakeup', $ids));
        $work = writer::with_context($access->context())->get_data([get_string('privacy:work', 'local_quizmakeup')]);
        $this->assertCount(2, $work->actions);
        $this->assertCount(1, $work->sittings);
        $this->assertStringNotContainsString('Ann', json_encode($work));
    }

    /**
     * Deleting a student removes the request. Deleting a teacher leaves it and forgets the name.
     */
    public function test_delete(): void {
        global $DB;
        [$access, $ann, $bob, $teacher, $first, $second] = $this->create_requests();
        $ids = [$access->context()->id];
        provider::delete_data_for_user(new approved_contextlist($ann, 'local_quizmakeup', $ids));
        $this->assertFalse($DB->record_exists('local_quizmakeup_case', ['id' => $first->id]));
        $this->assertSame([1, 1, 2], array_map(
            fn(string $table): int => $DB->count_records("local_quizmakeup$table"),
            ['_seat', '_grant', '_log']
        ));
        $files = get_file_storage()->get_area_files($ids[0], 'local_quizmakeup', 'document', false, 'id', false);
        $this->assertCount(1, $files);
        provider::delete_data_for_users(new approved_userlist($access->context(), 'local_quizmakeup', [$teacher->id]));
        $this->assertEquals(life::UNKNOWN, $DB->get_field('local_quizmakeup_case', 'decidedby', ['id' => $second->id]));
        $this->assertEmpty(provider::get_contexts_for_userid((int) $teacher->id)->get_contextids());
        $this->assertNotEmpty(provider::get_contexts_for_userid((int) $bob->id)->get_contextids());
        provider::delete_data_for_all_users_in_context($access->context());
        $this->assertSame(0, $DB->count_records('local_quizmakeup_case'));
        $list = new userlist($access->context(), 'local_quizmakeup');
        provider::get_users_in_context($list);
        $this->assertEmpty($list->get_userids());
    }
}
