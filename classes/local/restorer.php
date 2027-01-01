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
 * Writes requests from a backup.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * Checks what comes from a backup file and writes it.
 *
 * Somebody may have edited the file. Each row is built from values that are known to be possible, and a row about a
 * person who was not restored is left out. Nobody gets a message.
 */
final class restorer {
    /** @var array columns of an override that a grant keeps, and whether they are a time */
    private const OVERRIDE = [
        'timeopen' => true, 'timeclose' => true, 'duedate' => true, 'timelimit' => false, 'attempts' => false,
    ];

    /** @var array old id => new id, for sittings and cases */
    private array $ids = ['sitting' => [], 'case' => []];

    /** @var bool whether documents were uploaded; their files are never in a backup */
    private bool $uploads = false;

    /** @var array new id of a case => the student */
    private array $students = [];

    /**
     * Prepares the restore of one quiz.
     *
     * @param int $quizid the new quiz
     * @param int $courseid its course
     * @param \Closure $map gives the new id for the name of a mapping and an old id, 0 for none
     * @param int $shift seconds by which dates move
     */
    public function __construct(
        /** @var int the new quiz */
        private readonly int $quizid,
        /** @var int its course */
        private readonly int $courseid,
        /** @var \Closure gives the new id */
        private readonly \Closure $map,
        /** @var int seconds by which dates move */
        private readonly int $shift
    ) {
    }

    /**
     * Writes all rows.
     *
     * @param array[][] $rows rows of the file by table
     */
    public function run(array $rows): void {
        $settings = settings::from_json((string) ($rows['quiz'][0]['settings'] ?? ''));
        $this->uploads = $settings->get('documents') === settings::DOC_UPLOAD;
        // The order counts: later tables need the new ids of the earlier ones.
        foreach (['quiz', 'sitting', 'case', 'seat', 'grant', 'log'] as $table) {
            foreach ($rows[$table] ?? [] as $row) {
                $values = $this->{"get_$table"}($row);
                if ($values) {
                    $this->insert($table, $row, $values);
                }
            }
        }
    }

    /**
     * Writes one row and remembers its id.
     *
     * @param string $table last part of the name of the table
     * @param array $row the row of the file
     * @param array $values the checked values
     */
    private function insert(string $table, array $row, array $values): void {
        global $DB;
        if ($table !== 'seat') {
            $values['quizid'] = $this->quizid;
        }
        if (!in_array($table, ['seat', 'grant'], true)) {
            $values['courseid'] = $this->courseid;
        }
        $id = $DB->insert_record('local_quizmakeup' . ($table === 'quiz' ? '' : '_' . $table), $values);
        if (isset($this->ids[$table])) {
            $this->ids[$table][(int) $row['id']] = $id;
        }
        if ($table === 'case') {
            $this->students[$id] = $values['userid'];
        }
    }

    /**
     * Settings of the quiz.
     *
     * @param array $row the row of the file
     * @return array|null
     */
    private function get_quiz(array $row): ?array {
        global $USER;
        if (repository::get_row($this->quizid)) {
            return null;
        }
        $preset = clean_param((string) ($row['preset'] ?? ''), PARAM_ALPHANUMEXT);
        return [
            'enabled' => empty($row['enabled']) ? 0 : 1, 'preset' => $preset === '' ? null : substr($preset, 0, 40),
            'settings' => settings::from_json((string) ($row['settings'] ?? ''))->to_json(), 'usermodified' => $USER->id,
            'timemodified' => util::now(),
        ];
    }

    /**
     * A sitting.
     *
     * @param array $row the row of the file
     * @return array|null
     */
    private function get_sitting(array $row): ?array {
        $open = $this->time($row, 'timeopen', true);
        $close = $this->time($row, 'timeclose', true);
        return !$open || $close <= $open ? null : [
            'timeopen' => $open, 'timeclose' => $close, 'places' => max(0, (int) ($row['places'] ?? 0)),
            'room' => $this->text($row, 'room', 255), 'note' => $this->text($row, 'note', cases::TEXT_LIMIT),
            'usermodified' => $this->person($row, 'usermodified'), 'timecreated' => (int) $this->time($row, 'timecreated'),
            'timemodified' => (int) $this->time($row, 'timemodified'),
        ];
    }

    /**
     * A request.
     *
     * @param array $row the row of the file
     * @return array|null
     */
    private function get_case(array $row): ?array {
        $userid = $this->find_user($row, 'userid');
        $states = [...cases::OPEN, cases::GRANTED, cases::DECLINED, cases::WITHDRAWN];
        $kinds = [eligibility::MISSED, eligibility::AHEAD, eligibility::LATER];
        $document = $row['docstate'] ?? '';
        $known = [documents::NONE, documents::MISSING, documents::HERE, documents::REMOVED];
        if (
            !$userid || !in_array($row['state'] ?? '', $states, true) || !in_array($row['kind'] ?? '', $kinds, true)
            || !in_array($document, $known, true)
        ) {
            return null;
        }
        $values = [
            'userid' => $userid, 'kind' => $row['kind'], 'state' => $row['state'],
            'reason' => $this->text($row, 'reason', 255) ?? reasons::REMOVED,
            'reasontext' => $this->text($row, 'reasontext', cases::TEXT_LIMIT),
            'answer' => $this->text($row, 'answer', cases::TEXT_LIMIT),
            'openedby' => $this->person($row, 'openedby'),
            'docstate' => $this->uploads && $document === documents::HERE ? documents::REMOVED : $document,
            'sittingid' => $this->ids['sitting'][(int) ($row['sittingid'] ?? 0)] ?? null,
            'revision' => max(1, (int) ($row['revision'] ?? 1)), 'misses' => max(0, min(999, (int) ($row['misses'] ?? 0))),
            'wanted' => $this->time($row, 'wanted', true), 'docdue' => $this->time($row, 'docdue', true),
        ];
        foreach (['checkedby', 'decidedby'] as $column) {
            $values[$column] = isset($row[$column]) ? $this->person($row, $column) : null;
        }
        foreach (['timechecked', 'timedecided'] as $column) {
            $values[$column] = $this->time($row, $column);
        }
        foreach (['reminded', 'docreminded', 'staffreminded', 'timecreated', 'timemodified'] as $column) {
            $values[$column] = (int) $this->time($row, $column);
        }
        return $values;
    }

