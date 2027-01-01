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
 * The same new date for many people at once.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_quizmakeup\form\bulk_form;
use local_quizmakeup\local\bulk;
use local_quizmakeup\local\page;
use local_quizmakeup\local\reasons;
use local_quizmakeup\local\suggestion;
use local_quizmakeup\local\util;
use local_quizmakeup\local\warnings;
use local_quizmakeup\output\staff_nav;
use local_quizmakeup\task\grant_many;

$id = required_param('id', PARAM_INT);
$batch = optional_param('batch', '', PARAM_ALPHANUM);
$action = optional_param('action', '', PARAM_ALPHA);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'quiz');
require_login($course, false, $cm);

$access = page::open('bulk', $id, 'nav_bulk');
$access->require('decide');
if ($access->settings()->is_on('twosteps')) {
    $access->require('checkreason');
}
$url = page::url('bulk', $id);
$students = $access->get_students();
core_php_time_limit::raise(120);

if ($action === 'confirm') {
    require_sesskey();
    $userids = array_map('intval', explode(',', required_param('userids', PARAM_SEQUENCE)));
    // Only people of the own list, whatever was sent.
    $userids = array_values(array_intersect(array_slice($userids, 0, bulk::MOST), array_keys($students)));
    $reason = required_param('reason', PARAM_RAW);
    if (!$userids || !isset(reasons::choices()[$reason])) {
        throw new moodle_exception('error_bulk', 'local_quizmakeup', $url);
    }
    $batch = random_string(20);
    grant_many::queue($access, $batch, ['userids' => $userids, 'reason' => $reason, 'values' => [
        'timeopen' => required_param('timeopen', PARAM_INT), 'timeclose' => required_param('timeclose', PARAM_INT),
        'sittingid' => optional_param('sittingid', 0, PARAM_INT),
    ]]);
    redirect(page::url('bulk', $id, ['batch' => $batch]));
}
if ($action === 'undo' && $batch !== '') {
    require_sesskey();
    grant_many::queue($access, $batch);
    redirect(page::url('bulk', $id, ['batch' => $batch]));
}

$template = 'simple';
$data = ['title' => get_string('nav_bulk', 'local_quizmakeup')];
if ($batch !== '') {
    $template = 'bulk_result';
    $grants = bulk::get_batch($access, $batch);
    $isrunning = grant_many::is_running($batch);
    $open = array_filter($grants, fn(stdClass $grant): bool => !$grant->timeundone);
    $data += [
        'running' => $isrunning, 'none' => !$isrunning && !$grants, 'id' => $id, 'batch' => $batch, 'sesskey' => sesskey(),
        'reload' => page::url('bulk', $id, ['batch' => $batch])->out(false), 'canundo' => $open && !$isrunning,
        'action' => $url->out(false), 'hasrows' => (bool) $grants,
        'rows' => array_values(array_map(fn(stdClass $grant): array => [
            'name' => fullname($grant), 'url' => page::url('case', $id, ['case' => $grant->caseid])->out(false),
            'state' => get_string($grant->timeundone ? 'log_undone' : 'log_granted', 'local_quizmakeup'),
        ], $grants)),
    ];
} else {
    $groups = [];
    $seen = $access->get_groups();
    foreach (groups_get_all_groups($course->id, 0, $cm->groupingid) as $group) {
        if ($seen === null || in_array((int) $group->id, $seen, true)) {
            $groups[$group->id] = format_string($group->name, true, ['context' => $access->context()]);
        }
    }
    $custom = ['access' => $access, 'students' => $students, 'groups' => $groups];
    $form = new bulk_form($url->out(false), $custom, 'post', '', ['class' => 'quizmakeup-form']);
    $start = suggestion::get($access, (object) ['userid' => 0, 'kind' => 'missed']);
    $form->set_data(['id' => $id, 'timeopen' => $start['timeopen'], 'timeclose' => $start['timeclose']]);
    if ($sent = $form->get_data()) {
        $userids = match ($sent->who) {
            'group' => array_keys(isset($groups[$sent->groupid]) ? $access->get_students((int) $sent->groupid) : []),
            'chosen' => array_values(array_intersect($sent->userids ?? [], array_keys($students))),
            default => bulk::find_missed($access, $students),
        };
        if (!$userids || count($userids) > bulk::MOST) {
            $text = get_string($userids ? 'error_toomany' : 'bulk_nobody', 'local_quizmakeup', bulk::MOST);
            redirect($url, $text, null, \core\output\notification::NOTIFY_WARNING);
        }
        $values = ['timeopen' => $sent->timeopen ?? 0, 'timeclose' => $sent->timeclose ?? 0, 'sittingid' => (int) $sent->sittingid];
        $plan = bulk::plan($access, $userids, $values);
        $good = array_keys(array_filter($plan, fn(array $row): bool => $row['problem'] === ''));
        $template = 'bulk_preview';
        $data = [
            'title' => $data['title'], 'action' => $url->out(false), 'back' => $url->out(false), 'sesskey' => sesskey(),
            'id' => $id, 'userids' => implode(',', $good), 'reason' => $sent->reason, 'number' => count($good),
            'left' => count($plan) - count($good), 'warnings' => warnings::get($access, null, $values),
            'rows' => array_map(fn(int $userid): array => $plan[$userid] + ['name' => fullname($students[$userid])], $userids),
        ] + $values;
    } else {
        // Only when it is shown: its scripts would look for it on the page of the preview.
        $data += ['text' => get_string('bulk_intro', 'local_quizmakeup'), 'form' => $form->render()];
    }
}
echo $OUTPUT->header();
echo $OUTPUT->render(new staff_nav($access, 'bulk'));
echo $OUTPUT->render_from_template('local_quizmakeup/' . $template, $data);
echo $OUTPUT->footer();
