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

// The attribute comes first: Moodle 4.5 reads @covers from the docblock directly above the class.
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\local\watermark::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\output\player::class)]
/**
 * Unit tests for mod_hndvideo\local\watermark and player watermark config output.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hndvideo\local\watermark
 * @covers     \mod_hndvideo\output\player
 */
final class watermark_test extends \advanced_testcase {
    /**
     * text() resolves fullname, username, sitename, custom placeholders, fallback, sanitisation and length limit.
     */
    public function test_text_options_placeholders_sanitisation_and_truncation(): void {
        global $SITE;
        $this->resetAfterTest();

        $user = $this->getDataGenerator()->create_user([
            'firstname' => 'Ada',
            'lastname' => 'Lovelace',
            'username' => 'alovelace',
        ]);
        $this->setUser($user);

        $origsitename = $SITE->fullname;
        try {
            $SITE->fullname = 'Academy & Learning Hub';

            // Full name option (also default).
            set_config('watermarktext', 'fullname', 'mod_hndvideo');
            $this->assertSame('Ada Lovelace', watermark::text());

            // Username option.
            set_config('watermarktext', 'username', 'mod_hndvideo');
            $this->assertSame('alovelace', watermark::text());

            // Site name option preserves decoded ampersand without HTML tags.
            set_config('watermarktext', 'sitename', 'mod_hndvideo');
            $this->assertSame('Academy & Learning Hub', watermark::text());

            // Custom placeholders keep unknown placeholders as typed.
            set_config('watermarktext', 'custom', 'mod_hndvideo');
            set_config('watermarkcustom', '{sitename} · {fullname} ({username}) {unknown}', 'mod_hndvideo');
            $this->assertSame('Academy & Learning Hub · Ada Lovelace (alovelace) {unknown}', watermark::text());

            // Empty or whitespace-only custom text falls back to full name.
            set_config('watermarkcustom', "   \t\n  ", 'mod_hndvideo');
            $this->assertSame('Ada Lovelace', watermark::text());

            // HTML tags are stripped and whitespace is collapsed.
            set_config('watermarkcustom', "  <b>{fullname}</b>\n\t   {username}  ", 'mod_hndvideo');
            $this->assertSame('Ada Lovelace alovelace', watermark::text());

            // Text longer than 100 multibyte characters is cut cleanly to 100 characters.
            $multibyte = str_repeat('é', 120);
            set_config('watermarkcustom', $multibyte, 'mod_hndvideo');
            $truncated = watermark::text();
            $this->assertSame(100, \core_text::strlen($truncated));
            $this->assertSame(str_repeat('é', 100), $truncated);
        } finally {
            $SITE->fullname = $origsitename;
        }
    }

    /**
     * Logging in as another user attributes both real user and account for name/username, not sitename.
     */
    public function test_loginas_attribution(): void {
        global $SITE, $USER;
        $this->resetAfterTest();

        $learner = $this->getDataGenerator()->create_user([
            'firstname' => 'Grace',
            'lastname' => 'Hopper',
            'username' => 'ghopper',
        ]);

        $origuser = $USER;
        $origsitename = $SITE->fullname;
        try {
            $SITE->fullname = 'Test Academy';
            $this->setAdminUser();
            $adminname = fullname($USER);
            $adminusername = $USER->username;

            \core\session\manager::loginas($learner->id, \context_system::instance(), false);

            set_config('watermarktext', 'fullname', 'mod_hndvideo');
            $this->assertSame($adminname . ' (as Grace Hopper)', watermark::text());

            set_config('watermarktext', 'username', 'mod_hndvideo');
            $this->assertSame($adminusername . ' (as ghopper)', watermark::text());

            set_config('watermarktext', 'custom', 'mod_hndvideo');
            set_config('watermarkcustom', 'Viewer: {fullname}', 'mod_hndvideo');
            $this->assertSame('Viewer: ' . $adminname . ' (as Grace Hopper)', watermark::text());

            set_config('watermarktext', 'sitename', 'mod_hndvideo');
            $this->assertSame('Test Academy', watermark::text());
        } finally {
            \core\session\manager::set_user($origuser);
            unset($_SESSION['REALUSER'], $_SESSION['REALSESSION']);
            $SITE->fullname = $origsitename;
        }
    }

