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
 * Tests of requests.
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
 * How a request begins and ends, and what nobody can do with it.
 */
#[CoversClass(\local_quizmakeup\local\cases::class)]
#[CoversClass(\local_quizmakeup\local\reasons::class)]
#[CoversClass(\local_quizmakeup\event\case_event::class)]
#[CoversClass(\local_quizmakeup\event\request_sent::class)]
#[CoversClass(\local_quizmakeup\event\request_withdrawn::class)]
final class cases_test extends makeup_testcase {
    /**
     * Runs something that has to stop, and gives back why.
     *
     * @param callable $work what to do
     * @return string code of the error
     */
    private function get_error(callable $work): string {
        try {
            $work();
        } catch (\moodle_exception $e) {
            return $e->errorcode;
        }
        return '';
    }

    /**
     * From sending to taking back, with the limit of requests.
     */
    public function test_open_and_withdraw(): void {
        global $DB;
        $access = $this->switch_on($this->create_quiz(), ['maxrequests' => 2]);
        $user = $this->create_person();
        $this->setUser($user);
        $open = fn() => cases::open($access, (int) $user->id, 'missed', [
            'reason' => '@ill', 'reasontext' => "Back on <b>Thursday</b> & fit, p<0.05\r\n",
        ]);
        $sink = $this->redirectEvents();
        $case = $open();
        $this->assertSame("Back on <b>Thursday</b> & fit, p<0.05", $case->reasontext);
        $this->assertSame(['sent', 'none'], [$case->state, $case->docstate]);
        $this->assertSame('error_open', $this->get_error($open));
        $case = cases::withdraw($access, (int) $case->id);
        $this->assertSame(['withdrawn', 2], [$case->state, (int) $case->revision]);
        $this->assertSame('error_changed', $this->get_error(fn() => cases::withdraw($access, (int) $case->id)));
        cases::withdraw($access, (int) $open()->id);
        $this->assertSame('error_notnow', $this->get_error($open));
        $actions = $DB->get_fieldset_select('local_quizmakeup_log', 'action', 'relateduserid = ? ORDER BY id', [$user->id]);
        $this->assertSame(['sent', 'withdrawn', 'sent', 'withdrawn'], $actions);
        // Neither events nor the log say why somebody was away.
        $events = $sink->get_events();
        $this->assertCount(4, $events);
        foreach ($events as $event) {
            $this->assertEquals($user->id, $event->relateduserid);
            $this->assertNotEmpty($event->get_name());
            $this->assertStringContainsString($case->userid, $event->get_description());
            $this->assertStringContainsString('case.php', $event->get_url()->out());
            $this->assertStringNotContainsString('ill', json_encode($event->get_data()['other']));
        }
        $this->assertStringNotContainsString('Thursday', json_encode($DB->get_records('local_quizmakeup_log')));
    }

    /**
     * A request cannot be reached through another quiz.
     */
    public function test_other_quiz(): void {
        $access = $this->switch_on($this->create_quiz());
        $other = $this->switch_on($this->create_quiz());
        $user = $this->create_person();
        $case = cases::open($access, (int) $user->id, 'missed', ['reason' => '@else']);
        $this->assertSame('error_nocase', $this->get_error(fn() => cases::withdraw($other, (int) $case->id)));
        $this->assertSame([], cases::of_person((int) $other->quiz->id, (int) $user->id));
    }

    /**
     * Staff can open a case at any time, for a person without a form. It does not count as one of the own requests.
     */
    public function test_opened_by_staff(): void {
        $access = $this->switch_on($this->create_quiz(), ['studentform' => 0, 'documents' => 'person', 'docdays' => 3]);
        $user = $this->create_person();
        $teacher = $this->create_person('editingteacher');
        $case = cases::open($access, (int) $user->id, 'missed', ['reason' => '@family'], (int) $teacher->id);
        $this->assertEquals([$teacher->id, 'missing', self::NOW + 3 * DAYSECS], [$case->openedby, $case->docstate, $case->docdue]);
    }

    /**
     * A page that is older than the last change cannot decide, and a fault leaves nothing behind.
     */
    public function test_change_is_safe(): void {
        global $DB;
        $access = $this->switch_on($this->create_quiz());
        $case = cases::open($access, (int) $this->create_person()->id, 'missed', ['reason' => '@else']);
        $change = fn(callable $work, int $revision) => fn() =>
            cases::change($access, (int) $case->id, cases::OPEN, 'checked', $work, null, $revision);
        $this->assertSame('', $this->get_error($change(fn() => ['state' => 'checked'], 1)));
        $this->assertSame('error_changed', $this->get_error($change(fn() => ['state' => 'declined'], 1)));
        $logs = $DB->count_records('local_quizmakeup_log');
        $this->assertSame('error_busy', $this->get_error($change(function () {
            throw new \moodle_exception('error_busy', 'local_quizmakeup');
        }, 2)));
        $this->assertSame('checked', cases::get($access, (int) $case->id)->state);
        $this->assertSame($logs, $DB->count_records('local_quizmakeup_log'));
    }

    /**
     * Only reasons of the list, and a changed list leaves old requests as they are.
     */
    public function test_reasons(): void {
        $this->assertCount(5, reasons::choices());
        $this->assertSame('Family reasons', reasons::label('@family'));
        $access = $this->switch_on($this->create_quiz());
        $user = $this->create_person();
        foreach (['@nothing', 'ill', '', '<script>'] as $reason) {
            $open = fn() => cases::open($access, (int) $user->id, 'missed', ['reason' => $reason]);
            $this->assertSame('error_reason', $this->get_error($open), $reason);
        }
        set_config('reasons', "Illness & accident\n\n  Military service  \n<b>Other</b>\n", 'local_quizmakeup');
        $this->assertSame(['Illness & accident', 'Military service', '<b>Other</b>'], array_keys(reasons::choices()));
        $this->assertSame(['Illness &amp; accident', 'Military service', 'Other'], array_values(reasons::choices()));
        $case = cases::open($access, (int) $user->id, 'missed', ['reason' => 'Military service']);
        set_config('reasons', '', 'local_quizmakeup');
        $this->assertSame('Military service', reasons::label($case->reason));
    }
}