    /**
     * A seat.
     *
     * @param array $row the row of the file
     * @return array|null
     */
    private function get_seat(array $row): ?array {
        $caseid = $this->find_case($row);
        $sittingid = $this->ids['sitting'][(int) ($row['sittingid'] ?? 0)] ?? 0;
        return !$caseid || !$sittingid ? null : [
            'sittingid' => $sittingid, 'caseid' => $caseid, 'userid' => $this->students[$caseid],
            'came' => isset($row['came']) ? (int) (bool) $row['came'] : null,
            'markedby' => isset($row['markedby']) ? $this->person($row, 'markedby') : null,
            'timemarked' => $this->time($row, 'timemarked'), 'timecreated' => (int) $this->time($row, 'timecreated'),
        ];
    }

    /**
     * What a grant has changed.
     *
     * @param array $row the row of the file
     * @return array|null
     */
    private function get_grant(array $row): ?array {
        $caseid = $this->find_case($row);
        $set = $this->get_override($row['valuesset'] ?? null);
        return !$caseid || $set === null ? null : [
            'caseid' => $caseid, 'userid' => $this->students[$caseid], 'valuesset' => $set,
            'valuesbefore' => $this->get_override($row['valuesbefore'] ?? null),
            'overrideid' => ($this->map)('quiz_override', (int) ($row['overrideid'] ?? 0)),
            'batch' => $this->text($row, 'batch', 40), 'usermodified' => $this->person($row, 'usermodified'),
            'undoneby' => isset($row['undoneby']) ? $this->person($row, 'undoneby') : null,
            'timeundone' => $this->time($row, 'timeundone'), 'timecreated' => (int) $this->time($row, 'timecreated'),
        ];
    }

    /**
     * An entry of the log.
     *
     * @param array $row the row of the file
     * @return array|null
     */
    private function get_log(array $row): ?array {
        $caseid = $this->find_case($row);
        $action = clean_param((string) ($row['action'] ?? ''), PARAM_ALPHA);
        if (!$caseid || !get_string_manager()->string_exists('log_' . $action, 'local_quizmakeup')) {
            return null;
        }
        $details = json_decode((string) ($row['details'] ?? ''), true);
        return [
            'caseid' => $caseid, 'userid' => $this->person($row, 'userid'), 'relateduserid' => $this->students[$caseid],
            'action' => $action, 'details' => is_array($details) ? json_encode($details) : null,
            'timecreated' => (int) $this->time($row, 'timecreated'),
        ];
    }

    /**
     * Values of an override, with moved dates. Unknown names are left out.
     *
     * @param mixed $json text of the file
     * @return string|null
     */
    private function get_override(mixed $json): ?string {
        $stored = json_decode((string) $json, true);
        if (!is_array($stored)) {
            return null;
        }
        $values = [];
        foreach (self::OVERRIDE as $name => $istime) {
            if (array_key_exists($name, $stored)) {
                $value = is_numeric($stored[$name]) ? (int) $stored[$name] : null;
                $values[$name] = $value && $istime ? $value + $this->shift : $value;
            }
        }
        if (array_key_exists('password', $stored)) {
            $values['password'] = is_string($stored['password']) ? \core_text::substr($stored['password'], 0, 255) : null;
        }
        return json_encode($values, JSON_THROW_ON_ERROR);
    }

    /**
     * The new id of the request a row belongs to.
     *
     * @param array $row the row of the file
     * @return int 0 when it was left out
     */
    private function find_case(array $row): int {
        return $this->ids['case'][(int) ($row['caseid'] ?? 0)] ?? 0;
    }

    /**
     * The new id of a person.
     *
     * @param array $row the row of the file
     * @param string $column name of the column
     * @return int 0 when the person was not restored
     */
    private function find_user(array $row, string $column): int {
        return ($this->map)('user', (int) ($row[$column] ?? 0));
    }

    /**
     * Who did something. 0 stays 0, which means a rule. Somebody unknown on this site is shown as unknown.
     *
     * @param array $row the row of the file
     * @param string $column name of the column
     * @return int
     */
    private function person(array $row, string $column): int {
        return empty($row[$column]) ? 0 : ($this->find_user($row, $column) ?: life::UNKNOWN);
    }

    /**
     * A moment.
     *
     * @param array $row the row of the file
     * @param string $column name of the column
     * @param bool $moves whether it moves with the dates of the course
     * @return int|null
     */
    private function time(array $row, string $column, bool $moves = false): ?int {
        $time = is_numeric($row[$column] ?? null) ? (int) $row[$column] : null;
        return $time && $moves ? $time + $this->shift : $time;
    }

    /**
     * A cleaned text.
     *
     * @param array $row the row of the file
     * @param string $column name of the column
     * @param int $limit most characters
     * @return string|null null for an empty one
     */
    private function text(array $row, string $column, int $limit): ?string {
        $text = util::clean_text((string) ($row[$column] ?? ''), $limit);
        return $text === '' ? null : $text;
    }
}
