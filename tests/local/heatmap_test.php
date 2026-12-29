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

use mod_hndvideo\external\report_watched;
use mod_hndvideo\external\start_watching;

// The attribute comes first: Moodle 4.5 reads @covers from the docblock directly above the class.
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\local\heatmap::class)]
/**
 * Unit tests for mod_hndvideo\local\heatmap.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hndvideo\local\heatmap
 */
final class heatmap_test extends \advanced_testcase {
    /**
     * Record a watched segment for a user through start_watching and report_watched.
     *
     * @param \core\clock $clock Frozen clock.
     * @param \stdClass $user User record.
     * @param int $cmid Course module id.
     * @param int $startms Segment start in milliseconds.
     * @param int $endms Segment end in milliseconds.
     * @param int $posms Reported last position in milliseconds.
     * @return void
     */
    private function watch_segment(
        \core\clock $clock,
        \stdClass $user,
        int $cmid,
        int $startms,
        int $endms,
        int $posms = -1
    ): void {
        $this->setUser($user);
        start_watching::execute($cmid);
        $clock->bump(max(1, (int)ceil(($endms - $startms) / 1000)));
        report_watched::execute($cmid, [
            ['startms' => $startms, 'endms' => $endms, 'rate' => 100],
        ], $posms >= 0 ? $posms : $endms);
    }

