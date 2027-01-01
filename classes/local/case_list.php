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
 * Lists of requests for staff.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * Requests of one quiz that the present person may see.
 */
final class case_list {
    /** @var int requests on one page */
    public const PAGE = 50;

    /** @var array tab => states */
    public const TABS = [
        'open' => cases::OPEN,
        'granted' => [cases::GRANTED],
        'closed' => [cases::DECLINED, cases::WITHDRAWN],
    ];

    /**
     * Prepares the list.
     *
     * @param access $access the quiz
     */
    public function __construct(
        /** @var access the quiz */
        private readonly access $access
    ) {
    }

    /**
     * Number of requests in every tab.
     *
     * @return int[] tab => number
     */
    public function count(): array {
        global $DB;
        [$where, $params] = $this->get_condition(array_merge(...array_values(self::TABS)));
        $sql = "SELECT c.state, COUNT(1) FROM {local_quizmakeup_case} c WHERE $where GROUP BY c.state";
        $found = $DB->get_records_sql_menu($sql, $params);
        return array_map(fn(array $states): int => array_sum(array_intersect_key($found, array_flip($states))), self::TABS);
    }

    /**
     * Requests of a tab. Those that wait longest come first, decided ones in the opposite order.
     *
     * @param string $tab one of TABS
     * @param int $page number of the page, from 0
     * @return \stdClass[] rows with the fields of the name
     */
    public function get(string $tab, int $page): array {
        global $DB;
        [$where, $params] = $this->get_condition(self::TABS[$tab]);
        $names = \core_user\fields::for_name()->get_sql('u')->selects;
        $sort = $tab === 'open' ? 'c.timecreated, c.id' : 'c.timemodified DESC, c.id DESC';
        $sql = "SELECT c.* $names FROM {local_quizmakeup_case} c JOIN {user} u ON u.id = c.userid WHERE $where ORDER BY $sort";
        return $DB->get_records_sql($sql, $params, $page * self::PAGE, self::PAGE);
    }

    /**
     * Number of requests whose next step the present person can do.
     *
     * @return int
     */
    public function count_mine(): int {
        global $DB;
        $states = $this->get_my_states();
        if (!$states) {
            return 0;
        }
        [$where, $params] = $this->get_condition($states);
        return $DB->count_records_sql("SELECT COUNT(1) FROM {local_quizmakeup_case} c WHERE $where", $params);
    }

    /**
     * The request that waits longest for the present person.
     *
     * @param int $after id of the request that was just worked on, which is skipped
     * @return int|null id
     */
    public function get_next(int $after = 0): ?int {
        global $DB;
        $states = $this->get_my_states();
        if (!$states) {
            return null;
        }
        [$where, $params] = $this->get_condition($states);
        $sql = "SELECT c.id FROM {local_quizmakeup_case} c WHERE $where AND c.id <> :skip ORDER BY c.timecreated, c.id";
        $found = $DB->get_records_sql($sql, $params + ['skip' => $after], 0, 1);
        return $found ? (int) reset($found)->id : null;
    }

    /**
     * States in which the present person does the next step.
     *
     * @return string[]
     */
    public function get_my_states(): array {
        $twosteps = $this->access->settings()->is_on('twosteps');
        $decides = $this->access->can('decide');
        return array_keys(array_filter([
            cases::SENT => $twosteps ? $this->access->can('checkreason') : $decides,
            cases::CHECKED => $decides,
        ]));
    }

    /**
     * Condition for the requests of this quiz in some states, only of people the viewer may see.
     *
     * @param string[] $states states of a request
     * @return array condition, values
     */
    private function get_condition(array $states): array {
        global $DB;
        [$in, $params] = $DB->get_in_or_equal($states, SQL_PARAMS_NAMED, 'state');
        [$people, $more] = $this->access->get_people_sql('c.userid');
        return ["c.quizid = :quizid AND c.state $in AND $people", $params + $more + ['quizid' => $this->access->quiz->id]];
    }
}
