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
 * The case card: one request with everything needed to decide.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\output;

use local_quizmakeup\local\access;
use local_quizmakeup\local\cases;
use local_quizmakeup\local\case_list;
use local_quizmakeup\local\clashes;
use local_quizmakeup\local\documents;
use local_quizmakeup\local\eligibility;
use local_quizmakeup\local\grants;
use local_quizmakeup\local\override_writer;
use local_quizmakeup\local\page;
use local_quizmakeup\local\reasons;
use local_quizmakeup\local\settings;
use local_quizmakeup\local\sittings;
use local_quizmakeup\local\suggestion;
use local_quizmakeup\local\util;
use local_quizmakeup\local\warnings;

/**
 * Who, what was missed, why, and the date that is suggested.
 */
final class case_card implements \core\output\named_templatable, \core\output\renderable {
    /**
     * Prepares the card.
     *
     * @param access $access the quiz
     * @param \stdClass $case the request
     * @param string $dateform HTML of the form for another date, empty if it is not possible
     * @param bool $isopen whether that form is unfolded
     */
    public function __construct(
        /** @var access the quiz */
        private readonly access $access,
        /** @var \stdClass the request */
        private readonly \stdClass $case,
        /** @var string HTML of the form for another date, empty if it is not possible */
        private readonly string $dateform = '',
        /** @var bool whether that form is unfolded */
        private readonly bool $isopen = false
    ) {
    }

    #[\Override]
    public function get_template_name(\renderer_base $renderer): string {
        return 'local_quizmakeup/case_card';
    }

    /**
     * Data for the template.
     *
     * @param \renderer_base $output the renderer
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $case = $this->case;
        $user = \core_user::get_user($case->userid, '*', MUST_EXIST);
        $profile = new \moodle_url('/user/view.php', ['id' => $user->id, 'course' => $this->access->course->id]);
        $ismine = in_array($case->state, (new case_list($this->access))->get_my_states(), true);
        $isfirst = $case->state === cases::SENT && $this->access->settings()->is_on('twosteps');
        return [
            'action' => page::url('case', (int) $this->access->cm->id)->out(false),
            'id' => $this->access->cm->id, 'case' => $case->id, 'revision' => $case->revision, 'sesskey' => sesskey(),
            'picture' => $output->user_picture($user, ['size' => 64, 'link' => false, 'alttext' => false]),
            'name' => fullname($user), 'profile' => $profile->out(false),
            'kind' => get_string('case_' . $case->kind, 'local_quizmakeup'),
            'state' => get_string('state_' . $case->state . '_short', 'local_quizmakeup'),
            'sent' => util::date((int) $case->timecreated),
            'canundo' => $this->access->can('decide') && grants::can_undo($this->access, $case),
            'cancheck' => $ismine && $isfirst,
            'candecline' => $ismine,
            'waits' => !$ismine && in_array($case->state, cases::OPEN, true),
            'dateform' => $this->dateform, 'dateformopen' => $this->isopen,
            'document' => $this->get_document(),
            'answer' => (string) $case->answer,
            'suggestion' => $ismine && !$isfirst ? $this->get_suggestion() : null,
            'facts' => $this->get_facts(),
            'history' => $this->get_history(),
        ];
    }

    /**
     * What is known about the request.
     *
     * @return array label and value, which is not escaped
     */
    private function get_facts(): array {
        $case = $this->case;
        $userid = (int) $case->userid;
        $writer = new override_writer((int) $this->access->quiz->id);
        $times = $writer->get_effective($userid);
        $date = util::range($times['timeopen'], $times['timeclose']);
        $facts = [[$case->state === cases::GRANTED ? 'fact_newdate' : 'fact_date', $date]];
        if ($case->sittingid) {
            $sitting = sittings::get_all((int) $case->quizid)[$case->sittingid] ?? null;
            $facts[] = ['room', (string) ($sitting->room ?? '')];
        }
        $sees = $this->access->can('viewreasons') || $this->access->can('checkreason');
        // The label of a reason is safe HTML already. Here it goes through the template as plain text.
        $reason = html_entity_decode(reasons::label($case->reason), ENT_QUOTES);
        $facts[] = ['reason', $sees ? $reason : get_string('reason_hidden', 'local_quizmakeup')];
        $facts[] = ['reasontext_label', $sees ? (string) $case->reasontext : ''];
        $facts[] = ['wanted', $case->wanted ? util::date((int) $case->wanted) : ''];
        if (eligibility::has_attempt($this->access, $userid)) {
            $facts[] = ['fact_attempt', get_string('fact_attempt_yes', 'local_quizmakeup')];
        }
        if ($times['timelimit'] != $writer->get_normal($userid)['timelimit'] && $times['timelimit']) {
            $facts[] = ['fact_limit', format_time($times['timelimit'])];
        }
        $facts[] = ['fact_misses', $case->misses ? (string) $case->misses : ''];
        $before = count(cases::of_person((int) $case->quizid, $userid)) - 1;
        $facts[] = ['fact_before', $before ? (string) $before : ''];
        $facts = array_filter($facts, fn(array $fact): bool => $fact[1] !== '');
        return array_values(array_map(fn(array $fact): array => [
            'label' => get_string($fact[0], 'local_quizmakeup'), 'value' => $fact[1],
        ], $facts));
    }

