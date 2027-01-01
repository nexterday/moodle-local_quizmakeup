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
 * Writes the exception of a person into the quiz.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

use mod_quiz\local\override_manager;
use mod_quiz\quiz_settings;

/**
 * The only place that touches the overrides of a quiz, and only through the override manager of Moodle.
 *
 * Three properties of that manager decide how this class works:
 * - It empties every field that is not mentioned. So the whole row is read and sent back, or extra time and a password
 *   that somebody else has granted would be gone.
 * - It drops a value that equals the setting of the quiz. For somebody in a group with other dates, the date of the group
 *   then applies, not the one that was granted. Such a value is moved by one second.
 * - It compares with the quiz it was made for. That has to be the quiz without the override of any person.
 *
 * It checks no rights. Whoever calls it has done that.
 */
final class override_writer {
    /** @var string[] what an override can hold; duedate came with Moodle 5.3 */
    private const FIELDS = ['timeopen', 'timeclose', 'duedate', 'timelimit', 'attempts', 'password'];

    /** @var int an exception that ends later than this after the others is a moved date, not extra time */
    private const LONGEST_EXTRA = DAYSECS;

    /** @var \stdClass the quiz without any override */
    private readonly \stdClass $quiz;

    /** @var override_manager the manager of Moodle */
    private readonly override_manager $manager;

    /**
     * Prepares the work on a quiz.
     *
     * @param int $quizid the quiz
     */
    public function __construct(int $quizid) {
        // Without a person on purpose: with one, the quiz would already contain the override.
        $settings = quiz_settings::create($quizid);
        $this->quiz = $settings->get_quiz();
        $this->manager = $settings->get_override_manager();
    }

    /**
     * Fields this version of Moodle knows.
     *
     * @return string[]
     */
    private function fields(): array {
        return array_values(array_filter(self::FIELDS, fn(string $field): bool => property_exists($this->quiz, $field)));
    }

    /**
     * The override of a person.
     *
     * @param int $userid the person
     * @return \stdClass|null
     */
    public function get_row(int $userid): ?\stdClass {
        global $DB;
        return $DB->get_record('quiz_overrides', ['quiz' => $this->quiz->id, 'userid' => $userid]) ?: null;
    }

    /**
     * What would apply to a person without an override of their own: the group, else the quiz.
     *
     * The choice between several groups is that of quiz_update_effective_access().
     *
     * @param int $userid the person
     * @return array field => value
     */
    public function get_normal(int $userid): array {
        global $DB;
        $rows = [];
        $groups = groups_get_user_groups($this->quiz->course, $userid)[0] ?? [];
        if ($groups) {
            [$in, $params] = $DB->get_in_or_equal(array_values($groups));
            $select = "groupid $in AND quiz = ?";
            $rows = $DB->get_records_select('quiz_overrides', $select, [...$params, $this->quiz->id], 'id');
        }
        $normal = [];
        foreach ($this->fields() as $field) {
            $values = array_values(array_filter(array_column($rows, $field), fn($value): bool => $value !== null));
            if ($field === 'password') {
                $normal[$field] = (string) ($values[0] ?? $this->quiz->password);
                continue;
            }
            $normal[$field] = (int) match (true) {
                !$values => $this->quiz->$field,
                $field === 'timeopen' => min($values),
                in_array(0, $values) => 0,
                default => max($values),
            };
        }
        return $normal;
    }

    /**
     * What applies to a person at the moment.
     *
     * @param int $userid the person
     * @return array field => value
     */
    public function get_effective(int $userid): array {
        $row = (array) $this->get_row($userid);
        $values = $this->get_normal($userid);
        foreach ($values as $field => $value) {
            if (isset($row[$field])) {
                $values[$field] = $field === 'password' ? (string) $row[$field] : (int) $row[$field];
            }
        }
        return $values;
    }

    /**
     * Seconds the quiz closes later for a person than for the others, as long as it looks like extra time.
     *
     * Plugins for extra time move the closing time too, so that whoever starts last still has the full time. A new date
     * has to keep this.
     *
     * A longer time limit counts as well, because a sitting as long as the normal limit would cut it off.
     *
     * @param int $userid the person
     * @param array|null $before the override before the first new date, if there has been one; else the present one is used
     * @return int
     */
    public function get_extra_window(int $userid, ?array $before = null): int {
        $row = $before ?? (array) $this->get_row($userid);
        $normal = $this->get_normal($userid);
        $limit = $this->get_effective($userid)['timelimit'];
        $longer = $limit && $normal['timelimit'] ? max(0, $limit - $normal['timelimit']) : 0;
        $later = !empty($row['timeclose']) && $normal['timeclose'] ? (int) $row['timeclose'] - $normal['timeclose'] : 0;
        return max($later <= self::LONGEST_EXTRA ? $later : 0, min($longer, self::LONGEST_EXTRA));
    }

