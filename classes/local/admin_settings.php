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
 * Builds the settings page of the site.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

use lang_string;

/**
 * Settings of the site: which quizzes take part, and a default and a lock for every setting of a quiz.
 */
final class admin_settings {
    /**
     * Fills the page.
     *
     * @param \admin_settingpage $page the page
     */
    public static function add(\admin_settingpage $page): void {
        $page->add(new \admin_setting_configcheckbox(
            'local_quizmakeup/enabled',
            new lang_string('site_enabled', 'local_quizmakeup'),
            new lang_string('site_enabled_desc', 'local_quizmakeup'),
            0
        ));
        $page->add(new \admin_setting_configselect(
            'local_quizmakeup/scope',
            new lang_string('site_scope', 'local_quizmakeup'),
            new lang_string('site_scope_desc', 'local_quizmakeup'),
            repository::SCOPE_CHOSEN,
            array_map(fn(string $key) => new lang_string($key, 'local_quizmakeup'), [
                repository::SCOPE_CHOSEN => 'scope_chosen',
                repository::SCOPE_ALL => 'scope_all',
                repository::SCOPE_CATEGORIES => 'scope_categories',
            ])
        ));
        $categories = new \admin_setting_configmultiselect(
            'local_quizmakeup/categories',
            new lang_string('site_categories', 'local_quizmakeup'),
            new lang_string('site_categories_desc', 'local_quizmakeup'),
            [],
            \core_course_category::make_categories_list()
        );
        $page->add($categories);
        $page->hide_if('local_quizmakeup/categories', 'local_quizmakeup/scope', 'neq', repository::SCOPE_CATEGORIES);
        $page->add(new \admin_setting_configtextarea(
            'local_quizmakeup/reasons',
            new lang_string('site_reasons', 'local_quizmakeup'),
            new lang_string('site_reasons_desc', 'local_quizmakeup'),
            '',
            PARAM_RAW_TRIMMED,
            60,
            6
        ));
        self::add_retention($page);
        self::add_defaults($page);
    }

    /**
     * How long private data is kept.
     *
     * @param \admin_settingpage $page the page
     */
    private static function add_retention(\admin_settingpage $page): void {
        $page->add(new \admin_setting_heading(
            'local_quizmakeup/retention',
            new lang_string('site_retention', 'local_quizmakeup'),
            new lang_string('site_retention_desc', 'local_quizmakeup')
        ));
        foreach (retention::DEFAULTS as $name => $days) {
            $page->add(new \admin_setting_configtext(
                "local_quizmakeup/$name",
                new lang_string($name, 'local_quizmakeup'),
                new lang_string($name . '_desc', 'local_quizmakeup'),
                $days,
                PARAM_INT,
                5
            ));
        }
    }

    /**
     * Adds a default with a lock for every setting of a quiz.
     *
     * @param \admin_settingpage $page the page
     */
    private static function add_defaults(\admin_settingpage $page): void {
        $page->add(new \admin_setting_heading(
            'local_quizmakeup/defaults',
            new lang_string('site_defaults', 'local_quizmakeup'),
            new lang_string('site_defaults_desc', 'local_quizmakeup')
        ));
        foreach (settings::factory_defaults() as $name => $default) {
            $id = 'local_quizmakeup/def_' . $name;
            $label = new lang_string('set_' . $name, 'local_quizmakeup');
            $help = new lang_string('set_' . $name . '_help', 'local_quizmakeup');
            $range = settings::range($name);
            if ($range === [0, 1]) {
                $setting = new \admin_setting_configcheckbox($id, $label, $help, $default);
            } else if ($range) {
                $setting = new \admin_setting_configtext($id, $label, $help, $default, PARAM_INT, 5);
            } else if ($name === 'documents') {
                $setting = new \admin_setting_configselect($id, $label, $help, $default, settings::document_choices());
            } else {
                $setting = new \admin_setting_configtextarea($id, $label, $help, $default, PARAM_RAW_TRIMMED, 60, 3);
            }
            $setting->set_locked_flag_options(\admin_setting_flag::ENABLED, false);
            $page->add($setting);
        }
    }
}
