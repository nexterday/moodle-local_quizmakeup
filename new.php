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
 * Staff open a case for a student.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_quizmakeup\form\new_form;
use local_quizmakeup\local\cases;
use local_quizmakeup\local\eligibility;
use local_quizmakeup\local\messages;
use local_quizmakeup\local\override_writer;
use local_quizmakeup\local\page;
use local_quizmakeup\output\staff_nav;

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'quiz');
require_login($course, false, $cm);

$access = page::open('new', $id, 'nav_new');
$access->require_staff();
$url = page::url('new', $id);
$students = $access->get_students();
$form = new new_form($url->out(false), [
    'students' => $students, 'freetext' => $access->settings()->is_on('freetext'),
], 'post', '', ['class' => 'quizmakeup-form']);
$form->set_data(['id' => $id]);
if ($form->is_cancelled()) {
    redirect(page::url('cases', $id));
}
if ($data = $form->get_data()) {
    // The list holds only people of the own groups, so a changed id ends here.
    isset($students[$data->userid]) || throw new moodle_exception('error_othergroup', 'local_quizmakeup', $url);
    $kind = eligibility::kind_now((new override_writer((int) $access->quiz->id))->get_effective((int) $data->userid));
    $values = ['reason' => $data->reason, 'reasontext' => $data->reasontext ?? ''];
    try {
        $case = cases::open($access, (int) $data->userid, $kind, $values, (int) $USER->id);
    } catch (moodle_exception $e) {
        redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    if ($access->settings()->is_on('twosteps')) {
        messages::queue('sent', $case);
    }
    redirect(page::url('case', $id, ['case' => $case->id]));
}
echo $OUTPUT->header();
echo $OUTPUT->render(new staff_nav($access, 'new'));
echo $OUTPUT->render_from_template('local_quizmakeup/simple', [
    'title' => get_string('nav_new', 'local_quizmakeup'), 'text' => get_string('new_intro', 'local_quizmakeup'),
    'form' => $students ? $form->render() : '', 'empty' => $students ? '' : get_string('empty_students', 'local_quizmakeup'),
]);
echo $OUTPUT->footer();
