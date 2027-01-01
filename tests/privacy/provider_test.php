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
use local_quizmakeup\tests\makeup_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Everything about people has to be declared.
 */
#[CoversClass(\local_quizmakeup\privacy\provider::class)]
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
        'local_quizmakeup_rule' => ['id', 'contextid', 'enabled', 'name', 'settings', 'timecreated', 'timemodified'],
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
}
