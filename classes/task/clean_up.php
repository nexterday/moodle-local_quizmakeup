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
 * Task: deletion after the time the site has set.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\task;

/**
 * Deletes documents, reasons and old requests. Runs also while the plugin is switched off.
 */
final class clean_up extends \core\task\scheduled_task {
    #[\Override]
    public function get_name() {
        return get_string('task_clean_up', 'local_quizmakeup');
    }

    #[\Override]
    public function execute() {
        [$documents, $reasons, $cases] = \local_quizmakeup\local\retention::run();
        mtrace("deleted: documents of $documents requests, reasons of $reasons, $cases requests");
    }
}
