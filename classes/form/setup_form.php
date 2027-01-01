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
 * Form for the settings of a quiz.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\form;

use local_quizmakeup\local\settings;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Settings of a quiz: a few in view, the rest folded away.
 */
final class setup_form extends \moodleform {
    /** @var array heading => settings below it; the first group stays open */
    private const GROUPS = [
        'asking' => ['studentform', 'askahead', 'askafter', 'later', 'instructions'],
        'deciding' => ['twosteps', 'documents', 'docdays', 'freetext', 'maxrequests', 'settimelimit', 'setattempt', 'suggestdays'],
        'rule' => ['autogrant', 'autoahead', 'autolimit', 'autodays'],
        'reminders' => ['remindhours', 'staffdays'],
    ];

    #[\Override]
    protected function definition() {
        $form = $this->_form;
        $form->addElement('hidden', 'id');
        $form->setType('id', PARAM_INT);
        $form->addElement('hidden', 'preset');
        $form->setType('preset', PARAM_ALPHANUMEXT);
        $form->addElement('selectyesno', 'enabled', get_string('set_enabled', 'local_quizmakeup'));
        $form->addHelpButton('enabled', 'set_enabled', 'local_quizmakeup');
        foreach (self::GROUPS as $group => $names) {
            $form->addElement('header', 'group_' . $group, get_string('group_' . $group, 'local_quizmakeup'));
            $form->setExpanded('group_' . $group, $group === 'asking');
            foreach ($names as $name) {
                $this->add_setting($name);
            }
        }
        foreach (['askahead', 'askafter', 'later', 'instructions'] as $name) {
            $form->hideIf($name, 'studentform', 'eq', 0);
        }
        foreach (['autoahead', 'autolimit', 'autodays'] as $name) {
            $form->hideIf($name, 'autogrant', 'eq', 0);
        }
        // With two steps somebody always looks at the reason first.
        foreach (self::GROUPS['rule'] as $name) {
            $form->hideIf($name, 'twosteps', 'eq', 1);
        }
        $form->hideIf('docdays', 'documents', 'eq', settings::DOC_NONE);
        $this->add_action_buttons(false);
    }

    /**
     * Adds the field of one setting. A locked one is shown as text.
     *
     * @param string $name name of the setting
     */
    private function add_setting(string $name): void {
        $form = $this->_form;
        $label = get_string('set_' . $name, 'local_quizmakeup');
        $range = settings::range($name);
        if ($range === [0, 1]) {
            $form->addElement('selectyesno', $name, $label);
        } else if ($range) {
            $form->addElement('text', $name, $label, ['size' => 4]);
            $form->setType($name, PARAM_INT);
        } else if ($name === 'documents') {
            $form->addElement('select', $name, $label, settings::document_choices());
        } else {
            $form->addElement('textarea', $name, $label, ['rows' => 3, 'maxlength' => 2000]);
            $form->setType($name, PARAM_RAW_TRIMMED);
        }
        $form->addHelpButton($name, 'set_' . $name, 'local_quizmakeup');
        if (settings::is_locked($name)) {
            $form->hardFreeze($name);
        }
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        foreach (settings::names() as $name) {
            $range = settings::range($name);
            if ($range && isset($data[$name]) && ($data[$name] < $range[0] || $data[$name] > $range[1])) {
                $a = ['from' => $range[0], 'to' => $range[1]];
                $errors[$name] = get_string('error_range', 'local_quizmakeup', $a);
            }
        }
        return $errors;
    }
}
