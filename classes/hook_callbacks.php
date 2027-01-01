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
 * Callbacks for hooks of Moodle.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup;

use local_quizmakeup\local\access;

/**
 * Adds the card to the page of the quiz.
 */
final class hook_callbacks {
    /**
     * Puts the card under the description of the quiz. A fault here must never keep anybody from a quiz.
     *
     * @param \core\hook\output\before_http_headers $hook the hook
     */
    public static function add_quiz_card(\core\hook\output\before_http_headers $hook): void {
        global $PAGE;
        if (during_initial_install() || $PAGE->pagetype !== 'mod-quiz-view' || !get_config('local_quizmakeup', 'enabled')) {
            return;
        }
        $cm = $PAGE->cm;
        if (!$cm || !isloggedin() || isguestuser()) {
            return;
        }
        try {
            $access = access::from_cm((int) $cm->id);
            $card = (new output\quiz_card($access))->export_for_template($hook->renderer);
            if ($card) {
                $html = $hook->renderer->render_from_template('local_quizmakeup/quiz_card', $card);
                $PAGE->activityheader->set_description(self::get_description($PAGE, $access) . $html);
            }
        } catch (\Throwable $e) {
            debugging('Quiz makeup requests: the card on the quiz page failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * What stands under the title of the quiz so far.
     *
     * Another plugin may have added something of its own. Moodle has no function to ask for it, so the property is read
     * directly. If a later version calls it differently, the description of the quiz is used.
     *
     * @param \moodle_page $page the page
     * @param access $access the quiz
     * @return string HTML
     */
    private static function get_description(\moodle_page $page, access $access): string {
        $header = $page->activityheader;
        if (property_exists($header, 'description')) {
            return (string) (new \ReflectionProperty($header, 'description'))->getValue($header);
        }
        return html_is_blank((string) $access->quiz->intro)
            ? '' : format_module_intro('quiz', $access->quiz, $access->cm->id);
    }
}
