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

namespace mod_hndvideo;

use mod_hndvideo\external\report_watched;
use mod_hndvideo\external\start_watching;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/hndvideo/lib.php');

// The attribute comes first: Moodle 4.5 reads @covers from the docblock directly above the class.
#[\PHPUnit\Framework\Attributes\CoversFunction('hndvideo_supports')]
#[\PHPUnit\Framework\Attributes\CoversFunction('hndvideo_add_instance')]
#[\PHPUnit\Framework\Attributes\CoversFunction('hndvideo_update_instance')]
#[\PHPUnit\Framework\Attributes\CoversFunction('hndvideo_view')]
#[\PHPUnit\Framework\Attributes\CoversFunction('hndvideo_delete_instance')]
#[\PHPUnit\Framework\Attributes\CoversFunction('hndvideo_reset_userdata')]
#[\PHPUnit\Framework\Attributes\CoversFunction('hndvideo_get_coursemodule_info')]
#[\PHPUnit\Framework\Attributes\CoversFunction('hndvideo_cm_info_view')]
#[\PHPUnit\Framework\Attributes\CoversFunction('hndvideo_course_page_progress_cache')]
#[\PHPUnit\Framework\Attributes\CoversFunction('hndvideo_reset_course_page_cache')]
#[\PHPUnit\Framework\Attributes\CoversFunction('hndvideo_get_file_areas')]
#[\PHPUnit\Framework\Attributes\CoversFunction('hndvideo_save_caption_files')]
#[\PHPUnit\Framework\Attributes\CoversFunction('hndvideo_pluginfile')]
/**
 * Tests for mod_hndvideo module callbacks in lib.php.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::hndvideo_supports
 * @covers     ::hndvideo_add_instance
 * @covers     ::hndvideo_update_instance
 * @covers     ::hndvideo_view
 * @covers     ::hndvideo_delete_instance
 * @covers     ::hndvideo_reset_userdata
 * @covers     ::hndvideo_get_coursemodule_info
 * @covers     ::hndvideo_cm_info_view
 * @covers     ::hndvideo_course_page_progress_cache
 * @covers     ::hndvideo_reset_course_page_cache
 * @covers     ::hndvideo_get_file_areas
 * @covers     ::hndvideo_save_caption_files
 * @covers     ::hndvideo_pluginfile
 */
final class lib_test extends \advanced_testcase {
    /**
     * hndvideo_supports returns expected values for Moodle features.
     */
    public function test_supports(): void {
        $this->assertTrue(hndvideo_supports(FEATURE_MOD_INTRO));
        $this->assertTrue(hndvideo_supports(FEATURE_COMPLETION_TRACKS_VIEWS));
        $this->assertTrue(hndvideo_supports(FEATURE_COMPLETION_HAS_RULES));
        $this->assertTrue(hndvideo_supports(FEATURE_BACKUP_MOODLE2));
        $this->assertFalse(hndvideo_supports(FEATURE_GRADE_HAS_GRADE));
        $this->assertTrue(hndvideo_supports(FEATURE_GROUPS));
        $this->assertSame(MOD_PURPOSE_CONTENT, hndvideo_supports(FEATURE_MOD_PURPOSE));
        $this->assertNull(hndvideo_supports('unknown_feature_key'));
    }

