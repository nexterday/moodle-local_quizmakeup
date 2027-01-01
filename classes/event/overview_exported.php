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
 * Event: the overview was downloaded.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\event;

/**
 * Somebody has downloaded requests of a category or the site.
 */
final class overview_exported extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
    }

    #[\Override]
    public static function get_name() {
        return get_string('event_overview_exported', 'local_quizmakeup');
    }

    #[\Override]
    public function get_description() {
        $number = (int) $this->other['number'];
        return "The user with id '$this->userid' downloaded $number makeup requests.";
    }

    #[\Override]
    public function get_url() {
        $category = $this->contextlevel === CONTEXT_COURSECAT ? $this->contextinstanceid : 0;
        return new \moodle_url('/local/quizmakeup/office.php', ['category' => $category]);
    }
}
