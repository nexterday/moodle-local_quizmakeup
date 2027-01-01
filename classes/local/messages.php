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
 * Messages to staff and students.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * Who gets which message.
 *
 * A message never contains a reason, a text of the student or the answer of staff: it can end up in a mailbox that others
 * read. It says what has happened and links to the page.
 */
final class messages {
    /** @var int most members of staff who hear about a request */
    private const MOST_STAFF = 50;

    /**
     * Queues a message. It is written when it is sent, with what is true then.
     *
     * @param string $type last part of the text keys, for example "granted"
     * @param \stdClass $case the request
     */
    public static function queue(string $type, \stdClass $case): void {
        $task = new \local_quizmakeup\task\send_message();
        $task->set_component('local_quizmakeup');
        $task->set_custom_data(['type' => $type, 'case' => (int) $case->id, 'quiz' => (int) $case->quizid]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Queues a reminder for staff.
     *
     * @param int $quizid the quiz
     * @param int $userid who gets it
     * @param int $number how many requests wait
     */
    public static function queue_waiting(int $quizid, int $userid, int $number): void {
        $task = new \local_quizmakeup\task\send_message();
        $task->set_component('local_quizmakeup');
        $task->set_custom_data(['type' => 'waiting', 'quiz' => $quizid, 'user' => $userid, 'number' => $number]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Tells a member of staff how many requests wait for long.
     *
     * @param access $access the quiz
     * @param \stdClass $user who gets it
     * @param int $number how many
     */
    public static function send_waiting(access $access, \stdClass $user, int $number): void {
        \core\cron::setup_user($user, $access->course);
        $options = ['context' => $access->context(), 'escape' => false];
        $a = [
            'quiz' => format_string($access->quiz->name, true, $options),
            'course' => format_string($access->course->fullname, true, $options), 'number' => $number,
        ];
        $subject = get_string('message_waiting_subject', 'local_quizmakeup', $a);
        $url = page::url('cases', (int) $access->cm->id);
        $text = get_string('message_waiting', 'local_quizmakeup', $a);
        self::post('staff', $user, (int) $access->course->id, $subject, $text, $url);
    }

    /**
     * Members of staff who can do the next step of a request.
     *
     * @param access $access the quiz
     * @param \stdClass $case the request
     * @return \stdClass[] users
     */
    public static function get_staff(access $access, \stdClass $case): array {
        $first = $case->state === cases::SENT && $access->settings()->is_on('twosteps');
        $right = $first ? 'checkreason' : 'decide';
        $users = get_users_by_capability($access->context(), "local/quizmakeup:$right", 'u.*', 'u.id', '', '', '', '', false);
        // Managers of a category have the right in hundreds of courses. They hear about a step only if it is theirs alone.
        $course = \context_course::instance($access->course->id);
        $enrolled = array_filter($users, fn(\stdClass $user): bool => is_enrolled($course, $user, '', true));
        $ismine = fn(\stdClass $user): bool => $access->can($right, (int) $user->id)
            && $access->can_see_person((int) $case->userid, (int) $user->id);
        return array_slice(array_filter($enrolled ?: ($first ? $users : []), $ismine), 0, self::MOST_STAFF);
    }

    /**
     * Sends a message in the language and time zone of the person who gets it.
     *
     * @param access $access the quiz
     * @param \stdClass $case the request
     * @param string $type last part of the text keys
     * @param \stdClass $user who gets it
     * @param string $provider name of the message type
     */
    public static function send(access $access, \stdClass $case, string $type, \stdClass $user, string $provider): void {
        \core\cron::setup_user($user, $access->course);
        $page = $provider === 'staff' ? 'case' : 'request';
        $url = page::url($page, (int) $access->cm->id, $provider === 'staff' ? ['case' => $case->id] : []);
        $times = (new override_writer((int) $access->quiz->id))->get_effective((int) $case->userid);
        $student = \core_user::get_user($case->userid, '*', MUST_EXIST);
        $options = ['context' => $access->context(), 'escape' => false];
        $a = [
            'quiz' => format_string($access->quiz->name, true, $options),
            'course' => format_string($access->course->fullname, true, $options),
            'name' => fullname($student, $provider === 'staff'),
            'date' => util::range($times['timeopen'], $times['timeclose']),
            'room' => self::get_room($case),
            'due' => $case->docdue ? util::date((int) $case->docdue) : '',
        ];
        $subject = get_string("message_{$type}_subject", 'local_quizmakeup', $a);
        $text = get_string("message_$type", 'local_quizmakeup', $a);
        self::post($provider, $user, (int) $access->course->id, $subject, $text, $url);
    }

    /**
     * Tells somebody that a group of grants is done.
     *
     * @param access $access the quiz
     * @param string $batch name of the group of grants
     * @param int $done number of people
     * @param int $failed number of people for whom it was not possible
     * @param int $userid who has started it
     * @param bool $isundo whether the grants were taken back
     */
    public static function send_batch(access $access, string $batch, int $done, int $failed, int $userid, bool $isundo): void {
        $name = format_string($access->quiz->name, true, ['context' => $access->context(), 'escape' => false]);
        $key = $isundo ? 'message_batchundone' : 'message_batch';
        $text = get_string($key, 'local_quizmakeup', ['quiz' => $name, 'done' => $done, 'failed' => $failed]);
        $url = page::url('bulk', (int) $access->cm->id, ['batch' => $batch]);
        self::post('staff', \core_user::get_user($userid, '*', MUST_EXIST), (int) $access->course->id, $text, $text, $url);
    }

    /**
     * The room of the new date, as the end of a sentence.
     *
     * @param \stdClass $case the request
     * @return string empty without a room
     */
    private static function get_room(\stdClass $case): string {
        global $DB;
        $room = $case->sittingid ? (string) $DB->get_field('local_quizmakeup_sitting', 'room', ['id' => $case->sittingid]) : '';
        return $room === '' ? '' : get_string('message_room', 'local_quizmakeup', $room);
    }

    /**
     * Hands a message over to Moodle.
     *
     * @param string $provider name of the message type
     * @param \stdClass $user who gets it
     * @param int $courseid the course
     * @param string $subject subject, plain text
     * @param string $text what it says, plain text
     * @param \moodle_url $url where it leads
     */
    private static function post(
        string $provider,
        \stdClass $user,
        int $courseid,
        string $subject,
        string $text,
        \moodle_url $url
    ): void {
        $message = new \core\message\message();
        $message->component = 'local_quizmakeup';
        $message->name = $provider;
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $subject;
        $message->fullmessage = $text . "\n\n" . $url->out(false);
        $message->fullmessageformat = FORMAT_PLAIN;
        // The names come from people. In HTML they have to be escaped.
        $message->fullmessagehtml = \html_writer::tag('p', s($text))
            . \html_writer::tag('p', \html_writer::link($url, get_string('message_link', 'local_quizmakeup')));
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = get_string('pluginname', 'local_quizmakeup');
        $message->courseid = $courseid;
        message_send($message);
    }
}
