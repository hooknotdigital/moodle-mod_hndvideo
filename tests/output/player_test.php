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

namespace mod_hndvideo\output;

// The attribute comes first: Moodle 4.5 reads @covers from the docblock directly above the class.
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\output\player::class)]
/**
 * Unit tests for mod_hndvideo\output\player.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hndvideo\output\player
 */
final class player_test extends \advanced_testcase {
    /**
     * With skipping off the video never starts past the furthest point that counted.
     */
    public function test_resume_stops_at_furthest_counted_point(): void {
        $this->resetAfterTest();

        // Closed at 6:00, but only the first minute counted.
        $data = $this->export_player(1, 60000, 360000);
        $this->assertTrue($data['shouldresume']);
        $this->assertStringContainsString('1:00', $data['resumetext']);
        $this->assertSame(60000, json_decode($data['configjson'])->lastpositionms);

        // Nothing counted: start at the beginning.
        $this->assertFalse($this->export_player(1, 0, 360000)['shouldresume']);

        // A learner who went back to an earlier part starts there.
        $this->assertSame(30000, json_decode($this->export_player(1, 60000, 30000)['configjson'])->lastpositionms);

        // Where skipping is allowed the last position is used as it is.
        $this->assertSame(360000, json_decode($this->export_player(0, 60000, 360000)['configjson'])->lastpositionms);
    }

    /**
     * Every text for screen readers only uses the plugin's own class, which the plugin's styles hide.
     */
    public function test_texts_for_screen_readers_use_own_class(): void {
        global $PAGE;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 600000,
            'chapters' => '0:00 Start',
        ]);
        foreach (['a.en.vtt', 'b.hi.vtt'] as $filename) {
            get_file_storage()->create_file_from_string([
                'contextid' => \context_module::instance($video->cmid)->id,
                'component' => 'mod_hndvideo',
                'filearea' => 'captions',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => $filename,
            ], "WEBVTT\n\n00:00.000 --> 00:02.000\nLine\n");
        }
        $cm = get_coursemodule_from_instance('hndvideo', $video->id, $course->id, false, MUST_EXIST);
        $player = new player($video, $cm, 'https://example.com/video.mp4', 'video/mp4', false, false, null);
        $PAGE->set_url('/mod/hndvideo/view.php', ['id' => $cm->id]);
        $html = $PAGE->get_renderer('core')->render($player);

        // The progress, the tick of the chapter, the label of the transcript's language and the label of its search.
        $this->assertSame(4, substr_count($html, 'class="mod-hndvideo-unseen"'));
        $this->assertStringNotContainsString('accesshide', $html);
        $this->assertStringContainsString('.mod-hndvideo-unseen {', file_get_contents(__DIR__ . '/../../styles.css'));
    }

    /**
     * Export the player of a 10 minute video for a learner with the given saved progress.
     *
     * @param int $noskip 1 when skipping ahead is not allowed.
     * @param int $frontierms Furthest counted point in milliseconds.
     * @param int $lastpositionms Last position in milliseconds.
     * @return array Template data.
     */
    private function export_player(int $noskip, int $frontierms, int $lastpositionms): array {
        global $PAGE;

        $course = $this->getDataGenerator()->create_course();
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 600000,
            'noskip' => $noskip,
        ]);
        $cm = get_coursemodule_from_instance('hndvideo', $video->id, $course->id, false, MUST_EXIST);
        $progress = (object)[
            'ranges' => json_encode($frontierms > 0 ? [[0, $frontierms]] : []),
            'percent' => intdiv($frontierms * 100, 600000),
            'activems' => $frontierms,
            'frontierms' => $frontierms,
            'lastpositionms' => $lastpositionms,
        ];
        $player = new player($video, $cm, 'https://example.com/video.mp4', 'video/mp4', false, false, $progress);

        return $player->export_for_template($PAGE->get_renderer('core'));
    }
}
