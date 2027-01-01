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
 * One request: the case card with the decision.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_quizmakeup\form\date_form;
use local_quizmakeup\local\case_list;
use local_quizmakeup\local\cases;
use local_quizmakeup\local\clashes;
use local_quizmakeup\local\desk;
use local_quizmakeup\local\eligibility;
use local_quizmakeup\local\grants;
use local_quizmakeup\local\override_writer;
use local_quizmakeup\local\page;
use local_quizmakeup\local\sittings;
use local_quizmakeup\local\suggestion;
use local_quizmakeup\output\case_card;
use local_quizmakeup\output\staff_nav;

$id = required_param('id', PARAM_INT);
$caseid = required_param('case', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'quiz');
require_login($course, false, $cm);

$access = page::open('case', $id, 'case_title', ['case' => $caseid]);
$access->require_staff();
$case = cases::get($access, $caseid);
$userid = (int) $case->userid;
$access->require_person($userid);
$list = new case_list($access);
$url = page::url('case', $id, ['case' => $caseid]);

$desk = new desk($access);
$next = function (string $message) use ($list, $id, $caseid): never {
    $follow = $list->get_next($caseid);
    $to = $follow ? page::url('case', $id, ['case' => $follow]) : page::url('cases', $id);
    redirect($to, get_string($message, 'local_quizmakeup'), null, \core\output\notification::NOTIFY_SUCCESS);
};
if ($action !== '') {
    require_sesskey();
    $input = ['answer' => optional_param('answer', null, PARAM_RAW_TRIMMED)];
    foreach (['timeopen', 'timeclose', 'attempts', 'sittingid'] as $name) {
        $input[$name] = optional_param($name, null, PARAM_INT);
    }
    try {
        $message = $desk->act($case, $action, required_param('revision', PARAM_INT), $input);
    } catch (required_capability_exception $e) {
        throw $e;
    } catch (moodle_exception $e) {
        redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    if (!in_array($action, ['undo', 'docseen', 'docagain'], true)) {
        $next($message);
    }
    $type = $message !== 'done_undone_partly' ? 'NOTIFY_SUCCESS' : 'NOTIFY_WARNING';
    redirect($url, get_string($message, 'local_quizmakeup'), null, constant("\\core\\output\\notification::$type"));
}

$form = null;
$unfold = false;
if ($desk->get_right($case) === 'decide' && in_array($case->state, grants::grantable($access), true) && $access->can('decide')) {
    $custom = ['access' => $access, 'kind' => $case->kind];
    $form = new date_form($url->out(false), $custom, 'post', '', ['class' => 'quizmakeup-form']);
    $times = (new override_writer((int) $access->quiz->id))->get_effective($userid);
    $start = $case->state === cases::GRANTED ? [] : suggestion::get($access, $case);
    $start = array_filter($start, fn($value): bool => $value !== null) + $times;
    // An own date begins with what is suggested. The sittings are in the list above it.
    $form->set_data(['id' => $id, 'case' => $caseid, 'revision' => $case->revision, 'sittingid' => 0] + $start);
    $unfold = $form->is_submitted();
    if ($data = $form->get_data()) {
        $values = array_intersect_key((array) $data, array_flip(['timeopen', 'timeclose', 'timelimit', 'attempts']));
        // Only what differs from now is granted. The rest stays with the quiz, the group or the extra time.
        $values = array_filter($values, fn($value, $name): bool => str_starts_with($name, 'timeo')
            || $name === 'timeclose' || $value != $times[$name], ARRAY_FILTER_USE_BOTH);
        $values['sittingid'] = ($data->sittingid ?? 0) ?: null;
        if ($values['sittingid']) {
            $sitting = sittings::get($access, $values['sittingid']);
            $values = suggestion::from_sitting($sitting, suggestion::get_extra($access, $userid)) + $values;
        }
        $clashes = $case->kind === eligibility::LATER ? []
            : (new clashes($userid, (int) $access->quiz->id))->get_texts($values['timeopen'], $values['timeclose']);
        $ack = $values['timeclose'] . '-' . ($values['timeopen'] ?? 0);
        if ($clashes && $data->ack !== $ack) {
            $form->set_ack($ack);
            $text = get_string('clash_again', 'local_quizmakeup', implode(' ', $clashes));
            \core\notification::warning(s($text));
        } else {
            try {
                grants::grant($access, $caseid, $values, (int) $data->revision);
            } catch (moodle_exception $e) {
                redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
            }
            $next('done_granted');
        }
    }
}

echo $OUTPUT->header();
echo $OUTPUT->render(new staff_nav($access, 'cases'));
echo $OUTPUT->render(new case_card($access, $case, (string) $form?->render(), $unfold));
echo $OUTPUT->footer();
