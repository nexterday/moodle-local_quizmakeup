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
 * Base of the events about a request.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\event;

use local_quizmakeup\local\access;

/**
 * Something has happened to a request. The reason of the student is never part of an event.
 */
abstract class case_event extends \core\event\base {
    /** @var string crud of the event */
    protected const CRUD = 'u';

    /** @var string what was done, in English for the log */
    protected const DONE = '';

    /**
     * Creates the event.
     *
     * @param access $access the quiz
     * @param \stdClass $case the request
     * @param int $by who did it, 0 for a rule or a task
     * @return static
     */
    public static function from_case(access $access, \stdClass $case, int $by): static {
        return static::create([
            'context' => $access->context(), 'objectid' => $case->id, 'userid' => $by, 'relateduserid' => $case->userid,
            'other' => ['quizid' => (int) $case->quizid, 'automatic' => $by === 0],
        ]);
    }

    #[\Override]
    protected function init() {
        $this->data['crud'] = static::CRUD;
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'local_quizmakeup_case';
    }

    #[\Override]
    public static function get_name() {
        return get_string('event_' . substr(strrchr(static::class, '\\'), 1), 'local_quizmakeup');
    }

    #[\Override]
    public function get_description() {
        $who = $this->userid ? "The user with id '$this->userid'" : 'The plugin';
        return "$who " . static::DONE . " the makeup request with id '$this->objectid' of the user with id " .
            "'$this->relateduserid' in the quiz with course module id '$this->contextinstanceid'.";
    }

    #[\Override]
    public function get_url() {
        return new \moodle_url('/local/quizmakeup/case.php', ['id' => $this->contextinstanceid, 'case' => $this->objectid]);
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'local_quizmakeup_case', 'restore' => 'local_quizmakeup_case'];
    }

    #[\Override]
    public static function get_other_mapping() {
        return ['quizid' => ['db' => 'quiz', 'restore' => 'quiz'], 'automatic' => self::NOT_MAPPED];
    }
}
