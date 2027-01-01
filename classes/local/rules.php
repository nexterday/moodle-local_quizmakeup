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
 * Requests that are granted without a person.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * Grants the suggested date by itself when a quiz allows it, and leaves everything unusual to people.
 *
 * Nobody looks at such a grant before it counts. So whatever would show a warning on the page of a request stops the rule.
 */
final class rules {
    /**
     * Grants a request that was just sent, if the rule of the quiz fits.
     *
     * @param access $access the quiz
     * @param int $caseid the request
     * @return \stdClass|null the granted request, null when a person has to decide
     */
    public static function apply(access $access, int $caseid): ?\stdClass {
        $case = cases::get($access, $caseid);
        if (!self::fits($access, $case)) {
            return null;
        }
        $values = suggestion::get($access, $case);
        if (!self::is_safe($access, $case, $values)) {
            return null;
        }
        try {
            return grants::grant($access, $caseid, $values, (int) $case->revision, 0);
        } catch (\dml_exception $e) {
            throw $e;
        } catch (\moodle_exception) {
            // For example the last place was taken a moment ago. The request waits like any other.
            return null;
        }
    }

    /**
     * Whether the request is one the rule is made for.
     *
     * @param access $access the quiz
     * @param \stdClass $case the request
     * @return bool
     */
    private static function fits(access $access, \stdClass $case): bool {
        global $DB;
        $settings = $access->settings();
        if (!$settings->is_on('autogrant') || $settings->is_on('twosteps') || $case->state !== cases::SENT) {
            return false;
        }
        // All requests of the course count, withdrawn and declined ones too, else the rule could be used again and again.
        $params = ['courseid' => $access->course->id, 'userid' => $case->userid];
        return (int) $case->openedby === (int) $case->userid
            && $case->docstate !== documents::MISSING
            && ($case->kind !== eligibility::MISSED || !$settings->is_on('autoahead'))
            && $DB->count_records('local_quizmakeup_case', $params) <= $settings->get('autolimit');
    }

    /**
     * Whether a person would grant the date without a second look.
     *
     * @param access $access the quiz
     * @param \stdClass $case the request
     * @param array $values the suggested date
     * @return bool
     */
    private static function is_safe(access $access, \stdClass $case, array $values): bool {
        $userid = (int) $case->userid;
        $times = (new override_writer((int) $access->quiz->id))->get_effective($userid);
        $islater = $case->kind === eligibility::LATER;
        $latest = $times['timeclose'] + $access->settings()->get('autodays') * DAYSECS;
        // With sittings in use, a date without a place would be one that nobody supervises.
        $hasplace = $islater || $values['sittingid'] || !sittings::get_all((int) $access->quiz->id);
        if (!$times['timeclose'] || $values['timeclose'] > $latest || !$hasplace) {
            return false;
        }
        $open = $values['timeopen'] ?? 0;
        if (!$islater && (new clashes($userid, (int) $access->quiz->id))->find($open, $values['timeclose'])) {
            return false;
        }
        $warnings = array_column(warnings::get($access, $userid, $values), 'name');
        // While a quiz is open, somebody has always handed in already.
        return !array_diff($warnings, $islater ? ['known'] : []);
    }
}
