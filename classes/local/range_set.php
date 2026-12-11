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
 * Pure value object holding sorted, merged watched time ranges in milliseconds.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class range_set {
    /** @var int Maximum gap in milliseconds between two ranges that gets joined together. */
    public const JOIN_GAP_MS = 500;

    /** @var array Sorted list of [startms, endms] pairs. */
    private array $ranges = [];

    /**
     * Construct a range set from an optional list of [startms, endms] pairs.
     *
     * @param array $ranges Initial ranges as [startms, endms] pairs.
     */
    public function __construct(array $ranges = []) {
        foreach ($ranges as $range) {
            if (!is_array($range) || count($range) < 2) {
                continue;
            }
            $start = max(0, (int)$range[0]);
            $end = (int)$range[1];
            if ($end > $start) {
                $this->ranges[] = [$start, $end];
            }
        }
        $this->merge();
    }

    /**
     * Create a range_set instance from a JSON-encoded string.
     *
     * @param string|null $json JSON array of [startms, endms] pairs.
     * @return self
     */
    public static function from_json(?string $json): self {
        if ($json === null || $json === '') {
            return new self([]);
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return new self([]);
        }
        return new self($decoded);
    }

    /**
     * Add a watched time range and merge overlaps and gaps of JOIN_GAP_MS or less.
     *
     * @param int $startms Start position in milliseconds.
     * @param int $endms End position in milliseconds.
     * @return void
     */
    public function add_range(int $startms, int $endms): void {
        $startms = max(0, $startms);
        if ($endms <= $startms) {
            return;
        }
        $this->ranges[] = [$startms, $endms];
        $this->merge();
    }

    /**
     * Return all stored merged ranges.
     *
     * @return array List of [startms, endms] pairs.
     */
    public function get_ranges(): array {
        return $this->ranges;
    }

    /**
     * Encode the ranges as JSON.
     *
     * @return string
     */
    public function to_json(): string {
        return json_encode($this->ranges);
    }

    /**
     * Return total unique watched milliseconds across all ranges.
     *
     * @return int
     */
    public function get_total_ms(): int {
        $total = 0;
        foreach ($this->ranges as [$start, $end]) {
            $total += ($end - $start);
        }
        return $total;
    }

    /**
     * Return the end of the range that starts the video, or 0 if nothing has been watched from the start.
     *
     * Playback rarely starts at exactly 0 ms, so a first range starting within JOIN_GAP_MS counts as the start.
     *
     * @return int
     */
    public function get_frontier_ms(): int {
        if (empty($this->ranges)) {
            return 0;
        }
        if ($this->ranges[0][0] <= self::JOIN_GAP_MS) {
            return $this->ranges[0][1];
        }
        return 0;
    }

    /**
     * Return unwatched gaps between 0 and durationms.
     *
     * Gaps of JOIN_GAP_MS or less are left out, as they are between watched parts, so a few
     * milliseconds missed at the very start or end do not count as a part still to watch.
     *
     * @param int $durationms Total video duration in milliseconds.
     * @return array List of [startms, endms] gap pairs.
     */
    public function get_gaps(int $durationms): array {
        if ($durationms <= 0) {
            return [];
        }
        $cursor = 0;
        $gaps = [];
        foreach ($this->ranges as [$start, $end]) {
            if ($start >= $durationms) {
                break;
            }
            if (min($start, $durationms) - $cursor > self::JOIN_GAP_MS) {
                $gaps[] = [$cursor, min($start, $durationms)];
            }
            $cursor = max($cursor, min($end, $durationms));
        }
        if ($durationms - $cursor > self::JOIN_GAP_MS) {
            $gaps[] = [$cursor, $durationms];
        }
        return $gaps;
    }

    /**
     * Return the first unwatched gap at or after the given position, or null if none exists.
     *
     * @param int $timems Reference time position in milliseconds.
     * @param int $durationms Total video duration in milliseconds.
     * @return array|null [startms, endms] or null if no gap exists at or after $timems.
     */
    public function get_first_gap_at_or_after(int $timems, int $durationms): ?array {
        $timems = max(0, $timems);
        foreach ($this->get_gaps($durationms) as $gap) {
            if ($gap[1] > $timems) {
                return $gap;
            }
        }
        return null;
    }

    /**
     * Check whether a position in milliseconds falls inside a stored range (start inclusive, end exclusive).
     *
     * @param int $ms Position in milliseconds.
     * @return bool
     */
    public function covers(int $ms): bool {
        foreach ($this->ranges as [$start, $end]) {
            if ($ms < $start) {
                return false;
            }
            if ($ms < $end) {
                return true;
            }
        }
        return false;
    }

    /**
     * Return total watched milliseconds inside the half-open span [startms, endms).
     *
     * @param int $startms Span start in milliseconds.
     * @param int $endms Span end in milliseconds.
     * @return int
     */
    public function covered_ms(int $startms, int $endms): int {
        if ($endms <= $startms) {
            return 0;
        }
        $covered = 0;
        foreach ($this->ranges as [$rstart, $rend]) {
            if ($rend <= $startms) {
                continue;
            }
            if ($rstart >= $endms) {
                break;
            }
            $overlapstart = max($startms, $rstart);
            $overlapend = min($endms, $rend);
            if ($overlapend > $overlapstart) {
                $covered += ($overlapend - $overlapstart);
            }
        }
        return $covered;
    }

    /**
     * Sort and merge overlapping or nearly adjacent ranges.
     *
     * @return void
     */
    private function merge(): void {
        if (count($this->ranges) <= 1) {
            return;
        }
        usort($this->ranges, static function (array $a, array $b): int {
            if ($a[0] !== $b[0]) {
                return $a[0] <=> $b[0];
            }
            return $a[1] <=> $b[1];
        });

        $merged = [];
        foreach ($this->ranges as [$start, $end]) {
            if (empty($merged)) {
                $merged[] = [$start, $end];
                continue;
            }
            $last = count($merged) - 1;
            if ($start <= ($merged[$last][1] + self::JOIN_GAP_MS)) {
                $merged[$last][1] = max($merged[$last][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }
        $this->ranges = $merged;
    }
}
