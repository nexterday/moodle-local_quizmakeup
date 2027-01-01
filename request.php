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
 * A student asks for a new date, and sees what has become of it.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_quizmakeup\form\document_form;
use local_quizmakeup\form\request_form;
use local_quizmakeup\local\cases;
use local_quizmakeup\local\documents;
use local_quizmakeup\local\eligibility;
use local_quizmakeup\local\messages;
use local_quizmakeup\local\page;
use local_quizmakeup\local\rules;
use local_quizmakeup\local\settings;
use local_quizmakeup\local\util;
use local_quizmakeup\output\request_state;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'quiz');
require_login($course, false, $cm);

$access = page::open('request', $id, 'request_title');
$userid = (int) $USER->id;
// The page shows only what belongs to the present person, so no other id is ever read from the address.
if (isguestuser() || !$access->can_request($userid)) {
    throw new required_capability_exception($access->context(), 'local/quizmakeup:request', 'nopermissions', '');
}
$cases = cases::of_person((int) $access->quiz->id, $userid);
$isopen = $cases && in_array($cases[0]->state, cases::OPEN, true);
$possible = eligibility::for_student($access, $userid);
if (!$access->is_on() || (!$cases && $possible->why === 'why_off')) {
    throw new moodle_exception('why_off', 'local_quizmakeup', $cm->url);
}
$url = page::url('request', $id);

if ($action === 'withdraw' && $isopen) {
    if (optional_param('confirm', 0, PARAM_BOOL)) {
        require_sesskey();
        cases::withdraw($access, (int) $cases[0]->id);
        redirect($url, get_string('request_withdrawn', 'local_quizmakeup'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $yes = page::url('request', $id, ['action' => 'withdraw', 'confirm' => 1, 'sesskey' => sesskey()]);
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(get_string('request_withdraw_sure', 'local_quizmakeup'), new single_button(
        $yes,
        get_string('request_withdraw', 'local_quizmakeup'),
        'post',
        single_button::BUTTON_DANGER
    ), $url);
    echo $OUTPUT->footer();
    die();
}

$form = null;
if (!$isopen && $possible->kind && (!$cases || $action === 'new')) {
    $form = new request_form($url->out(false) . '&action=new', [
        'possible' => $possible, 'freetext' => $access->settings()->is_on('freetext'), 'access' => $access,
        'upload' => $access->settings()->get('documents') === settings::DOC_UPLOAD,
    ], 'post', '', ['class' => 'quizmakeup-form']);
    $form->set_data(['id' => $id]);
    if ($form->is_cancelled()) {
        redirect($cases ? $url : $cm->url);
    }
    if ($data = $form->get_data()) {
        $values = array_intersect_key((array) $data, array_flip(['reason', 'reasontext', 'wanted']));
        $case = cases::open($access, $userid, $possible->kind, $values);
        $draftid = (int) ($data->document ?? 0);
        if ($draftid && file_get_draft_area_info($draftid)['filecount']) {
            documents::save($access, $case, $draftid);
        }
        $isgranted = (bool) rules::apply($access, (int) $case->id);
        if (!$isgranted) {
            messages::queue('sent', $case);
        }
        $text = get_string($isgranted ? 'request_granted' : 'request_sent', 'local_quizmakeup');
        redirect($url, $text, null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

// The document can follow later, or be replaced as long as nobody has decided.
$upload = null;
if (!$form && $cases && documents::can_upload($access, $cases[0])) {
    $upload = new document_form($url->out(false) . '&action=document', ['access' => $access]);
    $draftid = file_get_submitted_draft_itemid('document');
    $options = documents::get_options($access);
    file_prepare_draft_area(
        $draftid,
        $access->context()->id,
        'local_quizmakeup',
        documents::AREA,
        $cases[0]->id,
        $options
    );
    $upload->set_data(['id' => $id, 'document' => $draftid]);
    if ($data = $upload->get_data()) {
        documents::save($access, $cases[0], (int) $data->document);
        redirect($url, get_string('document_saved', 'local_quizmakeup'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

$instructions = (string) $access->settings()->get('instructions');
$data = [
    'title' => get_string($possible->kind === eligibility::LATER ? 'request_later' : 'request_title', 'local_quizmakeup'),
    'kind' => $possible->kind ? get_string('kind_' . $possible->kind, 'local_quizmakeup', [
        'date' => util::range($possible->times['timeopen'], $possible->times['timeclose']),
    ]) : '',
    'until' => $possible->kind ? util::date($possible->until) : '',
    'instructions' => $instructions === '' ? '' : format_text($instructions, FORMAT_MOODLE, ['context' => $access->context()]),
    'form' => $form?->render(),
    'upload' => $upload?->render(),
    'why' => $cases || $possible->kind ? '' : get_string($possible->why, 'local_quizmakeup'),
    'again' => !$form && !$isopen && $possible->kind ? page::url('request', $id, ['action' => 'new'])->out(false) : '',
    'withdraw' => $isopen ? page::url('request', $id, ['action' => 'withdraw'])->out(false) : '',
    'quizurl' => $cm->url->out(false),
];
echo $OUTPUT->header();
if ($cases) {
    $data['state'] = $OUTPUT->render(new request_state($access, $cases));
}
echo $OUTPUT->render_from_template('local_quizmakeup/request', $data);
echo $OUTPUT->footer();
