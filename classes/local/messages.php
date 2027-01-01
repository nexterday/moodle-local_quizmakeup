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
            'due' => $case->docdue ? util::date((int) $case->docdue) : '',
        ];
        $message = new \core\message\message();
        $message->component = 'local_quizmakeup';
        $message->name = $provider;
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = get_string("message_{$type}_subject", 'local_quizmakeup', $a);
        $text = get_string("message_$type", 'local_quizmakeup', $a);
        $message->fullmessage = $text . "\n\n" . $url->out(false);
        $message->fullmessageformat = FORMAT_PLAIN;
        // The names come from people. In HTML they have to be escaped.
        $message->fullmessagehtml = \html_writer::tag('p', s($text))
            . \html_writer::tag('p', \html_writer::link($url, get_string('message_link', 'local_quizmakeup')));
        $message->smallmessage = $message->subject;
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = get_string('pluginname', 'local_quizmakeup');
        $message->courseid = $access->course->id;
        message_send($message);
    }
}
