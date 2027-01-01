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
 * Real test with a whole course. Makes a course, asks, grants for everybody, stops in between, and undoes it all.
 *
 * For a test site only: it creates users with a known password. See "Real test" in docs/TEST_PLAN.md.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_quizmakeup\local\access;
use local_quizmakeup\local\bulk;
use local_quizmakeup\local\cases;
use local_quizmakeup\local\grants;
use local_quizmakeup\local\repository;
use local_quizmakeup\local\settings;

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once(($CFG->root ?? $CFG->dirroot) . '/vendor/autoload.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
if (!class_exists(\core\test\phpunit\phpunit_util::class)) {
    // Before Moodle 5.3 the generators need this file.
    require_once($CFG->libdir . '/phpunit/classes/util.php');
}

// Usage: php trial.php [students] [password]. Half of them ask, the others are added by staff.
$number = max(4, (int) ($argv[1] ?? 10));
$asking = intdiv($number, 2);
$password = $argv[2] ?? random_string(16);
\core\session\manager::set_user(get_admin());
set_config('enabled', 1, 'local_quizmakeup');
set_config('noemailever', 1);

$generator = new testing_data_generator();
$course = $generator->create_course([
    'fullname' => 'Physics 101: Mechanics & Energy', 'shortname' => 'PHY101-' . date('His'), 'groupmode' => SEPARATEGROUPS,
]);
$first = ['Mia', 'Luca', 'Noah', 'Lea', 'Elif', 'Jonas', 'Sofia', 'Ben', 'Amina', 'Tim'];
$last = ['Keller', 'Brunner', 'Rossi', 'Nguyen', 'Yildiz', 'Frei', 'Costa', 'Huber', 'Diallo', 'Schmid', 'Lang'];
$groups = [];
foreach (['Group A', 'Group B'] as $name) {
    $groups[] = $generator->create_group(['courseid' => $course->id, 'name' => $name]);
}
for ($i = 0; $i < $number; $i++) {
    $username = 'trial' . ($i + 1);
    $user = $DB->get_record('user', ['username' => $username]) ?: $generator->create_user([
        'username' => $username, 'password' => $password, 'email' => $username . '@example.com',
        'firstname' => $first[$i % count($first)], 'lastname' => $last[$i % count($last)],
    ]);
    $generator->enrol_user($user->id, $course->id, 'student');
    groups_add_member($groups[$i % 2], $user);
}
$quiz = $generator->create_module('quiz', [
    'course' => $course->id, 'name' => 'Midterm: mechanics & energy', 'timeopen' => time() - 2 * DAYSECS,
    'timeclose' => time() - 2 * DAYSECS + 5400, 'timelimit' => HOURSECS, 'attempts' => 1, 'groupmode' => SEPARATEGROUPS,
]);
repository::save(access::from_cm($quiz->cmid), true, new settings(), null);
$access = access::from_cm($quiz->cmid);
echo "Course {$course->id}, quiz page {$quiz->cmid}, $number students\n";

// Runs one step and prints its time and its number of queries.
$step = function (string $name, callable $work) {
    global $DB;
    $queries = $DB->perf_get_queries();
    $start = microtime(true);
    $result = $work();
    $time = microtime(true) - $start;
    printf("%-28s %6.2f s %7d queries  %s\n", $name, $time, $DB->perf_get_queries() - $queries, is_array($result) ? '' : $result);
    return $result;
};
$students = $access->get_students();
$staffid = (int) $USER->id;
$reasons = ['@ill', '@family', '@otherexam', '@technical', '@else'];
$values = ['timeopen' => time() + 5 * DAYSECS, 'timeclose' => time() + 5 * DAYSECS + 5400, 'sittingid' => 0];
$batch = random_string(20);

$step("$asking requests", function () use ($access, $students, $reasons, $asking): string {
    foreach (array_slice(array_keys($students), 0, $asking) as $i => $userid) {
        cases::open($access, $userid, 'missed', ['reason' => $reasons[$i % 5], 'reasontext' => "Text $i: p<0.05 & <b>x</b>"]);
    }
    return '';
});
$missed = $step('Find who has missed it', fn(): array => bulk::find_missed($access, $students));
$step('Preview', fn(): array => bulk::plan($access, $missed, $values));
$grant = function (array $userids) use ($access, $values, $staffid, $batch): string {
    foreach ($userids as $userid) {
        bulk::grant_one($access, $userid, $values, '@technical', $staffid, $batch);
    }
    return '';
};
$step('Grant some, then stop', fn(): string => $grant(array_slice($missed, 0, intdiv($number, 3))));
$step('Start again with everybody', fn(): string => $grant($missed));

$doubles = 'SELECT COUNT(1) FROM (SELECT userid FROM {quiz_overrides} WHERE quiz = ? GROUP BY userid HAVING COUNT(1) > 1) d';
$found = [
    'overrides' => $DB->count_records('quiz_overrides', ['quiz' => $quiz->id]),
    'granted' => $DB->count_records('local_quizmakeup_case', ['quizid' => $quiz->id, 'state' => cases::GRANTED]),
    'doubles' => $DB->count_records_sql($doubles, [$quiz->id]),
];
$step('Undo all', function () use ($access, $batch): string {
    foreach (bulk::get_batch($access, $batch) as $row) {
        grants::undo($access, (int) $row->caseid, null, $batch);
    }
    return '';
});
$found['left'] = $DB->count_records('quiz_overrides', ['quiz' => $quiz->id]);
$found['waiting'] = $DB->count_records('local_quizmakeup_case', ['quizid' => $quiz->id, 'state' => cases::SENT]);
$wanted = ['overrides' => $number, 'granted' => $number, 'doubles' => 0, 'left' => 0, 'waiting' => $asking];
foreach ($wanted as $name => $value) {
    printf("%-10s %4d, expected %4d  %s\n", $name, $found[$name], $value, $found[$name] === $value ? 'ok' : 'WRONG');
}
printf("Most memory: %d MB\n", memory_get_peak_usage(true) / 1048576);
exit($found === $wanted ? 0 : 1);