    /**
     * The document, and what can be done with it.
     *
     * @return array|null null when none is needed
     */
    private function get_document(): ?array {
        $case = $this->case;
        $mode = $this->access->settings()->get('documents');
        $ismissing = $case->docstate === documents::MISSING;
        if ($case->docstate === documents::NONE || ($ismissing && $mode === settings::DOC_NONE)) {
            return null;
        }
        $canview = documents::can_view($this->access, $case);
        $changes = $canview && in_array($case->state, [...cases::OPEN, cases::GRANTED], true);
        $islate = $ismissing && $case->docdue < util::now();
        $key = 'docstate_' . ($islate ? 'late' : $case->docstate);
        return [
            'text' => get_string($key, 'local_quizmakeup', util::date((int) $case->docdue)), 'ismissing' => $ismissing,
            'files' => $canview ? documents::get_links($this->access, $case) : [],
            'canseen' => $changes && $ismissing, 'canagain' => $changes && in_array($case->docstate, documents::PAST, true),
        ];
    }

    /**
     * The date that needs only one click.
     *
     * @return array
     */
    private function get_suggestion(): array {
        $userid = (int) $this->case->userid;
        $values = suggestion::get($this->access, $this->case);
        $times = (new override_writer((int) $this->access->quiz->id))->get_effective($userid);
        $after = $values + $times;
        $problem = '';
        try {
            grants::require_possible($this->access, $this->case, array_diff_key($values, ['sittingid' => 0]));
        } catch (\moodle_exception $e) {
            $problem = $e->getMessage();
        }
        $sitting = $values['sittingid'] ? sittings::get($this->access, $values['sittingid']) : null;
        $extra = $sitting ? suggestion::get_extra($this->access, $userid) : 0;
        $fields = [];
        foreach (array_filter($values, fn($value): bool => $value !== null) as $name => $value) {
            $fields[] = ['name' => $name, 'value' => $value];
        }
        return [
            'date' => util::range((int) $after['timeopen'], (int) $after['timeclose']),
            'room' => $sitting->room ?? '', 'issitting' => (bool) $sitting, 'fields' => $fields, 'problem' => $problem,
            'extra' => $extra ? format_time($extra) : '', 'attempts' => $values['attempts'] ?? 0,
            'clashes' => (new clashes($userid, (int) $this->case->quizid))->get_texts($after['timeopen'], $after['timeclose']),
            'warnings' => warnings::get($this->access, $userid, $values),
        ];
    }

    /**
     * Who did what with this request.
     *
     * @return array
     */
    private function get_history(): array {
        global $DB;
        $names = \core_user\fields::for_name()->get_sql('u')->selects;
        $sql = "SELECT l.id, l.action, l.userid, l.timecreated $names
                  FROM {local_quizmakeup_log} l
             LEFT JOIN {user} u ON u.id = l.userid
                 WHERE l.caseid = ?
              ORDER BY l.id";
        return array_values(array_map(fn(\stdClass $row): array => [
            'date' => util::date((int) $row->timecreated),
            'who' => match (true) {
                (int) $row->userid === 0 => get_string('bythesite', 'local_quizmakeup'),
                $row->firstname === null => get_string('byunknown', 'local_quizmakeup'),
                default => fullname($row),
            },
            'what' => get_string('log_' . $row->action, 'local_quizmakeup'),
        ], $DB->get_records_sql($sql, [$this->case->id])));
    }
}
