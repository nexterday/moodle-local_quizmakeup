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
 * The list of reasons a student can choose from.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * The short list of reasons.
 *
 * The site can write its own list. A case stores the line itself, not its number, so that a later change of the list does
 * not change what somebody has said. Built-in reasons are stored as "@key" and shown in the language of the reader.
 */
final class reasons {
    /** @var string stands for a reason that was deleted after some time */
    public const REMOVED = '@removed';

    /** @var string[] used while the site has no list of its own */
    private const BUILTIN = ['ill', 'family', 'otherexam', 'technical', 'else'];

    /**
     * The reasons to choose from.
     *
     * @return string[] what is stored => what is shown, safe for HTML
     */
    public static function choices(): array {
        $lines = preg_split('/\R/', (string) get_config('local_quizmakeup', 'reasons'), -1, PREG_SPLIT_NO_EMPTY);
        $lines = array_filter(array_map(fn(string $line): string => util::clean_text($line, 255), $lines));
        $keys = $lines ?: array_map(fn(string $key): string => '@' . $key, self::BUILTIN);
        return array_combine($keys, array_map([self::class, 'label'], $keys));
    }

    /**
     * A stored reason as text.
     *
     * @param string $stored what the case holds
     * @return string safe for HTML
     */
    public static function label(string $stored): string {
        if ($stored === self::REMOVED) {
            return get_string('reason_removed', 'local_quizmakeup');
        }
        $key = substr($stored, 1);
        if (str_starts_with($stored, '@') && in_array($key, self::BUILTIN, true)) {
            return get_string('reason_' . $key, 'local_quizmakeup');
        }
        return format_string($stored, true, ['context' => \context_system::instance()]);
    }
}
