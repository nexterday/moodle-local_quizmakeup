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
 * Fields for a new date, used by several forms.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\form;

use local_quizmakeup\local\access;
use local_quizmakeup\local\sittings;

/**
 * A sitting from the list, or an own date.
 */
trait date_fields {
    /**
     * Adds the choice of a sitting and the fields for an own date.
     *
     * @param access $access the quiz
     */
    private function add_date_fields(access $access): void {
        $form = $this->_form;
        $choices = [];
        foreach (sittings::get_free($access) as $sitting) {
            $choices[$sitting->id] = s(sittings::label($sitting));
        }
        if ($choices) {
            $choices[0] = get_string('owndate', 'local_quizmakeup');
            $form->addElement('select', 'sittingid', get_string('sitting', 'local_quizmakeup'), $choices);
        } else {
            $form->addElement('hidden', 'sittingid', 0);
        }
        $form->setType('sittingid', PARAM_INT);
        $form->addElement('date_time_selector', 'timeopen', get_string('opens', 'local_quizmakeup'));
        $form->addElement('date_time_selector', 'timeclose', get_string('closes', 'local_quizmakeup'));
        if ($choices) {
            $form->hideIf('timeopen', 'sittingid', 'neq', 0);
            $form->hideIf('timeclose', 'sittingid', 'neq', 0);
        }
    }

    /**
     * Checks an own date.
     *
     * @param array $data what was sent
     * @return array errors
     */
    private function check_date_fields(array $data): array {
        if (!empty($data['sittingid'])) {
            return [];
        }
        $errors = [];
        if ($data['timeclose'] <= \local_quizmakeup\local\util::now()) {
            $errors['timeclose'] = get_string('error_past', 'local_quizmakeup');
        } else if (isset($data['timeopen']) && $data['timeopen'] >= $data['timeclose']) {
            $errors['timeclose'] = get_string('error_times', 'local_quizmakeup');
        }
        return $errors;
    }
}
