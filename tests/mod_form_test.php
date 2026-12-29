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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/mod/hndvideo/mod_form.php');

// The attribute comes first: Moodle 4.5 reads @covers from the docblock directly above the class.
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo_mod_form::class)]
/**
 * Unit tests for mod_hndvideo_mod_form validation.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hndvideo_mod_form
 */
final class mod_form_test extends \advanced_testcase {
    /**
     * Minutes completion rule validates 1..600 range and unreadable video length.
     */
    public function test_completionminutes_validation(): void {
        global $COURSE, $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        // The page is set up once: the first form built sets up its theme, and the course cannot change after that.
        $COURSE = $course;
        $PAGE->set_url('/course/modedit.php');
        $PAGE->set_course($course);

        foreach (['0', '601', '-1', '1.5', 'abc'] as $badvalue) {
            [$validated, $errors] = $this->submit_form($course, 'sample-12s.mp4', [
                'completionminutesenabled' => 1,
                'completionminutes' => $badvalue,
            ]);
            $this->assertFalse($validated);
            $this->assertSame(
                get_string('completionminutes_invalid', 'mod_hndvideo'),
                $errors['completionminutesgroup'] ?? ''
            );
        }

        foreach (['1', '600'] as $goodvalue) {
            [$validated, $errors] = $this->submit_form($course, 'sample-12s.mp4', [
                'completionminutesenabled' => 1,
                'completionminutes' => $goodvalue,
            ]);
            $this->assertTrue($validated);
            $this->assertArrayNotHasKey('completionminutesgroup', $errors);
        }

        [$validated, $errors] = $this->submit_form($course, 'not-a-video.mp4', [
            'completionminutesenabled' => 1,
            'completionminutes' => '5',
        ]);
        $this->assertFalse($validated);
        $this->assertSame(
            'The length of this video could not be read, so time spent watching cannot be counted.',
            $errors['completionminutesgroup'] ?? ''
        );
    }