    /**
     * Reach and rewatchers match watched ranges and replays, excluding unstarted students and teachers.
     */
    public function test_reach_rewatchers_and_exclusions(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 100000,
            'noskip' => 1,
        ]);

        $s1 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $s2 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $s3 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $openedonly = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        // Student 1 watches 0..60s (parts 0..59) and replays 20..40s (parts 20..39).
        $this->watch_segment($clock, $s1, (int)$video->cmid, 0, 60000);
        $this->watch_segment($clock, $s1, (int)$video->cmid, 20000, 40000);

        // Student 2 watches 0..50s (parts 0..49) and replays 20..30s (parts 20..29).
        $this->watch_segment($clock, $s2, (int)$video->cmid, 0, 50000);
        $this->watch_segment($clock, $s2, (int)$video->cmid, 20000, 30000);

        // Student 3 watches 0..30s (parts 0..29).
        $this->watch_segment($clock, $s3, (int)$video->cmid, 0, 30000);

        // Opened-only student has watchedms == 0, so must not count in S.
        $this->setUser($openedonly);
        start_watching::execute((int)$video->cmid);

        // Teacher also watches and replays, but must never count.
        $this->watch_segment($clock, $teacher, (int)$video->cmid, 0, 60000);
        $this->watch_segment($clock, $teacher, (int)$video->cmid, 60000, 100000);
        $this->watch_segment($clock, $teacher, (int)$video->cmid, 70000, 90000);

        $cm = get_fast_modinfo($course)->get_cm($video->cmid);
        $context = \context_module::instance($cm->id);
        $record = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);

        $heatmap = new heatmap($record, $cm, $context, 0);
        $this->assertSame(3, $heatmap->get_started());

        $reach = $heatmap->get_reach();
        $rewatchers = $heatmap->get_rewatchers();
        $this->assertCount(100, $reach);
        $this->assertCount(100, $rewatchers);

        for ($i = 0; $i < 100; $i++) {
            if ($i < 30) {
                $this->assertSame(3, $reach[$i], "Reach mismatch at part {$i}");
            } else if ($i < 50) {
                $this->assertSame(2, $reach[$i], "Reach mismatch at part {$i}");
            } else if ($i < 60) {
                $this->assertSame(1, $reach[$i], "Reach mismatch at part {$i}");
            } else {
                $this->assertSame(0, $reach[$i], "Reach mismatch at part {$i}");
            }

            if ($i >= 20 && $i < 30) {
                $this->assertSame(2, $rewatchers[$i], "Rewatchers mismatch at part {$i}");
            } else if ($i >= 30 && $i < 40) {
                $this->assertSame(1, $rewatchers[$i], "Rewatchers mismatch at part {$i}");
            } else {
                $this->assertSame(0, $rewatchers[$i], "Rewatchers mismatch at part {$i}");
            }
        }

        // S = 3 gives threshold 2: parts 20..29 qualify.
        $this->assertSame([
            ['startms' => 20000, 'endms' => 30000, 'peak' => 2],
        ], $heatmap->get_hotspots());
    }

    /**
     * Group filtering limits started count, reach, drop-off, and hotspots to the selected group.
     */
    public function test_group_filtering(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 100000,
            'noskip' => 0,
        ]);

        $g1 = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'G1']);
        $g2 = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'G2']);

        $g1a = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $g1b = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $g1c = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $g2a = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->getDataGenerator()->create_group_member(['groupid' => $g1->id, 'userid' => $g1a->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $g1->id, 'userid' => $g1b->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $g1->id, 'userid' => $g1c->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $g2->id, 'userid' => $g2a->id]);

        $this->watch_segment($clock, $g1a, (int)$video->cmid, 0, 25000);
        $this->watch_segment($clock, $g1a, (int)$video->cmid, 10000, 20000);
        $this->watch_segment($clock, $g1b, (int)$video->cmid, 0, 25000);
        $this->watch_segment($clock, $g1b, (int)$video->cmid, 10000, 20000);
        $this->watch_segment($clock, $g1c, (int)$video->cmid, 0, 25000);

        $this->watch_segment($clock, $g2a, (int)$video->cmid, 70000, 80000);
        $this->watch_segment($clock, $g2a, (int)$video->cmid, 70000, 80000);

        $cm = get_fast_modinfo($course)->get_cm($video->cmid);
        $context = \context_module::instance($cm->id);
        $record = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);

        $hm1 = new heatmap($record, $cm, $context, (int)$g1->id);
        $this->assertSame(3, $hm1->get_started());
        $this->assertSame(0, $hm1->get_reach()[75]);
        $this->assertSame([['startms' => 10000, 'endms' => 20000, 'peak' => 2]], $hm1->get_hotspots());

        $hm2 = new heatmap($record, $cm, $context, (int)$g2->id);
        $this->assertSame(1, $hm2->get_started());
        $this->assertSame(1, $hm2->get_reach()[75]);
        $this->assertNull($hm2->get_dropoff());
        $this->assertSame([], $hm2->get_hotspots());

        $hmall = new heatmap($record, $cm, $context, 0);
        $this->assertSame(4, $hmall->get_started());
        $this->assertSame(1, $hmall->get_reach()[75]);
    }

    /**
     * Drop-off requires MIN_LEARNERS and at least 2 learners in a 5-part window, picks earliest on tie,
     * and maps position D to part 99.
     */
    public function test_dropoff_thresholds_ties_and_end_position(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 100000,
            'noskip' => 0,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionpercent' => 80,
        ]);

        $s1 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $s2 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $s3 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $s4 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $s5 = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $cm = get_fast_modinfo($course)->get_cm($video->cmid);
        $context = \context_module::instance($cm->id);
        $record = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);

        // Under 3 started learners -> drop-off is null and hotspots are empty.
        $this->watch_segment($clock, $s1, (int)$video->cmid, 0, 12500, 12500);
        $this->watch_segment($clock, $s2, (int)$video->cmid, 0, 12800, 12800);
        $under = new heatmap($record, $cm, $context, 0);
        $this->assertSame(2, $under->get_started());
        $this->assertNull($under->get_dropoff());
        $this->assertSame([], $under->get_hotspots());

        // Add a finished learner (0..60s then 60..90s): S = 3, inprogress = 2, both at part 12.
        // Earliest 5-part window holding part 12 is parts 8..12 (8000..13000 ms).
        $this->watch_segment($clock, $s3, (int)$video->cmid, 0, 60000);
        $this->watch_segment($clock, $s3, (int)$video->cmid, 60000, 90000);
        $onecluster = new heatmap($record, $cm, $context, 0);
        $this->assertSame(3, $onecluster->get_started());
        $this->assertSame([
            'startms' => 8000,
            'endms' => 13000,
            'count' => 2,
            'inprogress' => 2,
        ], $onecluster->get_dropoff());

        // Add two more in-progress learners tied at part 52 (52500 ms): earliest window (8..12) still wins.
        $this->watch_segment($clock, $s4, (int)$video->cmid, 0, 52500, 52500);
        $this->watch_segment($clock, $s5, (int)$video->cmid, 0, 52500, 52500);
        $tied = new heatmap($record, $cm, $context, 0);
        $this->assertSame([
            'startms' => 8000,
            'endms' => 13000,
            'count' => 2,
            'inprogress' => 4,
        ], $tied->get_dropoff());

        // Move s1 and s2 to part 99 (position == D) and require 5 minutes active time so they stay inprogress.
        $DB->set_field('hndvideo', 'completionminutes', 5, ['id' => $video->id]);
        $record = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);
        $this->watch_segment($clock, $s1, (int)$video->cmid, 90000, 100000, 100000);
        $this->watch_segment($clock, $s2, (int)$video->cmid, 90000, 100000, 100000);

        // Now s4, s5 are at part 52 (window 48..52, count 2) and s1, s2 are at part 99 (window 95..99, count 2).
        // Move s5 to part 99 as well so window 95..99 wins with count 3 and endms == D.
        $this->watch_segment($clock, $s5, (int)$video->cmid, 90000, 100000, 100000);
        $lastwindow = new heatmap($record, $cm, $context, 0);
        $this->assertSame([
            'startms' => 95000,
            'endms' => 100000,
            'count' => 3,
            'inprogress' => 4,
        ], $lastwindow->get_dropoff());

        // Best window with fewer than 2 learners returns null.
        $DB->set_field('hndvideo_progress', 'lastpositionms', 20000, ['hndvideoid' => $video->id, 'userid' => $s1->id]);
        $DB->set_field('hndvideo_progress', 'lastpositionms', 35000, ['hndvideoid' => $video->id, 'userid' => $s2->id]);
        $DB->set_field('hndvideo_progress', 'lastpositionms', 70000, ['hndvideoid' => $video->id, 'userid' => $s5->id]);
        $spread = new heatmap($record, $cm, $context, 0);
        $this->assertNull($spread->get_dropoff());
    }

    /**
     * With S = 20 the threshold is 4, and at most 3 hotspots are returned ordered by peak then earliest.
     */
    public function test_hotspot_threshold_20_and_top_three_order(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 100000,
        ]);

        $now = time();
        for ($i = 0; $i < 20; $i++) {
            $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $counts = array_fill(0, 100, 1);

            // 3 rewatchers at parts 10..14 (below threshold 4).
            if ($i < 3) {
                for ($p = 10; $p <= 14; $p++) {
                    $counts[$p] = 2;
                }
            }
            // 4 rewatchers at parts 20..24 (meets threshold 4).
            if ($i < 4) {
                for ($p = 20; $p <= 24; $p++) {
                    $counts[$p] = 2;
                }
            }
            // 6 rewatchers at parts 30..34.
            if ($i < 6) {
                for ($p = 30; $p <= 34; $p++) {
                    $counts[$p] = 2;
                }
            }
            // 6 rewatchers at parts 50..54 (tie with 30..34, later).
            if ($i < 6) {
                for ($p = 50; $p <= 54; $p++) {
                    $counts[$p] = 2;
                }
            }
            // 5 rewatchers at parts 70..74.
            if ($i < 5) {
                for ($p = 70; $p <= 74; $p++) {
                    $counts[$p] = 2;
                }
            }
            // 8 rewatchers at parts 95..99 (highest peak, reaches end D).
            if ($i < 8) {
                for ($p = 95; $p <= 99; $p++) {
                    $counts[$p] = 2;
                }
            }

            $DB->insert_record('hndvideo_progress', (object)[
                'hndvideoid' => $video->id,
                'userid' => $student->id,
                'ranges' => '[[0, 100000]]',
                'playcounts' => play_counts::to_string($counts),
                'watchedms' => 100000,
                'percent' => 100,
                'activems' => 100000,
                'frontierms' => 100000,
                'lastpositionms' => 100000,
                'timelastreport' => $now,
                'lastpagetoken' => '',
                'lastbatchno' => 0,
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
        }

        $cm = get_fast_modinfo($course)->get_cm($video->cmid);
        $context = \context_module::instance($cm->id);
        $record = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);

        $heatmap = new heatmap($record, $cm, $context, 0);
        $this->assertSame(20, $heatmap->get_started());
        $this->assertSame([
            ['startms' => 95000, 'endms' => 100000, 'peak' => 8],
            ['startms' => 30000, 'endms' => 35000, 'peak' => 6],
            ['startms' => 50000, 'endms' => 55000, 'peak' => 6],
        ], $heatmap->get_hotspots());
    }

    /**
     * When durationms is 0, every method returns empty results while get_started() returns S as counted.
     */
    public function test_duration_zero_returns_empty_results_with_started_count(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 100000,
        ]);

        for ($i = 0; $i < 3; $i++) {
            $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $this->watch_segment($clock, $student, (int)$video->cmid, 0, 20000);
        }

        $DB->set_field('hndvideo', 'durationms', 0, ['id' => $video->id]);
        $cm = get_fast_modinfo($course)->get_cm($video->cmid);
        $context = \context_module::instance($cm->id);
        $record = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);

        $heatmap = new heatmap($record, $cm, $context, 0);
        $this->assertSame(3, $heatmap->get_started());
        $this->assertSame(array_fill(0, 100, 0), $heatmap->get_reach());
        $this->assertSame(array_fill(0, 100, 0), $heatmap->get_rewatchers());
        $this->assertNull($heatmap->get_dropoff());
        $this->assertSame([], $heatmap->get_hotspots());
    }

    /**
     * get_chapter_counts() counts started learners watching each chapter in full without running extra queries.
     */
    public function test_get_chapter_counts_with_three_learners(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 60000,
            'noskip' => 1,
            'chapters' => "0:00 Part 1\n0:20 Part 2\n0:40 Part 3",
        ]);

        $s1 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $s2 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $s3 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $openedonly = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        // Student 1 watches all 60 seconds (all 3 chapters watched in full).
        $this->watch_segment($clock, $s1, (int)$video->cmid, 0, 60000);

        // Student 2 watches 0..39 s: Part 1 full (20s), Part 2 missing 1s (19s -> true), Part 3 none.
        $this->watch_segment($clock, $s2, (int)$video->cmid, 0, 39000);

        // Student 3 watches 0..38.999 s: Part 1 full, Part 2 missing 1.001s (false), Part 3 none.
        $this->watch_segment($clock, $s3, (int)$video->cmid, 0, 38999);

        // Unstarted student and teacher must not be counted.
        $this->setUser($openedonly);
        start_watching::execute((int)$video->cmid);
        $this->watch_segment($clock, $teacher, (int)$video->cmid, 0, 60000);

        $cm = get_fast_modinfo($course)->get_cm($video->cmid);
        $context = \context_module::instance($cm->id);
        $record = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);

        $heatmap = new heatmap($record, $cm, $context, 0);
        $this->assertSame(3, $heatmap->get_started());

        $chapterswithends = chapters::with_ends(chapters::parse($record->chapters), (int)$record->durationms);
        $queriesbefore = $DB->perf_get_queries();
        $counts = $heatmap->get_chapter_counts($chapterswithends);
        $this->assertSame($queriesbefore, $DB->perf_get_queries());
        $this->assertSame([3, 2, 1], $counts);
    }

    /**
     * The chart asks the database for watching data only, never for names.
     */
    public function test_chart_does_not_read_names(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 10000,
        ]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->watch_segment($clock, $student, (int)$video->cmid, 0, 5000);

        $cm = get_fast_modinfo($course)->get_cm($video->cmid);
        $record = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);

        ob_start();
        $DB->set_debug(true);
        $heatmap = new heatmap($record, $cm, \context_module::instance($cm->id), 0);
        $DB->set_debug(false);
        $queries = (string)ob_get_clean();

        $this->assertSame(1, $heatmap->get_started());
        $this->assertStringContainsString('playcounts', $queries);
        $this->assertStringNotContainsString('lastname', $queries);
    }
}
