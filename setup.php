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
 * Settings of the makeup requests of a quiz.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_quizmakeup\form\setup_form;
use local_quizmakeup\local\page;
use local_quizmakeup\local\presets;
use local_quizmakeup\local\repository;
use local_quizmakeup\local\settings;

$id = required_param('id', PARAM_INT);
$preset = optional_param('preset', '', PARAM_ALPHANUMEXT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'quiz');
require_login($course, false, $cm);

$access = page::open('setup', $id, 'settings_title');
$access->require('managesittings');
$url = page::url('setup', $id);

$all = presets::get_all();
$canshare = has_capability('moodle/site:config', context_system::instance());
$action = optional_param('action', '', PARAM_ALPHA);
if ($action !== '') {
    // Presets belong to the site, so the right in this quiz is not enough.
    require_capability('moodle/site:config', context_system::instance());
    require_sesskey();
    if ($action === 'keep') {
        try {
            presets::save(required_param('label', PARAM_RAW_TRIMMED), $access->settings());
        } catch (moodle_exception $e) {
            redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
        }
        redirect($url, get_string('preset_saved', 'local_quizmakeup'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($action === 'drop' && ($all[$preset]['own'] ?? false)) {
        presets::delete($preset);
        redirect($url, get_string('preset_deleted', 'local_quizmakeup'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    redirect($url);
}

// A preset only fills in the form. Nothing counts before it is saved.
$values = $access->settings()->all();
if (isset($all[$preset])) {
    $values = (new settings($all[$preset]['values']))->all();
} else {
    $preset = '';
}
// The address is given as text: a form drops the parameters of an address object.
$form = new setup_form($url->out(false), null, 'post', '', ['class' => 'quizmakeup-form']);
$form->set_data(['id' => $id, 'preset' => $preset, 'enabled' => (int) ($preset !== '' || $access->is_on())] + $values);
if ($data = $form->get_data()) {
    // Fields that are hidden in the form are not sent. They keep what is stored.
    $changes = array_intersect_key((array) $data, array_flip(settings::names()));
    $chosen = $data->preset !== '' ? $data->preset : ($access->row->preset ?? null);
    repository::save($access, (bool) $data->enabled, new settings($changes + $access->settings()->all()), $chosen);
    redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$presets = [];
foreach ($all as $name => $entry) {
    $presets[] = [
        'name' => $entry['label'], 'text' => $entry['text'], 'preset' => $name, 'candelete' => $canshare && $entry['own'],
        'url' => page::url('setup', $id, ['preset' => $name])->out(false),
        'active' => $preset === $name,
    ];
}
echo $OUTPUT->header();
echo $OUTPUT->render(new \local_quizmakeup\output\staff_nav($access, 'setup'));
echo $OUTPUT->render_from_template('local_quizmakeup/setup', [
    'presets' => $presets, 'filled' => $preset !== '', 'form' => $form->render(),
    'canshare' => $canshare && $access->row, 'action' => page::url('setup', $id)->out(false), 'id' => $id, 'sesskey' => sesskey(),
]);
echo $OUTPUT->footer();
