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
 * Computes the class heatmap, drop-off window, and rewatch hotspots for an activity and group.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class heatmap {
    /** @var int Minimum started learners required before showing drop-off and hotspots. */
    public const MIN_LEARNERS = 3;

    /** @var int Number of consecutive parts in the sliding drop-off window. */
    private const DROPOFF_WINDOW_PARTS = 5;

    /** @var int Maximum number of rewatch hotspots returned. */
    private const HOTSPOT_LIMIT = 3;

    /** @var int Video duration in milliseconds. */
    private int $durationms;

    /** @var int Number of started learners in the group. */
    private int $started = 0;

    /** @var array Number of started learners whose ranges cover each part's midpoint. */
    private array $reach;

    /** @var array Number of started learners whose play count for each part is 2 or more. */
    private array $rewatchers;

    /** @var array Number of in-progress learners stopped in each part. */
    private array $inprogressparts;

    /** @var int Total number of in-progress learners in the group. */
    private int $inprogresscount = 0;

    /** @var array Range sets for started learners in the group. */
    private array $startedranges = [];

    /**
     * Construct and compute heatmap data for the selected group.
     *
     * @param \stdClass $hndvideo Activity instance record.
     * @param \cm_info $cm Course module info.
     * @param \context_module $context Module context.
     * @param int $groupid Group id (0 for all groups).
     */
    public function __construct(
        \stdClass $hndvideo,
        \cm_info $cm,
        \context_module $context,
        int $groupid = 0
    ) {
        global $DB;

        $this->durationms = max(0, (int)$hndvideo->durationms);
        $this->reach = array_fill(0, play_counts::PARTS, 0);
        $this->rewatchers = array_fill(0, play_counts::PARTS, 0);
        $this->inprogressparts = array_fill(0, play_counts::PARTS, 0);

        $report = new learner_report($hndvideo, $cm, $context, $groupid, learner_report::STATUS_ALL, '');
        [$fields, $from, $where, $params] = $report->get_sql();

        $sql = "SELECT {$fields}, hp.ranges, hp.playcounts
                  FROM {$from}
                 WHERE {$where}";

        $rs = $DB->get_recordset_sql($sql, $params);
        try {
            foreach ($rs as $row) {
                $this->process_learner_row($row);
            }
        } finally {
            $rs->close();
        }
    }

    /**
     * Return the number of learners in the group who have started watching (watchedms > 0).
     *
     * @return int
     */
    public function get_started(): int {
        return $this->started;
    }

    /**
     * Return 100 counts of started learners whose watched ranges cover each part's midpoint.
     *
     * @return array
     */
    public function get_reach(): array {
        return $this->reach;
    }

    /**
     * Return 100 counts of started learners who played each part two or more times.
     *
     * @return array
     */
    public function get_rewatchers(): array {
        return $this->rewatchers;
    }

    /**
     * Find the 5-part window holding the most in-progress learners by their last position.
     *
     * Returns null when durationms is 0, fewer than MIN_LEARNERS have started, or the best
     * window holds fewer than 2 learners. Picks the earliest window on a tie.
     *
     * @return array|null Keys: startms, endms, count, inprogress.
     */
    public function get_dropoff(): ?array {
        if ($this->durationms <= 0 || $this->started < self::MIN_LEARNERS) {
            return null;
        }

        $maxstart = play_counts::PARTS - self::DROPOFF_WINDOW_PARTS;
        $bestcount = 0;
        $beststart = 0;

        for ($start = 0; $start <= $maxstart; $start++) {
            $count = 0;
            for ($offset = 0; $offset < self::DROPOFF_WINDOW_PARTS; $offset++) {
                $count += $this->inprogressparts[$start + $offset];
            }
            if ($count > $bestcount) {
                $bestcount = $count;
                $beststart = $start;
            }
        }

        if ($bestcount < 2) {
            return null;
        }

        return [
            'startms' => play_counts::part_start_ms($beststart, $this->durationms),
            'endms' => play_counts::part_start_ms($beststart + self::DROPOFF_WINDOW_PARTS, $this->durationms),
            'count' => $bestcount,
            'inprogress' => $this->inprogresscount,
        ];
    }

    /**
     * Find up to 3 runs of consecutive parts with rewatchers at or above the threshold.
     *
     * Threshold is max(2, ceil(S * 0.2)). Ordered highest peak first, earliest first on a tie.
     *
     * @return array List of ['startms' => int, 'endms' => int, 'peak' => int].
     */
    public function get_hotspots(): array {
        if ($this->durationms <= 0 || $this->started < self::MIN_LEARNERS) {
            return [];
        }

        $threshold = max(2, intdiv($this->started + 4, 5));
        $runs = [];
        $inrun = false;
        $runstart = 0;
        $runpeak = 0;

        for ($i = 0; $i < play_counts::PARTS; $i++) {
            $value = $this->rewatchers[$i];
            if ($value >= $threshold) {
                if (!$inrun) {
                    $inrun = true;
                    $runstart = $i;
                    $runpeak = $value;
                } else if ($value > $runpeak) {
                    $runpeak = $value;
                }
            } else if ($inrun) {
                $runs[] = [
                    'startpart' => $runstart,
                    'startms' => play_counts::part_start_ms($runstart, $this->durationms),
                    'endms' => play_counts::part_start_ms($i, $this->durationms),
                    'peak' => $runpeak,
                ];
                $inrun = false;
            }
        }

        if ($inrun) {
            $runs[] = [
                'startpart' => $runstart,
                'startms' => play_counts::part_start_ms($runstart, $this->durationms),
                'endms' => play_counts::part_start_ms(play_counts::PARTS, $this->durationms),
                'peak' => $runpeak,
            ];
        }

        usort($runs, static function (array $a, array $b): int {
            if ($a['peak'] !== $b['peak']) {
                return $b['peak'] <=> $a['peak'];
            }
            return $a['startpart'] <=> $b['startpart'];
        });

        $top = array_slice($runs, 0, self::HOTSPOT_LIMIT);
        return array_map(static fn(array $run): array => [
            'startms' => $run['startms'],
            'endms' => $run['endms'],
            'peak' => $run['peak'],
        ], $top);
    }

    /**
     * Count how many started learners watched each chapter in full, using already-loaded ranges.
     *
     * @param array $chapterswithends Chapter entries with startms and endms from chapters::with_ends().
     * @return array Integer counts aligned with the input chapters.
     */
    public function get_chapter_counts(array $chapterswithends): array {
        if (empty($chapterswithends)) {
            return [];
        }
        if ($this->durationms <= 0) {
            return array_fill(0, count($chapterswithends), 0);
        }

        $counts = [];
        foreach ($chapterswithends as $chapter) {
            $startms = (int)$chapter['startms'];
            $endms = (int)$chapter['endms'];
            $count = 0;
            foreach ($this->startedranges as $rangeset) {
                if (chapters::watched_in_full($rangeset, $startms, $endms)) {
                    $count++;
                }
            }
            $counts[] = $count;
        }
        return $counts;
    }

    /**
     * Accumulate a single learner's row into the heatmap counters.
     *
     * @param \stdClass $row Database record from learner_report joined with ranges and playcounts.
     * @return void
     */
    private function process_learner_row(\stdClass $row): void {
        if ((int)$row->watchedms <= 0) {
            return;
        }

        $this->started++;

        if ($this->durationms <= 0) {
            return;
        }

        $rangeset = range_set::from_json($row->ranges);
        $this->startedranges[] = $rangeset;
        $playcounts = play_counts::parse($row->playcounts);

        for ($i = 0; $i < play_counts::PARTS; $i++) {
            if ($rangeset->covers(play_counts::part_midpoint_ms($i, $this->durationms))) {
                $this->reach[$i]++;
            }
            if ($playcounts[$i] >= 2) {
                $this->rewatchers[$i]++;
            }
        }

        if ($row->status === learner_report::STATUS_INPROGRESS) {
            $this->inprogresscount++;
            $part = play_counts::part_for_ms((int)$row->lastpositionms, $this->durationms);
            $this->inprogressparts[$part]++;
        }
    }
}
