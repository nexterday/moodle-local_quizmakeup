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
 * Grants or takes back a date for many people.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\task;

use local_quizmakeup\local\access;
use local_quizmakeup\local\bulk;
use local_quizmakeup\local\grants;
use local_quizmakeup\local\messages;

/**
 * Works through a list of people. Stopped in the middle, it goes on where it was.
 */
final class grant_many extends \core\task\adhoc_task {
    /**
     * Queues the work.
     *
     * @param access $access the quiz
     * @param string $batch name of the group of grants
     * @param array $data userids, values and reason; empty to take the group back
     */
    public static function queue(access $access, string $batch, array $data = []): void {
        global $USER;
        $task = new self();
        $task->set_component('local_quizmakeup');
        $task->set_custom_data($data + [
            'cmid' => (int) $access->cm->id, 'batch' => $batch, 'by' => (int) $USER->id, 'undo' => !$data,
        ]);
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Whether the work on a group of grants is still going on.
     *
     * @param string $batch name of the group of grants
     * @return bool
     */
    public static function is_running(string $batch): bool {
        $tasks = \core\task\manager::get_adhoc_tasks(self::class);
        return (bool) array_filter($tasks, fn(self $task): bool => $task->get_custom_data()->batch === $batch);
    }

    #[\Override]
    public function execute() {
        $data = $this->get_custom_data();
        $by = (int) $data->by;
        \core\cron::setup_user(\core_user::get_user($by, '*', MUST_EXIST));
        try {
            $access = access::from_cm((int) $data->cmid);
            // Somebody may have lost the right since the task was queued.
            $access->require('decide');
            if ($access->settings()->is_on('twosteps')) {
                $access->require('checkreason');
            }
            [$done, $failed] = $data->undo ? $this->undo($access, $data->batch) : $this->grant($access, $data);
            mtrace("{$done} done, {$failed} not possible");
            messages::send_batch($access, $data->batch, $done, $failed, $by, (bool) $data->undo);
        } catch (\required_capability_exception $e) {
            // Trying again would not help.
            mtrace('stopped: ' . $e->getMessage());
        } finally {
            \core\cron::setup_user();
        }
    }

    /**
     * Grants the date to everybody in the list.
     *
     * @param access $access the quiz
     * @param \stdClass $data custom data of the task
     * @return int[] number done, number not possible
     */
    private function grant(access $access, \stdClass $data): array {
        $count = [0, 0];
        foreach ($data->userids as $userid) {
            $work = function () use ($access, $data, $userid): void {
                $access->require_person((int) $userid);
                bulk::grant_one($access, (int) $userid, (array) $data->values, $data->reason, (int) $data->by, $data->batch);
            };
            $count[$this->try_one((int) $userid, $work) ? 0 : 1]++;
        }
        return $count;
    }

    /**
     * Takes back what is left of a group of grants.
     *
     * @param access $access the quiz
     * @param string $batch name of the group of grants
     * @return int[] number done, number not possible
     */
    private function undo(access $access, string $batch): array {
        $count = [0, 0];
        foreach (bulk::get_batch($access, $batch) as $grant) {
            if (!$grant->timeundone) {
                $done = $this->try_one((int) $grant->userid, fn() => grants::undo($access, (int) $grant->caseid, null, $batch));
                $count[$done ? 0 : 1]++;
            }
        }
        return $count;
    }

    /**
     * One person for whom it is not possible does not stop the others.
     *
     * @param int $userid the student
     * @param callable $work what to do
     * @return bool
     */
    private function try_one(int $userid, callable $work): bool {
        try {
            $work();
            return true;
        } catch (\dml_exception $e) {
            // The database is in trouble: stop, and let cron try again later.
            throw $e;
        } catch (\moodle_exception $e) {
            mtrace("user $userid: " . $e->errorcode);
            return false;
        }
    }
}
