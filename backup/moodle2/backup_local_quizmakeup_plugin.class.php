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
 * Backup.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds makeup requests to the backup of a quiz.
 *
 * The settings are always part of it. Requests and sittings come along only with the data of people, and not in an
 * anonymised backup, because reasons and answers often name somebody. Documents are never part of a backup: the site
 * promises to delete them after some days, and nobody can delete them from a file that was downloaded.
 */
class backup_local_quizmakeup_plugin extends backup_local_plugin {
    /** @var array element => columns with a person; the tables below the settings */
    private const PEOPLE = [
        'sitting' => ['usermodified'],
        'case' => ['userid', 'openedby', 'checkedby', 'decidedby'],
        'seat' => ['userid', 'markedby'],
        'grant' => ['userid', 'usermodified', 'undoneby'],
        'log' => ['userid', 'relateduserid'],
    ];

    /**
     * Structure below the course module.
     *
     * @return backup_plugin_element
     */
    protected function define_module_plugin_structure() {
        $plugin = $this->get_plugin_element();
        if ($this->task->get_modulename() !== 'quiz') {
            return $plugin;
        }
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);
        $settings = new backup_nested_element('quizmakeup_quiz', ['id'], ['enabled', 'preset', 'settings']);
        $wrapper->add_child($settings);
        $settings->set_source_table('local_quizmakeup', ['quizid' => backup::VAR_ACTIVITYID]);
        if ($this->get_setting_value('userinfo') && !$this->get_setting_value('anonymize')) {
            foreach (self::PEOPLE as $name => $people) {
                $this->add_table($wrapper, $name, $people);
            }
        }
        return $plugin;
    }

    /**
     * Adds a table with all its columns.
     *
     * @param backup_nested_element $wrapper the element above
     * @param string $name last part of the name of the table
     * @param string[] $people columns with a person
     */
    private function add_table(backup_nested_element $wrapper, string $name, array $people): void {
        global $DB;
        $table = 'local_quizmakeup_' . $name;
        $columns = array_diff(array_keys($DB->get_columns($table)), ['id', 'quizid', 'courseid']);
        $group = new backup_nested_element("quizmakeup_{$name}s");
        $element = new backup_nested_element("quizmakeup_$name", ['id'], $columns);
        $wrapper->add_child($group);
        $group->add_child($element);
        if ($name === 'seat') {
            $sql = 'SELECT t.* FROM {local_quizmakeup_seat} t JOIN {local_quizmakeup_sitting} s ON s.id = t.sittingid
                     WHERE s.quizid = ? ORDER BY t.id';
            $element->set_source_sql($sql, [backup::VAR_ACTIVITYID]);
        } else {
            $element->set_source_table($table, ['quizid' => backup::VAR_ACTIVITYID], 'id ASC');
        }
        foreach ($people as $column) {
            $element->annotate_ids('user', $column);
        }
    }
}
