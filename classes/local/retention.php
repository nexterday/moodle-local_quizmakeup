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
 * What is deleted, and when.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * Removes documents first, then reasons, then whole requests.
 */
final class retention {
    /** @var int most requests in one run, the rest follows the next day */
    private const MOST = 5000;

    /** @var array setting of the site => default in days, 0 keeps everything */
    public const DEFAULTS = ['keep_documents' => 30, 'keep_reasons' => 180, 'keep_cases' => 730];

    /**
     * Deletes what is older than the site allows.
     *
     * @return int[] number of requests without document, without reason, deleted
     */
    public static function run(): array {
        $closed = [cases::GRANTED, cases::DECLINED, cases::WITHDRAWN];
        $all = [...cases::OPEN, ...$closed];
        // A request that nobody decides on keeps its document only as long as its reason.
        $documents = self::find('keep_documents', $closed, 'docstate = ?', [documents::HERE])
            + self::find('keep_reasons', $all, 'docstate = ?', [documents::HERE]);
        self::remove_documents($documents);
        $reasons = self::find('keep_reasons', $all, 'reason <> ?', [reasons::REMOVED]);
        self::remove_reasons($reasons);
        $cases = self::find('keep_cases', $all, '1 = 1', []);
        life::delete_cases($cases);
        return [count($documents), count($reasons), count($cases)];
    }

    /**
     * Number of days the site keeps something.
     *
     * @param string $name name of the setting
     * @return int 0 means for ever
     */
    public static function get_days(string $name): int {
        $stored = get_config('local_quizmakeup', $name);
        return $stored === false ? self::DEFAULTS[$name] : max(0, (int) $stored);
    }

    /**
     * Requests that have not changed for a number of days. A date that is still to come does not count as old.
     *
     * @param string $setting name of the setting with the number of days
     * @param string[] $states states of the request
     * @param string $where further condition
     * @param array $params values for it
     * @return \stdClass[] id, quizid
     */
    private static function find(string $setting, array $states, string $where, array $params): array {
        global $DB;
        $days = self::get_days($setting);
        if (!$days) {
            return [];
        }
        [$in, $values] = $DB->get_in_or_equal($states);
        $limit = util::now() - $days * DAYSECS;
        $sql = "SELECT c.id, c.quizid FROM {local_quizmakeup_case} c
                 WHERE c.timemodified < ? AND c.state $in AND $where
                   AND NOT EXISTS (SELECT 1 FROM {quiz_overrides} o
                                    WHERE o.quiz = c.quizid AND o.userid = c.userid AND c.state = ? AND o.timeclose > ?)
              ORDER BY c.id";
        $params = [$limit, ...$values, ...$params, cases::GRANTED, $limit];
        return $DB->get_records_sql($sql, $params, 0, self::MOST);
    }

    /**
     * Deletes documents.
     *
     * @param \stdClass[] $cases requests
     */
    private static function remove_documents(array $cases): void {
        global $DB;
        foreach (array_keys($cases) as $caseid) {
            life::delete_documents([$caseid]);
            $DB->set_field('local_quizmakeup_case', 'docstate', documents::REMOVED, ['id' => $caseid]);
        }
    }

    /**
     * Deletes reasons, texts and answers.
     *
     * @param \stdClass[] $cases requests
     */
    private static function remove_reasons(array $cases): void {
        global $DB;
        foreach (array_chunk(array_keys($cases), 500) as $ids) {
            [$in, $params] = $DB->get_in_or_equal($ids);
            $sql = "UPDATE {local_quizmakeup_case} SET reason = ?, reasontext = NULL, answer = NULL WHERE id $in";
            $DB->execute($sql, [reasons::REMOVED, ...$params]);
        }
    }
}
