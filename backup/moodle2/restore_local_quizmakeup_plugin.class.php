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
 * Restore.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Reads makeup requests out of the backup of a quiz.
 *
 * The quiz and its overrides do not exist yet when this part of the file is read. So the rows are only collected here,
 * and written at the end of the restore.
 */
class restore_local_quizmakeup_plugin extends restore_local_plugin {
    /** @var array[][] rows of the file by table */
    private array $rows = [];

    /**
     * Elements of the file this plugin reads.
     *
     * @return restore_path_element[]
     */
    protected function define_module_plugin_structure() {
        if ($this->task->get_modulename() !== 'quiz') {
            return [];
        }
        $paths = [new restore_path_element('quizmakeup_quiz', $this->get_pathfor('/quizmakeup_quiz'))];
        foreach (['sitting', 'case', 'seat', 'grant', 'log'] as $name) {
            $path = $this->get_pathfor("/quizmakeup_{$name}s/quizmakeup_$name");
            $paths[] = new restore_path_element("quizmakeup_$name", $path);
        }
        return $paths;
    }

    /**
     * Collects the settings.
     *
     * @param array $data the row
     */
    public function process_quizmakeup_quiz($data) {
        $this->rows['quiz'][] = (array) $data;
    }

    /**
     * Collects a sitting.
     *
     * @param array $data the row
     */
    public function process_quizmakeup_sitting($data) {
        $this->rows['sitting'][] = (array) $data;
    }

    /**
     * Collects a request.
     *
     * @param array $data the row
     */
    public function process_quizmakeup_case($data) {
        $this->rows['case'][] = (array) $data;
    }

    /**
     * Collects a seat.
     *
     * @param array $data the row
     */
    public function process_quizmakeup_seat($data) {
        $this->rows['seat'][] = (array) $data;
    }

    /**
     * Collects a grant.
     *
     * @param array $data the row
     */
    public function process_quizmakeup_grant($data) {
        $this->rows['grant'][] = (array) $data;
    }

    /**
     * Collects an entry of the log.
     *
     * @param array $data the row
     */
    public function process_quizmakeup_log($data) {
        $this->rows['log'][] = (array) $data;
    }

    /**
     * Writes everything once the quiz is there.
     */
    public function after_restore_module() {
        global $DB;
        $quiz = $DB->get_record('quiz', ['id' => $this->task->get_activityid()], 'id, course');
        if ($quiz && $this->rows) {
            (new \local_quizmakeup\local\restorer(
                (int) $quiz->id,
                (int) $quiz->course,
                fn(string $item, int $old): int => (int) $this->get_mappingid($item, $old, 0),
                $this->apply_date_offset(DAYSECS) - DAYSECS
            ))->run($this->rows);
        }
    }
}
