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
 * Form to hand in a document.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\form;

use local_quizmakeup\local\documents;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * One file field.
 */
final class document_form extends \moodleform {
    #[\Override]
    protected function definition() {
        $form = $this->_form;
        $form->addElement('hidden', 'id');
        $form->setType('id', PARAM_INT);
        $options = documents::get_options($this->_customdata['access']);
        $form->addElement('filemanager', 'document', get_string('document', 'local_quizmakeup'), null, $options);
        $form->addRule('document', null, 'required');
        $form->addElement('static', 'documentnote', '', get_string('document_note', 'local_quizmakeup'));
        $this->add_action_buttons(false, get_string('document_save', 'local_quizmakeup'));
    }
}