    /**
     * hndvideo_view triggers course_module_viewed and updates view completion.
     */
    public function test_view_event_and_completion(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionview' => 1,
        ]);

        $cm = get_coursemodule_from_instance('hndvideo', $video->id, $course->id, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);

        $this->setUser($student);
        $sink = $this->redirectEvents();
        hndvideo_view($video, $course, $cm, $context);
        $events = $sink->get_events();
        $sink->close();

        // Completion adds its own events; exactly one of them is the view.
        $events = array_values(array_filter(
            $events,
            static fn($event): bool => $event instanceof \mod_hndvideo\event\course_module_viewed
        ));
        $this->assertCount(1, $events);
        $event = $events[0];
        $this->assertEquals($context->id, $event->contextid);
    }

    /**
     * hndvideo_delete_instance removes both the activity record and all progress records.
     */
    public function test_delete_instance_removes_progress(): void {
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
        start_watching::execute((int)$video->cmid);
        $clock->bump(3);
        report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 3000, 'rate' => 100],
        ], 3000);

        $this->assertTrue($DB->record_exists('hndvideo_progress', ['hndvideoid' => $video->id]));
        $this->assertTrue(hndvideo_delete_instance((int)$video->id));
        $this->assertFalse($DB->record_exists('hndvideo', ['id' => $video->id]));
        $this->assertFalse($DB->record_exists('hndvideo_progress', ['hndvideoid' => $video->id]));
        $this->assertFalse(hndvideo_delete_instance((int)$video->id));
    }

    /**
     * hndvideo_reset_userdata deletes watching progress only when requested.
     */
    public function test_reset_userdata(): void {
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
        start_watching::execute((int)$video->cmid);
        $clock->bump(3);
        report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 3000, 'rate' => 100],
        ], 3000);

        $defaults = hndvideo_reset_course_form_defaults($course);
        $this->assertSame(['reset_hndvideo_progress' => 1], $defaults);

        $status = hndvideo_reset_userdata((object)[
            'courseid' => $course->id,
            'reset_hndvideo_progress' => 1,
        ]);
        $this->assertCount(1, $status);
        $this->assertFalse($status[0]['error']);
        $this->assertFalse($DB->record_exists('hndvideo_progress', ['hndvideoid' => $video->id]));
    }

    /**
     * hndvideo_get_coursemodule_info populates customcompletionrules only when enabled.
     */
    public function test_get_coursemodule_info(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionpercent' => 80,
        ]);

        $cm = get_coursemodule_from_instance('hndvideo', $video->id, $course->id, false, MUST_EXIST);
        $info = hndvideo_get_coursemodule_info($cm);
        $this->assertNotNull($info);
        $this->assertSame(80, $info->customdata['customcompletionrules']['completionpercent']);
        $this->assertSame((int)$video->durationms, $info->customdata['durationms']);
        $this->assertGreaterThan(0, $info->customdata['durationms']);

        $noduration = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 0,
        ], ['skipvideo' => true]);
        $nodurationcm = get_coursemodule_from_instance('hndvideo', $noduration->id, $course->id, false, MUST_EXIST);
        $nodurationinfo = hndvideo_get_coursemodule_info($nodurationcm);
        $this->assertNotNull($nodurationinfo);
        $this->assertSame(0, $nodurationinfo->customdata['durationms']);
    }

    /**
     * hndvideo_cm_info_view sets the course page line for length, watched percentage, both, or neither.
     */
    public function test_cm_info_view_course_page_line(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        hndvideo_reset_course_page_cache();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        $known = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 12000,
        ]);
        $unknown = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 0,
        ], ['skipvideo' => true]);

        // No progress row: known length shows only length, zero length sets nothing.
        $modinfo = get_fast_modinfo($course, $student->id);
        $knownafter = $modinfo->get_cm($known->cmid)->afterlink;
        $this->assertStringContainsString('mod-hndvideo-cmline small text-muted', $knownafter);
        $this->assertStringContainsString('0:12 video', $knownafter);
        $this->assertStringNotContainsString('Watched', $knownafter);
        $this->assertEmpty($modinfo->get_cm($unknown->cmid)->afterlink);

        // Progress row at 0% on a 12-second video shows only the length.
        $progressid = $DB->insert_record('hndvideo_progress', (object)[
            'hndvideoid' => $known->id,
            'userid' => $student->id,
            'ranges' => '[]',
            'watchedms' => 0,
            'percent' => 0,
            'activems' => 0,
            'frontierms' => 0,
            'lastpositionms' => 0,
            'timelastreport' => 0,
            'lastpagetoken' => '',
            'lastbatchno' => 0,
            'timecreated' => 0,
            'timemodified' => 0,
        ]);
        get_fast_modinfo($course->id, 0, true);
        hndvideo_reset_course_page_cache();

        $modinfo = get_fast_modinfo($course, $student->id);
        $knownafter = $modinfo->get_cm($known->cmid)->afterlink;
        $this->assertStringContainsString('0:12 video', $knownafter);
        $this->assertStringNotContainsString('Watched', $knownafter);

        // Progress row at 45% on a 12-second video shows both; 30% on a 0-length video shows only watched.
        $DB->set_field('hndvideo_progress', 'percent', 45, ['id' => $progressid]);
        $DB->insert_record('hndvideo_progress', (object)[
            'hndvideoid' => $unknown->id,
            'userid' => $student->id,
            'ranges' => '[]',
            'watchedms' => 0,
            'percent' => 30,
            'activems' => 0,
            'frontierms' => 0,
            'lastpositionms' => 0,
            'timelastreport' => 0,
            'lastpagetoken' => '',
            'lastbatchno' => 0,
            'timecreated' => 0,
            'timemodified' => 0,
        ]);
        get_fast_modinfo($course->id, 0, true);
        hndvideo_reset_course_page_cache();

        $modinfo = get_fast_modinfo($course, $student->id);
        $knownafter = $modinfo->get_cm($known->cmid)->afterlink;
        $unknownafter = $modinfo->get_cm($unknown->cmid)->afterlink;
        $this->assertStringContainsString('0:12 video', $knownafter);
        $this->assertStringContainsString('Watched 45%', $knownafter);
        $this->assertStringContainsString('0:12 video · Watched 45%', $knownafter);
        // Compare the visible text: the class name also contains the word "video".
        $this->assertSame('Watched 30%', strip_tags($unknownafter));

        // Teachers who have watched also see their watched percentage.
        $DB->insert_record('hndvideo_progress', (object)[
            'hndvideoid' => $known->id,
            'userid' => $teacher->id,
            'ranges' => '[]',
            'watchedms' => 7200,
            'percent' => 60,
            'activems' => 7200,
            'frontierms' => 7200,
            'lastpositionms' => 7200,
            'timelastreport' => 0,
            'lastpagetoken' => '',
            'lastbatchno' => 0,
            'timecreated' => 0,
            'timemodified' => 0,
        ]);
        get_fast_modinfo($course->id, 0, true);
        hndvideo_reset_course_page_cache();

        $teachermodinfo = get_fast_modinfo($course, $teacher->id);
        $this->assertStringContainsString('0:12 video · Watched 60%', $teachermodinfo->get_cm($known->cmid)->afterlink);

        // Guests see only the length when known, never a watched percentage.
        get_fast_modinfo($course->id, 0, true);
        hndvideo_reset_course_page_cache();

        $guestmodinfo = get_fast_modinfo($course, (int)$CFG->siteguest);
        $guestknown = $guestmodinfo->get_cm($known->cmid)->afterlink;
        $this->assertStringContainsString('0:12 video', $guestknown);
        $this->assertStringNotContainsString('Watched', $guestknown);
        $this->assertEmpty($guestmodinfo->get_cm($unknown->cmid)->afterlink);

        hndvideo_reset_course_page_cache();
    }

    /**
     * Building course page info for three Video Progress activities in one course reads progress once.
     */
    public function test_cm_info_view_reads_progress_once(): void {
        global $DB;
        $this->resetAfterTest();
        hndvideo_reset_course_page_cache();

        $course = $this->getDataGenerator()->create_course();
        $othercourse = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->getDataGenerator()->enrol_user($student->id, $othercourse->id, 'student');

        $v1 = $this->getDataGenerator()->create_module('hndvideo', ['course' => $course->id, 'durationms' => 12000]);
        $v2 = $this->getDataGenerator()->create_module('hndvideo', ['course' => $course->id, 'durationms' => 12000]);
        $v3 = $this->getDataGenerator()->create_module('hndvideo', ['course' => $course->id, 'durationms' => 12000]);
        $othervideo = $this->getDataGenerator()->create_module('hndvideo', ['course' => $othercourse->id, 'durationms' => 12000]);

        foreach ([$v1->id => 25, $v2->id => 75, $othervideo->id => 90] as $videoid => $percent) {
            $DB->insert_record('hndvideo_progress', (object)[
                'hndvideoid' => $videoid,
                'userid' => $student->id,
                'ranges' => '[]',
                'watchedms' => 0,
                'percent' => $percent,
                'activems' => 0,
                'frontierms' => 0,
                'lastpositionms' => 0,
                'timelastreport' => 0,
                'lastpagetoken' => '',
                'lastbatchno' => 0,
                'timecreated' => 0,
                'timemodified' => 0,
            ]);
        }

        // Warm modinfo, capability, context, and language string caches before measuring.
        $warm = get_fast_modinfo($course, $student->id);
        $warm->get_cm($v1->cmid)->afterlink;
        $warm->get_cm($v2->cmid)->afterlink;
        $warm->get_cm($v3->cmid)->afterlink;

        get_fast_modinfo($course->id, 0, true);
        $modinfo = get_fast_modinfo($course, $student->id);
        $cm1 = $modinfo->get_cm($v1->cmid);
        $cm2 = $modinfo->get_cm($v2->cmid);
        $cm3 = $modinfo->get_cm($v3->cmid);
        // Advance each cm_info to STATE_DYNAMIC so only cm_info_view runs during measurement.
        $cm1->uservisible;
        $cm2->uservisible;
        $cm3->uservisible;

        hndvideo_reset_course_page_cache();

        $readsbefore = $DB->perf_get_reads();
        $after1 = $cm1->afterlink;
        $after2 = $cm2->afterlink;
        $after3 = $cm3->afterlink;
        $readsafter = $DB->perf_get_reads();

        $this->assertSame(1, $readsafter - $readsbefore);
        $this->assertStringContainsString('0:12 video · Watched 25%', $after1);
        $this->assertStringContainsString('0:12 video · Watched 75%', $after2);
        $this->assertStringContainsString('0:12 video', $after3);
        $this->assertStringNotContainsString('Watched', $after3);

        // Later calls for the same course and user in the same request reuse the static cache.
        get_fast_modinfo($course->id, 0, true);
        $modinfo2 = get_fast_modinfo($course, $student->id);
        $cm1b = $modinfo2->get_cm($v1->cmid);
        $cm2b = $modinfo2->get_cm($v2->cmid);
        $cm3b = $modinfo2->get_cm($v3->cmid);
        $cm1b->uservisible;
        $cm2b->uservisible;
        $cm3b->uservisible;

        $cachedreadsbefore = $DB->perf_get_reads();
        $this->assertSame($after1, $cm1b->afterlink);
        $this->assertSame($after2, $cm2b->afterlink);
        $this->assertSame($after3, $cm3b->afterlink);
        $cachedreadsafter = $DB->perf_get_reads();
        $this->assertSame(0, $cachedreadsafter - $cachedreadsbefore);

        hndvideo_reset_course_page_cache();
    }

    /**
     * Adding and updating instances stores source fields, durationms, and removes uploaded files when switching.
     */
    public function test_add_and_update_instance_for_all_sources(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();

        $upload = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'name' => 'Upload Source',
        ]);
        $uploadrow = $DB->get_record('hndvideo', ['id' => $upload->id], '*', MUST_EXIST);
        $this->assertSame('upload', $uploadrow->sourcetype);
        $this->assertSame('', $uploadrow->sourceref);
        $this->assertGreaterThan(0, (int)$uploadrow->durationms);
        $uploadcontext = \context_module::instance($upload->cmid);
        $this->assertNotNull(hndvideo_get_video_file($uploadcontext));

        $youtube = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'name' => 'YouTube Source',
            'sourcetype' => 'youtube',
            'sourcelink' => 'https://youtu.be/dQw4w9WgXcQ',
            'length' => '3:33',
        ]);
        $ytrow = $DB->get_record('hndvideo', ['id' => $youtube->id], '*', MUST_EXIST);
        $this->assertSame('youtube', $ytrow->sourcetype);
        $this->assertSame('dQw4w9WgXcQ', $ytrow->sourceref);
        $this->assertSame(213000, (int)$ytrow->durationms);

        $vimeo = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'name' => 'Vimeo Source',
            'sourcetype' => 'vimeo',
            'sourcelink' => 'https://vimeo.com/123456789/abcdef1234',
            'length' => '',
        ]);
        $vimeorow = $DB->get_record('hndvideo', ['id' => $vimeo->id], '*', MUST_EXIST);
        $this->assertSame('vimeo', $vimeorow->sourcetype);
        $this->assertSame('123456789/abcdef1234', $vimeorow->sourceref);
        $this->assertSame(0, (int)$vimeorow->durationms);

        $url = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'name' => 'URL Source',
            'sourcetype' => 'url',
            'sourcelink' => 'https://example.com/media/lesson.webm',
            'length' => '1:05:00',
        ]);
        $urlrow = $DB->get_record('hndvideo', ['id' => $url->id], '*', MUST_EXIST);
        $this->assertSame('url', $urlrow->sourcetype);
        $this->assertSame('https://example.com/media/lesson.webm', $urlrow->sourceref);
        $this->assertSame(3900000, (int)$urlrow->durationms);

        // Switching the uploaded activity to YouTube removes the uploaded file from the video file area.
        hndvideo_update_instance((object)[
            'instance' => $upload->id,
            'coursemodule' => $upload->cmid,
            'course' => $course->id,
            'name' => 'Switched to YouTube',
            'intro' => '',
            'introformat' => FORMAT_HTML,
            'sourcetype' => 'youtube',
            'sourcelink' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'length' => '2:05',
        ]);
        $switched = $DB->get_record('hndvideo', ['id' => $upload->id], '*', MUST_EXIST);
        $this->assertSame('youtube', $switched->sourcetype);
        $this->assertSame('dQw4w9WgXcQ', $switched->sourceref);
        $this->assertSame(125000, (int)$switched->durationms);
        $this->assertNull(hndvideo_get_video_file($uploadcontext));

        // Updating a Vimeo activity to a direct URL updates stored source and duration.
        hndvideo_update_instance((object)[
            'instance' => $vimeo->id,
            'coursemodule' => $vimeo->cmid,
            'course' => $course->id,
            'name' => 'Updated to URL',
            'intro' => '',
            'introformat' => FORMAT_HTML,
            'sourcetype' => 'url',
            'sourcelink' => 'https://example.com/media/updated.mp4',
            'length' => '45',
        ]);
        $updated = $DB->get_record('hndvideo', ['id' => $vimeo->id], '*', MUST_EXIST);
        $this->assertSame('url', $updated->sourcetype);
        $this->assertSame('https://example.com/media/updated.mp4', $updated->sourceref);
        $this->assertSame(45000, (int)$updated->durationms);
    }

    /**
     * Adding and updating an instance stores normalised chapters or null when empty.
     */
    public function test_chapters_normalised_on_add_and_update(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'name' => 'Chapters Instance',
            'chapters' => "  00:00   Welcome \r\n\r\n 00:06   Main part  ",
        ]);

        $row = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);
        $this->assertSame("0:00 Welcome\n0:06 Main part", $row->chapters);

        hndvideo_update_instance((object)[
            'instance' => $video->id,
            'coursemodule' => $video->cmid,
            'course' => $course->id,
            'name' => 'Chapters Instance',
            'intro' => '',
            'introformat' => FORMAT_HTML,
            'sourcetype' => 'youtube',
            'sourcelink' => 'https://youtu.be/dQw4w9WgXcQ',
            'length' => '1:00',
            'chapters' => "   \r\n ",
        ]);

        $updated = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);
        $this->assertNull($updated->chapters);
    }

    /**
     * Caption files area is listed in file areas, saved on add/update, and SubRip converts to WebVTT cleanly.
     */
    public function test_captions_file_area_and_srt_conversion(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $usercontext = \context_user::instance($USER->id);
        $fs = get_file_storage();
        $draftitemid = file_get_unused_draft_itemid();
        $fs->create_file_from_pathname([
            'contextid' => $usercontext->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftitemid,
            'filepath' => '/',
            'filename' => 'captions-12s.en.vtt',
        ], __DIR__ . '/fixtures/captions-12s.en.vtt');

        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'name' => 'Captioned Instance',
            'captionfiles' => $draftitemid,
            'captionsdefault' => 1,
        ]);

        $row = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);
        $this->assertSame(1, (int)$row->captionsdefault);

        $cm = get_coursemodule_from_instance('hndvideo', $video->id, $course->id, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        $areas = hndvideo_get_file_areas($course, $cm, $context);
        $this->assertArrayHasKey('captions', $areas);

        $tracks = \mod_hndvideo\local\captions::get_tracks($context);
        $this->assertCount(1, $tracks);
        $this->assertSame('captions-12s.en.vtt', $tracks[0]['filename']);

        // Conversion used by hndvideo_pluginfile for .srt files produces valid WebVTT with the same cues.
        $srt = "1\n00:00:00,000 --> 00:00:04,000\nWelcome & stay safe.\n";
        $vtt = \mod_hndvideo\local\captions::to_vtt(\mod_hndvideo\local\captions::parse($srt));
        $this->assertStringStartsWith("WEBVTT\n\n", $vtt);
        $this->assertSame(
            [['startms' => 0, 'endms' => 4000, 'text' => 'Welcome & stay safe.']],
            \mod_hndvideo\local\captions::parse($vtt)
        );
    }

    /**
     * System-context hndvideo_pluginfile refuses non-watermark file areas and guests, and resolves uploads for users.
     */
    public function test_pluginfile_system_watermarkimage(): void {
        $this->resetAfterTest();

        $fs = get_file_storage();
        $sysctx = \context_system::instance();
        $now = time();
        $stored = $fs->create_file_from_string([
            'contextid' => $sysctx->id,
            'component' => 'mod_hndvideo',
            'filearea' => 'watermarkimage',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'brand.png',
            'timemodified' => $now,
        ], 'png-content');

        $student = $this->getDataGenerator()->create_user();

        // A different file area in the system context is refused.
        $this->setUser($student);
        $this->assertFalse(hndvideo_pluginfile(
            null,
            null,
            $sysctx,
            'video',
            ['0', (string) $now, 'brand.png'],
            false
        ));

        // The guest user is refused even when the file exists.
        $this->setGuestUser();
        $this->assertFalse(hndvideo_pluginfile(
            null,
            null,
            $sysctx,
            'watermarkimage',
            ['0', (string) $now, 'brand.png'],
            false
        ));

        // A logged-in user resolves the uploaded watermark image and is refused for a missing file or bad itemid.
        $this->setUser($student);
        $resolved = \mod_hndvideo\local\watermark::resolve_pluginfile(['0', (string) $now, 'brand.png']);
        $this->assertNotNull($resolved);
        $this->assertSame((int) $stored->get_id(), (int) $resolved->get_id());

        $this->assertNull(\mod_hndvideo\local\watermark::resolve_pluginfile(['1', (string) $now, 'brand.png']));
        $this->assertFalse(hndvideo_pluginfile(
            null,
            null,
            $sysctx,
            'watermarkimage',
            ['0', (string) $now, 'missing.png'],
            false
        ));

        // Visitors who are not logged in are sent to the login page by require_login().
        $this->setUser(null);
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage('Unsupported redirect detected, script execution terminated');
        hndvideo_pluginfile(
            null,
            null,
            $sysctx,
            'watermarkimage',
            ['0', (string) $now, 'brand.png'],
            false
        );
    }

    /**
     * An update without the completion rules, as sent while they are locked, keeps the saved ones.
     */
    public function test_update_without_rules_keeps_them(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionpercent' => 60,
            'completionminutes' => 2,
        ]);

        $data = (object)['instance' => $video->id, 'coursemodule' => $video->cmid, 'name' => 'New name'];
        $this->assertTrue(hndvideo_update_instance($data));
        $row = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);
        $this->assertSame('New name', $row->name);
        $this->assertSame(60, (int)$row->completionpercent);
        $this->assertSame(2, (int)$row->completionminutes);

        // A rule that is sent as 0 is still switched off.
        $data = (object)[
            'instance' => $video->id,
            'coursemodule' => $video->cmid,
            'name' => 'New name',
            'completionpercent' => 0,
            'completionminutes' => 3,
        ];
        hndvideo_update_instance($data);
        $row = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);
        $this->assertSame(0, (int)$row->completionpercent);
        $this->assertSame(3, (int)$row->completionminutes);
    }

    /**
     * A longer video brings the saved percentage down, and the watched ranges stay.
     */
    public function test_update_with_other_length_recalculates_percent(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'sourcetype' => 'youtube',
            'sourceref' => 'dQw4w9WgXcQ',
            'durationms' => 60000,
        ]);

        $this->setUser($student);
        start_watching::execute((int)$video->cmid);
        $clock->bump(60);
        $res = report_watched::execute((int)$video->cmid, [['startms' => 0, 'endms' => 60000, 'rate' => 100]], 60000);
        $this->assertSame(100, $res['percent']);

        $data = [
            'instance' => $video->id,
            'coursemodule' => $video->cmid,
            'name' => $video->name,
            'sourcetype' => 'youtube',
            'sourcelink' => 'https://youtu.be/abcdefghijk',
        ];
        hndvideo_update_instance((object)($data + ['length' => '10:00']));
        $row = $DB->get_record('hndvideo_progress', ['hndvideoid' => $video->id], '*', MUST_EXIST);
        // 60 of 600 seconds.
        $this->assertSame(10, (int)$row->percent);
        $this->assertSame(60000, (int)$row->watchedms);
        $this->assertSame('[[0,60000]]', $row->ranges);

        // In a shorter video only the part inside it counts.
        hndvideo_update_instance((object)($data + ['length' => '0:30']));
        $row = $DB->get_record('hndvideo_progress', ['hndvideoid' => $video->id], '*', MUST_EXIST);
        $this->assertSame(100, (int)$row->percent);
        $this->assertSame(30000, (int)$row->watchedms);
        $this->assertSame(30000, (int)$row->frontierms);
    }

    /**
     * Opening the activity starts a learner's record, so watching counts even if the player's start call fails.
     */
    public function test_view_starts_the_record(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 12000,
        ]);
        $cm = get_coursemodule_from_instance('hndvideo', $video->id, $course->id, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        $conditions = ['hndvideoid' => $video->id, 'userid' => $student->id];

        $this->setUser($student);
        hndvideo_view($video, $course, $cm, $context);
        $started = $clock->time();
        $this->assertSame($started, (int)$DB->get_field('hndvideo_progress', 'timelastreport', $conditions));

        // No call to start_watching here.
        $clock->bump(10);
        $res = report_watched::execute((int)$video->cmid, [['startms' => 0, 'endms' => 10000, 'rate' => 100]], 10000);
        $this->assertTrue($res['results'][0]['accepted']);
        $this->assertSame(10000, $res['watchedms']);

        // Opening it again straight away leaves the record alone; a later visit starts the time again and
        // keeps what was watched. Guests never get a record.
        $row = $DB->get_record('hndvideo_progress', $conditions, '*', MUST_EXIST);
        $clock->bump(30);
        hndvideo_view($video, $course, $cm, $context);
        $this->assertEquals($row, $DB->get_record('hndvideo_progress', $conditions, '*', MUST_EXIST));
        $clock->bump(HOURSECS);
        hndvideo_view($video, $course, $cm, $context);
        $row->timelastreport = $row->timemodified = $clock->time();
        $this->assertEquals($row, $DB->get_record('hndvideo_progress', $conditions, '*', MUST_EXIST));
        $this->setGuestUser();
        hndvideo_view($video, $course, $cm, $context);
        $this->assertSame(1, $DB->count_records('hndvideo_progress', ['hndvideoid' => $video->id]));
    }

    /**
     * The activity chooser names every kind of video the activity takes.
     */
    public function test_chooser_text_names_links(): void {
        $help = get_string('modulename_help', 'mod_hndvideo');
        foreach (['upload', 'YouTube', 'Vimeo', 'link'] as $word) {
            $this->assertStringContainsString($word, $help);
        }
    }

    /**
     * The help of both video fields says what happens to progress when the video is replaced.
     */
    public function test_help_says_progress_stays_when_video_is_replaced(): void {
        foreach (['videofile_help', 'sourcelink_help'] as $key) {
            $this->assertStringContainsString('in the old video go on counting', get_string($key, 'mod_hndvideo'));
        }
    }
}
