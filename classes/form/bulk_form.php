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
 * Form for the same new date for many people.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\form;

use local_quizmakeup\local\reasons;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Who, why and when. The next page shows what would happen.
 */
final class bulk_form extends \moodleform {
    use date_fields;

    #[\Override]
    protected function definition() {
        $form = $this->_form;
        $form->addElement('hidden', 'id');
        $form->setType('id', PARAM_INT);
        $who = ['missed' => get_string('bulk_missed', 'local_quizmakeup')];
        $who += $this->_customdata['groups'] ? ['group' => get_string('bulk_group', 'local_quizmakeup')] : [];
        $who += ['chosen' => get_string('bulk_chosen', 'local_quizmakeup')];
        $form->addElement('select', 'who', get_string('bulk_who', 'local_quizmakeup'), $who);
        if ($this->_customdata['groups']) {
            $form->addElement('select', 'groupid', get_string('group'), $this->_customdata['groups']);
            $form->hideIf('groupid', 'who', 'neq', 'group');
        }
        $names = array_map(fn(\stdClass $user): string => s(fullname($user)), $this->_customdata['students']);
        $options = ['multiple' => true, 'noselectionstring' => get_string('choosedots')];
        $form->addElement('autocomplete', 'userids', get_string('students', 'local_quizmakeup'), $names, $options);
        $form->hideIf('userids', 'who', 'neq', 'chosen');
        // Nothing is chosen beforehand, else the first reason would be stored by mistake.
        $reasons = ['' => get_string('choosedots')] + reasons::choices();
        $form->addElement('select', 'reason', get_string('reason', 'local_quizmakeup'), $reasons);
        $form->addRule('reason', null, 'required');
        $this->add_date_fields($this->_customdata['access']);
        $this->add_action_buttons(false, get_string('bulk_preview', 'local_quizmakeup'));
    }

    #[\Override]
    public function validation($data, $files) {
        return parent::validation($data, $files) + $this->check_date_fields($data);
    }
}
