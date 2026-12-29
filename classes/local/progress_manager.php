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
 * Manages server-validated video watching progress and completion updates.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress_manager {
    /** @var int Maximum number of segments accepted in a single report call. */
    public const MAX_SEGMENTS = 20;

    /** @var int Maximum length in milliseconds allowed for a single segment. */
    public const MAX_SEGMENT_MS = 60000;

    /** @var int Tolerance in milliseconds beyond durationms for the end of a segment. */
    public const END_TOLERANCE_MS = 1000;

    /** @var int Tolerance in milliseconds beyond frontierms when noskip is enabled. */
    public const SKIP_TOLERANCE_MS = 2000;

    /** @var int Clock budget tolerance in milliseconds per report call. */
    public const CLOCK_TOLERANCE_MS = 2000;

    /**
     * @var int Most seconds not used by one report that are kept for the next reports of the same page.
     * The player keeps up to 200 parts of 10 seconds to send later (MAX_PENDING in amd/src/player.js).
     */
    public const MAX_UNUSED_SEC = 2000;

    /** @var int Seconds after a start or report in which another start leaves the time as it is. */
    public const START_KEEP_SEC = 60;

    /**
     * Fetch a learner's existing progress record, or null if none exists.
     *
     * @param int $hndvideoid Activity instance ID.
     * @param int $userid User ID.
     * @return \stdClass|null
     */
    public static function get_progress(int $hndvideoid, int $userid): ?\stdClass {
        global $DB;
        $record = $DB->get_record('hndvideo_progress', [
            'hndvideoid' => $hndvideoid,
            'userid' => $userid,
        ]);
        return $record ?: null;
    }

    /**
     * Start or resume a watching session for a learner and record timelastreport.
     *
     * Opening the page starts the session and the player's own call follows. On a slow server that call arrives when
     * the learner is already watching; moving the time on then would make the first part look too fast.
     *
     * @param \stdClass $hndvideo Activity instance record.
     * @param int $userid User ID.
     * @return \stdClass Saved progress record.
     */
    public static function start_watching(\stdClass $hndvideo, int $userid): \stdClass {
        global $DB;

        $lockfactory = \core\lock\lock_config::get_lock_factory('mod_hndvideo_progress');
        $lock = $lockfactory->get_lock("{$hndvideo->id}_{$userid}", 5);
        if (!$lock) {
            throw new \moodle_exception('locktimeout', 'error');
        }

        try {
            $now = \core\di::get(\core\clock::class)->time();
            $record = $DB->get_record('hndvideo_progress', [
                'hndvideoid' => $hndvideo->id,
                'userid' => $userid,
            ]);

            if ($record) {
                if ((int)$record->timelastreport > 0 && $now - (int)$record->timemodified <= self::START_KEEP_SEC) {
                    return $record;
                }
                $record->timelastreport = $now;
                $record->timemodified = $now;
                $DB->update_record('hndvideo_progress', $record);
                return $record;
            }

            $record = (object)[
                'hndvideoid' => $hndvideo->id,
                'userid' => $userid,
                'ranges' => '[]',
                'playcounts' => null,
                'watchedms' => 0,
                'percent' => 0,
                'activems' => 0,
                'frontierms' => 0,
                'lastpositionms' => 0,
                'timelastreport' => $now,
                'lastpagetoken' => '',
                'lastbatchno' => 0,
                'timecreated' => $now,
                'timemodified' => $now,
            ];
            $record->id = $DB->insert_record('hndvideo_progress', $record);
            return $record;
        } finally {
            $lock->release();
        }
    }

    /**
     * Validate and record watched segments and playback position for a learner.
     *
     * @param \stdClass $hndvideo Activity instance record.
     * @param \stdClass|\cm_info $cm Course module record or cm_info.
     * @param \stdClass $course Course record.
     * @param int $userid User ID.
     * @param array $segments List of associative arrays containing startms, endms, and rate.
     * @param int $positionms Current playback position in milliseconds.
     * @param string $pagetoken Per-page token for duplicate batch detection, or empty string.
     * @param int $batchno Sequential batch number within the page, or 0.
     * @return array Structured result with results, ranges, watchedms, percent, activems, frontierms, and complete.
     * @throws \invalid_parameter_exception When more than MAX_SEGMENTS segments are supplied.
     */
    public static function report_watched(
        \stdClass $hndvideo,
        \stdClass|\cm_info $cm,
        \stdClass $course,
        int $userid,
        array $segments,
        int $positionms,
        string $pagetoken = '',
        int $batchno = 0
    ): array {
        global $DB;

        // The column holds 32 characters, so compare and store the same 32.
        $pagetoken = substr($pagetoken, 0, 32);

        if (count($segments) > self::MAX_SEGMENTS) {
            throw new \invalid_parameter_exception('Too many segments in one request.');
        }

        $durationms = (int)$hndvideo->durationms;
        if ($durationms <= 0) {
            $results = [];
            foreach ($segments as $unused) {
                $results[] = ['accepted' => false, 'reason' => 'untracked'];
            }
            return [
                'results' => $results,
                'ranges' => [],
                'watchedms' => 0,
                'percent' => 0,
                'activems' => 0,
                'frontierms' => 0,
                'complete' => self::is_user_complete($course, $cm, $userid),
            ];
        }

        $lockfactory = \core\lock\lock_config::get_lock_factory('mod_hndvideo_progress');
        $lock = $lockfactory->get_lock("{$hndvideo->id}_{$userid}", 5);
        if (!$lock) {
            throw new \moodle_exception('locktimeout', 'error');
        }

        try {
            $now = \core\di::get(\core\clock::class)->time();
            $record = $DB->get_record('hndvideo_progress', [
                'hndvideoid' => $hndvideo->id,
                'userid' => $userid,
            ]);
            $isduplicate = (
                $record
                && $pagetoken !== ''
                && $record->lastpagetoken === $pagetoken
                && $batchno <= (int)$record->lastbatchno
            );

            if ($isduplicate) {
                $rangeset = range_set::from_json($record->ranges ?? '[]');
                $results = [];
                foreach ($segments as $unused) {
                    $results[] = ['accepted' => false, 'reason' => 'duplicate'];
                }
                $watchedms = (int)$record->watchedms;
                $percent = (int)$record->percent;
                $activems = (int)$record->activems;
                $frontierms = (int)$record->frontierms;
            } else {
                $isnew = !$record;
                if ($isnew) {
                    $record = (object)[
                        'hndvideoid' => $hndvideo->id,
                        'userid' => $userid,
                        'ranges' => '[]',
                        'playcounts' => null,
                        'watchedms' => 0,
                        'percent' => 0,
                        'activems' => 0,
                        'frontierms' => 0,
                        'lastpositionms' => 0,
                        'timelastreport' => $now,
                        'lastpagetoken' => '',
                        'lastbatchno' => 0,
                        'timecreated' => $now,
                        'timemodified' => $now,
                    ];
                }

                // Only the page that sent the last report may use the time that report left over. For any other
                // page the time runs from the last report or start, or two pages could use the same time twice.
                $samepage = ($pagetoken !== '' && $record->lastpagetoken === $pagetoken);
                $lastreport = $now;
                if ((int)$record->timelastreport > 0) {
                    $lastreport = min($now, (int)($samepage ? $record->timelastreport : $record->timemodified));
                }
                $elapsedsec = $now - $lastreport;
                $maxspeed = max(1, (int)$hndvideo->maxspeed);
                $maxbudgetms = ($elapsedsec * 10 * $maxspeed) + self::CLOCK_TOLERANCE_MS;
                $maxactivebudgetms = ($elapsedsec * 1000) + self::CLOCK_TOLERANCE_MS;

                $rangeset = range_set::from_json($record->ranges ?? '[]');
                $playcounts = play_counts::parse($record->playcounts ?? null);
                $usedms = 0;
                $usedactivems = 0;
                $acceptedany = false;
                $results = [];

                foreach ($segments as $segment) {
                    $outcome = self::evaluate_segment(
                        $hndvideo,
                        $segment,
                        $rangeset,
                        $usedms,
                        $maxbudgetms,
                        $usedactivems,
                        $maxactivebudgetms,
                        $playcounts
                    );
                    if ($outcome['accepted']) {
                        $acceptedany = true;
                    }
                    $results[] = $outcome;
                }

                [$watchedms, $percent, $frontierms] = self::get_totals($rangeset, $durationms);
                $activems = (int)$record->activems + $usedactivems;
                $clampedpos = max(0, min($positionms, $durationms));

                $record->ranges = $rangeset->to_json();
                if ($acceptedany) {
                    $record->playcounts = play_counts::to_string($playcounts);
                }
                $record->watchedms = $watchedms;
                $record->percent = $percent;
                $record->activems = $activems;
                $record->frontierms = $frontierms;
                $record->lastpositionms = $clampedpos;
                // Time this report did not use stays available for the next one from the same page. Otherwise one late
                // or lost request makes the parts sent right after it look faster than they could have been watched.
                $record->timelastreport = max(
                    $now - self::MAX_UNUSED_SEC,
                    min($now, $lastreport + (int)round($usedactivems / 1000))
                );
                if ($pagetoken !== '') {
                    $record->lastpagetoken = $pagetoken;
                    $record->lastbatchno = $batchno;
                }
                $record->timemodified = $now;

                if ($isnew) {
                    $record->id = $DB->insert_record('hndvideo_progress', $record);
                } else {
                    $DB->update_record('hndvideo_progress', $record);
                }
            }
        } finally {
            $lock->release();
        }

        if ($isduplicate) {
            return [
                'results' => $results,
                'ranges' => $rangeset->get_ranges(),
                'watchedms' => $watchedms,
                'percent' => $percent,
                'activems' => $activems,
                'frontierms' => $frontierms,
                'complete' => self::is_user_complete($course, $cm, $userid),
            ];
        }

        // Reports arrive every few seconds, so completion is recalculated only when this learner has
        // met every configured rule and is not complete yet.
        $completion = new \completion_info($course);
        $complete = self::is_user_complete($course, $cm, $userid, $completion);
        if (!$complete && self::rules_satisfied($hndvideo, $record) && $completion->is_enabled($cm)) {
            $completion->update_state($cm, COMPLETION_UNKNOWN, $userid);
            $complete = self::is_user_complete($course, $cm, $userid, $completion);
        }

        return [
            'results' => $results,
            'ranges' => $rangeset->get_ranges(),
            'watchedms' => $watchedms,
            'percent' => $percent,
            'activems' => $activems,
            'frontierms' => $frontierms,
            'complete' => $complete,
        ];
    }

    /**
     * Work out the watched time, percentage and furthest continuous point for a video of the given length.
     *
     * @param range_set $rangeset Watched ranges.
     * @param int $durationms Video length in milliseconds, above 0.
     * @return array Numerically indexed [watchedms, percent, frontierms].
     */
    private static function get_totals(range_set $rangeset, int $durationms): array {
        $watchedms = $rangeset->covered_ms(0, $durationms);
        $percent = min(100, (int)floor(($watchedms * 100) / $durationms));
        // With no part left to watch the video is fully watched, even if a few milliseconds at the very
        // start or end were never played.
        if ($rangeset->get_gaps($durationms) === []) {
            $percent = 100;
        }
        return [$watchedms, $percent, min($rangeset->get_frontier_ms(), $durationms)];
    }

    /**
     * Work out every learner's saved totals again after the length of the video has changed.
     *
     * The watched ranges stay as they are. Completion is not changed here: Moodle works it out again when a
     * teacher unlocks the completion settings, and otherwise the learner's next report does so.
     *
     * @param int $hndvideoid Activity instance ID.
     * @param int $durationms New video length in milliseconds; nothing is changed when it is not known (0).
     * @return void
     */
    public static function recalculate_totals(int $hndvideoid, int $durationms): void {
        global $DB;

        if ($durationms <= 0) {
            return;
        }

        $records = $DB->get_recordset(
            'hndvideo_progress',
            ['hndvideoid' => $hndvideoid],
            '',
            'id, ranges, watchedms, percent, frontierms'
        );
        foreach ($records as $record) {
            [$watchedms, $percent, $frontierms] = self::get_totals(range_set::from_json($record->ranges), $durationms);
            if (
                $watchedms === (int)$record->watchedms
                && $percent === (int)$record->percent
                && $frontierms === (int)$record->frontierms
            ) {
                continue;
            }
            $DB->update_record('hndvideo_progress', (object)[
                'id' => $record->id,
                'watchedms' => $watchedms,
                'percent' => $percent,
                'frontierms' => $frontierms,
            ]);
        }
        $records->close();
    }

    /**
     * Check whether at least one completion rule is set and every set rule is met by the saved record.
     *
     * @param \stdClass $hndvideo Activity instance record.
     * @param \stdClass $record Saved progress record.
     * @return bool
     */
    private static function rules_satisfied(\stdClass $hndvideo, \stdClass $record): bool {
        $reqpercent = (int)$hndvideo->completionpercent;
        $reqminutes = (int)($hndvideo->completionminutes ?? 0);
        if ($reqpercent <= 0 && $reqminutes <= 0) {
            return false;
        }
        if ($reqpercent > 0 && (int)$record->percent < $reqpercent) {
            return false;
        }
        if ($reqminutes > 0 && (int)$record->activems < ($reqminutes * 60000)) {
            return false;
        }
        return true;
    }

    /**
     * Evaluate a single reported segment against bounds, speed, skip, and clock rules.
     *
     * @param \stdClass $hndvideo Activity instance record.
     * @param array $segment Segment payload containing startms, endms, rate.
     * @param range_set $rangeset Mutable range set updated when accepted.
     * @param int $usedms Mutable total accepted segment length ms in this call.
     * @param int $maxbudgetms Maximum segment length ms budget allowed for this call.
     * @param int $usedactivems Mutable total accepted active time ms in this call.
     * @param int $maxactivebudgetms Maximum active time ms budget allowed for this call.
     * @param array $playcounts Mutable 100-part play counts array updated when accepted.
     * @return array ['accepted' => bool, 'reason' => string]
     */
    private static function evaluate_segment(
        \stdClass $hndvideo,
        array $segment,
        range_set $rangeset,
        int &$usedms,
        int $maxbudgetms,
        int &$usedactivems,
        int $maxactivebudgetms,
        array &$playcounts
    ): array {
        $startms = isset($segment['startms']) ? (int)$segment['startms'] : -1;
        $endms = isset($segment['endms']) ? (int)$segment['endms'] : -1;
        $rate = isset($segment['rate']) ? (int)$segment['rate'] : 0;
        $durationms = (int)$hndvideo->durationms;

        if (
            $startms < 0
            || $endms <= $startms
            || $endms > ($durationms + self::END_TOLERANCE_MS)
            || ($endms - $startms) > self::MAX_SEGMENT_MS
            || $rate < 25
        ) {
            return ['accepted' => false, 'reason' => 'invalid'];
        }

        if ($rate > (int)$hndvideo->maxspeed) {
            return ['accepted' => false, 'reason' => 'speed'];
        }

        $frontierms = $rangeset->get_frontier_ms();
        if (!empty($hndvideo->noskip) && $startms > ($frontierms + self::SKIP_TOLERANCE_MS)) {
            return ['accepted' => false, 'reason' => 'skip'];
        }

        $seglen = $endms - $startms;
        $segactivems = (int)round($seglen * 100 / $rate);
        if (($usedms + $seglen) > $maxbudgetms || ($usedactivems + $segactivems) > $maxactivebudgetms) {
            return ['accepted' => false, 'reason' => 'clock'];
        }

        $usedms += $seglen;
        $usedactivems += $segactivems;
        $clampedend = min($endms, $durationms);
        if ($startms < $clampedend) {
            $rangeset->add_range($startms, $clampedend);
            $playcounts = play_counts::add_segment($playcounts, $startms, $clampedend, $durationms);
        }
        return ['accepted' => true, 'reason' => ''];
    }

    /**
     * Check whether the given course module is completed for a user.
     *
     * @param \stdClass $course Course record.
     * @param \stdClass|\cm_info $cm Course module record or cm_info.
     * @param int $userid User ID.
     * @param \completion_info|null $completion Optional cached completion_info instance.
     * @return bool
     */
    public static function is_user_complete(
        \stdClass $course,
        \stdClass|\cm_info $cm,
        int $userid,
        ?\completion_info $completion = null
    ): bool {
        if ($completion === null) {
            $completion = new \completion_info($course);
        }
        if (!$completion->is_enabled($cm)) {
            return false;
        }
        $data = $completion->get_data($cm, false, $userid);
        return in_array(
            (int)$data->completionstate,
            [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS],
            true
        );
    }

    /**
     * Delete one learner's watching progress for an activity.
     *
     * @param \stdClass $hndvideo Activity record.
     * @param int $userid User id.
     * @return bool True if a progress row existed and was deleted.
     */
    public static function reset_user(\stdClass $hndvideo, int $userid): bool {
        global $DB;

        $lockfactory = \core\lock\lock_config::get_lock_factory('mod_hndvideo_progress');
        $lock = $lockfactory->get_lock("{$hndvideo->id}_{$userid}", 5);
        if (!$lock) {
            throw new \moodle_exception('locktimeout', 'error');
        }

        try {
            $conditions = [
                'hndvideoid' => $hndvideo->id,
                'userid' => $userid,
            ];
            if (!$DB->record_exists('hndvideo_progress', $conditions)) {
                return false;
            }
            $DB->delete_records('hndvideo_progress', $conditions);
            return true;
        } finally {
            $lock->release();
        }
    }

    /**
     * Reset one learner's progress, update completion if enabled, and trigger the reset event.
     *
     * @param \stdClass $course Course record.
     * @param \cm_info $cm Course module info.
     * @param \stdClass $hndvideo Activity record.
     * @param \context_module $context Module context.
     * @param int $userid Target learner user id.
     * @return bool True if a progress row existed and was deleted.
     */
    public static function reset_user_progress(
        \stdClass $course,
        \cm_info $cm,
        \stdClass $hndvideo,
        \context_module $context,
        int $userid
    ): bool {
        global $CFG;

        require_once($CFG->libdir . '/completionlib.php');

        $deleted = self::reset_user($hndvideo, $userid);

        $completion = new \completion_info($course);
        if ((int)$completion->is_enabled($cm) === COMPLETION_TRACKING_AUTOMATIC) {
            $completion->update_state($cm, COMPLETION_UNKNOWN, $userid);
        }

        if ($deleted) {
            $event = \mod_hndvideo\event\progress_reset::create([
                'objectid' => $hndvideo->id,
                'context' => $context,
                'relateduserid' => $userid,
            ]);
            $event->trigger();
        }

        return $deleted;
    }
}
