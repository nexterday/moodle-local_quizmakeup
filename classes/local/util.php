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
 * Small helpers.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_quizmakeup\local;

/**
 * Time, texts and locks, in one place so that tests can replace the clock.
 */
final class util {
    /**
     * The present time.
     *
     * @return int
     */
    public static function now(): int {
        return \core\di::get(\core\clock::class)->time();
    }

    /**
     * Cleans a text somebody typed into a plain field: valid letters, no control characters, a limited length.
     *
     * Signs such as "<" stay. The output escapes them.
     *
     * @param string $text what was typed
     * @param int $limit most characters
     * @return string
     */
    public static function clean_text(string $text, int $limit): string {
        $text = str_replace(["\r\n", "\r"], "\n", fix_utf8($text));
        $text = (string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $text);
        return \core_text::substr(trim($text), 0, $limit);
    }

    /**
     * A moment as text for the person who reads it.
     *
     * @param int $time the moment
     * @return string
     */
    public static function date(int $time): string {
        return userdate($time, get_string('strftimedaydatetime', 'langconfig'));
    }

    /**
     * From when to when something is open, as short as possible.
     *
     * @param int $from begin, 0 for none
     * @param int $to end, 0 for none
     * @return string
     */
    public static function range(int $from, int $to): string {
        if (!$from || !$to) {
            return $to ? get_string('range_until', 'local_quizmakeup', self::date($to)) : self::date($from);
        }
        $sameday = userdate($from, '%Y-%m-%d') === userdate($to, '%Y-%m-%d');
        $end = $sameday ? userdate($to, get_string('strftimetime', 'langconfig')) : self::date($to);
        return get_string('range', 'local_quizmakeup', ['from' => self::date($from), 'to' => $end]);
    }

    /**
     * Runs something while nobody else works on the same thing.
     *
     * @param string $key what is worked on, for example "case-12"
     * @param callable $work what to do
     * @return mixed what $work returns
     */
    public static function locked(string $key, callable $work): mixed {
        $lock = \core\lock\lock_config::get_lock_factory('local_quizmakeup')->get_lock($key, 10);
        if (!$lock) {
            throw new \moodle_exception('error_busy', 'local_quizmakeup');
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }
}
