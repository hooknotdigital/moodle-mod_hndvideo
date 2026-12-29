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

namespace mod_hndvideo\external;

// The attribute comes first: Moodle 4.5 reads @covers from the docblock directly above the class.
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\external\set_duration::class)]
/**
 * Unit tests for mod_hndvideo\external\set_duration.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hndvideo\external\set_duration
 */
final class set_duration_test extends \advanced_testcase {
    /**
     * Learners without manageactivities capability are refused.
     */
    public function test_refused_without_capability(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'sourcetype' => 'youtube',
            'sourceref' => 'dQw4w9WgXcQ',
            'durationms' => 0,
        ]);

        $this->setUser($student);
        $this->expectException(\required_capability_exception::class);
        set_duration::execute((int)$video->cmid, 125000);
    }

    /**
     * Uploaded videos cannot have duration set via set_duration.
     */
    public function test_refused_for_upload(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
        ]);

        $this->setUser($teacher);
        $this->expectException(\invalid_parameter_exception::class);
        set_duration::execute((int)$video->cmid, 12000);
    }

    /**
     * Values below 1000 ms or above 86400000 ms are refused.
     */
    public function test_refused_out_of_range(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'sourcetype' => 'vimeo',
            'sourceref' => '123456789',
            'durationms' => 0,
        ]);

        $this->setUser($teacher);
        try {
            set_duration::execute((int)$video->cmid, 999);
            $this->fail('Expected exception for duration below 1000 ms.');
        } catch (\invalid_parameter_exception $e) {
            $this->assertStringContainsString('1000', $e->getMessage());
        }

        $this->expectException(\invalid_parameter_exception::class);
        set_duration::execute((int)$video->cmid, 86400001);
    }

    /**
     * Saves when stored duration is 0 or differs by more than 1000 ms, and skips smaller differences.
     */
    public function test_saves_and_tolerance(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'sourcetype' => 'youtube',
            'sourceref' => 'dQw4w9WgXcQ',
            'durationms' => 0,
        ]);

        $this->setUser($teacher);

        // Stored is 0 -> saves and returns changed = true.
        $res1 = set_duration::execute((int)$video->cmid, 120000);
        $this->assertTrue($res1['changed']);
        $this->assertSame(120000, $res1['durationms']);
        $this->assertSame(120000, (int)$DB->get_field('hndvideo', 'durationms', ['id' => $video->id]));

        // Differs by 1000 ms or less -> does not save.
        $res2 = set_duration::execute((int)$video->cmid, 121000);
        $this->assertFalse($res2['changed']);
        $this->assertSame(120000, $res2['durationms']);
        $this->assertSame(120000, (int)$DB->get_field('hndvideo', 'durationms', ['id' => $video->id]));

        // Differs by more than 1000 ms -> saves and returns changed = true.
        $res3 = set_duration::execute((int)$video->cmid, 121001);
        $this->assertTrue($res3['changed']);
        $this->assertSame(121001, $res3['durationms']);
        $this->assertSame(121001, (int)$DB->get_field('hndvideo', 'durationms', ['id' => $video->id]));
    }

    /**
     * A saved length reaches the course page at once, because the cached course information is refreshed.
     */
    public function test_saved_length_refreshes_course_page(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'sourcetype' => 'youtube',
            'sourceref' => 'dQw4w9WgXcQ',
            'durationms' => 0,
        ]);

        $this->setUser($teacher);
        // Build the course information first, so the test fails if the old copy were kept.
        $this->assertSame(0, get_fast_modinfo($course)->get_cm($video->cmid)->customdata['durationms']);

        set_duration::execute((int)$video->cmid, 125000);

        $this->assertSame(125000, get_fast_modinfo($course)->get_cm($video->cmid)->customdata['durationms']);
        $this->assertStringContainsString('2:05 video', get_fast_modinfo($course)->get_cm($video->cmid)->afterlink);
    }

    /**
     * A stored length just past the real end is corrected, so that the whole video can reach 100%.
     */
    public function test_length_slightly_too_long_is_corrected(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        // The teacher typed 1:00 and the video is 59.2 seconds long.
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'sourcetype' => 'youtube',
            'sourceref' => 'dQw4w9WgXcQ',
            'durationms' => 60000,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionpercent' => 100,
        ]);

        $this->setUser($student);
        \mod_hndvideo\external\start_watching::execute((int)$video->cmid);
        $clock->bump(60);
        $res = \mod_hndvideo\external\report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 59200, 'rate' => 100],
        ], 59200);
        // 59200 of 60000 is 98.67%, rounded down.
        $this->assertSame(98, $res['percent']);
        $this->assertFalse($res['complete']);

        $this->setUser($teacher);
        $changed = set_duration::execute((int)$video->cmid, 59200);
        $this->assertTrue($changed['changed']);
        $this->assertSame(59200, $changed['durationms']);

        // The learner's saved percentage follows the corrected length.
        $this->assertSame(100, (int)$DB->get_field('hndvideo_progress', 'percent', [
            'hndvideoid' => $video->id,
            'userid' => $student->id,
        ]));

        // Half a second or less too long is left alone.
        $this->assertFalse(set_duration::execute((int)$video->cmid, 58700)['changed']);

        // Completion follows with the learner's next report, even when it holds nothing new.
        $this->setUser($student);
        $clock->bump(5);
        $res = \mod_hndvideo\external\report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 5000, 'rate' => 100],
        ], 5000);
        $this->assertSame(100, $res['percent']);
        $this->assertTrue($res['complete']);
    }
}
