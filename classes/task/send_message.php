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
 * Sends one message about a request.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\task;

use local_quizmakeup\local\access;
use local_quizmakeup\local\cases;
use local_quizmakeup\local\messages;

/**
 * Sends a message, if it still is true.
 */
final class send_message extends \core\task\adhoc_task {
    /** @var array type of the message => states of the request in which it is sent */
    private const TYPES = [
        'sent' => cases::OPEN,
    ];

    #[\Override]
    public function execute() {
        global $DB;
        $data = $this->get_custom_data();
        $case = $DB->get_record('local_quizmakeup_case', ['id' => $data->case]);
        // The quiz may be gone, or somebody has decided differently since. Rights are looked up now, not when it was queued.
        if (!$case || !in_array($case->state, self::TYPES[$data->type] ?? [], true)) {
            return;
        }
        $access = access::from_quiz((int) $case->quizid);
        if (!$access->is_on()) {
            return;
        }
        try {
            foreach (messages::get_staff($access, $case) as $user) {
                messages::send($access, $case, 'sent', $user, 'staff');
            }
        } finally {
            \core\cron::setup_user();
        }
    }
}
