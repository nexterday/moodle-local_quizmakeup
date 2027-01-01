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
 * Makeup sittings of a quiz.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_quizmakeup\form\sitting_form;
use local_quizmakeup\local\page;
use local_quizmakeup\local\sittings;
use local_quizmakeup\local\util;
use local_quizmakeup\output\staff_nav;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$sittingid = optional_param('sitting', 0, PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'quiz');
require_login($course, false, $cm);

$access = page::open('sittings', $id, 'nav_sittings');
$manages = $access->can('managesittings');
$access->require($manages ? 'managesittings' : 'attendance');
$url = page::url('sittings', $id);
$sitting = $sittingid ? sittings::get($access, $sittingid) : null;

if ($action !== '') {
    // Whoever only notes who came cannot change a sitting.
    $access->require('managesittings');
}

if ($action === 'delete' && $sitting) {
    require_sesskey();
    try {
        sittings::delete($access, $sittingid);
    } catch (moodle_exception $e) {
        redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($url, get_string('sitting_deleted', 'local_quizmakeup'), null, \core\output\notification::NOTIFY_SUCCESS);
}
$data = [
    'title' => get_string('nav_sittings', 'local_quizmakeup'), 'text' => get_string('sittings_intro', 'local_quizmakeup'),
];
if ($action === 'edit') {
    $form = new sitting_form($url->out(false) . '&action=edit', ['taken' => $sitting->taken ?? 0]);
    $length = max(HOURSECS, min(DAYSECS, $access->quiz->timeclose - $access->quiz->timeopen));
    $start = usergetmidnight(util::now()) + 7 * DAYSECS + 9 * HOURSECS;
    $form->set_data((array) $sitting + ['timeopen' => $start, 'timeclose' => $start + $length, 'places' => 0]);
    $form->set_data(['id' => $id, 'sitting' => $sittingid]);
    if ($form->is_cancelled()) {
        redirect($url);
    }
    if ($sent = $form->get_data()) {
        sittings::save($access, $sittingid, (array) $sent);
        $text = ($sitting->taken ?? 0) ? get_string('sitting_moved', 'local_quizmakeup') : get_string('changessaved');
        redirect($url, $text, null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $data = ['form' => $form->render()] + $data;
    $data['text'] = ($sitting->taken ?? 0) ? get_string('sitting_taken', 'local_quizmakeup', $sitting->taken) : '';
    $template = 'simple';
} else {
    $rows = [];
    foreach (sittings::get_all((int) $access->quiz->id) as $row) {
        $params = ['sitting' => $row->id];
        $rows[] = [
            'date' => util::range((int) $row->timeopen, (int) $row->timeclose), 'room' => (string) $row->room,
            'note' => (string) $row->note, 'over' => $row->timeclose <= util::now(),
            'places' => $row->places ? "$row->taken / $row->places" : (string) $row->taken,
            'list' => $access->can('attendance') ? page::url('sitting', $id, $params)->out(false) : '',
            'edit' => $manages ? page::url('sittings', $id, $params + ['action' => 'edit'])->out(false) : '',
            'delete' => $row->taken || !$manages ? '' : page::url('sittings', $id)->out(false), 'sitting' => $row->id,
        ];
    }
    $data += [
        'rows' => $rows, 'hasrows' => (bool) $rows, 'id' => $id, 'sesskey' => sesskey(),
        'new' => $manages ? page::url('sittings', $id, ['action' => 'edit'])->out(false) : '',
        'empty' => $rows || $manages ? '' : get_string('empty_sittings', 'local_quizmakeup'),
    ];
    $template = 'sittings';
}
echo $OUTPUT->header();
echo $OUTPUT->render(new staff_nav($access, 'sittings'));
echo $OUTPUT->render_from_template('local_quizmakeup/' . $template, $data);
echo $OUTPUT->footer();
