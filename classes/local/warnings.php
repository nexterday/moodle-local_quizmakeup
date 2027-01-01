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
 * What somebody should know before granting a new date.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

use mod_quiz\question\display_options;

/**
 * Warnings that do not stop anybody, but that somebody regrets not to have seen.
 */
final class warnings {
    /**
     * Collects the warnings.
     *
     * @param access $access the quiz
     * @param int|null $userid the student, null for many at once
     * @param array $values what is going to be granted
     * @return array name, text and url (empty for none) for each
     */
    public static function get(access $access, ?int $userid, array $values): array {
        $close = (int) ($values['timeclose'] ?? 0);
        $list = [];
        if ($userid && !\core_availability\info_module::is_user_visible($access->cm, $userid, false)) {
            // The new date changes the times only. Hidden stays hidden.
            $list[] = ['hidden', '/course/modedit.php', ['update' => $access->cm->id]];
        }
        if (self::is_known($access)) {
            $list[] = ['known', '/mod/quiz/edit.php', ['cmid' => $access->cm->id]];
        }
        $closes = (int) $access->quiz->timeclose;
        if ($closes && $close > $closes && self::shows_after_close($access->quiz)) {
            $list[] = ['review', '/course/modedit.php', ['update' => $access->cm->id]];
        }
        $canedit = has_capability('mod/quiz:manage', $access->context());
        return array_map(fn(array $entry): array => [
            'name' => $entry[0], 'text' => get_string('warning_' . $entry[0], 'local_quizmakeup'),
            'url' => $canedit ? (new \moodle_url($entry[1], $entry[2]))->out(false) : '',
            'link' => get_string('warning_' . $entry[0] . '_link', 'local_quizmakeup'),
        ], $list);
    }

    /**
     * Whether others have seen exactly the same questions.
     *
     * @param access $access the quiz
     * @return bool
     */
    private static function is_known(access $access): bool {
        global $DB;
        $select = "quiz = ? AND preview = 0 AND state IN ('submitted', 'finished')";
        $random = ['usingcontextid' => $access->context()->id, 'component' => 'mod_quiz', 'questionarea' => 'slot'];
        return $DB->record_exists_select('quiz_attempts', $select, [$access->quiz->id])
            && !$DB->record_exists('question_set_references', $random);
    }

    /**
     * Whether those who were there can look at questions and answers once the quiz is closed for them.
     *
     * @param \stdClass $quiz the quiz
     * @return bool
     */
    private static function shows_after_close(\stdClass $quiz): bool {
        $shown = $quiz->reviewattempt | $quiz->reviewcorrectness | $quiz->reviewrightanswer
            | $quiz->reviewspecificfeedback | $quiz->reviewgeneralfeedback;
        return (bool) ($shown & display_options::AFTER_CLOSE);
    }
}
