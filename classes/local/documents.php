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
 * Documents that prove a reason.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * Stores, shows and removes them. They are the most private thing here: only the student and those who decide see them.
 */
final class documents {
    /** @var string nothing is needed */
    public const NONE = 'none';

    /** @var string still to come */
    public const MISSING = 'missing';

    /** @var string uploaded, or shown in person */
    public const HERE = 'here';

    /** @var string deleted after the time the site has set */
    public const REMOVED = 'removed';

    /** @var string[] states in which it can be asked for again */
    public const PAST = [self::HERE, self::REMOVED];

    /** @var string file area, the item is the request */
    public const AREA = 'document';

    /** @var string[] what can be uploaded: nothing that a browser would run */
    private const TYPES = ['.pdf', '.jpg', '.jpeg', '.png'];

    /** @var int most files of one request */
    private const MOST_FILES = 3;

    /** @var int largest file in bytes */
    private const MOST_BYTES = 10485760;

    /**
     * Limits for the file field of a form.
     *
     * @param access $access the quiz
     * @return array
     */
    public static function get_options(access $access): array {
        global $CFG;
        // Holds FILE_INTERNAL. Not every page has loaded it by now.
        require_once($CFG->dirroot . '/repository/lib.php');
        $limit = get_max_upload_file_size($CFG->maxbytes, $access->course->maxbytes, self::MOST_BYTES);
        return [
            'subdirs' => 0, 'maxfiles' => self::MOST_FILES, 'maxbytes' => $limit, 'accepted_types' => self::TYPES,
            'areamaxbytes' => self::MOST_FILES * self::MOST_BYTES, 'return_types' => FILE_INTERNAL,
        ];
    }

    /**
     * Whether a person may open the documents of a request.
     *
     * @param access $access the quiz
     * @param \stdClass $case the request
     * @return bool
     */
    public static function can_view(access $access, \stdClass $case): bool {
        global $USER;
        if ((int) $case->userid === (int) $USER->id) {
            return $access->can_request((int) $USER->id);
        }
        return ($access->can('checkreason') || ($access->can('decide') && $access->can('viewreasons')))
            && $access->can_see_person((int) $case->userid);
    }

    /**
     * Whether the student can hand something in now.
     *
     * @param access $access the quiz
     * @param \stdClass $case the request
     * @return bool
     */
    public static function can_upload(access $access, \stdClass $case): bool {
        $isopen = in_array($case->state, cases::OPEN, true);
        return $access->settings()->get('documents') === settings::DOC_UPLOAD
            && (($isopen && $case->docstate === self::HERE)
                || (($isopen || $case->state === cases::GRANTED) && $case->docstate === self::MISSING));
    }

    /**
     * Keeps what the student has uploaded.
     *
     * @param access $access the quiz
     * @param \stdClass $case the request
     * @param int $draftid draft area of the form
     * @return \stdClass the request
     */
    public static function save(access $access, \stdClass $case, int $draftid): \stdClass {
        $work = function (\stdClass $case) use ($access, $draftid): array {
            if (!self::can_upload($access, $case)) {
                throw new \moodle_exception('error_changed', 'local_quizmakeup');
            }
            $context = $access->context();
            $options = self::get_options($access);
            file_save_draft_area_files($draftid, $context->id, 'local_quizmakeup', self::AREA, $case->id, $options);
            return ['docstate' => self::get_files($access, $case) ? self::HERE : self::MISSING];
        };
        $states = [...cases::OPEN, cases::GRANTED];
        return cases::change($access, (int) $case->id, $states, 'document', $work, (int) $case->userid);
    }

    /**
     * Staff note that a document is there, or ask for it again.
     *
     * @param access $access the quiz
     * @param \stdClass $case the request
     * @param bool $ishere whether it is there
     * @param int|null $revision what the person has seen
     * @return \stdClass the request
     */
    public static function mark(access $access, \stdClass $case, bool $ishere, ?int $revision = null): \stdClass {
        $work = function (\stdClass $case) use ($access, $ishere): array {
            if (!in_array($case->docstate, $ishere ? [self::MISSING] : self::PAST, true)) {
                throw new \moodle_exception('error_changed', 'local_quizmakeup');
            }
            if ($ishere) {
                return ['docstate' => self::HERE];
            }
            self::delete_files($access->context()->id, [(int) $case->id]);
            $due = util::now() + $access->settings()->get('docdays') * DAYSECS;
            return ['docstate' => self::MISSING, 'docdue' => $due, 'docreminded' => 0];
        };
        $states = [...cases::OPEN, cases::GRANTED];
        $case = cases::change($access, (int) $case->id, $states, $ishere ? 'docseen' : 'docagain', $work, null, $revision);
        if (!$ishere) {
            messages::queue('docagain', $case);
        }
        return $case;
    }

    /**
     * Files of a request.
     *
     * @param access $access the quiz
     * @param \stdClass $case the request
     * @return \stored_file[]
     */
    public static function get_files(access $access, \stdClass $case): array {
        $context = $access->context();
        return array_values(get_file_storage()->get_area_files(
            $context->id,
            'local_quizmakeup',
            self::AREA,
            $case->id,
            'filename',
            false
        ));
    }

    /**
     * Names and addresses for a page.
     *
     * @param access $access the quiz
     * @param \stdClass $case the request
     * @return array name (not escaped) and url
     */
    public static function get_links(access $access, \stdClass $case): array {
        return array_map(fn(\stored_file $file): array => [
            'name' => $file->get_filename(), 'size' => display_size($file->get_filesize()),
            'url' => \moodle_url::make_pluginfile_url(
                $file->get_contextid(),
                'local_quizmakeup',
                self::AREA,
                $case->id,
                '/',
                $file->get_filename(),
                true
            )->out(false),
        ], self::get_files($access, $case));
    }

    /**
     * Deletes the files of requests for good.
     *
     * @param int $contextid context of the quiz
     * @param int[] $caseids the requests
     */
    public static function delete_files(int $contextid, array $caseids): void {
        foreach ($caseids as $caseid) {
            get_file_storage()->delete_area_files($contextid, 'local_quizmakeup', self::AREA, $caseid);
        }
    }

    /**
     * Sends a document to the browser, after all checks.
     *
     * @param \cm_info|\stdClass $cm the quiz
     * @param array $args request and file name from the address
     * @return bool false when there is nothing to send
     */
    public static function send(\cm_info|\stdClass $cm, array $args): bool {
        global $USER;
        if (count($args) !== 2 || !get_config('local_quizmakeup', 'enabled')) {
            return false;
        }
        $access = access::from_cm((int) $cm->id);
        $case = cases::get($access, (int) $args[0]);
        if (!self::can_view($access, $case)) {
            return false;
        }
        $context = $access->context();
        $file = get_file_storage()->get_file($context->id, 'local_quizmakeup', self::AREA, $case->id, '/', $args[1]);
        if (!$file || $file->is_directory()) {
            return false;
        }
        if ((int) $case->userid !== (int) $USER->id) {
            \local_quizmakeup\event\document_viewed::from_case($access, $case, (int) $USER->id)->trigger();
        }
        // Always as a download, and never kept by a proxy.
        send_stored_file($file, 0, 0, true, ['cacheability' => 'private']);
        return true;
    }
}
