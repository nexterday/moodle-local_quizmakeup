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
 * Form in which a student asks for a new date.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\form;

use local_quizmakeup\local\cases;
use local_quizmakeup\local\documents;
use local_quizmakeup\local\eligibility;
use local_quizmakeup\local\reasons;
use local_quizmakeup\local\util;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * One question, one optional text and, for a later deadline, until when.
 */
final class request_form extends \moodleform {
    /** @var int latest deadline somebody can ask for */
    private const LONGEST = 180 * DAYSECS;

    #[\Override]
    protected function definition() {
        $form = $this->_form;
        /** @var eligibility $possible */
        $possible = $this->_customdata['possible'];
        $form->addElement('hidden', 'id');
        $form->setType('id', PARAM_INT);
        $choices = [];
        foreach (reasons::choices() as $reason => $label) {
            $choices[] = $form->createElement('radio', 'reason', '', $label, $reason);
        }
        $form->addGroup($choices, 'reasons', get_string('reason', 'local_quizmakeup'), '<div class="w-100"></div>', false);
        $form->setType('reason', PARAM_RAW);
        $form->addRule('reasons', get_string('error_reason', 'local_quizmakeup'), 'required');
        if ($possible->kind === eligibility::LATER) {
            $form->addElement('date_time_selector', 'wanted', get_string('wanted', 'local_quizmakeup'));
            $form->setDefault('wanted', $possible->times['timeclose'] + 2 * DAYSECS);
        }
        if ($this->_customdata['upload']) {
            $options = documents::get_options($this->_customdata['access']);
            $form->addElement('filemanager', 'document', get_string('document', 'local_quizmakeup'), null, $options);
            $form->addElement('static', 'documentnote', '', get_string('document_note', 'local_quizmakeup')
                . ' ' . get_string('document_later', 'local_quizmakeup'));
        }
        if ($this->_customdata['freetext']) {
            $attributes = ['rows' => 3, 'maxlength' => cases::TEXT_LIMIT];
            $form->addElement('textarea', 'reasontext', get_string('reasontext', 'local_quizmakeup'), $attributes);
            $form->setType('reasontext', PARAM_RAW_TRIMMED);
            $form->addElement('static', 'reasonnote', '', get_string('reasontext_note', 'local_quizmakeup'));
        }
        $this->add_action_buttons(true, get_string('request_send', 'local_quizmakeup'));
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!isset(reasons::choices()[$data['reason'] ?? ''])) {
            $errors['reasons'] = get_string('error_reason', 'local_quizmakeup');
        }
        $close = $this->_customdata['possible']->times['timeclose'];
        if (isset($data['wanted']) && ($data['wanted'] <= $close || $data['wanted'] > util::now() + self::LONGEST)) {
            $errors['wanted'] = get_string('error_wanted', 'local_quizmakeup', util::date($close));
        }
        return $errors;
    }
}
