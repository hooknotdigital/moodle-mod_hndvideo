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
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\local\source::class)]
/**
 * Unit tests for mod_hndvideo\local\source.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hndvideo\local\source
 */
final class source_test extends \basic_testcase {
    /**
     * Accepted YouTube link formats (hosts, schemes, paths, and extra parameters) and refusals.
     */
    public function test_parse_youtube(): void {
        $accepted = [
            'https://www.youtube.com/watch?v=dQw4w9WgXcQ' => 'dQw4w9WgXcQ',
            'http://youtube.com/watch?v=dQw4w9WgXcQ' => 'dQw4w9WgXcQ',
            'https://m.youtube.com/watch?v=dQw4w9WgXcQ' => 'dQw4w9WgXcQ',
            'https://WWW.YOUTUBE.COM/watch?t=30s&list=PL12345&v=dQw4w9WgXcQ&si=abc123' => 'dQw4w9WgXcQ',
            'https://youtu.be/dQw4w9WgXcQ' => 'dQw4w9WgXcQ',
            'http://www.youtu.be/dQw4w9WgXcQ?si=xyz&t=15' => 'dQw4w9WgXcQ',
            'https://M.YOUTU.BE/a_B-1234567' => 'a_B-1234567',
            'https://www.youtube.com/embed/dQw4w9WgXcQ?rel=0' => 'dQw4w9WgXcQ',
            'https://youtube.com/shorts/dQw4w9WgXcQ?si=abc' => 'dQw4w9WgXcQ',
            'https://m.youtube.com/live/dQw4w9WgXcQ?si=xyz' => 'dQw4w9WgXcQ',
            'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ' => 'dQw4w9WgXcQ',
            'http://youtube-nocookie.com/embed/a_B-1234567' => 'a_B-1234567',
        ];

        foreach ($accepted as $url => $expectedid) {
            $this->assertSame(
                ['type' => 'youtube', 'ref' => $expectedid],
                source::parse('youtube', $url),
                "Expected valid YouTube URL to parse: {$url}"
            );
        }

        $refused = [
            '',
            'https://www.youtube.com/watch?v=short',
            'https://www.youtube.com/watch?v=toolong12345',
            'https://www.youtube.com/watch?v=bad!char123',
            'https://www.youtube.com/playlist?list=PL1234567890',
            'https://www.youtube.com/watch?list=PL1234567890&t=30s',
            'https://www.youtube.com/channel/abc',
            'https://www.youtube.com/@examplechannel',
            'https://youtu.be/short',
            'https://youtube-nocookie.com/watch?v=dQw4w9WgXcQ',
            'https://evil-youtube.com/watch?v=dQw4w9WgXcQ',
        ];

        foreach ($refused as $url) {
            $this->assertNull(source::parse('youtube', $url), "Expected YouTube URL to be refused: {$url}");
        }
    }

    /**
     * Accepted Vimeo link formats (including unlisted hashes and uppercase hosts) and refusals.
     */
    public function test_parse_vimeo(): void {
        $accepted = [
            'https://vimeo.com/123456789' => '123456789',
            'http://www.vimeo.com/123456789' => '123456789',
            'https://M.VIMEO.COM/123456789' => '123456789',
            'https://VIMEO.COM/123456789/abcdef1234' => '123456789/abcdef1234',
            'https://vimeo.com/123456789/0123456789abcdef0123' => '123456789/0123456789abcdef0123',
            'https://vimeo.com/channels/staffpicks/123456789' => '123456789',
            'https://www.vimeo.com/groups/shortfilms/videos/123456789?t=30s' => '123456789',
            'https://player.vimeo.com/video/123456789' => '123456789',
            'https://PLAYER.VIMEO.COM/video/123456789?h=abcdef1234&dnt=1' => '123456789/abcdef1234',
            'https://vimeo.com/123456789?h=a1b2c3' => '123456789/a1b2c3',
        ];

        foreach ($accepted as $url => $expectedref) {
            $this->assertSame(
                ['type' => 'vimeo', 'ref' => $expectedref],
                source::parse('vimeo', $url),
                "Expected valid Vimeo URL to parse: {$url}"
            );
        }

        $refused = [
            '',
            'https://vimeo.com/channels/staffpicks',
            'https://vimeo.com/groups/shortfilms/videos',
            'https://vimeo.com/123456789/ABCDEF',
            'https://vimeo.com/123456789/abcde',
            'https://vimeo.com/123456789/0123456789abcdef01234',
            'https://vimeo.com/123456789/abc_def',
            'https://player.vimeo.com/video/123456789?h=not_hex',
            'https://vimeo.com/notdigits',
        ];

        foreach ($refused as $url) {
            $this->assertNull(source::parse('vimeo', $url), "Expected Vimeo URL to be refused: {$url}");
        }
    }

