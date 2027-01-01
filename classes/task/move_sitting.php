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
 * Moves the people of a sitting after its time or room has changed.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\task;

use local_quizmakeup\local\access;
use local_quizmakeup\local\cases;
use local_quizmakeup\local\grants;
use local_quizmakeup\local\sittings;
use local_quizmakeup\local\suggestion;

/**
 * Gives everybody who is expected the new time and tells them.
 */
final class move_sitting extends \core\task\adhoc_task {
    /**
     * Queues the work.
     *
     * @param access $access the quiz
     * @param int $sittingid the sitting
     */
    public static function queue(access $access, int $sittingid): void {
        global $USER;
        $task = new self();
        $task->set_component('local_quizmakeup');
        $task->set_custom_data(['cmid' => (int) $access->cm->id, 'sitting' => $sittingid, 'by' => (int) $USER->id]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    #[\Override]
    public function execute() {
        global $DB;
        $data = $this->get_custom_data();
        $access = access::from_cm((int) $data->cmid);
        $sitting = sittings::get($access, (int) $data->sitting);
        $params = ['sittingid' => $sitting->id, 'state' => cases::GRANTED];
        foreach ($DB->get_records('local_quizmakeup_case', $params, 'id') as $case) {
            try {
                $values = suggestion::from_sitting($sitting, suggestion::get_extra($access, (int) $case->userid));
                grants::grant($access, (int) $case->id, $values, null, (int) $data->by);
            } catch (\dml_exception $e) {
                throw $e;
            } catch (\moodle_exception $e) {
                // Somebody who has begun or is over keeps the old time.
                mtrace("case $case->id: " . $e->errorcode);
            }
        }
    }
}
