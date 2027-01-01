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
 * Form for a makeup sitting.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\form;

use local_quizmakeup\local\cases;
use local_quizmakeup\local\util;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Time, room and places.
 */
final class sitting_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $form = $this->_form;
        foreach (['id', 'sitting'] as $name) {
            $form->addElement('hidden', $name);
            $form->setType($name, PARAM_INT);
        }
        $form->addElement('date_time_selector', 'timeopen', get_string('opens', 'local_quizmakeup'));
        $form->addElement('date_time_selector', 'timeclose', get_string('closes', 'local_quizmakeup'));
        $form->addElement('text', 'room', get_string('room', 'local_quizmakeup'), ['maxlength' => 255]);
        $form->setType('room', PARAM_RAW_TRIMMED);
        $form->addElement('text', 'places', get_string('places', 'local_quizmakeup'), ['size' => 5]);
        $form->setType('places', PARAM_INT);
        $form->addHelpButton('places', 'places', 'local_quizmakeup');
        $attributes = ['rows' => 2, 'maxlength' => cases::TEXT_LIMIT];
        $form->addElement('textarea', 'note', get_string('sitting_note', 'local_quizmakeup'), $attributes);
        $form->setType('note', PARAM_RAW_TRIMMED);
        $form->addHelpButton('note', 'sitting_note', 'local_quizmakeup');
        $this->add_action_buttons();
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $taken = $this->_customdata['taken'];
        if ($data['timeclose'] <= $data['timeopen']) {
            $errors['timeclose'] = get_string('error_times', 'local_quizmakeup');
        } else if ($data['timeclose'] <= util::now()) {
            $errors['timeclose'] = get_string('error_past', 'local_quizmakeup');
        }
        if ($data['places'] < 0 || $data['places'] > 100000 || ($data['places'] && $data['places'] < $taken)) {
            $errors['places'] = get_string('error_places', 'local_quizmakeup', $taken);
        }
        return $errors;
    }
}
