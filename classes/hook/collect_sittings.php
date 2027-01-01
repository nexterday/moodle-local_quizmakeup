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
 * Hook: another system can add makeup sittings.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\hook;

use local_quizmakeup\local\access;
use local_quizmakeup\local\sittings;

/**
 * Sent before a date is suggested, so that an exam office system can add its sittings in time.
 */
#[\core\attribute\label('Another system can add makeup sittings of a quiz')]
#[\core\attribute\tags('local_quizmakeup')]
final class collect_sittings {
    /**
     * Creates the hook.
     *
     * @param access $access the quiz
     */
    public function __construct(
        /** @var access the quiz */
        public readonly access $access
    ) {
    }

    /**
     * Adds a sitting. One with the same times and room is not added twice.
     *
     * @param int $timeopen begin
     * @param int $timeclose end
     * @param int $places number of places, 0 for no limit
     * @param string $room room
     */
    public function add_sitting(int $timeopen, int $timeclose, int $places = 0, string $room = ''): void {
        foreach (sittings::get_all((int) $this->access->quiz->id) as $known) {
            if ([(int) $known->timeopen, (int) $known->timeclose, (string) $known->room] === [$timeopen, $timeclose, $room]) {
                return;
            }
        }
        sittings::save($this->access, 0, [
            'timeopen' => $timeopen, 'timeclose' => $timeclose, 'places' => $places, 'room' => $room, 'note' => '',
        ]);
    }
}
