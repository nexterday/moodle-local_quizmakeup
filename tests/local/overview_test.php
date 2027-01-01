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
 * Tests of the overview.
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
 * Which courses an office sees, and what leaves the site in a file.
 */
#[CoversClass(\local_quizmakeup\local\overview::class)]
#[CoversClass(\local_quizmakeup\local\presets::class)]
#[CoversClass(\local_quizmakeup\event\overview_exported::class)]
final class overview_test extends makeup_testcase {
    /**
     * Only courses of the category, without those where the right or the view of all groups is missing.
     */
    public function test_courses(): void {
        global $DB;
        $parent = $this->getDataGenerator()->create_category();
        $courses = [];
        foreach (['A', 'B', 'C', 'D'] as $name) {
            $values = ['category' => $parent->id, 'fullname' => $name, 'visible' => $name !== 'D'];
            $this->course = $this->getDataGenerator()->create_course($values);
            $courses[$name] = $this->course;
            $access = $this->switch_on($this->create_quiz());
            cases::open($access, (int) $this->create_person()->id, 'missed', ['reason' => '@ill']);
        }
        $outside = $this->getDataGenerator()->create_course();
        $this->course = $outside;
        cases::open($this->switch_on($this->create_quiz()), (int) $this->create_person()->id, 'missed', ['reason' => '@ill']);
        $context = \context_coursecat::instance($parent->id);
        $role = $this->getDataGenerator()->create_role();
        foreach ([overview::RIGHT, 'moodle/site:accessallgroups'] as $right) {
            assign_capability($right, CAP_ALLOW, $role, $context, true);
        }
        $office = $this->getDataGenerator()->create_user();
        role_assign($role, $office->id, $context);
        assign_capability(overview::RIGHT, CAP_PROHIBIT, $role, \context_course::instance($courses['B']->id), true);
        $closed = \context_course::instance($courses['C']->id);
        assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $role, $closed, true);
        $this->setUser($office);
        $overview = new overview($context);
        $this->assertSame(['A'], array_column($overview->get_courses(), 'fullname'));
        $this->assertSame(3, $overview->count_hidden());
        $this->assertSame(1, $overview->count('open', 0, 0));
        // A course from the address that does not belong here shows nothing.
        $this->assertSame(0, $overview->count('open', (int) $courses['B']->id, 0));
        $this->assertSame(0, $overview->count('open', (int) $outside->id, 0));
        $this->assertFalse(array_values($overview->get_courses())[0]->opens);
        $this->setAdminUser();
        $this->assertSame(5, (new overview(\context_system::instance()))->count('open', 0, 0));
    }

    /**
     * Numbers by course and by age.
     */
    public function test_numbers(): void {
        $access = $this->switch_on($this->create_quiz(), ['askafter' => 90]);
        $open = fn(): \stdClass => cases::open($access, (int) $this->create_person()->id, 'missed', ['reason' => '@ill']);
        $open();
        $this->clock->bump(5 * DAYSECS);
        $open();
        $case = $open();
        grants::decline($access, (int) $case->id, 'No');
        $overview = new overview(\context_system::instance());
        $expected = ['open' => 2, 'granted' => 0, 'closed' => 1, 'oldest' => self::NOW];
        $this->assertEquals([$this->course->id => $expected], $overview->get_numbers());
        $counts = array_map(fn(int $days): int => $overview->count('open', 0, $days), [0, 3, 7]);
        $this->assertSame([2, 1, 0], $counts);
    }

    /**
     * The file has no reason, real names, and nothing that a spreadsheet would run.
     */
    public function test_file(): void {
        set_config('showuseridentity', 'idnumber', '');
        $access = $this->switch_on($this->create_quiz(['name' => '=1+1']));
        $user = $this->create_person('student', null, '=cmd|A & <b>B</b>');
        $values = ['reason' => '@ill', 'reasontext' => 'Secret fever'];
        $case = cases::open($access, (int) $user->id, 'missed', $values);
        $open = self::NOW + DAYSECS;
        grants::grant($access, (int) $case->id, ['timeopen' => $open, 'timeclose' => $open + 60]);
        $lines = iterator_to_array((new overview(\context_system::instance()))->get_lines('granted', 0, 0), false);
        $this->assertCount(2, $lines);
        $this->assertCount(count($lines[0]), $lines[1]);
        $this->assertSame(['Physics A & B', "'=1+1", "'=cmd|A & <b>B</b> Example"], array_slice($lines[1], 0, 3));
        $this->assertStringNotContainsString('ill', implode('|', array_slice($lines[1], 3)));
        $this->assertStringNotContainsString('Secret', implode('|', $lines[1]));
        $this->assertContains(userdate($open, '%Y-%m-%d %H:%M', 99, false, false), $lines[1]);
    }

    /**
     * Presets of the site: saved, replaced, limited, deleted, and harmless when somebody has broken the stored text.
     */
    public function test_presets(): void {
        presets::save('Lab <b>exam</b> & more', new settings(['askafter' => 20]));
        presets::save('Second', new settings());
        presets::save('Lab <b>exam</b> & more', new settings(['askafter' => 30]));
        $all = presets::get_all();
        $this->assertSame(['simple', 'office', 'school', 'site1', 'site2'], array_keys($all));
        $this->assertSame(['Lab <b>exam</b> & more', 30], [$all['site1']['label'], $all['site1']['values']['askafter']]);
        presets::delete('site1');
        presets::delete('simple');
        $this->assertSame(['simple', 'office', 'school', 'site2'], array_keys(presets::get_all()));
        $this->assertSame('required', $this->get_error(fn() => presets::save("  \x07", new settings())));
        foreach (range(3, 13) as $number) {
            presets::save("Preset $number", new settings());
        }
        $this->assertSame('error_presets', $this->get_error(fn() => presets::save('One more', new settings())));
        set_config('presets', '[{"name":"../x","values":{}},{"name":"site4"},7]', 'local_quizmakeup');
        $this->assertCount(3, presets::get_all());
    }
}