    /**
     * is_shown() checks setting, guest status and real user's nowatermark capability.
     */
    public function test_is_shown_visibility_rules(): void {
        global $DB, $USER;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $video = $this->getDataGenerator()->create_module('hndvideo', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('hndvideo', $video->id, $course->id, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);

        // Off by default / when setting disabled.
        set_config('watermark', 0, 'mod_hndvideo');
        $this->setUser($student);
        $this->assertFalse(watermark::is_shown($context));

        set_config('watermark', 1, 'mod_hndvideo');

        // Guest user and not-logged-in user never see the watermark.
        $this->setGuestUser();
        $this->assertFalse(watermark::is_shown($context));
        $this->setUser(null);
        $this->assertFalse(watermark::is_shown($context));

        // Learner, teacher and site administrator all see it by default.
        $this->setUser($student);
        $this->assertTrue(watermark::is_shown($context));

        $this->setUser($teacher);
        $this->assertTrue(watermark::is_shown($context));

        $this->setAdminUser();
        $this->assertTrue(watermark::is_shown($context));

        // Granting mod/hndvideo:nowatermark to the student role hides it for the student.
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
        assign_capability('mod/hndvideo:nowatermark', CAP_ALLOW, $studentrole->id, $context->id);
        accesslib_clear_all_caches_for_unit_testing();

        $this->setUser($student);
        $this->assertFalse(watermark::is_shown($context));

        // An admin logged in as that student still sees the watermark because the admin lacks the capability.
        $origuser = $USER;
        try {
            $this->setAdminUser();
            \core\session\manager::loginas($student->id, \context_system::instance(), false);
            $this->assertTrue(watermark::is_shown($context));
        } finally {
            \core\session\manager::set_user($origuser);
            unset($_SESSION['REALUSER'], $_SESSION['REALSESSION']);
        }
    }

    /**
     * config() validates opacity, size, position and reflects uploaded image URL updates.
     */
    public function test_config_fallbacks_and_image_url(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('hndvideo', $video->id, $course->id, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);

        $this->setUser($student);

        // Disabled returns null.
        set_config('watermark', 0, 'mod_hndvideo');
        $this->assertNull(watermark::config($context));

        // Out-of-range opacity, unknown size and unknown position fall back to defaults.
        set_config('watermark', 1, 'mod_hndvideo');
        set_config('watermarkopacity', 0, 'mod_hndvideo');
        set_config('watermarksize', 'giant', 'mod_hndvideo');
        set_config('watermarkposition', 'somewhere', 'mod_hndvideo');

        $cfg = watermark::config($context);
        $this->assertIsArray($cfg);
        $this->assertSame(0.3, $cfg['opacity']);
        $this->assertSame('medium', $cfg['size']);
        $this->assertSame('moving', $cfg['position']);
        $this->assertSame('', $cfg['image']);
        $this->assertSame(fullname($student), $cfg['text']);

        set_config('watermarkopacity', 150, 'mod_hndvideo');
        $this->assertSame(0.3, watermark::config($context)['opacity']);

        // Valid custom values are respected.
        set_config('watermarkopacity', 70, 'mod_hndvideo');
        set_config('watermarksize', 'large', 'mod_hndvideo');
        set_config('watermarkposition', 'bottomright', 'mod_hndvideo');
        $cfg = watermark::config($context);
        $this->assertSame(0.7, $cfg['opacity']);
        $this->assertSame('large', $cfg['size']);
        $this->assertSame('bottomright', $cfg['position']);

        // Without an uploaded file, image_url() returns null.
        $this->assertNull(watermark::image_url());

        // Upload a watermark image and verify the URL and config change cleanly on replacement.
        $fs = get_file_storage();
        $sysctx = \context_system::instance();
        $now = time();
        $file1 = $fs->create_file_from_string([
            'contextid' => $sysctx->id,
            'component' => 'mod_hndvideo',
            'filearea' => 'watermarkimage',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'logo.png',
            'timemodified' => $now - 60,
        ], 'png-bytes-1');

        $url1 = watermark::image_url();
        $this->assertNotNull($url1);
        $url1str = $url1->out(false);
        $this->assertStringContainsString('/watermarkimage/0/' . ($now - 60) . '/logo.png', $url1str);

        $cfgwithimg = watermark::config($context);
        $this->assertSame($url1str, $cfgwithimg['image']);
        $this->assertSame('', $cfgwithimg['text']);

        // Replace with a new upload and verify the URL changes.
        $file1->delete();
        $fs->create_file_from_string([
            'contextid' => $sysctx->id,
            'component' => 'mod_hndvideo',
            'filearea' => 'watermarkimage',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'logo.png',
            'timemodified' => $now,
        ], 'png-bytes-2');

        $url2 = watermark::image_url();
        $this->assertNotNull($url2);
        $this->assertNotSame($url1str, $url2->out(false));
    }

    /**
     * Player configjson holds the watermark object only when the watermark is shown.
     */
    public function test_player_config_json_includes_watermark_only_when_shown(): void {
        global $PAGE;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('hndvideo', $video->id, $course->id, false, MUST_EXIST);

        $PAGE->set_course($course);
        $renderer = $PAGE->get_renderer('core');

        $this->setUser($student);

        set_config('watermark', 0, 'mod_hndvideo');
        $renderable = new \mod_hndvideo\output\player(
            $video,
            $cm,
            'https://example.com/video.mp4',
            'video/mp4',
            false,
            false,
            null
        );
        $dataoff = $renderable->export_for_template($renderer);
        $configoff = json_decode($dataoff['configjson'], true);
        $this->assertArrayNotHasKey('watermark', $configoff);

        set_config('watermark', 1, 'mod_hndvideo');
        set_config('watermarktext', 'fullname', 'mod_hndvideo');
        $dataon = $renderable->export_for_template($renderer);
        $configon = json_decode($dataon['configjson'], true);
        $this->assertArrayHasKey('watermark', $configon);
        $this->assertSame(fullname($student), $configon['watermark']['text']);
        $this->assertSame(get_string('fullscreen', 'mod_hndvideo'), $configon['watermark']['labels']['enter']);
        $this->assertSame(get_string('exit_fullscreen', 'mod_hndvideo'), $configon['watermark']['labels']['exit']);
    }
    /**
     * YouTube videos get full screen labels of their own, so the player offers full screen without a watermark.
     */
    public function test_player_config_has_fullscreen_labels_for_youtube_only(): void {
        global $PAGE;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $PAGE->set_course($course);
        $renderer = $PAGE->get_renderer('core');
        $this->setUser($student);
        set_config('watermark', 0, 'mod_hndvideo');

        $configs = [];
        foreach (['youtube' => 'aqz-KE-bpKQ', 'vimeo' => '76979871', 'upload' => ''] as $type => $ref) {
            $video = $this->getDataGenerator()->create_module('hndvideo', ['course' => $course->id,
                'sourcetype' => $type, 'sourceref' => $ref]);
            $cm = get_coursemodule_from_instance('hndvideo', $video->id, $course->id, false, MUST_EXIST);
            $url = $type === 'upload' ? 'https://example.com/video.mp4' : '';
            $renderable = new \mod_hndvideo\output\player($video, $cm, $url, 'video/mp4', false, false, null);
            $configs[$type] = json_decode($renderable->export_for_template($renderer)['configjson'], true);
        }

        $this->assertSame([
            'enter' => get_string('fullscreen', 'mod_hndvideo'),
            'exit' => get_string('exit_fullscreen', 'mod_hndvideo'),
        ], $configs['youtube']['fullscreenlabels']);
        $this->assertArrayNotHasKey('fullscreenlabels', $configs['vimeo']);
        $this->assertArrayNotHasKey('fullscreenlabels', $configs['upload']);
    }
}
