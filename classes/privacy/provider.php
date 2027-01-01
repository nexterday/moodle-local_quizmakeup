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
 * What the plugin knows about people.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\privacy;

use core_privacy\local\metadata\collection;

/**
 * Describes the personal data.
 */
final class provider implements \core_privacy\local\metadata\provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_quizmakeup', [
            'usermodified' => 'privacy:metadata:usermodified',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:quiz');
        $collection->add_database_table('local_quizmakeup_case', [
            'userid' => 'privacy:metadata:case:userid',
            'kind' => 'privacy:metadata:case:kind',
            'reason' => 'privacy:metadata:case:reason',
            'reasontext' => 'privacy:metadata:case:reasontext',
            'wanted' => 'privacy:metadata:case:wanted',
            'state' => 'privacy:metadata:case:state',
            'openedby' => 'privacy:metadata:case:openedby',
            'checkedby' => 'privacy:metadata:case:checkedby',
            'timechecked' => 'privacy:metadata:case:timechecked',
            'decidedby' => 'privacy:metadata:case:decidedby',
            'timedecided' => 'privacy:metadata:case:timedecided',
            'answer' => 'privacy:metadata:case:answer',
            'docstate' => 'privacy:metadata:case:docstate',
            'docdue' => 'privacy:metadata:case:docdue',
            'misses' => 'privacy:metadata:case:misses',
            'timecreated' => 'privacy:metadata:case:timecreated',
        ], 'privacy:metadata:case');
        $collection->add_database_table('local_quizmakeup_sitting', [
            'usermodified' => 'privacy:metadata:sitting:usermodified',
        ], 'privacy:metadata:sitting');
        $collection->add_database_table('local_quizmakeup_seat', [
            'userid' => 'privacy:metadata:seat:userid',
            'came' => 'privacy:metadata:seat:came',
            'markedby' => 'privacy:metadata:seat:markedby',
            'timemarked' => 'privacy:metadata:seat:timemarked',
        ], 'privacy:metadata:seat');
        $collection->add_database_table('local_quizmakeup_grant', [
            'userid' => 'privacy:metadata:grant:userid',
            'valuesbefore' => 'privacy:metadata:grant:valuesbefore',
            'valuesset' => 'privacy:metadata:grant:valuesset',
            'usermodified' => 'privacy:metadata:grant:usermodified',
            'timecreated' => 'privacy:metadata:grant:timecreated',
            'timeundone' => 'privacy:metadata:grant:timeundone',
            'undoneby' => 'privacy:metadata:grant:undoneby',
        ], 'privacy:metadata:grant');
        $collection->add_database_table('local_quizmakeup_rule', [
            'usermodified' => 'privacy:metadata:rule:usermodified',
        ], 'privacy:metadata:rule');
        $collection->add_database_table('local_quizmakeup_log', [
            'userid' => 'privacy:metadata:log:userid',
            'relateduserid' => 'privacy:metadata:log:relateduserid',
            'action' => 'privacy:metadata:log:action',
            'details' => 'privacy:metadata:log:details',
            'timecreated' => 'privacy:metadata:log:timecreated',
        ], 'privacy:metadata:log');
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:files');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:messages');
        return $collection;
    }
}
