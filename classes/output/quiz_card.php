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
 * The card on the page of the quiz.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\output;

use local_quizmakeup\local\access;
use local_quizmakeup\local\case_list;
use local_quizmakeup\local\cases;
use local_quizmakeup\local\eligibility;
use local_quizmakeup\local\page;
use local_quizmakeup\local\util;

/**
 * What a person sees about makeup requests on the page of the quiz.
 */
final class quiz_card implements \core\output\named_templatable, \core\output\renderable {
    /**
     * Prepares the card.
     *
     * @param access $access the quiz
     */
    public function __construct(
        /** @var access the quiz */
        private readonly access $access
    ) {
    }

    #[\Override]
    public function get_template_name(\renderer_base $renderer): string {
        return 'local_quizmakeup/quiz_card';
    }

    /**
     * Data for the template.
     *
     * @param \renderer_base $output the renderer
     * @return array empty when there is nothing to show
     */
    public function export_for_template(\renderer_base $output): array {
        global $USER;
        if (!$this->access->is_on()) {
            return [];
        }
        if ($this->access->can_request((int) $USER->id)) {
            return $this->get_student_card((int) $USER->id);
        }
        $link = fn(string $name, string $label, bool $ismain): array => [
            'url' => page::url($name, (int) $this->access->cm->id)->out(false),
            'label' => get_string($label, 'local_quizmakeup'), 'main' => $ismain,
        ];
        $links = [];
        $text = get_string('card_staff', 'local_quizmakeup');
        if ($this->access->is_staff()) {
            $count = (new case_list($this->access))->count_mine();
            $text = get_string($count ? 'card_staff_waiting' : 'card_staff_none', 'local_quizmakeup', $count);
            $links[] = $link('cases', 'card_staff_link', (bool) $count);
        }
        if ($this->access->can('managesittings')) {
            $links[] = $link('setup', 'nav_setup', false);
        }
        return $links ? ['text' => $text, 'links' => $links] : [];
    }

    /**
     * The card of a student: what has become of a request, or how to ask.
     *
     * @param int $userid the student
     * @return array empty when there is nothing to show
     */
    private function get_student_card(int $userid): array {
        $cases = cases::of_person((int) $this->access->quiz->id, $userid);
        $link = fn(string $label, array $params = []): array => [
            'url' => page::url('request', (int) $this->access->cm->id, $params)->out(false),
            'label' => get_string($label, 'local_quizmakeup'), 'main' => true,
        ];
        // Something that was missed again counts more than the old decision.
        $possible = eligibility::for_student($this->access, $userid);
        $isold = !$cases || (!in_array($cases[0]->state, cases::OPEN, true) && $possible->kind === eligibility::MISSED
            && $cases[0]->state !== cases::DECLINED);
        if ($isold && $possible->kind) {
            return [
                'title' => get_string('card_' . $possible->kind, 'local_quizmakeup'),
                'text' => get_string('ask_until', 'local_quizmakeup', util::date($possible->until)),
                'links' => [$link($possible->kind === eligibility::LATER ? 'request_later' : 'request_title', ['action' => 'new'])],
            ];
        }
        if (!$cases || $cases[0]->state === cases::WITHDRAWN) {
            return [];
        }
        return (new request_state($this->access, $cases))->get_summary() + ['links' => [$link('request_see')]];
    }
}
