<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_hndvideo\local;

/**
 * Pure parser, validator, normaliser, and progress helper for video chapters.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class chapters {
    /** @var int Maximum number of chapters allowed on one activity. */
    public const MAX_CHAPTERS = 50;

    /** @var int Maximum length in characters allowed for a chapter title. */
    public const MAX_TITLE_LENGTH = 100;

    /** @var int Allowance in milliseconds for a chapter to count as watched in full. */
    public const WATCHED_ALLOWANCE_MS = 1000;

    /** @var string Regular expression matching a trimmed chapter line (time, spaces, title). */
    private const LINE_PATTERN = '/^(?:(\d+):([0-5]\d):([0-5]\d)|(\d+):([0-5]\d))\s+(.+)$/';

    /**
     * Parse chapter text into a list of entries, skipping blank and non-matching lines.
     *
     * @param string|null $text Raw chapter text.
     * @return array List of ['startms' => int, 'title' => string].
     */
    public static function parse(?string $text): array {
        if ($text === null || trim($text) === '') {
            return [];
        }

        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
        $chapters = [];
        foreach ($lines as $line) {
            $parsed = self::match_line(trim($line));
            if ($parsed !== null) {
                $chapters[] = $parsed;
            }
        }
        return $chapters;
    }

    /**
     * Validate chapter text against format, title length, ordering, count limit, and known video length.
     *
     * @param string|null $text Raw chapter text.
     * @param int $durationms Known video duration in milliseconds, or 0 when unknown.
     * @return array Plain error messages, empty when valid.
     */
    public static function validate(?string $text, int $durationms): array {
        if ($text === null || trim($text) === '') {
            return [];
        }

        $errors = [];
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
        $previousstartms = null;
        $chaptercount = 0;

        foreach ($lines as $index => $line) {
            $lineno = $index + 1;
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            $parsed = self::match_line($trimmed);
            if ($parsed === null) {
                $errors[] = get_string('chapter_error_format', 'mod_hndvideo', $lineno);
                continue;
            }

            $chaptercount++;

            if (\core_text::strlen($parsed['title']) > self::MAX_TITLE_LENGTH) {
                $errors[] = get_string('chapter_error_titlelength', 'mod_hndvideo', $lineno);
            }

            if ($previousstartms !== null && $parsed['startms'] <= $previousstartms) {
                $errors[] = get_string('chapter_error_order', 'mod_hndvideo', $lineno);
            } else {
                $previousstartms = $parsed['startms'];
            }

            if ($durationms > 0 && $parsed['startms'] >= $durationms) {
                $errors[] = get_string('chapter_error_afterend', 'mod_hndvideo', (object)[
                    'line' => $lineno,
                    'time' => time_format::clock($parsed['startms']),
                    'end' => time_format::clock($durationms),
                ]);
            }
        }

        if ($chaptercount > self::MAX_CHAPTERS) {
            $errors[] = get_string('chapter_error_toomany', 'mod_hndvideo');
        }

        return $errors;
    }

    /**
     * Normalise chapter text into canonical "time title" lines separated by "\n", or null when empty.
     *
     * @param string|null $text Raw chapter text.
     * @return string|null
     */
    public static function normalise(?string $text): ?string {
        $chapters = self::parse($text);
        if (empty($chapters)) {
            return null;
        }

        $lines = [];
        foreach ($chapters as $chapter) {
            $lines[] = time_format::clock($chapter['startms']) . ' ' . $chapter['title'];
        }
        return implode("\n", $lines);
    }

    /**
     * Add endms to each parsed chapter using the next chapter's start or the video duration.
     *
     * @param array $chapters Parsed chapters list from parse().
     * @param int $durationms Video duration in milliseconds.
     * @return array List of ['startms' => int, 'endms' => int, 'title' => string].
     */
    public static function with_ends(array $chapters, int $durationms): array {
        if ($durationms <= 0 || empty($chapters)) {
            return [];
        }

        $valid = [];
        foreach ($chapters as $chapter) {
            $startms = (int)$chapter['startms'];
            if ($startms < $durationms) {
                $valid[] = [
                    'startms' => $startms,
                    'title' => (string)$chapter['title'],
                ];
            }
        }

        $count = count($valid);
        if ($count === 0) {
            return [];
        }

        $result = [];
        for ($i = 0; $i < $count; $i++) {
            $nextstart = ($i + 1 < $count) ? min($durationms, $valid[$i + 1]['startms']) : $durationms;
            $result[] = [
                'startms' => $valid[$i]['startms'],
                'endms' => max($valid[$i]['startms'], $nextstart),
                'title' => $valid[$i]['title'],
            ];
        }
        return $result;
    }

    /**
     * Determine whether a chapter span [startms, endms) counts as watched in full.
     *
     * Allows up to WATCHED_ALLOWANCE_MS (1000 ms) to be missing from the span.
     *
     * @param range_set $ranges Learner's watched ranges.
     * @param int $startms Chapter start in milliseconds.
     * @param int $endms Chapter end in milliseconds.
     * @return bool
     */
    public static function watched_in_full(range_set $ranges, int $startms, int $endms): bool {
        if ($endms <= $startms) {
            return false;
        }
        $covered = $ranges->covered_ms($startms, $endms);
        return $covered > 0 && $covered >= (($endms - $startms) - self::WATCHED_ALLOWANCE_MS);
    }

    /**
     * Match a single trimmed chapter line into startms and title, or null if it does not match.
     *
     * @param string $trimmedline Trimmed single line.
     * @return array|null ['startms' => int, 'title' => string] or null.
     */
    private static function match_line(string $trimmedline): ?array {
        if ($trimmedline === '' || !preg_match(self::LINE_PATTERN, $trimmedline, $matches)) {
            return null;
        }

        if ($matches[1] !== '') {
            $hours = (int)$matches[1];
            $minutes = (int)$matches[2];
            $seconds = (int)$matches[3];
        } else {
            $hours = 0;
            $minutes = (int)$matches[4];
            $seconds = (int)$matches[5];
        }

        $startms = (($hours * 3600) + ($minutes * 60) + $seconds) * 1000;
        $title = trim($matches[6]);
        if ($title === '') {
            return null;
        }

        return [
            'startms' => $startms,
            'title' => $title,
        ];
    }
}
