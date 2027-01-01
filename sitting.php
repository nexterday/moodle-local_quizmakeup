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
 * The list of one sitting: who is expected, who came.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_quizmakeup\local\attendance;
use local_quizmakeup\local\page;
use local_quizmakeup\local\sittings;
use local_quizmakeup\local\suggestion;
use local_quizmakeup\local\util;
use local_quizmakeup\output\staff_nav;

$id = required_param('id', PARAM_INT);
$sittingid = required_param('sitting', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'quiz');
require_login($course, false, $cm);

$access = page::open('sitting', $id, 'sitting', ['sitting' => $sittingid]);
$access->require('attendance');
$sitting = sittings::get($access, $sittingid);
$url = page::url('sitting', $id, ['sitting' => $sittingid]);

if (optional_param('save', 0, PARAM_BOOL)) {
    require_sesskey();
    $marks = array_filter(optional_param_array('came', [], PARAM_ALPHANUM), fn(string $mark): bool => $mark !== '');
    try {
        [$saved, $failed] = attendance::save($access, $sitting, array_map('intval', $marks));
    } catch (moodle_exception $e) {
        redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    $text = get_string('attendance_saved', 'local_quizmakeup', $saved);
    $text .= $failed ? ' ' . get_string('attendance_failed', 'local_quizmakeup', $failed) : '';
    $type = $failed ? \core\output\notification::NOTIFY_WARNING : \core\output\notification::NOTIFY_SUCCESS;
    redirect($url, $text, null, $type);
}

$hasbegun = $sitting->timeopen <= util::now();
$rows = [];
foreach (attendance::get_list($access, $sittingid) as $seat) {
    $extra = suggestion::get_extra($access, (int) $seat->userid);
    $mark = $seat->came ?? ($seat->begun ? '1' : '');
    $rows[] = [
        'seat' => $seat->id, 'name' => fullname($seat), 'extra' => $extra ? format_time($extra) : '',
        'begun' => $seat->begun ? userdate($seat->begun, get_string('strftimetime', 'langconfig')) : '',
        'options' => array_map(fn(string $value, string $key): array => [
            'value' => $value, 'label' => get_string($key, 'local_quizmakeup'), 'selected' => $value === (string) $mark,
        ], ['', '1', '0'], ['came_open', 'came_yes', 'came_no']),
    ];
}
$empty = $sitting->taken ? 'empty_sittinggroup' : 'empty_sitting';
echo $OUTPUT->header();
echo $OUTPUT->render(new staff_nav($access, 'sittings'));
echo $OUTPUT->render_from_template('local_quizmakeup/sitting', [
    'date' => util::range((int) $sitting->timeopen, (int) $sitting->timeclose), 'room' => (string) $sitting->room,
    'note' => (string) $sitting->note, 'rows' => $rows, 'hasrows' => (bool) $rows, 'hasbegun' => $hasbegun,
    'empty' => get_string($empty, 'local_quizmakeup'), 'action' => page::url('sitting', $id)->out(false),
    'id' => $id, 'sitting' => $sittingid, 'sesskey' => sesskey(),
]);
echo $OUTPUT->footer();