    /**
     * Form validation and data_preprocessing behave properly for upload, YouTube, Vimeo, and URL sources.
     */
    public function test_source_validation_and_preprocessing(): void {
        global $COURSE, $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $COURSE = $course;
        $PAGE->set_url('/course/modedit.php');
        $PAGE->set_course($course);

        // Upload with empty draft area fails validation.
        [$validated, $errors] = $this->submit_form($course, null, [
            'sourcetype' => 'upload',
            'completionminutesenabled' => 0,
        ]);
        $this->assertFalse($validated);
        $this->assertSame(get_string('videofile_required', 'mod_hndvideo'), $errors['videofile'] ?? '');

        // YouTube with invalid link is refused.
        [$validated, $errors] = $this->submit_form($course, null, [
            'sourcetype' => 'youtube',
            'sourcelink' => 'https://www.youtube.com/channel/abc',
            'length' => '3:33',
            'completionminutesenabled' => 0,
        ]);
        $this->assertFalse($validated);
        $this->assertSame(get_string('sourcelink_invalid_youtube', 'mod_hndvideo'), $errors['sourcelink'] ?? '');

        // YouTube with valid link and empty length passes when completion is off.
        [$validated, $errors] = $this->submit_form($course, null, [
            'sourcetype' => 'youtube',
            'sourcelink' => 'https://youtu.be/dQw4w9WgXcQ',
            'length' => '',
            'completion' => COMPLETION_TRACKING_NONE,
            'completionminutesenabled' => 0,
        ]);
        $this->assertTrue($validated);
        $this->assertEmpty($errors);

        // YouTube with empty length fails when a completion rule is ticked, and says the length can be typed.
        [$validated, $errors] = $this->submit_form($course, null, [
            'sourcetype' => 'youtube',
            'sourcelink' => 'https://youtu.be/dQw4w9WgXcQ',
            'length' => '',
            'completionpercentenabled' => 1,
            'completionpercent' => '50',
            'completionminutesenabled' => 1,
        ]);
        $this->assertFalse($validated);
        $this->assertStringContainsString('type the length', $errors['completionpercentgroup'] ?? '');
        $this->assertStringContainsString('type the length', $errors['completionminutesgroup'] ?? '');

        // Invalid length string gives the length error.
        [$validated, $errors] = $this->submit_form($course, null, [
            'sourcetype' => 'youtube',
            'sourcelink' => 'https://youtu.be/dQw4w9WgXcQ',
            'length' => '1:60',
            'completionminutesenabled' => 0,
        ]);
        $this->assertFalse($validated);
        $this->assertSame(get_string('length_invalid', 'mod_hndvideo'), $errors['length'] ?? '');

        // Vimeo validation: bad and good links.
        [$validated, $errors] = $this->submit_form($course, null, [
            'sourcetype' => 'vimeo',
            'sourcelink' => 'https://vimeo.com/channels/staffpicks',
            'length' => '2:05',
            'completionminutesenabled' => 0,
        ]);
        $this->assertFalse($validated);
        $this->assertSame(get_string('sourcelink_invalid_vimeo', 'mod_hndvideo'), $errors['sourcelink'] ?? '');

        // An address from Vimeo's own video settings is refused with an example of the right one.
        [$validated, $errors] = $this->submit_form($course, null, [
            'sourcetype' => 'vimeo',
            'sourcelink' => 'https://vimeo.com/manage/videos/123456789',
            'length' => '2:05',
            'completionminutesenabled' => 0,
        ]);
        $this->assertFalse($validated);
        $this->assertStringContainsString('https://vimeo.com/123456789', $errors['sourcelink'] ?? '');

        [$validated, $errors] = $this->submit_form($course, null, [
            'sourcetype' => 'vimeo',
            'sourcelink' => 'https://vimeo.com/123456789/abcdef1234',
            'length' => '2:05',
            'completion' => COMPLETION_TRACKING_NONE,
            'completionminutesenabled' => 0,
        ]);
        $this->assertTrue($validated);

        // Direct URL validation: http refused, https .mp4 accepted.
        [$validated, $errors] = $this->submit_form($course, null, [
            'sourcetype' => 'url',
            'sourcelink' => 'http://example.com/video.mp4',
            'length' => '2:05',
            'completionminutesenabled' => 0,
        ]);
        $this->assertFalse($validated);
        $this->assertSame(get_string('sourcelink_invalid_url', 'mod_hndvideo'), $errors['sourcelink'] ?? '');

        [$validated, $errors] = $this->submit_form($course, null, [
            'sourcetype' => 'url',
            'sourcelink' => 'https://example.com/video.mp4',
            'length' => '2:05',
            'completionpercentenabled' => 1,
            'completionpercent' => '50',
            'completionminutesenabled' => 0,
        ]);
        $this->assertTrue($validated);

        // Verify data_preprocessing restores canonical URL and formatted length when editing.
        $yt = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'sourcetype' => 'youtube',
            'sourcelink' => 'https://youtu.be/dQw4w9WgXcQ',
            'length' => '3:33',
        ]);
        [$cm, $unusedctx, $unusedmodule, $editdata, $cw] = get_moduleinfo_data(
            get_coursemodule_from_instance('hndvideo', $yt->id, $course->id, false, MUST_EXIST),
            $course
        );
        // A wrong link was sent, so the form shows it again. The script must still get the saved video and its length.
        \mod_hndvideo_mod_form::mock_submit(['sourcetype' => 'youtube', 'sourcelink' => 'https://www.youtube.com/channel/abc']);
        $editform = new \mod_hndvideo_mod_form($editdata, $cw->section, $cm, $course);
        $calls = (new \ReflectionProperty($PAGE->requires, 'amdjscode'))->getValue($PAGE->requires);
        $calls = array_filter($calls, static fn(string $call): bool => str_contains($call, 'mod_hndvideo/form_length'));
        $call = stripslashes((string)end($calls));
        $this->assertStringContainsString('"youtube"', $call);
        $this->assertStringContainsString('"https://www.youtube.com/watch?v=dQw4w9WgXcQ"', $call);
        $this->assertStringContainsString('"3:33"', $call);
        $this->assertStringNotContainsString('channel', $call);

        $defaults = (array)$editdata;
        $editform->data_preprocessing($defaults);
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $defaults['sourcelink']);
        $this->assertSame('3:33', $defaults['length']);
    }

    /**
     * Chapter validation rejects malformed lines and times past known video length, and allows unknown length.
     */
    public function test_chapters_validation(): void {
        global $COURSE, $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $COURSE = $course;
        $PAGE->set_url('/course/modedit.php');
        $PAGE->set_course($course);

        // Bad line format is rejected.
        [$validated, $errors] = $this->submit_form($course, 'sample-12s.mp4', [
            'completionminutesenabled' => 0,
            'completion' => COMPLETION_TRACKING_NONE,
            'chapters' => 'not a valid chapter',
        ]);
        $this->assertFalse($validated);
        $this->assertStringContainsString('Line 1: start with a time', $errors['chapters'] ?? '');

        // Chapter past the end of the 12-second fixture video is rejected with line number and video end.
        [$validated, $errors] = $this->submit_form($course, 'sample-12s.mp4', [
            'completionminutesenabled' => 0,
            'completion' => COMPLETION_TRACKING_NONE,
            'chapters' => "0:00 Welcome\n0:20 Too late",
        ]);
        $this->assertFalse($validated);
        $this->assertSame('Line 2: 0:20 is after the end of the video (0:12).', $errors['chapters'] ?? '');

        // Valid chapters on 12-second video pass validation.
        [$validated, $errors] = $this->submit_form($course, 'sample-12s.mp4', [
            'completionminutesenabled' => 0,
            'completion' => COMPLETION_TRACKING_NONE,
            'chapters' => "0:00 Welcome\n0:06 Main part",
        ]);
        $this->assertTrue($validated);
        $this->assertArrayNotHasKey('chapters', $errors);

        // When video length is unknown, chapters are not checked against video end.
        [$validated, $errors] = $this->submit_form($course, 'not-a-video.mp4', [
            'completionminutesenabled' => 0,
            'completion' => COMPLETION_TRACKING_NONE,
            'chapters' => '0:20 Later',
        ]);
        $this->assertTrue($validated);
        $this->assertArrayNotHasKey('chapters', $errors);
    }

    /**
     * Caption file validation rejects files with no cues or more than 5000 cues, and accepts valid files.
     */
    public function test_captions_validation(): void {
        global $COURSE, $PAGE, $USER;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $COURSE = $course;
        $PAGE->set_url('/course/modedit.php');
        $PAGE->set_course($course);

        $usercontext = \context_user::instance($USER->id);
        $fs = get_file_storage();

        // A file with no cues is rejected on the captionfiles field.
        $nocuesdraftid = file_get_unused_draft_itemid();
        $fs->create_file_from_pathname([
            'contextid' => $usercontext->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $nocuesdraftid,
            'filepath' => '/',
            'filename' => 'no-cues.vtt',
        ], __DIR__ . '/fixtures/no-cues.vtt');

        [$validated, $errors] = $this->submit_form($course, 'sample-12s.mp4', [
            'completionminutesenabled' => 0,
            'completion' => COMPLETION_TRACKING_NONE,
            'captionfiles' => $nocuesdraftid,
        ]);
        $this->assertFalse($validated);
        $this->assertSame(
            get_string('caption_error_nocues', 'mod_hndvideo', 'no-cues.vtt'),
            $errors['captionfiles'] ?? ''
        );

        // A file with more than 5000 cues is rejected.
        $toomanydraftid = file_get_unused_draft_itemid();
        $manyvtt = "WEBVTT\n\n";
        for ($i = 0; $i < 5001; $i++) {
            $hours = intdiv($i, 3600);
            $minutes = intdiv($i % 3600, 60);
            $seconds = $i % 60;
            $manyvtt .= sprintf(
                "%02d:%02d:%02d.000 --> %02d:%02d:%02d.500\nCue %d\n\n",
                $hours,
                $minutes,
                $seconds,
                $hours,
                $minutes,
                $seconds,
                $i
            );
        }
        $fs->create_file_from_string([
            'contextid' => $usercontext->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $toomanydraftid,
            'filepath' => '/',
            'filename' => 'many.vtt',
        ], $manyvtt);

        [$validated, $errors] = $this->submit_form($course, 'sample-12s.mp4', [
            'completionminutesenabled' => 0,
            'completion' => COMPLETION_TRACKING_NONE,
            'captionfiles' => $toomanydraftid,
        ]);
        $this->assertFalse($validated);
        $this->assertSame('many.vtt has more than 5000 captions.', $errors['captionfiles'] ?? '');

        // A valid caption file passes validation.
        $validdraftid = file_get_unused_draft_itemid();
        $fs->create_file_from_pathname([
            'contextid' => $usercontext->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $validdraftid,
            'filepath' => '/',
            'filename' => 'captions-12s.en.vtt',
        ], __DIR__ . '/fixtures/captions-12s.en.vtt');

        [$validated, $errors] = $this->submit_form($course, 'sample-12s.mp4', [
            'completionminutesenabled' => 0,
            'completion' => COMPLETION_TRACKING_NONE,
            'captionfiles' => $validdraftid,
            'captionsdefault' => 1,
        ]);
        $this->assertTrue($validated);
        $this->assertArrayNotHasKey('captionfiles', $errors);
    }

    /**
     * Saving the settings while the completion rules are locked keeps the rules.
     */
    public function test_save_while_completion_locked_keeps_rules(): void {
        global $COURSE, $DB, $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $COURSE = $course;
        $PAGE->set_url('/course/modedit.php');
        $PAGE->set_course($course);

        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'sourcetype' => 'youtube',
            'sourceref' => 'dQw4w9WgXcQ',
            'durationms' => 213000,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionpercent' => 60,
            'completionminutes' => 1,
        ]);

        // One learner is complete, so Moodle locks the completion settings.
        $completion = new \completion_info($course);
        $cminfo = get_fast_modinfo($course)->get_cm($video->cmid);
        $current = $completion->get_data($cminfo, false, $student->id);
        $current->completionstate = COMPLETION_COMPLETE;
        $current->timemodified = \core\di::get(\core\clock::class)->time();
        $completion->internal_set_data($cminfo, $current);
        $this->assertSame(1, (int)$completion->count_user_data($cminfo));

        [$cm, $unusedctx, $unusedmodule, $formdata, $cw] = get_moduleinfo_data(
            get_coursemodule_from_instance('hndvideo', $video->id, $course->id, false, MUST_EXIST),
            $course
        );
        // The browser sends no completion fields while they are locked, only the hidden 'completionunlocked'.
        \mod_hndvideo_mod_form::mock_submit([
            'instance' => $video->id,
            'coursemodule' => $video->cmid,
            'update' => $video->cmid,
            'sourcetype' => 'youtube',
            'name' => 'Only the name changed',
            'introeditor' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()],
            'sourcelink' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'length' => '3:33',
            'noskip' => 1,
            'maxspeed' => 150,
            'resume' => 1,
            'pausehidden' => 1,
            'visible' => 1,
            'cmidnumber' => '',
            'completionunlocked' => 0,
            'availabilityconditionsjson' => '',
        ]);
        $mform = new \mod_hndvideo_mod_form($formdata, $cw->section, $cm, $course);
        $mform->set_data($formdata);
        $submitted = $mform->get_data();
        $this->assertNotNull($submitted);
        $this->assertObjectNotHasProperty('completionpercent', $submitted);

        $submitted->instance = $video->id;
        $submitted->coursemodule = $video->cmid;
        hndvideo_update_instance($submitted, $mform);

        $row = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);
        $this->assertSame('Only the name changed', $row->name);
        $this->assertSame(60, (int)$row->completionpercent);
        $this->assertSame(1, (int)$row->completionminutes);
    }

    /**
     * Simulate submitting mod_hndvideo_mod_form with a draft fixture video and return validation outcome.
     *
     * @param \stdClass $course Course record.
     * @param string|null $fixturename Filename inside tests/fixtures, or null for empty draft area.
     * @param array $overrides Form field overrides.
     * @return array Two-element array: [bool $validated, array $errors].
     */
    private function submit_form(\stdClass $course, ?string $fixturename, array $overrides): array {
        global $USER;

        $usercontext = \context_user::instance($USER->id);
        $fs = get_file_storage();
        $draftitemid = file_get_unused_draft_itemid();
        if ($fixturename !== null) {
            $filepath = __DIR__ . '/fixtures/' . $fixturename;
            $fs->create_file_from_pathname([
                'contextid' => $usercontext->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftitemid,
                'filepath' => '/',
                'filename' => $fixturename,
            ], $filepath);
        }

        $introdraftid = file_get_unused_draft_itemid();
        [$unusedmodule, $unusedcontext, $cw, $cm, $data] = prepare_new_moduleinfo_data($course, 'hndvideo', 0);

        // The browser sends the form's hidden fields too, and PostgreSQL refuses an empty instance.
        $submitdata = array_merge([
            'instance' => '',
            'coursemodule' => '',
            'sourcetype' => 'upload',
            'name' => 'Validation Test Video',
            'introeditor' => [
                'text' => '',
                'format' => FORMAT_HTML,
                'itemid' => $introdraftid,
            ],
            'videofile' => $draftitemid,
            'sourcelink' => '',
            'length' => '',
            'noskip' => 1,
            'maxspeed' => 150,
            'resume' => 1,
            'pausehidden' => 1,
            'visible' => 1,
            'cmidnumber' => '',
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionunlocked' => 1,
            'completionview' => 0,
            'completionpercentenabled' => 0,
            'completionpercent' => 80,
            'completionminutesenabled' => 1,
            'completionminutes' => '5',
            'availabilityconditionsjson' => '',
        ], $overrides);

        \mod_hndvideo_mod_form::mock_submit($submitdata);

        $mform = new \mod_hndvideo_mod_form($data, $cw->section, $cm, $course);
        $mform->set_data($data);

        $validated = $mform->is_validated();
        $submitted = (array)$mform->get_submitted_data();
        $errors = $mform->validation($submitted, []);

        return [$validated, $errors];
    }
}
