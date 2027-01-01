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
 * Hook: a request has begun or was decided.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\hook;

use local_quizmakeup\local\access;

/**
 * Sent after a request has changed in a way that counts outside of this plugin.
 *
 * For an exam office system that keeps its own list. The change is already saved. The listener gets no reason of the
 * student: who needs it asks with its own right.
 */
#[\core\attribute\label('A makeup request has begun or was decided')]
#[\core\attribute\tags('local_quizmakeup')]
final class request_changed {
    /**
     * Creates the hook.
     *
     * @param access $access the quiz
     * @param int $caseid id of the request
     * @param int $userid the student
     * @param string $action sent, checked, granted, moved, declined, withdrawn, undone, absent or came
     */
    public function __construct(
        /** @var access the quiz */
        public readonly access $access,
        /** @var int id of the request */
        public readonly int $caseid,
        /** @var int the student */
        public readonly int $userid,
        /** @var string what has happened */
        public readonly string $action
    ) {
    }
}