    /**
     * Writes new values for a person. Everything that is not mentioned stays as it is for this person.
     *
     * @param int $userid the person
     * @param array $changes field => value
     * @return array overrideid, before (the values of the row before, null when there was none), set (what was written)
     */
    public function write(int $userid, array $changes): array {
        $changes = array_intersect_key($changes, array_flip($this->fields()));
        return util::locked("override-{$this->quiz->id}-$userid", function () use ($userid, $changes) {
            $row = $this->get_row($userid);
            $effective = $this->get_effective($userid);
            $changes += $this->move_due_date($effective, $changes);
            $id = $this->save($userid, $row, $changes, array_merge($effective, $changes));
            $after = (array) $this->get_row($userid);
            return [
                'overrideid' => $id,
                'before' => $row ? array_intersect_key((array) $row, array_flip($this->fields())) : null,
                'set' => array_intersect_key($after, $changes),
            ];
        });
    }

    /**
     * Takes back what write() has written. What somebody else has changed since stays.
     *
     * @param int $userid the person
     * @param array|null $before "before" of write()
     * @param array $set "set" of write()
     * @return bool false when something was left alone because it had been changed meanwhile
     */
    public function undo(int $userid, ?array $before, array $set): bool {
        return util::locked("override-{$this->quiz->id}-$userid", function () use ($userid, $before, $set) {
            $row = $this->get_row($userid);
            if (!$row) {
                return false;
            }
            $changes = [];
            foreach (array_intersect_key($set, array_flip($this->fields())) as $field => $value) {
                if ((string) $row->$field === (string) $value) {
                    $changes[$field] = $before[$field] ?? null;
                }
            }
            $left = array_filter(array_merge(
                array_intersect_key((array) $row, array_flip($this->fields())),
                $changes
            ), fn($value): bool => $value !== null);
            if (!$left && empty($row->reason)) {
                $this->manager->delete_overrides([$row]);
                // Deleting does not correct a running attempt by itself.
                quiz_update_open_attempts(['quizid' => $this->quiz->id, 'userid' => $userid]);
            } else if ($changes) {
                $wanted = array_merge($this->get_effective($userid), $changes);
                foreach ($this->get_normal($userid) as $field => $value) {
                    $wanted[$field] ??= $value;
                }
                $this->save($userid, $row, $changes, $wanted);
            }
            return count($changes) === count($set);
        });
    }

    /**
     * Keeps the due date in step with a new closing date, else the work would count as late at once.
     *
     * @param array $effective what applies now
     * @param array $changes what is going to change
     * @return array the due date, or nothing
     */
    private function move_due_date(array $effective, array $changes): array {
        if (empty($effective['duedate']) || empty($changes['timeclose'])) {
            return [];
        }
        $distance = max(0, $effective['timeclose'] - $effective['duedate']);
        $due = $changes['timeclose'] - ($effective['timeclose'] ? $distance : 0);
        $open = $changes['timeopen'] ?? $effective['timeopen'];
        return ['duedate' => $due > $open ? $due : $changes['timeclose']];
    }

    /**
     * Sends the whole row to the manager of Moodle and makes sure that the result is what was asked for.
     *
     * @param int $userid the person
     * @param \stdClass|null $row the present row
     * @param array $changes field => value, null for "as for the others"
     * @param array $wanted what has to apply afterwards
     * @return int id of the override
     */
    private function save(int $userid, ?\stdClass $row, array $changes, array $wanted): int {
        global $DB;
        $normal = $this->get_normal($userid);
        $data = [];
        foreach ($this->fields() as $field) {
            $value = array_key_exists($field, $changes) ? $changes[$field] : ($row->$field ?? null);
            $data[$field] = $value === null ? null : $this->keep($field, $value, $normal[$field]);
        }
        $data += ['quiz' => $this->quiz->id, 'userid' => $userid];
        if ($row) {
            $data['id'] = $row->id;
            if (!empty($row->reason)) {
                // From 5.3 a row may consist of its reason alone, but only if the reason is mentioned.
                $data += ['reason' => $row->reason, 'reasonformat' => $row->reasonformat];
            }
        }
        $transaction = $DB->start_delegated_transaction();
        try {
            $id = $this->manager->save_override($data);
            $this->check($this->get_effective($userid), $wanted);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            if ($transaction->is_disposed()) {
                throw $e;
            }
            $transaction->rollback($e);
        }
        return $id;
    }

    /**
     * Stops when the quiz would not do what was granted.
     *
     * @param array $after what applies now
     * @param array $wanted what has to apply
     */
    private function check(array $after, array $wanted): void {
        foreach ($wanted as $field => $value) {
            $isexact = $field === 'attempts' || $field === 'password';
            $same = $isexact ? (string) $after[$field] === (string) $value : abs($after[$field] - (int) $value) <= 1;
            if (!$same) {
                throw new \coding_exception("The override of the quiz does not have the wanted value: $field");
            }
        }
    }

    /**
     * A value in the form in which the manager of Moodle really stores it.
     *
     * @param string $field the field
     * @param int|string $value the wanted value
     * @param int|string $normal what would apply without it
     * @return int|string
     */
    private function keep(string $field, int|string $value, int|string $normal): int|string {
        // Asking the manager instead of repeating its rules: before 5.3 it drops a zero as well.
        $kept = $this->manager->parse_formdata([$field => $value])[$field];
        if ($kept !== null || (string) $value === (string) $normal) {
            return $value;
        }
        if ($value && in_array($field, ['timeclose', 'duedate', 'timelimit'])) {
            return $value + 1;
        }
        if ($value && $field === 'timeopen') {
            return $value - 1;
        }
        throw new \moodle_exception('error_groupoverride', 'local_quizmakeup');
    }
}
