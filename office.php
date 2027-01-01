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
 * Requests of all courses of a category or the site.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_quizmakeup\local\case_list;
use local_quizmakeup\local\overview;
use local_quizmakeup\local\page;
use local_quizmakeup\local\util;

$categoryid = optional_param('category', -1, PARAM_INT);
$courseid = optional_param('course', 0, PARAM_INT);
$tab = optional_param('tab', 'open', PARAM_ALPHA);
$days = optional_param('days', 0, PARAM_INT);
$number = max(0, optional_param('page', 0, PARAM_INT));
require_login(null, false);

$categories = core_course_category::make_categories_list(overview::RIGHT);
if (has_capability(overview::RIGHT, context_system::instance())) {
    $categories = [0 => get_string('office_all', 'local_quizmakeup')] + $categories;
}
if ($categoryid < 0) {
    $categoryid = (int) array_key_first($categories ?: [0]);
}
$context = $categoryid ? context_coursecat::instance($categoryid) : context_system::instance();
$tab = isset(case_list::TABS[$tab]) ? $tab : 'open';
$days = $tab === 'open' && in_array($days, overview::AGES, true) ? $days : 0;
$params = ['category' => $categoryid, 'course' => $courseid, 'tab' => $tab, 'days' => $days];
$url = fn(array $changes = []): moodle_url => new moodle_url('/local/quizmakeup/office.php', $changes + $params);
$PAGE->set_context($context);
$PAGE->set_url($url());
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('office', 'local_quizmakeup'));
$PAGE->set_heading(get_string('office', 'local_quizmakeup'));
require_capability(overview::RIGHT, $context);
if (!get_config('local_quizmakeup', 'enabled')) {
    throw new moodle_exception('error_off', 'local_quizmakeup');
}

$overview = new overview($context);
$courses = $overview->get_courses();
if (optional_param('download', 0, PARAM_BOOL)) {
    $overview->download($tab, $courseid, $days);
    die();
}

$name = fn(stdClass $course): string => format_string($course->fullname, true, [
    'context' => context_course::instance($course->id), 'escape' => false,
]);
$wait = fn(int $time): string => $time ? get_string('numdays', '', (int) floor((util::now() - $time) / DAYSECS)) : '-';
$summary = [];
$total = array_fill_keys(array_keys(case_list::TABS), 0);
foreach ($overview->get_numbers() as $id => $numbers) {
    foreach (array_keys($total) as $key) {
        $total[$key] += !$courseid || $courseid === $id ? $numbers[$key] : 0;
    }
    $summary[] = $numbers + [
        'name' => $name($courses[$id]), 'url' => $url(['course' => $id])->out(false), 'age' => $wait($numbers['oldest']),
    ];
}
// Where somebody waits longest comes first.
$order = fn(array $row): array => [$row['oldest'] ?: PHP_INT_MAX, $row['name']];
usort($summary, fn(array $a, array $b): int => $order($a) <=> $order($b));

$rows = [];
$found = $overview->get($tab, $courseid, $days, $number);
foreach ($found as $row) {
    $course = $courses[$row->courseid];
    $quiz = format_string($row->quizname, true, ['context' => context_course::instance($course->id), 'escape' => false]);
    $rows[] = [
        'name' => fullname($row), 'course' => $name($course), 'quiz' => $quiz, 'age' => $wait((int) $row->timecreated),
        'url' => $course->opens ? page::url('case', (int) $row->cmid, ['case' => $row->id])->out(false) : '',
        'state' => get_string('state_' . $row->state . '_short', 'local_quizmakeup'),
        'date' => util::date((int) ($tab === 'open' ? $row->timecreated : $row->timemodified)),
    ];
}
$found->close();

$tabs = [];
foreach ($total as $key => $count) {
    $label = get_string('tab_' . $key, 'local_quizmakeup', $count);
    $tabs[] = ['url' => $url(['tab' => $key, 'days' => 0])->out(false), 'active' => $key === $tab, 'label' => $label];
}
$ages = array_map(fn(int $age): array => [
    'url' => $url(['days' => $age])->out(false), 'active' => $age === $days,
    'label' => $age ? get_string('office_age', 'local_quizmakeup', $age) : get_string('office_anyage', 'local_quizmakeup'),
], overview::AGES);
$select = '';
if (count($categories) > 1) {
    $chooser = new single_select($url(['course' => 0]), 'category', $categories, $categoryid, null);
    $chooser->set_label(get_string('category'));
    $select = $OUTPUT->render($chooser);
}
$hidden = $overview->count_hidden();
$count = $overview->count($tab, $courseid, $days);
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_quizmakeup/office', [
    'select' => $select, 'tabs' => $tabs, 'ages' => $tab === 'open' ? $ages : [], 'rows' => $rows, 'hasrows' => (bool) $rows,
    'summary' => $courseid ? [] : $summary, 'hassummary' => !$courseid && count($summary) > 1,
    'course' => $courseid && isset($courses[$courseid]) ? $name($courses[$courseid]) : '',
    'all' => $url(['course' => 0])->out(false), 'download' => $rows ? $url(['download' => 1])->out(false) : '',
    'hidden' => $hidden ? get_string('office_hidden', 'local_quizmakeup', $hidden) : '',
    'empty' => get_string($summary ? 'office_emptylist' : 'office_empty', 'local_quizmakeup'),
    'datelabel' => get_string($tab === 'open' ? 'col_sent' : 'col_changed', 'local_quizmakeup'),
    'paging' => $OUTPUT->paging_bar($count, $number, case_list::PAGE, $url()),
]);
echo $OUTPUT->footer();
