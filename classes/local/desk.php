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
 * One click on the case card.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * Checks the right for a step and carries it out.
 */
final class desk {
    /**
     * Prepares the work on a quiz.
     *
     * @param access $access the quiz
     */
    public function __construct(
        /** @var access the quiz */
        private readonly access $access
    ) {
    }

    /**
     * The right for the next step of a request.
     *
     * @param \stdClass $case the request
     * @return string last part of the name
     */
    public function get_right(\stdClass $case): string {
        return $case->state === cases::SENT && $this->access->settings()->is_on('twosteps') ? 'checkreason' : 'decide';
    }

    /**
     * Carries out a step.
     *
     * @param \stdClass $case the request
     * @param string $action check, grant, decline or undo
     * @param int $revision what the person has seen
     * @param array $input values of the grant, or the answer
     * @return string key of the text that says what was done
     */
    public function act(\stdClass $case, string $action, int $revision, array $input = []): string {
        $this->access->require_person((int) $case->userid);
        $this->require_step($case, $action);
        $id = (int) $case->id;
        return match ($action) {
            'check' => grants::check($this->access, $id, $revision) ? 'done_checked' : '',
            'grant' => $this->grant($case, $revision, $input),
            'decline' => grants::decline($this->access, $id, (string) ($input['answer'] ?? ''), $revision) ? 'done_declined' : '',
            'docseen', 'docagain' => documents::mark($this->access, $case, $action === 'docseen', $revision) ? "done_$action" : '',
            'undo' => grants::undo($this->access, $id, $revision)[1] ? 'done_undone' : 'done_undone_partly',
            default => throw new \moodle_exception('error_changed', 'local_quizmakeup'),
        };
    }

    /**
     * Stops people who may not do a step.
     *
     * @param \stdClass $case the request
     * @param string $action what they want to do
     */
    private function require_step(\stdClass $case, string $action): void {
        if (str_starts_with($action, 'doc')) {
            if ((int) $case->userid === (int) $GLOBALS['USER']->id || !documents::can_view($this->access, $case)) {
                throw new \required_capability_exception(
                    $this->access->context(),
                    'local/quizmakeup:checkreason',
                    'nopermissions',
                    ''
                );
            }
            return;
        }
        $this->access->require($action === 'undo' ? 'decide' : $this->get_right($case));
    }

    /**
     * Grants exactly what the card has shown.
     *
     * @param \stdClass $case the request
     * @param int $revision what the person has seen
     * @param array $input values that were shown
     * @return string key of the text that says what was done
     */
    private function grant(\stdClass $case, int $revision, array $input): string {
        $values = array_filter($input, fn($value): bool => $value !== null);
        if (!empty($values['sittingid'])) {
            $sitting = sittings::get($this->access, (int) $values['sittingid']);
            $now = suggestion::from_sitting($sitting, suggestion::get_extra($this->access, (int) $case->userid));
            if (array_intersect_key($values, $now) != $now) {
                // The sitting was moved since the page was opened.
                throw new \moodle_exception('error_changed', 'local_quizmakeup');
            }
        }
        grants::grant($this->access, (int) $case->id, $values, $revision);
        return 'done_granted';
    }
}
