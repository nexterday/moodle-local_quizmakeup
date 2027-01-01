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
 * All requests of a quiz.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_quizmakeup\local\case_list;
use local_quizmakeup\local\page;
use local_quizmakeup\local\reasons;
use local_quizmakeup\local\util;
use local_quizmakeup\output\staff_nav;

$id = required_param('id', PARAM_INT);
$tab = optional_param('tab', 'open', PARAM_ALPHA);
$number = max(0, optional_param('page', 0, PARAM_INT));
[$course, $cm] = get_course_and_cm_from_cmid($id, 'quiz');
require_login($course, false, $cm);

$access = page::open('cases', $id, 'requests');
$access->require_staff();
$tab = isset(case_list::TABS[$tab]) ? $tab : 'open';
$list = new case_list($access);
$count = $list->count();
$seesreasons = $access->can('viewreasons') || $access->can('checkreason');
$next = $list->get_next();

$rows = [];
foreach ($list->get($tab, $number) as $case) {
    $rows[] = [
        'name' => fullname($case), 'url' => page::url('case', $id, ['case' => $case->id])->out(false),
        'kind' => get_string('case_' . $case->kind, 'local_quizmakeup'),
        'reason' => $seesreasons ? reasons::label($case->reason) : get_string('reason_hidden', 'local_quizmakeup'),
        'date' => util::date((int) ($tab === 'open' ? $case->timecreated : $case->timemodified)),
        'state' => get_string('state_' . $case->state . '_short', 'local_quizmakeup'),
    ];
}
$tabs = [];
foreach ($count as $name => $found) {
    $tabs[] = [
        'url' => page::url('cases', $id, ['tab' => $name])->out(false), 'active' => $name === $tab,
        'label' => get_string('tab_' . $name, 'local_quizmakeup', $found),
    ];
}
$empty = match (true) {
    !$access->is_on() => 'empty_off',
    $access->get_groups() === [] => 'empty_nogroup',
    default => 'empty_' . $tab,
};
echo $OUTPUT->header();
echo $OUTPUT->render(new staff_nav($access, 'cases'));
echo $OUTPUT->render_from_template('local_quizmakeup/cases', [
    'tabs' => $tabs, 'rows' => $rows, 'hasrows' => (bool) $rows, 'empty' => get_string($empty, 'local_quizmakeup'),
    'datelabel' => get_string($tab === 'open' ? 'col_sent' : 'col_changed', 'local_quizmakeup'),
    'next' => $tab === 'open' && $next ? page::url('case', $id, ['case' => $next])->out(false) : '',
    'paging' => $OUTPUT->paging_bar($count[$tab], $number, case_list::PAGE, page::url('cases', $id, ['tab' => $tab])),
]);
echo $OUTPUT->footer();
