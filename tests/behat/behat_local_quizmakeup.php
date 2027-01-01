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
 * Names of the pages for browser tests.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Names of the pages of this plugin.
 */
class behat_local_quizmakeup extends behat_base {
    /**
     * Address of a page of a quiz. The types are the names of the scripts.
     *
     * @param string $type name of the script, for example "cases"
     * @param string $identifier name of the quiz
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        $cm = $this->get_cm_by_activity_name('quiz', $identifier);
        return new moodle_url('/local/quizmakeup/' . strtolower($type) . '.php', ['id' => $cm->id]);
    }

    /**
     * Address of a page without a quiz.
     *
     * @param string $page "office" for the overview
     * @return moodle_url
     */
    protected function resolve_page_url(string $page): moodle_url {
        return new moodle_url('/local/quizmakeup/' . strtolower($page) . '.php');
    }
}
