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
 * The state of a request, as the student sees it.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\output;

use local_quizmakeup\local\access;
use local_quizmakeup\local\cases;
use local_quizmakeup\local\documents;
use local_quizmakeup\local\reasons;
use local_quizmakeup\local\settings;
use local_quizmakeup\local\sittings;
use local_quizmakeup\local\util;

/**
 * Says in one sentence what has happened to a request and what comes next.
 */
final class request_state implements \core\output\named_templatable, \core\output\renderable {
    /**
     * Prepares the state.
     *
     * @param access $access the quiz
     * @param \stdClass[] $cases the requests of one person, the newest first, at least one
     */
    public function __construct(
        /** @var access the quiz */
        private readonly access $access,
        /** @var \stdClass[] the requests of one person, the newest first */
        private readonly array $cases
    ) {
    }

    #[\Override]
    public function get_template_name(\renderer_base $renderer): string {
        return 'local_quizmakeup/request_state';
    }

    /**
     * Headline and sentence for the newest request.
     *
     * @return array title, text, tone (for the colour)
     */
    public function get_summary(): array {
        $case = $this->cases[0];
        $state = $case->misses && in_array($case->state, cases::OPEN, true) ? 'absent' : $case->state;
        if ($state === cases::WITHDRAWN && (int) $case->openedby !== (int) $case->userid) {
            $state = 'takenback';
        }
        $a = ['sent' => util::date((int) $case->timecreated), 'decided' => util::date((int) $case->timedecided), 'date' => ''];
        if ($state === cases::GRANTED) {
            // What applies now, not what was granted: somebody may have changed it by hand since.
            $times = $this->access->overrides()->get_effective((int) $case->userid);
            $a['date'] = util::range($times['timeopen'], $times['timeclose']);
            if ($times['timeclose'] && $times['timeclose'] <= util::now()) {
                $state = 'over';
            }
        }
        $tones = [cases::SENT => 'info', 'absent' => 'warning', cases::CHECKED => 'info', cases::GRANTED => 'success'];
        return [
            'title' => get_string("state_{$state}_title", 'local_quizmakeup', $a),
            'text' => get_string("state_$state", 'local_quizmakeup', $a),
            'tone' => $tones[$state] ?? 'secondary',
        ];
    }

    /**
     * Data for the template.
     *
     * @param \renderer_base $output the renderer
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $case = $this->cases[0];
        $sitting = $case->state === cases::GRANTED && $case->sittingid
            ? (sittings::get_all((int) $case->quizid)[$case->sittingid] ?? null) : null;
        $earlier = array_map(fn(\stdClass $old): array => [
            'date' => util::date((int) $old->timecreated),
            'state' => get_string('state_' . $old->state . '_short', 'local_quizmakeup'),
        ], array_slice($this->cases, 1));
        $shows = $case->docstate !== documents::NONE && $case->state !== cases::WITHDRAWN
            && ($case->docstate !== documents::MISSING || $this->access->settings()->get('documents') !== settings::DOC_NONE);
        $due = util::date((int) $case->docdue);
        return $this->get_summary() + [
            'document' => $shows ? get_string('docown_' . $case->docstate, 'local_quizmakeup', $due) : '',
            'files' => documents::get_links($this->access, $case),
            'reason' => reasons::label($case->reason),
            'reasontext' => (string) $case->reasontext,
            'wanted' => $case->wanted ? util::date((int) $case->wanted) : '',
            'room' => (string) ($sitting->room ?? ''),
            'note' => (string) ($sitting->note ?? ''),
            'answer' => (string) $case->answer,
            'openedbystaff' => (int) $case->openedby !== (int) $case->userid,
            'hasearlier' => (bool) $earlier,
            'earlier' => $earlier,
        ];
    }
}
