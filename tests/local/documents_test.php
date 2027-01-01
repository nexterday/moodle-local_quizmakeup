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
 * Tests of documents.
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
 * Who can hand in, open and ask again, and when a document is gone.
 */
#[CoversClass(\local_quizmakeup\local\documents::class)]
#[CoversClass(\local_quizmakeup\local\desk::class)]
#[CoversClass(\local_quizmakeup\event\document_viewed::class)]
final class documents_test extends makeup_testcase {
    /**
     * Puts a file into the draft area of the present user.
     *
     * @param string $name name of the file
     * @return int id of the draft area
     */
    private function create_draft(string $name = 'note.pdf'): int {
        global $USER;
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id, 'component' => 'user', 'filearea' => 'draft',
            'itemid' => $draftid, 'filepath' => '/', 'filename' => $name,
        ], 'content');
        return $draftid;
    }

    /**
     * Handed in, looked at, asked for again, and deleted with the request.
     */
    public function test_life_of_a_document(): void {
        $quiz = $this->create_quiz();
        $access = $this->switch_on($quiz, ['documents' => 'upload', 'docdays' => 5]);
        $ann = $this->create_person();
        $teacher = $this->create_person('editingteacher');
        $case = cases::open($access, (int) $ann->id, 'missed', ['reason' => '@ill']);
        $this->assertEquals([documents::MISSING, self::NOW + 5 * DAYSECS], [$case->docstate, $case->docdue]);
        $this->setUser($ann);
        $case = documents::save($access, $case, $this->create_draft());
        $this->assertSame(documents::HERE, $case->docstate);
        $this->assertSame(['note.pdf'], array_column(documents::get_links($access, $case), 'name'));
        $this->assertTrue(documents::can_upload($access, $case));
        $this->setUser($teacher);
        $desk = new desk($access);
        $this->assertSame('done_docagain', $desk->act($case, 'docagain', (int) $case->revision));
        $case = cases::get($access, (int) $case->id);
        $this->assertSame([documents::MISSING, []], [$case->docstate, documents::get_files($access, $case)]);
        $this->assertSame('done_docseen', $desk->act($case, 'docseen', (int) $case->revision));
        $case = cases::get($access, (int) $case->id);
        $this->assertSame('error_changed', $this->get_error(fn() => $desk->act($case, 'docseen', (int) $case->revision)));
        // After the decision the document cannot be exchanged any more.
        $case = grants::grant($access, (int) $case->id, ['timeopen' => self::NOW + 9, 'timeclose' => self::NOW + 99]);
        $this->assertFalse(documents::can_upload($access, $case));
        $this->setUser($ann);
        $this->assertSame('error_changed', $this->get_error(fn() => documents::save($access, $case, $this->create_draft())));
    }

    /**
     * Withdrawing takes the document along.
     */
    public function test_withdraw(): void {
        $access = $this->switch_on($this->create_quiz(), ['documents' => 'upload']);
        $ann = $this->create_person();
        $this->setUser($ann);
        $case = cases::open($access, (int) $ann->id, 'missed', ['reason' => '@ill']);
        documents::save($access, $case, $this->create_draft());
        $case = cases::withdraw($access, (int) $case->id);
        $this->assertSame([documents::REMOVED, []], [$case->docstate, documents::get_files($access, $case)]);
    }

    /**
     * Only the student and those who decide open it. Nobody notes the own document as seen.
     */
    public function test_who_sees_it(): void {
        $quiz = $this->create_quiz(['groupmode' => SEPARATEGROUPS]);
        $access = $this->switch_on($quiz, ['documents' => 'person']);
        $context = $access->context();
        $group = $this->getDataGenerator()->create_group(['courseid' => $this->course->id]);
        $ann = $this->create_person('student', $group);
        $case = cases::open($access, (int) $ann->id, 'missed', ['reason' => '@ill']);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $this->get_role('editingteacher'), $context, true);
        $see = function (\stdClass $user) use ($access, $case): bool {
            $this->setUser($user);
            return documents::can_view($access, $case);
        };
        $near = $this->create_person('editingteacher', $group);
        $this->assertTrue($see($ann));
        $this->assertSame('nopermissions', $this->get_error(fn() => (new desk($access))->act($case, 'docseen', 1)));
        $this->assertTrue($see($near));
        $this->assertFalse($see($this->create_person('student', $group)));
        $this->assertFalse($see($this->create_person('teacher', $group)));
        $far = $this->create_person('editingteacher');
        $this->assertFalse($see($far));
        $this->assertSame('error_othergroup', $this->get_error(fn() => (new desk($access))->act($case, 'docseen', 1)));
        assign_capability('local/quizmakeup:viewreasons', CAP_PROHIBIT, $this->get_role('editingteacher'), $context, true);
        $this->assertFalse($see($near));
    }

    /**
     * The address of a file says nothing to people who may not open it.
     */
    public function test_by_address(): void {
        $quiz = $this->create_quiz();
        $access = $this->switch_on($quiz, ['documents' => 'upload']);
        $other = $this->switch_on($this->create_quiz(), ['documents' => 'upload']);
        $ann = $this->create_person();
        $this->setUser($ann);
        $case = cases::open($access, (int) $ann->id, 'missed', ['reason' => '@ill']);
        documents::save($access, $case, $this->create_draft());
        $this->assertFalse(documents::send($access->cm, [$case->id, 'other.pdf']));
        $this->assertFalse(documents::send($access->cm, [$case->id]));
        $this->assertSame('error_nocase', $this->get_error(fn() => documents::send($other->cm, [$case->id, 'note.pdf'])));
        $this->setUser($this->create_person());
        $this->assertFalse(documents::send($access->cm, [$case->id, 'note.pdf']));
    }
}
