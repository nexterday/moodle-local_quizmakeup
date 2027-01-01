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
 * Functions Moodle calls by their name.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds the makeup requests to the navigation of a quiz, for staff.
 *
 * @param settings_navigation $settings the navigation
 * @param context|null $context context of the page
 */
function local_quizmakeup_extend_settings_navigation(settings_navigation $settings, ?context $context) {
    global $PAGE;
    if (!$context || $context->contextlevel !== CONTEXT_MODULE || !get_config('local_quizmakeup', 'enabled')) {
        return;
    }
    $cm = $PAGE->cm;
    $node = $settings->find('modulesettings', navigation_node::TYPE_SETTING);
    // Runs on every page of a quiz, also during an attempt: no query here.
    if (!$cm || $cm->modname !== 'quiz' || !$node) {
        return;
    }
    $works = has_any_capability(['local/quizmakeup:decide', 'local/quizmakeup:checkreason'], $context);
    if ($works || has_all_capabilities(['local/quizmakeup:managesittings', 'mod/quiz:manageoverrides'], $context)) {
        $url = new moodle_url('/local/quizmakeup/' . ($works ? 'cases' : 'setup') . '.php', ['id' => $cm->id]);
        $node->add(get_string('requests', 'local_quizmakeup'), $url, navigation_node::TYPE_SETTING, null, 'local_quizmakeup');
    }
}
