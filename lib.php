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
    $manages = has_all_capabilities(['local/quizmakeup:managesittings', 'mod/quiz:manageoverrides'], $context);
    $page = match (true) {
        has_any_capability(['local/quizmakeup:decide', 'local/quizmakeup:checkreason'], $context) => 'cases',
        $manages => 'setup',
        has_capability('local/quizmakeup:attendance', $context) => 'sittings',
        default => null,
    };
    if ($page) {
        $url = new moodle_url("/local/quizmakeup/$page.php", ['id' => $cm->id]);
        $node->add(get_string('requests', 'local_quizmakeup'), $url, navigation_node::TYPE_SETTING, null, 'local_quizmakeup');
    }
}

/**
 * Adds the overview to the menu of a category.
 *
 * @param navigation_node $node the menu
 * @param context_coursecat $context the category
 */
function local_quizmakeup_extend_navigation_category_settings(navigation_node $node, context_coursecat $context) {
    if (get_config('local_quizmakeup', 'enabled') && has_capability(\local_quizmakeup\local\overview::RIGHT, $context)) {
        $url = new moodle_url('/local/quizmakeup/office.php', ['category' => $context->instanceid]);
        $node->add(get_string('office', 'local_quizmakeup'), $url, navigation_node::TYPE_SETTING, null, 'local_quizmakeup');
    }
}

/**
 * Sends a document of a request.
 *
 * @param stdClass $course the course
 * @param cm_info|stdClass|null $cm the quiz
 * @param context $context context of the file
 * @param string $filearea file area
 * @param array $args request and file name
 * @param bool $forcedownload not used, documents are always downloaded
 * @param array $options not used
 * @return bool false when the file is not found or not allowed
 */
function local_quizmakeup_pluginfile($course, $cm, $context, string $filearea, array $args, bool $forcedownload, array $options) {
    $isours = $context->contextlevel === CONTEXT_MODULE && $cm && $cm->modname === 'quiz';
    if (!$isours || $filearea !== \local_quizmakeup\local\documents::AREA) {
        return false;
    }
    require_login($course, false, $cm);
    return \local_quizmakeup\local\documents::send($cm, $args);
}
