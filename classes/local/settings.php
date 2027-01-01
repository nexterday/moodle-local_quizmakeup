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
 * What can be set for a quiz.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * The settings of a quiz as one checked value.
 *
 * They come from a form, a preset, the site or a backup file somebody may have edited. Each way goes through clean(), so
 * the rest of the plugin never meets an unknown name or a number out of range.
 */
final class settings {
    /** @var int format of the stored JSON; raise it when the meaning of a name changes */
    public const VERSION = 1;

    /** @var string no document is asked for */
    public const DOC_NONE = 'none';

    /** @var string the document is shown in person, staff only tick it off */
    public const DOC_PERSON = 'person';

    /** @var string the document is uploaded */
    public const DOC_UPLOAD = 'upload';

    /** @var array name => default, lowest and highest number; true and false are numbers from 0 to 1 */
    private const NUMBERS = [
        // Who asks, and when.
        'studentform' => [1, 0, 1],
        'askahead' => [1, 0, 1],
        'askafter' => [7, 0, 365],
        'later' => [1, 0, 1],
        'maxrequests' => [2, 1, 20],
        'freetext' => [1, 0, 1],
        // How it is decided.
        'twosteps' => [0, 0, 1],
        'docdays' => [14, 1, 90],
        'settimelimit' => [1, 0, 1],
        'setattempt' => [1, 0, 1],
        'suggestdays' => [7, 1, 60],
        // Granted without a person.
        'autogrant' => [0, 0, 1],
        'autoahead' => [1, 0, 1],
        'autolimit' => [1, 1, 20],
        'autodays' => [14, 1, 60],
        // Reminders. 0 switches one off.
        'remindhours' => [24, 0, 168],
        'staffdays' => [3, 0, 60],
    ];

    /** @var array built-in presets: what differs from the defaults */
    public const PRESETS = [
        'simple' => [],
        'office' => ['twosteps' => 1, 'documents' => self::DOC_PERSON, 'freetext' => 0, 'later' => 0, 'maxrequests' => 3],
        'school' => ['studentform' => 0, 'later' => 0, 'staffdays' => 0],
    ];

    /** @var array the checked values */
    private array $values;

    /**
     * Takes values from anywhere.
     *
     * @param array $values name => value; what is missing gets the default of the site
     */
    public function __construct(array $values = []) {
        $site = self::site_defaults();
        $this->values = self::clean($values + $site);
        foreach (array_keys($site) as $name) {
            if (self::is_locked($name)) {
                $this->values[$name] = $site[$name];
            }
        }
    }

    /**
     * Reads the stored form.
     *
     * @param string|null $json what to_json() has written
     * @return self
     */
    public static function from_json(?string $json): self {
        $values = json_decode((string) $json, true);
        return new self(is_array($values) ? $values : []);
    }

    /**
     * The form for the database.
     *
     * @return string
     */
    public function to_json(): string {
        return json_encode(['version' => self::VERSION] + $this->values, JSON_THROW_ON_ERROR);
    }

    /**
     * One value.
     *
     * @param string $name name of the setting
     * @return int|string
     */
    public function get(string $name): int|string {
        return $this->values[$name] ?? throw new \coding_exception("Unknown setting: $name");
    }

    /**
     * Whether something is switched on.
     *
     * @param string $name name of the setting
     * @return bool
     */
    public function is_on(string $name): bool {
        return (bool) $this->get($name);
    }

    /**
     * All values.
     *
     * @return array
     */
    public function all(): array {
        return $this->values;
    }

    /**
     * Names of all settings.
     *
     * @return string[]
     */
    public static function names(): array {
        return [...array_keys(self::NUMBERS), 'documents', 'instructions'];
    }

    /**
     * Lowest and highest value of a number.
     *
     * @param string $name name of the setting
     * @return array|null null when it is no number
     */
    public static function range(string $name): ?array {
        return isset(self::NUMBERS[$name]) ? array_slice(self::NUMBERS[$name], 1) : null;
    }

    /**
     * Ways to deal with documents, for a form.
     *
     * @return string[]
     */
    public static function document_choices(): array {
        return [
            self::DOC_NONE => get_string('documents_none', 'local_quizmakeup'),
            self::DOC_PERSON => get_string('documents_person', 'local_quizmakeup'),
            self::DOC_UPLOAD => get_string('documents_upload', 'local_quizmakeup'),
        ];
    }

    /**
     * The defaults that come with the plugin.
     *
     * @return array
     */
    public static function factory_defaults(): array {
        return array_map(fn(array $number): int => $number[0], self::NUMBERS)
            + ['documents' => self::DOC_NONE, 'instructions' => ''];
    }

    /**
     * The defaults of the site. Names the administrator has never saved keep the value of the plugin.
     *
     * @return array
     */
    public static function site_defaults(): array {
        $values = self::factory_defaults();
        foreach (array_keys($values) as $name) {
            $stored = get_config('local_quizmakeup', 'def_' . $name);
            if ($stored !== false) {
                $values[$name] = $stored;
            }
        }
        return self::clean($values);
    }

    /**
     * Whether the administrator has locked a setting for all quizzes.
     *
     * @param string $name name of the setting
     * @return bool
     */
    public static function is_locked(string $name): bool {
        return (bool) get_config('local_quizmakeup', 'def_' . $name . '_locked');
    }

    /**
     * Leaves only known names with values in their range.
     *
     * @param array $values values from anywhere
     * @return array
     */
    private static function clean(array $values): array {
        $clean = [];
        foreach (self::NUMBERS as $name => [$default, $lowest, $highest]) {
            $value = $values[$name] ?? $default;
            $clean[$name] = is_numeric($value) ? max($lowest, min($highest, (int) $value)) : $default;
        }
        $documents = $values['documents'] ?? self::DOC_NONE;
        $known = [self::DOC_NONE, self::DOC_PERSON, self::DOC_UPLOAD];
        $clean['documents'] = in_array($documents, $known, true) ? $documents : self::DOC_NONE;
        $text = $values['instructions'] ?? '';
        $clean['instructions'] = is_string($text) ? util::clean_text($text, 2000) : '';
        return $clean;
    }
}
