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

namespace mod_hndvideo\completion;

use mod_hndvideo\external\report_watched;
use mod_hndvideo\external\start_watching;

// The attribute comes first: Moodle 4.5 reads @covers from the docblock directly above the class.
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\completion\custom_completion::class)]
/**
 * Unit tests for mod_hndvideo\completion\custom_completion.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hndvideo\completion\custom_completion
 */
final class custom_completion_test extends \advanced_testcase {
    /**
     * Custom rule metadata, sort order, descriptions, and state transitions behave properly.
     */
    public function test_custom_completion_state_and_descriptions(): void {
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 10000,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionpercent' => 80,
        ]);

        $modinfo = get_fast_modinfo($course);
        $cm = $modinfo->get_cm($video->cmid);

        $completion = new custom_completion($cm, (int)$student->id);
        $this->assertSame(['completionpercent', 'completionminutes'], custom_completion::get_defined_custom_rules());
        $this->assertSame(['completionview', 'completionpercent', 'completionminutes'], $completion->get_sort_order());
        $descriptions = $completion->get_custom_rule_descriptions();
        $this->assertSame(
            get_string('completiondetail:percent', 'mod_hndvideo', 80),
            $descriptions['completionpercent']
        );
        $this->assertSame(COMPLETION_INCOMPLETE, $completion->get_state('completionpercent'));

        $this->setUser($student);
        start_watching::execute((int)$video->cmid);
        $clock->bump(5);
        report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 5000, 'rate' => 100],
        ], 5000);
        $this->assertSame(COMPLETION_INCOMPLETE, $completion->get_state('completionpercent'));

        $clock->bump(4);
        report_watched::execute((int)$video->cmid, [
            ['startms' => 5000, 'endms' => 8000, 'rate' => 100],
        ], 8000);
        $this->assertSame(COMPLETION_COMPLETE, $completion->get_state('completionpercent'));
    }

    /**
     * Custom completion minutes rule descriptions, active time threshold, and zero-duration handling work.
     */
    public function test_completion_minutes_state_and_zero_duration(): void {
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 30000,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionminutes' => 1,
        ]);
        $zerovideo = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 0,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionminutes' => 1,
        ], ['fixture' => 'not-a-video.mp4']);

        $modinfo = get_fast_modinfo($course);
        $cm = $modinfo->get_cm($video->cmid);
        $zerocm = $modinfo->get_cm($zerovideo->cmid);

        $completion = new custom_completion($cm, (int)$student->id);
        $descriptions = $completion->get_custom_rule_descriptions();
        $this->assertSame(
            get_string('completiondetail:minutes', 'mod_hndvideo', 1),
            $descriptions['completionminutes']
        );
        $this->assertSame(COMPLETION_INCOMPLETE, $completion->get_state('completionminutes'));

        $this->setUser($student);
        start_watching::execute((int)$video->cmid);
        $clock->bump(30);
        report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 30000, 'rate' => 100],
        ], 30000);
        $this->assertSame(COMPLETION_INCOMPLETE, $completion->get_state('completionminutes'));

        $clock->bump(30);
        report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 30000, 'rate' => 100],
        ], 30000);
        $this->assertSame(COMPLETION_COMPLETE, $completion->get_state('completionminutes'));

        $zerocompletion = new custom_completion($zerocm, (int)$student->id);
        $this->assertSame(COMPLETION_INCOMPLETE, $zerocompletion->get_state('completionminutes'));
    }
}
