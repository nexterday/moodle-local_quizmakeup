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
 * Form in which staff open a case for a student.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\form;

use local_quizmakeup\local\cases;
use local_quizmakeup\local\reasons;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * For somebody who has called or came by.
 */
final class new_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $form = $this->_form;
        $form->addElement('hidden', 'id');
        $form->setType('id', PARAM_INT);
        $names = ['' => ''] + array_map(fn(\stdClass $user): string => s(fullname($user)), $this->_customdata['students']);
        $options = ['noselectionstring' => get_string('choosedots')];
        $form->addElement('autocomplete', 'userid', get_string('student', 'local_quizmakeup'), $names, $options);
        $form->addRule('userid', null, 'required');
        // Nothing is chosen beforehand, else the first reason would be stored by mistake.
        $reasons = ['' => get_string('choosedots')] + reasons::choices();
        $form->addElement('select', 'reason', get_string('reason', 'local_quizmakeup'), $reasons);
        $form->addRule('reason', null, 'required');
        if ($this->_customdata['freetext']) {
            $attributes = ['rows' => 3, 'maxlength' => cases::TEXT_LIMIT];
            $form->addElement('textarea', 'reasontext', get_string('reasontext_staff', 'local_quizmakeup'), $attributes);
            $form->setType('reasontext', PARAM_RAW_TRIMMED);
        }
        $this->add_action_buttons(true, get_string('case_open', 'local_quizmakeup'));
    }
}
