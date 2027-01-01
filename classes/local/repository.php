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
 * Reads and writes the settings of quizzes.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * Settings of a quiz in the database, and the question which quizzes take part.
 */
final class repository {
    /** @var string only quizzes where staff have switched it on */
    public const SCOPE_CHOSEN = 'chosen';

    /** @var string all quizzes, unless switched off in one */
    public const SCOPE_ALL = 'all';

    /** @var string all quizzes in some categories, unless switched off in one */
    public const SCOPE_CATEGORIES = 'categories';

    /**
     * The row of a quiz.
     *
     * @param int $quizid the quiz
     * @return \stdClass|null null when nobody has saved anything for it
     */
    public static function get_row(int $quizid): ?\stdClass {
        global $DB;
        return $DB->get_record('local_quizmakeup', ['quizid' => $quizid]) ?: null;
    }

    /**
     * Whether a quiz takes part.
     *
     * @param \stdClass|null $row the row of the quiz
     * @param \stdClass $course its course
     * @return bool
     */
    public static function is_on(?\stdClass $row, \stdClass $course): bool {
        if (!get_config('local_quizmakeup', 'enabled')) {
            return false;
        }
        // What staff have decided for this quiz counts more than the scope of the site.
        return $row ? (bool) $row->enabled : self::is_in_scope($course);
    }

    /**
     * Whether a quiz without own settings takes part.
     *
     * @param \stdClass $course its course
     * @return bool
     */
    public static function is_in_scope(\stdClass $course): bool {
        $scope = get_config('local_quizmakeup', 'scope');
        if ($scope !== self::SCOPE_CATEGORIES) {
            return $scope === self::SCOPE_ALL;
        }
        $chosen = array_filter(explode(',', (string) get_config('local_quizmakeup', 'categories')));
        $category = \core_course_category::get($course->category, IGNORE_MISSING, true);
        return $category && (bool) array_intersect($chosen, [$category->id, ...$category->get_parents()]);
    }

    /**
     * Saves the settings of a quiz.
     *
     * @param access $access the quiz
     * @param bool $enabled whether the quiz takes part
     * @param settings $settings the settings
     * @param string|null $preset the preset they came from
     */
    public static function save(access $access, bool $enabled, settings $settings, ?string $preset): void {
        global $USER;
        $values = [
            'enabled' => (int) $enabled, 'settings' => $settings->to_json(), 'usermodified' => $USER->id,
            'courseid' => $access->course->id, 'timemodified' => util::now(),
            'preset' => $preset === null ? null : \core_text::substr($preset, 0, 40),
        ];
        util::locked('quiz-' . $access->quiz->id, function () use ($access, $values) {
            global $DB;
            $row = self::get_row((int) $access->quiz->id);
            if ($row) {
                $DB->update_record('local_quizmakeup', ['id' => $row->id] + $values);
            } else {
                $DB->insert_record('local_quizmakeup', ['quizid' => $access->quiz->id] + $values);
            }
        });
        \local_quizmakeup\event\settings_updated::create([
            'context' => $access->context(),
            'other' => ['quizid' => (int) $access->quiz->id, 'enabled' => $values['enabled']],
        ])->trigger();
    }
}
