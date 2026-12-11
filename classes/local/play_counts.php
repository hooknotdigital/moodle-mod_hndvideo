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
 * Pure arithmetic and serialisation for 100-part video play counts.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class play_counts {
    /** @var int Number of equal parts the video is split into. */
    public const PARTS = 100;

    /** @var int Maximum play count stored per part. */
    public const MAX_COUNT = 999;

    /**
     * Parse a stored comma-separated playcounts string into 100 integers.
     *
     * Returns 100 zeros when null, empty, or malformed.
     *
     * @param string|null $stored Stored comma-separated counts or null.
     * @return array List of 100 whole numbers.
     */
    public static function parse(?string $stored): array {
        if ($stored === null || $stored === '') {
            return array_fill(0, self::PARTS, 0);
        }

        $items = explode(',', $stored);
        if (count($items) !== self::PARTS) {
            return array_fill(0, self::PARTS, 0);
        }

        $counts = [];
        foreach ($items as $item) {
            if (preg_match('/^\d+$/', $item) !== 1) {
                return array_fill(0, self::PARTS, 0);
            }
            $counts[] = min(self::MAX_COUNT, (int)$item);
        }

        return $counts;
    }

    /**
     * Add 1 to every part whose midpoint falls within [startms, endms) clamped to durationms.
     *
     * @param array $counts Existing list of 100 counts.
     * @param int $startms Segment start in milliseconds.
     * @param int $endms Segment end in milliseconds.
     * @param int $durationms Total video duration in milliseconds.
     * @return array Updated list of 100 counts.
     */
    public static function add_segment(array $counts, int $startms, int $endms, int $durationms): array {
        $result = self::normalise($counts);
        if ($durationms <= 0) {
            return $result;
        }

        $startms = max(0, $startms);
        $endms = min($durationms, $endms);
        if ($endms <= $startms) {
            return $result;
        }

        for ($i = 0; $i < self::PARTS; $i++) {
            $midpoint = self::part_midpoint_ms($i, $durationms);
            if ($midpoint >= $startms && $midpoint < $endms && $result[$i] < self::MAX_COUNT) {
                $result[$i]++;
            }
        }

        return $result;
    }

    /**
     * Serialise 100 counts as a comma-separated string.
     *
     * @param array $counts List of 100 counts.
     * @return string
     */
    public static function to_string(array $counts): string {
        return implode(',', self::normalise($counts));
    }

    /**
     * Return the start timestamp in milliseconds for part index (0 to 99, or 100 for durationms).
     *
     * @param int $part Part index.
     * @param int $durationms Total video duration in milliseconds.
     * @return int
     */
    public static function part_start_ms(int $part, int $durationms): int {
        if ($durationms <= 0 || $part <= 0) {
            return 0;
        }
        if ($part >= self::PARTS) {
            return $durationms;
        }
        return intdiv($part * $durationms, self::PARTS);
    }

    /**
     * Return the midpoint timestamp in milliseconds for part index (0 to 99).
     *
     * @param int $part Part index (0 to 99).
     * @param int $durationms Total video duration in milliseconds.
     * @return int
     */
    public static function part_midpoint_ms(int $part, int $durationms): int {
        if ($durationms <= 0) {
            return 0;
        }
        $part = max(0, min(self::PARTS - 1, $part));
        return intdiv((2 * $part + 1) * $durationms, 2 * self::PARTS);
    }

    /**
     * Return the part index (0 to 99) holding the given playback position in milliseconds.
     *
     * A position equal to or beyond durationms maps to part 99.
     *
     * @param int $positionms Playback position in milliseconds.
     * @param int $durationms Total video duration in milliseconds.
     * @return int
     */
    public static function part_for_ms(int $positionms, int $durationms): int {
        if ($durationms <= 0 || $positionms <= 0) {
            return 0;
        }
        if ($positionms >= $durationms) {
            return self::PARTS - 1;
        }
        for ($i = self::PARTS - 1; $i >= 0; $i--) {
            if ($positionms >= self::part_start_ms($i, $durationms)) {
                return $i;
            }
        }
        return 0;
    }

    /**
     * Normalise an array to exactly 100 integers clamped to 0..MAX_COUNT.
     *
     * @param array $counts Input counts array.
     * @return array
     */
    private static function normalise(array $counts): array {
        $result = [];
        for ($i = 0; $i < self::PARTS; $i++) {
            $value = isset($counts[$i]) ? (int)$counts[$i] : 0;
            $result[] = max(0, min(self::MAX_COUNT, $value));
        }
        return $result;
    }
}
