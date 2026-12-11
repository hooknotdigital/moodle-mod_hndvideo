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

namespace mod_hndvideo\backup;

use mod_hndvideo\external\report_watched;
use mod_hndvideo\external\start_watching;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

// The attribute comes first: Moodle 4.5 reads @covers from the docblock directly above the class.
#[\PHPUnit\Framework\Attributes\CoversClass(\backup_hndvideo_activity_task::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_hndvideo_activity_task::class)]
/**
 * Backup and restore tests for mod_hndvideo.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_hndvideo_activity_task
 * @covers     \restore_hndvideo_activity_task
 */
final class backup_restore_test extends \advanced_testcase {
    /**
     * Activity settings, video file, and learner progress survive backup and restore.
     */
    public function test_backup_and_restore_with_userdata(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'name' => 'Backup Test Video',
            'noskip' => 0,
            'maxspeed' => 200,
            'resume' => 1,
            'pausehidden' => 0,
            'completionpercent' => 75,
            'completionminutes' => 5,
            'chapters' => "0:00 Welcome\n0:06 Main part",
            'captionsdefault' => 1,
        ]);

        $origcontext = \context_module::instance($video->cmid);
        $fs = get_file_storage();
        $fs->create_file_from_string([
            'contextid' => $origcontext->id,
            'component' => 'mod_hndvideo',
            'filearea' => 'captions',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'safety.en.vtt',
        ], "WEBVTT\n\n00:00.000 --> 00:04.000\nWelcome.\n");
        $fs->create_file_from_string([
            'contextid' => $origcontext->id,
            'component' => 'mod_hndvideo',
            'filearea' => 'captions',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'safety.pt-BR.srt',
        ], "1\n00:00:00,000 --> 00:00:04,000\nOla.\n");

        $this->setUser($student);
        start_watching::execute((int)$video->cmid);
        $clock->bump(5);
        report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 6000, 'rate' => 100],
        ], 6000);
        $clock->bump(3);
        report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 3000, 'rate' => 100],
        ], 3000);

        $origprogress = $DB->get_record('hndvideo_progress', [
            'hndvideoid' => $video->id,
            'userid' => $student->id,
        ], '*', MUST_EXIST);

        $this->setAdminUser();
        $backupid = 'hndvideobackuptest';
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->execute_plan();
        $results = $bc->get_results();
        $file = $results['backup_destination'];
        $bc->destroy();

        $packer = get_file_packer('application/vnd.moodle.backup');
        $backupdir = make_backup_temp_directory($backupid);
        $file->extract_to_pathname($packer, $backupdir);

        $newcourseid = \restore_dbops::create_new_course('Restored Course', 'RC1', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $restored = $DB->get_record('hndvideo', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertSame('Backup Test Video', $restored->name);
        $this->assertSame(0, (int)$restored->noskip);
        $this->assertSame(200, (int)$restored->maxspeed);
        $this->assertSame(0, (int)$restored->pausehidden);
        $this->assertSame(75, (int)$restored->completionpercent);
        $this->assertSame(5, (int)$restored->completionminutes);
        $this->assertSame("0:00 Welcome\n0:06 Main part", $restored->chapters);
        $this->assertSame(1, (int)$restored->captionsdefault);
        $this->assertGreaterThan(0, (int)$restored->durationms);

        $restoredcm = get_coursemodule_from_instance('hndvideo', $restored->id, $newcourseid, false, MUST_EXIST);
        $restoredcontext = \context_module::instance($restoredcm->id);
        $restoredfile = hndvideo_get_video_file($restoredcontext);
        $this->assertNotNull($restoredfile);

        $restoredtracks = \mod_hndvideo\local\captions::get_tracks($restoredcontext);
        $this->assertCount(2, $restoredtracks);
        $this->assertSame(['safety.en.vtt', 'safety.pt-BR.srt'], array_column($restoredtracks, 'filename'));
        $this->assertSame('pt_br', $restoredtracks[1]['lang']);
        $this->assertStringContainsString('Ola.', $restoredtracks[1]['file']->get_content());

        $restoredprogress = $DB->get_record('hndvideo_progress', [
            'hndvideoid' => $restored->id,
            'userid' => $student->id,
        ], '*', MUST_EXIST);
        $this->assertSame(6000, (int)$restoredprogress->watchedms);
        $this->assertSame(9000, (int)$restoredprogress->activems);
        $this->assertNotNull($restoredprogress->playcounts);
        $this->assertSame($origprogress->playcounts, $restoredprogress->playcounts);
        $this->assertContains(2, \mod_hndvideo\local\play_counts::parse($restoredprogress->playcounts));
    }

    /**
     * Restoring without user data keeps activity settings and excludes learner progress.
     */
    public function test_backup_and_restore_without_userdata(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'name' => 'No Userdata Video',
            'pausehidden' => 0,
            'completionpercent' => 50,
            'completionminutes' => 3,
        ]);

        $this->setUser($student);
        start_watching::execute((int)$video->cmid);
        $clock->bump(5);
        report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 5000, 'rate' => 100],
        ], 5000);

        $this->setAdminUser();
        $backupid = 'hndvideobackupnouserdata';
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value(false);
        $bc->execute_plan();
        $results = $bc->get_results();
        $file = $results['backup_destination'];
        $bc->destroy();

        $packer = get_file_packer('application/vnd.moodle.backup');
        $backupdir = make_backup_temp_directory($backupid);
        $file->extract_to_pathname($packer, $backupdir);

        $newcourseid = \restore_dbops::create_new_course('Restored No User Course', 'RNU1', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $restored = $DB->get_record('hndvideo', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertSame('No Userdata Video', $restored->name);
        $this->assertSame(0, (int)$restored->pausehidden);
        $this->assertSame(50, (int)$restored->completionpercent);
        $this->assertSame(3, (int)$restored->completionminutes);
        $this->assertFalse($DB->record_exists('hndvideo_progress', ['hndvideoid' => $restored->id]));
    }

    /**
     * Restoring a 0.1.0 backup XML without the new 0.2.0 fields applies the schema defaults cleanly.
     */
    public function test_restore_010_backup_without_new_fields(): void {
        global $CFG, $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'name' => 'Legacy 010 Video',
        ]);

        $this->setUser($student);
        start_watching::execute((int)$video->cmid);
        $clock->bump(4);
        report_watched::execute((int)$video->cmid, [
            ['startms' => 0, 'endms' => 4000, 'rate' => 100],
        ], 4000, '0123456789abcdef0123456789abcdef', 1);

        $this->setAdminUser();
        $backupid = 'hndvideobackup010';
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->execute_plan();
        $results = $bc->get_results();
        $file = $results['backup_destination'];
        $bc->destroy();

        $packer = get_file_packer('application/vnd.moodle.backup');
        $backupdir = make_backup_temp_directory($backupid);
        $file->extract_to_pathname($packer, $backupdir);

        // Strip the 0.2.0, 0.3.0, 0.6.0, and 0.7.0 XML elements to simulate a 0.1.0 backup file.
        $xmlpath = $CFG->tempdir . '/backup/' . $backupid . '/activities/hndvideo_' . $video->cmid . '/hndvideo.xml';
        $xml = file_get_contents($xmlpath);
        $xml = preg_replace(
            '/<(sourcetype|sourceref|pausehidden|completionminutes|chapters|captionsdefault'
                . '|playcounts|activems|lastpagetoken|lastbatchno)>.*?<\/\1>\s*/s',
            '',
            $xml
        );
        file_put_contents($xmlpath, $xml);

        $newcourseid = \restore_dbops::create_new_course('Restored Legacy Course', 'RLC1', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $restored = $DB->get_record('hndvideo', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertSame('upload', $restored->sourcetype);
        $this->assertSame('', $restored->sourceref);
        $this->assertSame(1, (int)$restored->pausehidden);
        $this->assertSame(0, (int)$restored->completionminutes);
        $this->assertNull($restored->chapters);
        $this->assertSame(0, (int)$restored->captionsdefault);

        $restoredprogress = $DB->get_record('hndvideo_progress', [
            'hndvideoid' => $restored->id,
            'userid' => $student->id,
        ], '*', MUST_EXIST);
        $this->assertNull($restoredprogress->playcounts);
        $this->assertSame(0, (int)$restoredprogress->activems);
        $this->assertSame('', $restoredprogress->lastpagetoken);
        $this->assertSame(0, (int)$restoredprogress->lastbatchno);
    }

    /**
     * Backup and restore preserves sourcetype, sourceref, and durationms for a YouTube activity.
     */
    public function test_backup_and_restore_youtube_activity(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'name' => 'YouTube Backup Video',
            'sourcetype' => 'youtube',
            'sourcelink' => 'https://youtu.be/dQw4w9WgXcQ',
            'length' => '3:33',
        ]);

        $backupid = 'hndvideobackupyoutube';
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->execute_plan();
        $results = $bc->get_results();
        $file = $results['backup_destination'];
        $bc->destroy();

        $packer = get_file_packer('application/vnd.moodle.backup');
        $backupdir = make_backup_temp_directory($backupid);
        $file->extract_to_pathname($packer, $backupdir);

        $newcourseid = \restore_dbops::create_new_course('Restored YT Course', 'RYT1', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $restored = $DB->get_record('hndvideo', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertSame('YouTube Backup Video', $restored->name);
        $this->assertSame('youtube', $restored->sourcetype);
        $this->assertSame('dQw4w9WgXcQ', $restored->sourceref);
        $this->assertSame(213000, (int)$restored->durationms);
    }

    /**
     * A backup whose video link was changed by hand restores as an upload with no video, not as the changed link.
     */
    public function test_restore_with_invalid_source_falls_back_to_upload(): void {
        global $CFG, $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'name' => 'Changed Link Video',
            'sourcetype' => 'url',
            'sourcelink' => 'https://cdn.example.com/media/lesson.mp4',
            'length' => '2:00',
        ]);

        $backupid = 'hndvideobackupchanged';
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->execute_plan();
        $results = $bc->get_results();
        $file = $results['backup_destination'];
        $bc->destroy();

        $packer = get_file_packer('application/vnd.moodle.backup');
        $backupdir = make_backup_temp_directory($backupid);
        $file->extract_to_pathname($packer, $backupdir);

        $xmlpath = $CFG->tempdir . '/backup/' . $backupid . '/activities/hndvideo_' . $video->cmid . '/hndvideo.xml';
        $xml = file_get_contents($xmlpath);
        $changed = '<sourceref>http://cdn.example.com/media/lesson.mp4</sourceref>';
        $xml = preg_replace('/<sourceref>.*?<\/sourceref>/s', $changed, $xml);
        file_put_contents($xmlpath, $xml);

        $newcourseid = \restore_dbops::create_new_course('Restored Changed Course', 'RCC1', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $restored = $DB->get_record('hndvideo', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertSame('upload', $restored->sourcetype);
        $this->assertSame('', $restored->sourceref);
        $this->assertSame(0, (int)$restored->durationms);
    }
}
