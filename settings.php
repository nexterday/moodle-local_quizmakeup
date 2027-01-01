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
 * Settings of the site.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_quizmakeup', new lang_string('pluginname', 'local_quizmakeup'));
    $ADMIN->add('localplugins', $settings);

    if ($ADMIN->fulltree) {
        \local_quizmakeup\local\admin_settings::add($settings);
    }
}

if (get_config('local_quizmakeup', 'enabled')) {
    $ADMIN->add('reports', new admin_externalpage(
        'local_quizmakeup_office',
        new lang_string('office', 'local_quizmakeup'),
        new moodle_url('/local/quizmakeup/office.php', ['category' => 0]),
        \local_quizmakeup\local\overview::RIGHT
    ));
}