    /**
     * Direct MP4/WebM URL validation enforces https, extension, Moodle URL cleaning, and 255-char limit.
     */
    public function test_parse_url(): void {
        $mp4 = 'https://cdn.example.com/media/lesson.mp4';
        $webm = 'https://cdn.example.com/media/Lesson.WEBM?token=abc123';

        $this->assertSame(['type' => 'url', 'ref' => $mp4], source::parse('url', $mp4));
        $this->assertSame(['type' => 'url', 'ref' => $webm], source::parse('url', $webm));

        $longurl = 'https://example.com/' . str_repeat('a', 240) . '.mp4';
        $this->assertGreaterThan(255, strlen($longurl));

        $refused = [
            '',
            'http://cdn.example.com/media/lesson.mp4',
            'https://cdn.example.com/media/lesson.mp4.exe',
            'https://cdn.example.com/media/lesson.mov',
            'javascript:alert(1)',
            'data:video/mp4;base64,AAAA',
            $longurl,
        ];

        foreach ($refused as $url) {
            $this->assertNull(source::parse('url', $url), "Expected direct URL to be refused: {$url}");
        }

        $this->assertNull(source::parse('upload', 'https://example.com/video.mp4'));
    }

    /**
     * embed_url builds expected URLs for YouTube, Vimeo (with and without hash), url, and upload.
     */
    public function test_embed_url(): void {
        global $CFG;

        $expectedyt = 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?enablejsapi=1&rel=0&playsinline=1&origin='
            . urlencode($CFG->wwwroot);
        $this->assertSame($expectedyt, source::embed_url(['type' => 'youtube', 'ref' => 'dQw4w9WgXcQ']));
        $this->assertSame(
            'https://player.vimeo.com/video/123456789?dnt=1',
            source::embed_url(['type' => 'vimeo', 'ref' => '123456789'])
        );
        $this->assertSame(
            'https://player.vimeo.com/video/123456789?h=abcdef1234&dnt=1',
            source::embed_url(['type' => 'vimeo', 'ref' => '123456789/abcdef1234'])
        );
        $this->assertSame(
            'https://example.com/video.mp4',
            source::embed_url(['type' => 'url', 'ref' => 'https://example.com/video.mp4'])
        );
        $this->assertSame('', source::embed_url(['type' => 'upload', 'ref' => '']));
    }

    /**
     * parse_length accepts SS, M:SS, MM:SS, and H:MM:SS with optional milliseconds within 1s..24h.
     */
    public function test_parse_length(): void {
        $accepted = [
            '1' => 1000,
            '12' => 12000,
            '12.5' => 12500,
            '0:01' => 1000,
            '2:05' => 125000,
            '2:05.341' => 125341,
            '12:30' => 750000,
            '1:05:00' => 3900000,
            '24:00:00' => 86400000,
        ];

        foreach ($accepted as $raw => $expectedms) {
            $this->assertSame($expectedms, source::parse_length($raw), "Expected length to parse: {$raw}");
        }

        $refused = [
            '',
            '0',
            '0:00.999',
            '1:60',
            '1:60:00',
            '-5',
            'abc',
            '25:00:00',
            '24:00:00.001',
            '1:5',
            '1:02.1234',
        ];

        foreach ($refused as $raw) {
            $this->assertNull(source::parse_length($raw), "Expected length to be refused: {$raw}");
        }
    }
}
