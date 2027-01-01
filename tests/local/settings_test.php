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
 * Tests of the settings.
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
 * Settings of a quiz, the site and the presets.
 */
#[CoversClass(\local_quizmakeup\local\settings::class)]
#[CoversClass(\local_quizmakeup\local\repository::class)]
final class settings_test extends makeup_testcase {
    /**
     * Whatever somebody writes into a backup file, only known values come out.
     */
    public function test_foreign_values(): void {
        $settings = settings::from_json(json_encode([
            'askafter' => 99999, 'maxrequests' => -3, 'later' => 'yes', 'documents' => '../../etc', 'evil' => 1,
            'instructions' => ['a'], 'twosteps' => [], 'remindhours' => '12',
        ]));
        $expected = ['askafter' => 365, 'maxrequests' => 1, 'later' => 1, 'documents' => 'none', 'instructions' => '',
            'twosteps' => 0, 'remindhours' => 12];
        $this->assertEquals($expected, array_intersect_key($settings->all(), $expected));
        $this->assertArrayNotHasKey('evil', $settings->all());
        $this->assertSame(settings::names(), array_keys($settings->all()));
        foreach ([null, '', 'null', '{broken', '7', '[]'] as $json) {
            $this->assertEquals(settings::factory_defaults(), settings::from_json($json)->all());
        }
    }

    /**
     * A text with a comparison sign is stored as it was typed.
     */
    public function test_text_is_kept(): void {
        $settings = new settings(['instructions' => "Call 044 & ask, p<0.05\r\n<b>bold</b>\x07"]);
        $this->assertSame("Call 044 & ask, p<0.05\n<b>bold</b>", $settings->get('instructions'));
        $this->assertEquals($settings->all(), settings::from_json($settings->to_json())->all());
        $this->expectException(\coding_exception::class);
        $settings->get('nothing');
    }

    /**
     * Defaults of the site apply to new quizzes, a lock to all.
     */
    public function test_site_defaults_and_locks(): void {
        set_config('def_askafter', 3, 'local_quizmakeup');
        set_config('def_later', 0, 'local_quizmakeup');
        $this->assertSame(3, (new settings())->get('askafter'));
        $this->assertSame(10, (new settings(['askafter' => 10]))->get('askafter'));
        $this->assertTrue((new settings(['later' => 1]))->is_on('later'));
        set_config('def_later_locked', 1, 'local_quizmakeup');
        $this->assertFalse((new settings(['later' => 1]))->is_on('later'));
    }

    /**
     * Presets use known names and values only.
     */
    public function test_presets(): void {
        foreach (settings::PRESETS as $name => $preset) {
            $this->assertEquals($preset, array_intersect_key((new settings($preset))->all(), $preset), $name);
            $this->assertTrue(get_string_manager()->string_exists("preset_{$name}_desc", 'local_quizmakeup'));
        }
        foreach (settings::names() as $name) {
            $this->assertTrue(get_string_manager()->string_exists("set_$name", 'local_quizmakeup'), $name);
            $this->assertTrue(get_string_manager()->string_exists("set_{$name}_help", 'local_quizmakeup'), $name);
        }
    }

    /**
     * Which quizzes take part: the scope of the site, and the quiz itself before it.
     */
    public function test_scope(): void {
        $parent = $this->getDataGenerator()->create_category();
        $child = $this->getDataGenerator()->create_category(['parent' => $parent->id]);
        $this->course = $this->getDataGenerator()->create_course(['category' => $child->id]);
        $quiz = $this->create_quiz();
        $ison = fn(): bool => access::from_cm((int) $quiz->cmid)->is_on();
        $this->assertFalse($ison());
        set_config('scope', 'all', 'local_quizmakeup');
        $this->assertTrue($ison());
        set_config('scope', 'categories', 'local_quizmakeup');
        $this->assertFalse($ison());
        set_config('categories', $parent->id, 'local_quizmakeup');
        $this->assertTrue($ison());
        $sink = $this->redirectEvents();
        repository::save(access::from_cm((int) $quiz->cmid), false, new settings(), 'simple');
        $this->assertFalse($ison());
        $events = array_filter($sink->get_events(), fn($e) => $e instanceof \local_quizmakeup\event\settings_updated);
        $this->assertCount(1, $events);
        $this->assertStringContainsString('switched off', reset($events)->get_description());
        $this->assertStringContainsString('setup.php', reset($events)->get_url()->out());
        repository::save(access::from_cm((int) $quiz->cmid), true, new settings(), null);
        $this->assertTrue($ison());
        set_config('enabled', 0, 'local_quizmakeup');
        $this->assertFalse($ison());
    }
}
