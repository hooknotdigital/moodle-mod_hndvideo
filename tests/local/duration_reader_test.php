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
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\local\duration_reader::class)]
/**
 * Unit tests for mod_hndvideo\local\duration_reader.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hndvideo\local\duration_reader
 */
final class duration_reader_test extends \advanced_testcase {
    /**
     * Fixture MP4, MP4 with moov at end, WebM, and corrupt files are read accurately.
     */
    public function test_fixture_durations(): void {
        $fixturesdir = dirname(__DIR__) . '/fixtures';

        $mp4ms = duration_reader::from_path($fixturesdir . '/sample-12s.mp4');
        $this->assertGreaterThanOrEqual(11500, $mp4ms);
        $this->assertLessThanOrEqual(12500, $mp4ms);

        $moovendms = duration_reader::from_path($fixturesdir . '/sample-12s-moov-at-end.mp4');
        $this->assertGreaterThanOrEqual(11500, $moovendms);
        $this->assertLessThanOrEqual(12500, $moovendms);

        $webmms = duration_reader::from_path($fixturesdir . '/sample-12s.webm');
        $this->assertGreaterThanOrEqual(11500, $webmms);
        $this->assertLessThanOrEqual(12500, $webmms);

        $this->assertSame(0, duration_reader::from_path($fixturesdir . '/not-a-video.mp4'));
        $this->assertSame(0, duration_reader::from_path($fixturesdir . '/does-not-exist.mp4'));
    }

    /**
     * Stored Moodle files return their parsed duration without needing a path on disk.
     */
    public function test_from_stored_file(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $fs = get_file_storage();

        $file = $fs->create_file_from_pathname([
            'contextid' => $context->id,
            'component' => 'mod_hndvideo',
            'filearea' => 'testarea',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'sample-12s.mp4',
        ], dirname(__DIR__) . '/fixtures/sample-12s.mp4');

        $ms = duration_reader::from_stored_file($file);
        $this->assertGreaterThanOrEqual(11500, $ms);
        $this->assertLessThanOrEqual(12500, $ms);
    }

    /**
     * Synthetic MP4 mvhd v0 and v1 streams (with moov at the end) produce exact durations.
     */
    public function test_synthetic_mp4_v0_and_v1(): void {
        $ftyp = self::mp4_box('ftyp', "isom\x00\x00\x02\x00");
        $mdat = self::mp4_box('mdat', str_repeat("\x00", 64));

        // The mvhd box, version 0: 4(v+flags) + 4(creation) + 4(mod) + 4(timescale=1000) + 4(duration=12000).
        $mvhdv0raw = "\x00\x00\x00\x00" . pack('NNNN', 0, 0, 1000, 12000);
        $moovv0 = self::mp4_box('moov', self::mp4_box('mvhd', $mvhdv0raw));
        $streamv0 = self::memory_stream($ftyp . $mdat . $moovv0);
        $this->assertSame(12000, duration_reader::from_stream($streamv0, strlen($ftyp . $mdat . $moovv0), 'v0.mp4'));
        fclose($streamv0);

        // The mvhd box, version 1: 4(v+flags) + 8(creation) + 8(mod) + 4(timescale=1000) + 8(duration=12000).
        $mvhdv1raw = "\x01\x00\x00\x00" . pack('JJNJ', 0, 0, 1000, 12000);
        $moovv1 = self::mp4_box('moov', self::mp4_box('mvhd', $mvhdv1raw));
        $bytesv1 = $ftyp . $mdat . $moovv1;
        $streamv1 = self::memory_stream($bytesv1);
        $this->assertSame(12000, duration_reader::from_stream($streamv1, strlen($bytesv1), 'v1.mp4'));
        fclose($streamv1);
    }

    /**
     * Synthetic WebM stream with TimecodeScale and IEEE 754 Duration produces exact milliseconds.
     */
    public function test_synthetic_webm_duration(): void {
        // EBML header ID 0x1A45DFA3, size 0x84 (4 bytes), dummy payload.
        $ebmlheader = "\x1A\x45\xDF\xA3\x84\x00\x00\x00\x00";
        // TimecodeScale ID 0x2AD7B1, size 3 (0x83), value 1000000 ns (0x0F4240).
        $timescale = "\x2A\xD7\xB1\x83\x0F\x42\x40";
        // Duration ID 0x4489, size 8 (0x88), IEEE 754 float64 value 12000.0.
        $duration = "\x44\x89\x88" . pack('E', 12000.0);
        $infobody = $timescale . $duration;
        $info = "\x15\x49\xA9\x66" . chr(0x80 | strlen($infobody)) . $infobody;
        // Segment ID 0x18538067 with unknown size (0x01FFFFFFFFFFFFFF).
        $segment = "\x18\x53\x80\x67\x01\xFF\xFF\xFF\xFF\xFF\xFF\xFF" . $info;

        $bytes = $ebmlheader . $segment;
        $stream = self::memory_stream($bytes);
        $this->assertSame(12000, duration_reader::from_stream($stream, strlen($bytes), 'test.webm'));
        fclose($stream);
    }

    /**
     * Wrap a payload in a standard 32-bit MP4 box header.
     *
     * @param string $type 4-character box type.
     * @param string $payload Box payload.
     * @return string
     */
    private static function mp4_box(string $type, string $payload): string {
        return pack('N', 8 + strlen($payload)) . $type . $payload;
    }

    /**
     * Create a readable seekable temporary memory stream containing $bytes.
     *
     * @param string $bytes Raw binary bytes.
     * @return resource
     */
    private static function memory_stream(string $bytes) {
        $handle = fopen('php://memory', 'r+b');
        fwrite($handle, $bytes);
        rewind($handle);
        return $handle;
    }
}
