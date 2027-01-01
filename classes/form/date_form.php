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
 * Form to grant another date than the suggested one.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\form;

use local_quizmakeup\local\eligibility;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Everything a grant can set.
 */
final class date_form extends \moodleform {
    use date_fields;

    #[\Override]
    protected function definition() {
        $form = $this->_form;
        $access = $this->_customdata['access'];
        foreach (['id' => PARAM_INT, 'case' => PARAM_INT, 'revision' => PARAM_INT, 'ack' => PARAM_ALPHANUMEXT] as $name => $type) {
            $form->addElement('hidden', $name);
            $form->setType($name, $type);
        }
        if ($this->_customdata['kind'] === eligibility::LATER) {
            $form->addElement('date_time_selector', 'timeclose', get_string('closes', 'local_quizmakeup'));
        } else {
            $this->add_date_fields($access);
        }
        if ($access->settings()->is_on('settimelimit')) {
            $form->addElement('duration', 'timelimit', get_string('timelimit', 'quiz'), ['optional' => true]);
        }
        if ($access->settings()->is_on('setattempt')) {
            $form->addElement('text', 'attempts', get_string('attemptsallowed', 'quiz'), ['size' => 3]);
            $form->setType('attempts', PARAM_INT);
            $form->addElement('static', 'attemptsnote', '', get_string('attempts_note', 'local_quizmakeup'));
        }
        $this->add_action_buttons(false, get_string('grant_date', 'local_quizmakeup'));
    }

    /**
     * Remembers that the person has seen a warning about this date.
     *
     * @param string $ack sign for the date
     */
    public function set_ack(string $ack): void {
        $this->_form->getElement('ack')->setValue($ack);
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files) + $this->check_date_fields($data);
        if (isset($data['attempts']) && ($data['attempts'] < 0 || $data['attempts'] > 1000)) {
            $errors['attempts'] = get_string('error_range', 'local_quizmakeup', ['from' => 0, 'to' => 1000]);
        }
        return $errors;
    }
}
