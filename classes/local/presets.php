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
 * Presets of the site.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * Built-in presets, and those an administrator has saved from a quiz.
 */
final class presets {
    /** @var int most presets of a site, so that the choice stays readable */
    private const MOST = 12;

    /** @var string begin of the name of a preset of the site */
    private const PREFIX = 'site';

    /**
     * All presets.
     *
     * @return array name => label, text, values and own (saved on this site); label and text are not escaped
     */
    public static function get_all(): array {
        $all = [];
        foreach (settings::PRESETS as $name => $values) {
            $all[$name] = [
                'label' => get_string('preset_' . $name, 'local_quizmakeup'),
                'text' => get_string('preset_' . $name . '_desc', 'local_quizmakeup'), 'values' => $values, 'own' => false,
            ];
        }
        foreach (self::read() as $name => $preset) {
            $text = get_string('preset_own', 'local_quizmakeup');
            $all[$name] = ['label' => $preset['label'], 'text' => $text, 'values' => $preset['values'], 'own' => true];
        }
        return $all;
    }

    /**
     * Saves settings as a preset. The same label replaces the older one.
     *
     * @param string $label what people read
     * @param settings $settings the settings
     */
    public static function save(string $label, settings $settings): void {
        $label = util::clean_text($label, 100);
        if ($label === '') {
            throw new \moodle_exception('required');
        }
        self::change(function (array $presets) use ($label, $settings): array {
            $name = array_search($label, array_column($presets, 'label', 'name'), true);
            if (!$name) {
                if (count($presets) >= self::MOST) {
                    throw new \moodle_exception('error_presets', 'local_quizmakeup', '', self::MOST);
                }
                $numbers = array_map(fn(string $name): int => (int) substr($name, strlen(self::PREFIX)), array_keys($presets));
                $name = self::PREFIX . (max([0, ...$numbers]) + 1);
            }
            return [$name => ['name' => $name, 'label' => $label, 'values' => $settings->all()]] + $presets;
        });
    }

    /**
     * Deletes a preset of the site. Quizzes that have used it keep their settings.
     *
     * @param string $name name of the preset
     */
    public static function delete(string $name): void {
        self::change(fn(array $presets): array => array_diff_key($presets, [$name => true]));
    }

    /**
     * Changes the stored list while nobody else does.
     *
     * @param callable $work gets the list and gives back the new one
     */
    private static function change(callable $work): void {
        util::locked('presets', function () use ($work) {
            $presets = $work(self::read());
            ksort($presets, SORT_NATURAL);
            set_config('presets', json_encode(array_values($presets), JSON_THROW_ON_ERROR), 'local_quizmakeup');
        });
    }

    /**
     * Reads the stored list. Whatever does not look like a preset is left out.
     *
     * @return array name => name, label, values
     */
    private static function read(): array {
        $stored = json_decode((string) get_config('local_quizmakeup', 'presets'), true);
        $presets = [];
        foreach (is_array($stored) ? $stored : [] as $preset) {
            $name = $preset['name'] ?? '';
            if (is_string($name) && preg_match('/^site\d+$/', $name) && is_array($preset['values'] ?? null)) {
                $label = util::clean_text((string) ($preset['label'] ?? $name), 100);
                $presets[$name] = ['name' => $name, 'label' => $label, 'values' => $preset['values']];
            }
        }
        return $presets;
    }
}
