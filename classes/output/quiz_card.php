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
        if (!$this->access->is_on()) {
            return [];
        }
        $id = ['id' => $this->access->cm->id];
        $links = [];
        if ($this->access->can('managesittings')) {
            $links[] = [
                'url' => (new \moodle_url('/local/quizmakeup/setup.php', $id))->out(false),
                'label' => get_string('settings'),
            ];
        }
        return $links ? ['text' => get_string('card_staff', 'local_quizmakeup'), 'links' => $links] : [];
    }
}
