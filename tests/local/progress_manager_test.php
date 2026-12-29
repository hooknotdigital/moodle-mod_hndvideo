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
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\local\progress_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\external\report_watched::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\external\start_watching::class)]
/**
 * Unit tests for progress_manager and external web service classes.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hndvideo\local\progress_manager
 * @covers     \mod_hndvideo\external\report_watched
 * @covers     \mod_hndvideo\external\start_watching
 */
final class progress_manager_test extends \advanced_testcase {
    /**
     * start_watching creates the progress row and updates timelastreport cleanly.
     */
    public function test_start_watching_creates_and_updates_record(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 12000,
        ]);

        $this->setUser($student);
        $first = start_watching::execute((int)$video->cmid);
        $this->assertSame($clock->time(), $first['timelastreport']);

        $row = $DB->get_record('hndvideo_progress', [
            'hndvideoid' => $video->id,
            'userid' => $student->id,
        ], '*', MUST_EXIST);
        $this->assertSame('[]', $row->ranges);
        $this->assertSame(0, (int)$row->watchedms);

        // The player's own call can come well after the page was opened. The time keeps running from the page.
        $clock->bump(15);
        $second = start_watching::execute((int)$video->cmid);
        $this->assertSame($first['timelastreport'], $second['timelastreport']);

        // A later visit starts the time again.
        $clock->bump(progress_manager::START_KEEP_SEC);
        $third = start_watching::execute((int)$video->cmid);
        $this->assertSame($clock->time(), $third['timelastreport']);
    }

    /**
     * A start call that reaches the server while the learner is already watching does not take that time away.
     */
    public function test_late_start_call_keeps_the_time_since_the_page_was_opened(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 60000,
            'noskip' => 1,
        ]);
        $cm = get_coursemodule_from_instance('hndvideo', $video->id, $course->id, false, MUST_EXIST);
        $this->setUser($student);

        // The same on the first visit and on one a day later.
        foreach ([0, 10000] as $visit => $startms) {
            $clock->bump(DAYSECS);
            hndvideo_view($video, $course, $cm, \context_module::instance($cm->id));
            $clock->bump(8);
            start_watching::execute((int)$video->cmid);
            $clock->bump(2);
            $res = report_watched::execute(
                (int)$video->cmid,
                [['startms' => $startms, 'endms' => $startms + 10000, 'rate' => 100]],
                $startms + 10000,
                'page' . $visit,
                1
            );
            $this->assertTrue($res['results'][0]['accepted']);
            $this->assertSame($startms + 10000, $res['frontierms']);

            // The time was used, so the same seconds cannot be claimed again from another page.
            $res = report_watched::execute(
                (int)$video->cmid,
                [['startms' => $startms + 10000, 'endms' => $startms + 20000, 'rate' => 100]],
                $startms + 20000,
                'other' . $visit,
                1
            );
            $this->assertSame('clock', $res['results'][0]['reason']);
        }
        $this->assertSame(1, $DB->count_records('hndvideo_progress', ['hndvideoid' => $video->id]));
    }

    /**
     * report_watched accepts valid sequential playback, merges ranges, and updates completion.
     */
    public function test_report_watched_valid_segments_and_completion(): void {
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 12000,
            'noskip' => 1,
            'maxspeed' => 150,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionpercent' => 80,
        ]);

        $this->setUser($student);
        start_watching::execute((int)$video->cmid);

        $clock->bump(6);
        $res1 = report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 6000, 'rate' => 100],
        ], 6000);

        $this->assertTrue($res1['results'][0]['accepted']);
        $this->assertSame('', $res1['results'][0]['reason']);
        $this->assertSame(6000, $res1['watchedms']);
        $this->assertSame(50, $res1['percent']);
        $this->assertSame(6000, $res1['frontierms']);
        $this->assertFalse($res1['complete']);

        $clock->bump(6);
        $res2 = report_watched::execute((int)$video->cmid, [
            ['startms' => 6000, 'endms' => 10000, 'rate' => 100],
        ], 10000);

        $this->assertTrue($res2['results'][0]['accepted']);
        $this->assertSame(10000, $res2['watchedms']);
        $this->assertSame(83, $res2['percent']);
        $this->assertSame(10000, $res2['frontierms']);
        $this->assertTrue($res2['complete']);
    }

    /**
     * Watching on from a first part that started a few milliseconds in is not a skip, and watching to
     * the end counts as 100% even with those milliseconds missing (as seen in a real browser).
     */
    public function test_report_watched_playback_starting_after_zero(): void {
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 12008,
            'noskip' => 1,
            'maxspeed' => 150,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionpercent' => 100,
        ]);

        $this->setUser($student);
        start_watching::execute((int)$video->cmid);

        $clock->bump(1);
        report_watched::execute((int)$video->cmid, [['startms' => 2, 'endms' => 222, 'rate' => 100]], 222);
        $clock->bump(6);
        $res = report_watched::execute((int)$video->cmid, [['startms' => 222, 'endms' => 6000, 'rate' => 100]], 6000);
        $this->assertSame(6000, $res['frontierms']);

        $clock->bump(6);
        $res = report_watched::execute((int)$video->cmid, [['startms' => 6000, 'endms' => 12000, 'rate' => 100]], 12000);
        $this->assertTrue($res['results'][0]['accepted']);
        $this->assertSame(100, $res['percent']);
        $this->assertTrue($res['complete']);
    }

    /**
     * Validation refuses segments in order: invalid, speed, skip, and clock budget.
     */
    public function test_report_watched_refusal_reasons(): void {
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 20000,
            'noskip' => 1,
            'maxspeed' => 150,
        ]);

        $this->setUser($student);
        start_watching::execute((int)$video->cmid);

        // Advance clock by 5 seconds: budget = 5 * 1.5 * 1000 + 2000 = 9500 ms.
        $clock->bump(5);
        $res = report_watched::execute((int)$video->cmid, [
            // 0: invalid (end <= start).
            ['startms' => 3000, 'endms' => 3000, 'rate' => 100],
            // 1: invalid (past durationms + 1000).
            ['startms' => 0, 'endms' => 22000, 'rate' => 100],
            // 2: speed (rate > 150).
            ['startms' => 0, 'endms' => 3000, 'rate' => 200],
            // 3: skip (startms > frontierms + 2000 when frontier = 0).
            ['startms' => 4000, 'endms' => 6000, 'rate' => 100],
            // 4: accepted (0..5000, uses 5000 of 9500 ms).
            ['startms' => 0, 'endms' => 5000, 'rate' => 100],
            // 5: clock (5000..11000 needs 6000 ms, exceeding remaining 4500 ms).
            ['startms' => 5000, 'endms' => 11000, 'rate' => 100],
        ], 5000);

        $this->assertFalse($res['results'][0]['accepted']);
        $this->assertSame('invalid', $res['results'][0]['reason']);

        $this->assertFalse($res['results'][1]['accepted']);
        $this->assertSame('invalid', $res['results'][1]['reason']);

        $this->assertFalse($res['results'][2]['accepted']);
        $this->assertSame('speed', $res['results'][2]['reason']);

        $this->assertFalse($res['results'][3]['accepted']);
        $this->assertSame('skip', $res['results'][3]['reason']);

        $this->assertTrue($res['results'][4]['accepted']);
        $this->assertSame('', $res['results'][4]['reason']);

        $this->assertFalse($res['results'][5]['accepted']);
        $this->assertSame('clock', $res['results'][5]['reason']);

        $this->assertSame(5000, $res['watchedms']);
        $this->assertSame(5000, $res['frontierms']);
    }

    /**
     * When noskip is disabled, skipping ahead is permitted cleanly within clock budget.
     */
    public function test_skip_allowed_when_noskip_disabled(): void {
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 20000,
            'noskip' => 0,
            'maxspeed' => 150,
        ]);

        $this->setUser($student);
        start_watching::execute((int)$video->cmid);
        $clock->bump(5);

        $res = report_watched::execute((int)$video->cmid, [
            ['startms' => 10000, 'endms' => 14000, 'rate' => 100],
        ], 14000);

        $this->assertTrue($res['results'][0]['accepted']);
        $this->assertSame(4000, $res['watchedms']);
        $this->assertSame(0, $res['frontierms']);
    }

    /**
     * Unreadable video durations (durationms == 0) do not write progress rows.
     */
    public function test_untracked_when_duration_zero(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 0,
        ], ['fixture' => 'not-a-video.mp4']);

        $this->setUser($student);
        $res = report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 2000, 'rate' => 100],
        ], 2000);

        $this->assertFalse($res['results'][0]['accepted']);
        $this->assertSame('untracked', $res['results'][0]['reason']);
        $this->assertFalse($DB->record_exists('hndvideo_progress', [
            'hndvideoid' => $video->id,
            'userid' => $student->id,
        ]));
    }

    /**
     * More than 20 segments in one call is rejected.
     */
    public function test_max_segments_enforced(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 12000,
        ]);

        $segments = [];
        for ($i = 0; $i < 21; $i++) {
            $segments[] = ['startms' => 0, 'endms' => 500, 'rate' => 100];
        }

        $this->setUser($student);
        $this->expectException(\invalid_parameter_exception::class);
        report_watched::execute((int)$video->cmid, $segments, 500);
    }

    /**
     * Guests cannot invoke tracking external services.
     */
    public function test_guest_rejected_by_external_services(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 12000,
        ]);

        $this->setGuestUser();
        $this->expectException(\require_login_exception::class);
        start_watching::execute((int)$video->cmid);
    }

    /**
     * Active time records real playback duration, counts rewatching, and rejects invalid/clock/refused segments.
     */
    public function test_active_time_calculation_and_budgets(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 20000,
            'noskip' => 1,
            'maxspeed' => 150,
        ]);

        $this->setUser($student);
        start_watching::execute((int)$video->cmid);

        // 10 s at 1x adds 10000 ms active time.
        $clock->bump(10);
        $res1 = report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 10000, 'rate' => 100],
        ], 10000);
        $this->assertTrue($res1['results'][0]['accepted']);
        $this->assertSame(10000, $res1['activems']);
        $this->assertSame(50, $res1['percent']);

        // 10 s at 1.5x adds 6667 ms active time.
        $clock->bump(7);
        $res2 = report_watched::execute((int)$video->cmid, [
            ['startms' => 10000, 'endms' => 20000, 'rate' => 150],
        ], 20000);
        $this->assertTrue($res2['results'][0]['accepted']);
        $this->assertSame(16667, $res2['activems']);
        $this->assertSame(100, $res2['percent']);

        // Rewatching 0..10000 at 1x adds active time again, while percent stays 100.
        $clock->bump(10);
        $res3 = report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 10000, 'rate' => 100],
        ], 10000);
        $this->assertTrue($res3['results'][0]['accepted']);
        $this->assertSame(26667, $res3['activems']);
        $this->assertSame(100, $res3['percent']);

        // Rate of 20 is invalid and refused segments (invalid, speed, skip, clock) add no active time.
        // Bump clock by 5 s: active budget = 5000 + 2000 = 7000 ms; 5 s at rate 50 needs 10000 ms active time.
        $clock->bump(5);
        $res4 = report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 5000, 'rate' => 20],
            ['startms' => 0, 'endms' => 5000, 'rate' => 200],
            ['startms' => 0, 'endms' => 5000, 'rate' => 50],
        ], 5000);
        $this->assertFalse($res4['results'][0]['accepted']);
        $this->assertSame('invalid', $res4['results'][0]['reason']);
        $this->assertFalse($res4['results'][1]['accepted']);
        $this->assertSame('speed', $res4['results'][1]['reason']);
        $this->assertFalse($res4['results'][2]['accepted']);
        $this->assertSame('clock', $res4['results'][2]['reason']);
        $this->assertSame(26667, $res4['activems']);

        $row = $DB->get_record('hndvideo_progress', [
            'hndvideoid' => $video->id,
            'userid' => $student->id,
        ], '*', MUST_EXIST);
        $this->assertSame(26667, (int)$row->activems);
    }

    /**
     * Minutes completion rule completes exactly when activems reaches the setting.
     */
    public function test_completion_minutes_rule_only(): void {
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 30000,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionpercent' => 0,
            'completionminutes' => 1,
        ]);

        $this->setUser($student);
        start_watching::execute((int)$video->cmid);

        // Watch 30 s then 29 s (59000 ms total active time): still incomplete.
        $clock->bump(30);
        $res1 = report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 30000, 'rate' => 100],
        ], 30000);
        $this->assertSame(30000, $res1['activems']);
        $this->assertFalse($res1['complete']);

        $clock->bump(29);
        $res2 = report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 29000, 'rate' => 100],
        ], 29000);
        $this->assertSame(59000, $res2['activems']);
        $this->assertFalse($res2['complete']);

        // Watch 1 more second (60000 ms total): becomes complete.
        $clock->bump(1);
        $res3 = report_watched::execute((int)$video->cmid, [
            ['startms' => 29000, 'endms' => 30000, 'rate' => 100],
        ], 30000);
        $this->assertSame(60000, $res3['activems']);
        $this->assertTrue($res3['complete']);
    }

    /**
     * When both percent and minutes rules are set, completion requires both in either order.
     */
    public function test_completion_both_rules_either_order(): void {
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $student1 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $student2 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 30000,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionpercent' => 80,
            'completionminutes' => 1,
        ]);

        // Order 1: student1 reaches 100% first (30 s), then reaches 60 s active time.
        $this->setUser($student1);
        start_watching::execute((int)$video->cmid);
        $clock->bump(30);
        $r1 = report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 30000, 'rate' => 100],
        ], 30000);
        $this->assertSame(100, $r1['percent']);
        $this->assertFalse($r1['complete']);

        $clock->bump(30);
        $r2 = report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 30000, 'rate' => 100],
        ], 30000);
        $this->assertSame(60000, $r2['activems']);
        $this->assertTrue($r2['complete']);

        // Order 2: student2 reaches 60 s active time first (rewatching 0..15 s four times = 50%), then reaches 80%+.
        $this->setUser($student2);
        start_watching::execute((int)$video->cmid);
        for ($i = 0; $i < 4; $i++) {
            $clock->bump(15);
            $r = report_watched::execute((int)$video->cmid, [
                ['startms' => 0, 'endms' => 15000, 'rate' => 100],
            ], 15000);
            $this->assertFalse($r['complete']);
        }
        $clock->bump(10);
        $rfinal = report_watched::execute((int)$video->cmid, [
            ['startms' => 15000, 'endms' => 25000, 'rate' => 100],
        ], 25000);
        $this->assertSame(83, $rfinal['percent']);
        $this->assertSame(70000, $rfinal['activems']);
        $this->assertTrue($rfinal['complete']);
    }

    /**
     * When neither custom completion rule is set, report_watched never triggers completion.
     */
    public function test_neither_rule_set_never_completes(): void {
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 60000,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionview' => 1,
            'completionpercent' => 0,
            'completionminutes' => 0,
        ]);

        $this->setUser($student);
        start_watching::execute((int)$video->cmid);
        $clock->bump(60);
        $res = report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 60000, 'rate' => 100],
        ], 60000);

        $this->assertSame(100, $res['percent']);
        $this->assertSame(60000, $res['activems']);
        $this->assertFalse($res['complete']);
    }

    /**
     * Duplicate batches with the same page token and non-increasing batch number are ignored cleanly.
     */
    public function test_duplicate_batch_detection(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 30000,
        ]);

        $token1 = '0123456789abcdef0123456789abcdef';
        $token2 = 'fedcba9876543210fedcba9876543210';

        $this->setUser($student);
        start_watching::execute((int)$video->cmid);

        $clock->bump(5);
        $firsttime = $clock->time();
        $res1 = report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 5000, 'rate' => 100],
        ], 5000, $token1, 2);
        $this->assertTrue($res1['results'][0]['accepted']);
        $this->assertSame(5000, $res1['activems']);

        // Same token and same batch number: ignored, every segment 'duplicate', timelastreport unchanged.
        $clock->bump(10);
        $dup = report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 5000, 'rate' => 100],
            ['startms' => 5000, 'endms' => 8000, 'rate' => 100],
        ], 8000, $token1, 2);
        $this->assertFalse($dup['results'][0]['accepted']);
        $this->assertSame('duplicate', $dup['results'][0]['reason']);
        $this->assertFalse($dup['results'][1]['accepted']);
        $this->assertSame('duplicate', $dup['results'][1]['reason']);
        $this->assertSame(5000, $dup['activems']);
        $this->assertSame(5000, $dup['watchedms']);

        $row = $DB->get_record('hndvideo_progress', [
            'hndvideoid' => $video->id,
            'userid' => $student->id,
        ], '*', MUST_EXIST);
        $this->assertSame($firsttime, (int)$row->timelastreport);

        // Lower batch number from the same token is also ignored.
        $lower = report_watched::execute((int)$video->cmid, [
            ['startms' => 5000, 'endms' => 8000, 'rate' => 100],
        ], 8000, $token1, 1);
        $this->assertFalse($lower['results'][0]['accepted']);
        $this->assertSame('duplicate', $lower['results'][0]['reason']);
        $this->assertSame(5000, $lower['activems']);

        // Same batch number from a new token is applied.
        $newtoken = report_watched::execute((int)$video->cmid, [
            ['startms' => 5000, 'endms' => 8000, 'rate' => 100],
        ], 8000, $token2, 2);
        $this->assertTrue($newtoken['results'][0]['accepted']);
        $this->assertSame(8000, $newtoken['activems']);
        $this->assertSame(8000, $newtoken['watchedms']);

        // Calls without token and batchno behave as before and are applied every time.
        $clock->bump(5);
        $notoken = report_watched::execute((int)$video->cmid, [
            ['startms' => 8000, 'endms' => 10000, 'rate' => 100],
        ], 10000);
        $this->assertTrue($notoken['results'][0]['accepted']);
        $this->assertSame(10000, $notoken['activems']);
    }

    /**
     * report_watched tracks percentage and completion on a YouTube activity with stored length.
     */
    public function test_report_watched_youtube_completion(): void {
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'sourcetype' => 'youtube',
            'sourceref' => 'dQw4w9WgXcQ',
            'durationms' => 20000,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionpercent' => 50,
        ]);

        $this->setUser($student);
        start_watching::execute((int)$video->cmid);
        $clock->bump(10);
        $res = report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 10000, 'rate' => 100],
        ], 10000);

        $this->assertTrue($res['results'][0]['accepted']);
        $this->assertSame(50, $res['percent']);
        $this->assertTrue($res['complete']);
    }

    /**
     * Accepted segments update playcounts while refused segments and duplicate batches do not.
     */
    public function test_report_watched_playcounts_accepted_refused_and_duplicate(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 60000,
            'noskip' => 1,
            'maxspeed' => 150,
        ]);

        $token = 'abcdef0123456789abcdef0123456789';
        $this->setUser($student);
        start_watching::execute((int)$video->cmid);

        // Watch [0, 30000): covers midpoints of parts 0..49.
        $clock->bump(30);
        $res1 = report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 30000, 'rate' => 100],
        ], 30000, $token, 1);
        $this->assertTrue($res1['results'][0]['accepted']);

        $row = $DB->get_record('hndvideo_progress', [
            'hndvideoid' => $video->id,
            'userid' => $student->id,
        ], '*', MUST_EXIST);
        $expected1 = array_merge(array_fill(0, 50, 1), array_fill(50, 50, 0));
        $this->assertSame($expected1, play_counts::parse($row->playcounts));

        // Refused skip and speed segments leave playcounts untouched.
        $clock->bump(15);
        $res2 = report_watched::execute((int)$video->cmid, [
            ['startms' => 40000, 'endms' => 45000, 'rate' => 100],
            ['startms' => 0, 'endms' => 10000, 'rate' => 200],
        ], 30000, $token, 2);
        $this->assertSame('skip', $res2['results'][0]['reason']);
        $this->assertSame('speed', $res2['results'][1]['reason']);

        $row = $DB->get_record('hndvideo_progress', [
            'hndvideoid' => $video->id,
            'userid' => $student->id,
        ], '*', MUST_EXIST);
        $this->assertSame($expected1, play_counts::parse($row->playcounts));

        // Duplicate batch leaves playcounts untouched.
        $clock->bump(15);
        $dup = report_watched::execute((int)$video->cmid, [
            ['startms' => 12000, 'endms' => 24000, 'rate' => 100],
        ], 24000, $token, 2);
        $this->assertSame('duplicate', $dup['results'][0]['reason']);

        $row = $DB->get_record('hndvideo_progress', [
            'hndvideoid' => $video->id,
            'userid' => $student->id,
        ], '*', MUST_EXIST);
        $this->assertSame($expected1, play_counts::parse($row->playcounts));

        // Replaying [12000, 24000) in a new batch increments parts 20..39 to 2.
        $res3 = report_watched::execute((int)$video->cmid, [
            ['startms' => 12000, 'endms' => 24000, 'rate' => 100],
        ], 24000, $token, 3);
        $this->assertTrue($res3['results'][0]['accepted']);

        $row = $DB->get_record('hndvideo_progress', [
            'hndvideoid' => $video->id,
            'userid' => $student->id,
        ], '*', MUST_EXIST);
        $parsed = play_counts::parse($row->playcounts);
        for ($i = 0; $i < 100; $i++) {
            if ($i >= 20 && $i <= 39) {
                $this->assertSame(2, $parsed[$i]);
            } else if ($i < 50) {
                $this->assertSame(1, $parsed[$i]);
            } else {
                $this->assertSame(0, $parsed[$i]);
            }
        }
    }

    /**
     * A pre-existing progress row with null playcounts starts counting from zeros cleanly.
     */
    public function test_report_watched_null_playcounts_starts_from_zeros(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 60000,
        ]);

        $this->setUser($student);
        start_watching::execute((int)$video->cmid);
        $clock->bump(12);
        report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 12000, 'rate' => 100],
        ], 12000);

        // Simulate a row created before playcounts existed.
        $DB->set_field('hndvideo_progress', 'playcounts', null, [
            'hndvideoid' => $video->id,
            'userid' => $student->id,
        ]);

        $clock->bump(12);
        report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 12000, 'rate' => 100],
        ], 12000);

        $row = $DB->get_record('hndvideo_progress', [
            'hndvideoid' => $video->id,
            'userid' => $student->id,
        ], '*', MUST_EXIST);
        $expected = array_merge(array_fill(0, 20, 1), array_fill(20, 80, 0));
        $this->assertSame($expected, play_counts::parse($row->playcounts));
    }

    /**
     * Create a learner on a video at the default settings, with the session just started.
     *
     * @param int $maxspeed Highest speed that counts, as a percentage.
     * @param int $durationms Length of the video in milliseconds, 10 minutes unless given.
     * @return \stdClass Activity record with its cmid.
     */
    private function start_long_video(int $maxspeed = 150, int $durationms = 600000): \stdClass {
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => $durationms,
            'noskip' => 1,
            'maxspeed' => $maxspeed,
        ]);
        $this->setUser($student);
        start_watching::execute((int)$video->cmid);
        return $video;
    }

    /**
     * A report that never arrived is sent again with the next one, and both count.
     */
    public function test_lost_report_does_not_stop_counting(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen();
        $cmid = (int)$this->start_long_video()->cmid;

        $clock->bump(10);
        report_watched::execute($cmid, [['startms' => 0, 'endms' => 10000, 'rate' => 100]], 10000, 'pagea', 1);

        // The report due after 20 seconds is lost. After 30 seconds it goes out again, and the next part follows at once.
        $clock->bump(20);
        $late = report_watched::execute($cmid, [['startms' => 10000, 'endms' => 20000, 'rate' => 100]], 30000, 'pagea', 2);
        $this->assertTrue($late['results'][0]['accepted']);
        $next = report_watched::execute($cmid, [['startms' => 20000, 'endms' => 30000, 'rate' => 100]], 30000, 'pagea', 3);
        $this->assertSame('', $next['results'][0]['reason']);
        $this->assertSame(30000, $next['frontierms']);

        // All 30 seconds are used now, so nothing more fits without more time passing.
        $toomuch = report_watched::execute($cmid, [['startms' => 30000, 'endms' => 40000, 'rate' => 100]], 40000, 'pagea', 4);
        $this->assertSame('clock', $toomuch['results'][0]['reason']);
    }

    /**
     * One report that arrives late does not make the next one, sent on time, look too fast.
     *
     * @dataProvider late_report_provider
     * @param int $rate Playing speed as a percentage.
     * @param int $lateby Seconds the second report is late.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('late_report_provider')]
    public function test_late_report_does_not_stop_counting(int $rate, int $lateby): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen();
        $cmid = (int)$this->start_long_video(200)->cmid;

        // Ten seconds of playing cover this much of the video.
        $partms = $rate * 100;
        foreach ([10, 10 + $lateby, 10 - $lateby] as $index => $seconds) {
            $clock->bump($seconds);
            $res = report_watched::execute($cmid, [
                ['startms' => $index * $partms, 'endms' => ($index + 1) * $partms, 'rate' => $rate],
            ], ($index + 1) * $partms, 'pagea', $index + 1);
            $this->assertSame('', $res['results'][0]['reason']);
        }
        $this->assertSame(3 * $partms, $res['frontierms']);
    }

    /**
     * Speeds and delays for the late report test.
     *
     * @return array
     */
    public static function late_report_provider(): array {
        return [
            'Normal speed, 3 seconds late' => [100, 3],
            'Double speed, 2 seconds late' => [200, 2],
        ];
    }

    /**
     * Everything the player can keep while the connection is down counts when the connection is back.
     */
    public function test_longest_queue_after_an_outage_counts(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen();
        $cmid = (int)$this->start_long_video(150, 2400000)->cmid;

        // The part whose sending failed first is repeated alone. The 200 parts of 10 seconds kept
        // after it follow in groups of 20, all in the same second: 1 + 200 parts = 2010 seconds.
        $groups = [1];
        for ($i = 0; $i < 10; $i++) {
            $groups[] = 20;
        }
        $clock->bump(2010);
        $partno = 0;
        foreach ($groups as $index => $count) {
            $segments = [];
            for ($i = 0; $i < $count; $i++) {
                $segments[] = ['startms' => $partno * 10000, 'endms' => ($partno + 1) * 10000, 'rate' => 100];
                $partno++;
            }
            $res = report_watched::execute($cmid, $segments, 2010000, 'pagea', $index + 1);
            $this->assertSame([''], array_values(array_unique(array_column($res['results'], 'reason'))));
        }

        $this->assertSame(201, $partno);
        $this->assertSame(2010000, $res['frontierms']);
        $this->assertSame(2010000, $res['activems']);
    }

    /**
     * Two pages that play at once cannot both use the time that passed before, so it counts once.
     */
    public function test_unused_time_is_not_shared_between_pages(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen();
        $cmid = (int)$this->start_long_video()->cmid;

        // Both pages are open and paused for 10 minutes. Then both play, and the second reports 3 seconds after the first.
        $clock->bump(600);
        $reasons = [];
        for ($i = 0; $i < 3; $i++) {
            $segment = ['startms' => $i * 10000, 'endms' => ($i + 1) * 10000, 'rate' => 100];
            $clock->bump($i === 0 ? 10 : 7);
            $first = report_watched::execute($cmid, [$segment], $segment['endms'], 'pagea', $i + 1);
            $clock->bump(3);
            $second = report_watched::execute($cmid, [$segment], $segment['endms'], 'pageb', $i + 1);
            $reasons[] = $first['results'][0]['reason'];
            $reasons[] = $second['results'][0]['reason'];
        }

        // Only 3 or 7 seconds passed between one page's report and the other's, too little for 10 seconds of video.
        $this->assertSame(['', 'clock', 'clock', 'clock', 'skip', 'skip'], $reasons);
        $this->assertSame(10000, $second['activems']);
    }

    /**
     * A page that was open before may go on after another page reported, with the time since that report.
     */
    public function test_page_goes_on_after_another_page(): void {
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen();
        $cmid = (int)$this->start_long_video()->cmid;

        foreach (['pagea', 'pageb', 'pagea'] as $index => $page) {
            $clock->bump(10);
            $res = report_watched::execute($cmid, [
                ['startms' => $index * 10000, 'endms' => ($index + 1) * 10000, 'rate' => 100],
            ], ($index + 1) * 10000, $page, $index + 1);
            $this->assertSame('', $res['results'][0]['reason']);
        }
        $this->assertSame(30000, $res['activems']);
    }

    /**
     * Time that passed without watching is kept only up to a limit.
     */
    public function test_unused_time_is_limited(): void {
        global $DB;
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen();
        $video = $this->start_long_video();

        $clock->bump(5000);
        report_watched::execute((int)$video->cmid, [['startms' => 0, 'endms' => 10000, 'rate' => 100]], 10000, 'pagea', 1);

        $row = $DB->get_record('hndvideo_progress', ['hndvideoid' => $video->id], '*', MUST_EXIST);
        $this->assertSame($clock->time() - progress_manager::MAX_UNUSED_SEC, (int)$row->timelastreport);
        // The report shows when the learner was last active from this field.
        $this->assertSame($clock->time(), (int)$row->timemodified);
    }
}
