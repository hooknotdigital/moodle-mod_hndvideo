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
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\event\progress_reset::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\event\report_viewed::class)]
/**
 * Unit tests for resetting learner progress, completion updates, events, and capabilities.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hndvideo\local\progress_manager
 * @covers     \mod_hndvideo\event\progress_reset
 * @covers     \mod_hndvideo\event\report_viewed
 */
final class progress_reset_test extends \advanced_testcase {
    /**
     * progress_manager::reset_user deletes only the targeted user's progress in the targeted activity.
     */
    public function test_reset_user_deletes_only_target_row(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $student1 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $student2 = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $video1 = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 10000,
        ]);
        $video2 = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 10000,
        ]);

        // Record progress for student1 in both videos and student2 in video1.
        $this->setUser($student1);
        start_watching::execute((int)$video1->cmid);
        start_watching::execute((int)$video2->cmid);
        $clock->bump(5);
        report_watched::execute((int)$video1->cmid, [['startms' => 0, 'endms' => 5000, 'rate' => 100]], 5000);
        report_watched::execute((int)$video2->cmid, [['startms' => 0, 'endms' => 5000, 'rate' => 100]], 5000);

        $this->setUser($student2);
        start_watching::execute((int)$video1->cmid);
        $clock->bump(5);
        report_watched::execute((int)$video1->cmid, [['startms' => 0, 'endms' => 5000, 'rate' => 100]], 5000);

        $record1 = $DB->get_record('hndvideo', ['id' => $video1->id], '*', MUST_EXIST);

        // First reset returns true and leaves other rows intact.
        $this->assertTrue(progress_manager::reset_user($record1, (int)$student1->id));
        $this->assertFalse($DB->record_exists('hndvideo_progress', [
            'hndvideoid' => $video1->id,
            'userid' => $student1->id,
        ]));
        $this->assertTrue($DB->record_exists('hndvideo_progress', [
            'hndvideoid' => $video1->id,
            'userid' => $student2->id,
        ]));
        $this->assertTrue($DB->record_exists('hndvideo_progress', [
            'hndvideoid' => $video2->id,
            'userid' => $student1->id,
        ]));

        // Resetting again when no row exists returns false.
        $this->assertFalse(progress_manager::reset_user($record1, (int)$student1->id));
    }

    /**
     * Resetting a learner through reset_user_progress clears completion and triggers progress_reset event.
     */
    public function test_reset_user_progress_recalculates_completion_and_triggers_event(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 10000,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionpercent' => 80,
        ]);

        // Student reaches completion.
        $this->setUser($student);
        start_watching::execute((int)$video->cmid);
        $clock->bump(9);
        report_watched::execute((int)$video->cmid, [['startms' => 0, 'endms' => 9000, 'rate' => 100]], 9000);

        $cm = get_fast_modinfo($course)->get_cm($video->cmid);
        $context = \context_module::instance($cm->id);
        $record = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);

        $this->assertTrue(progress_manager::is_user_complete($course, $cm, (int)$student->id));

        // Teacher runs the report reset helper.
        $this->setUser($teacher);
        $sink = $this->redirectEvents();
        $deleted = progress_manager::reset_user_progress($course, $cm, $record, $context, (int)$student->id);
        $events = $sink->get_events();
        $sink->close();

        $this->assertTrue($deleted);
        $this->assertFalse(progress_manager::is_user_complete($course, $cm, (int)$student->id));

        $completion = new \completion_info($course);
        $data = $completion->get_data($cm, false, (int)$student->id);
        $this->assertSame(COMPLETION_INCOMPLETE, (int)$data->completionstate);

        $resetevents = array_values(array_filter(
            $events,
            static fn($event): bool => $event instanceof \mod_hndvideo\event\progress_reset
        ));
        $this->assertCount(1, $resetevents);
        $this->assertSame((int)$student->id, (int)$resetevents[0]->relateduserid);
        $this->assertSame((int)$video->id, (int)$resetevents[0]->objectid);
        $this->assertSame('d', $resetevents[0]->crud);
        $this->assertSame(\core\event\base::LEVEL_TEACHING, $resetevents[0]->edulevel);
        $this->assertStringContainsString('report.php?id=' . $cm->id, $resetevents[0]->get_url()->out(false));
    }

    /**
     * Validate report_viewed and progress_reset event contracts.
     */
    public function test_events_validation_and_urls(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 10000,
        ]);
        $context = \context_module::instance($video->cmid);

        $this->setUser($teacher);
        $sink = $this->redirectEvents();
        $viewed = \mod_hndvideo\event\report_viewed::create([
            'objectid' => $video->id,
            'context' => $context,
        ]);
        $viewed->trigger();
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $this->assertSame('r', $events[0]->crud);
        $this->assertSame(\core\event\base::LEVEL_TEACHING, $events[0]->edulevel);
        $this->assertStringContainsString('report.php?id=' . $video->cmid, $events[0]->get_url()->out(false));
        $this->assertNotEmpty($events[0]->get_description());

        // The reset event refuses to be created without a related user.
        $this->expectException(\coding_exception::class);
        \mod_hndvideo\event\progress_reset::create([
            'objectid' => $video->id,
            'context' => $context,
        ]);
    }

    /**
     * A student is refused by require_capability for both viewreport and resetprogress capabilities.
     */
    public function test_student_refused_by_report_capabilities(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $editingteacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 10000,
        ]);
        $context = \context_module::instance($video->cmid);

        $this->assertTrue(has_capability('mod/hndvideo:viewreport', $context, $teacher->id));
        $this->assertFalse(has_capability('mod/hndvideo:resetprogress', $context, $teacher->id));
        $this->assertTrue(has_capability('mod/hndvideo:viewreport', $context, $editingteacher->id));
        $this->assertTrue(has_capability('mod/hndvideo:resetprogress', $context, $editingteacher->id));

        $this->setUser($student);
        try {
            require_capability('mod/hndvideo:viewreport', $context);
            $this->fail('Expected required_capability_exception for mod/hndvideo:viewreport.');
        } catch (\required_capability_exception $e) {
            $this->assertSame(get_string('hndvideo:viewreport', 'mod_hndvideo'), $e->a);
        }

        $this->expectException(\required_capability_exception::class);
        require_capability('mod/hndvideo:resetprogress', $context);
    }
}
