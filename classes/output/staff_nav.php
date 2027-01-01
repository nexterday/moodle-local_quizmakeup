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
 * Links between the pages for staff.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\output;

use local_quizmakeup\local\access;
use local_quizmakeup\local\page;

/**
 * Shows only pages the person may open.
 */
final class staff_nav implements \core\output\named_templatable, \core\output\renderable {
    /** @var array page => rights, of which one is enough */
    private const PAGES = [
        'cases' => ['decide', 'checkreason'],
        'new' => ['decide', 'checkreason'],
        'bulk' => ['decide'],
        'sittings' => ['managesittings', 'attendance'],
        'setup' => ['managesittings'],
    ];

    /**
     * Prepares the links.
     *
     * @param access $access the quiz
     * @param string $active the present page
     */
    public function __construct(
        /** @var access the quiz */
        private readonly access $access,
        /** @var string the present page */
        private readonly string $active
    ) {
    }

    #[\Override]
    public function get_template_name(\renderer_base $renderer): string {
        return 'local_quizmakeup/staff_nav';
    }

    /**
     * Data for the template.
     *
     * @param \renderer_base $output the renderer
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $links = [];
        foreach (self::PAGES as $name => $rights) {
            if (array_filter($rights, fn(string $right): bool => $this->access->can($right))) {
                $links[] = [
                    'url' => page::url($name, (int) $this->access->cm->id)->out(false),
                    'label' => get_string('nav_' . $name, 'local_quizmakeup'), 'active' => $name === $this->active,
                ];
            }
        }
        return ['links' => $links];
    }
}
