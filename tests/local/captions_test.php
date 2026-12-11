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
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\local\captions::class)]
/**
 * Unit tests for mod_hndvideo\local\captions.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hndvideo\local\captions
 */
final class captions_test extends \advanced_testcase {
    /**
     * parse() handles WebVTT headers, BOM, CRLF, comments, styles, settings, tags, entities, and invalid cues.
     */
    public function test_parse_webvtt(): void {
        $vtt = "\xEF\xBB\xBF" . implode("\r\n", [
            'WEBVTT - Course safety',
            'Kind: captions',
            '',
            'NOTE This comment',
            'spans two lines.',
            '',
            'STYLE',
            '::cue { color: white; }',
            '',
            'REGION',
            'id:top',
            '',
            'cue-1',
            '00:01.000 --> 00:04.500 align:start position:0%',
            '<v Speaker>Hello &amp; <b>welcome</b>',
            '',
            '01:02:03.250 --> 01:02:05.000',
            '<i>Line <01:02:04.000>one</i>',
            '<c.highlight>line two</c>',
            '',
            '00:05.000 --> 00:06.000',
            '<v Bob>   ',
            '',
            '00:07.000 --> 00:07.000',
            'Same start and end',
            '',
            '00:08.000 --> 00:07.500',
            'End before start',
            '',
            '00:60.000 --> 00:61.000',
            'Sixty seconds invalid',
            '',
            '01:60:00.000 --> 01:61:00.000',
            'Sixty minutes invalid',
        ]);

        $expected = [
            [
                'startms' => 1000,
                'endms' => 4500,
                'text' => 'Hello & welcome',
            ],
            [
                'startms' => 3723250,
                'endms' => 3725000,
                'text' => 'Line one line two',
            ],
        ];

        $this->assertSame($expected, captions::parse($vtt));
    }

    /**
     * parse() handles SubRip with comma or dot decimals, sorts by start while keeping file order, and skips empty input.
     */
    public function test_parse_subrip_sorting_and_empty(): void {
        $srt = implode("\n", [
            '1',
            '00:00:10,500 --> 00:00:12,000',
            'Third cue',
            '',
            '2',
            '00:00:02.000 --> 00:00:04.250',
            'First A',
            'second line',
            '',
            '00:00:02,000 --> 00:00:05,000',
            'First B',
            '',
            '4',
            '00:00:60,000 --> 00:01:01,000',
            'Invalid seconds',
        ]);

        $expected = [
            ['startms' => 2000, 'endms' => 4250, 'text' => 'First A second line'],
            ['startms' => 2000, 'endms' => 5000, 'text' => 'First B'],
            ['startms' => 10500, 'endms' => 12000, 'text' => 'Third cue'],
        ];

        $this->assertSame($expected, captions::parse($srt));
        $this->assertSame([], captions::parse(''));
        $this->assertSame([], captions::parse("Plain text line one\nPlain text line two\n"));
    }

    /**
     * to_vtt() escapes special characters and round-trips through parse(); to_text() formats clock lines.
     */
    public function test_to_vtt_and_to_text(): void {
        $cues = [
            ['startms' => 0, 'endms' => 4000, 'text' => '1 < 2 & 3 > 1'],
            ['startms' => 3661500, 'endms' => 3665000, 'text' => 'Hour cue'],
        ];

        $vtt = captions::to_vtt($cues);
        $this->assertStringStartsWith("WEBVTT\n\n", $vtt);
        $this->assertStringContainsString('00:00:00.000 --> 00:00:04.000', $vtt);
        $this->assertStringContainsString('1 &lt; 2 &amp; 3 &gt; 1', $vtt);
        $this->assertStringContainsString('01:01:01.500 --> 01:01:05.000', $vtt);
        $this->assertSame($cues, captions::parse($vtt));

        $text = captions::to_text($cues);
        $this->assertSame("0:00 1 < 2 & 3 > 1\n1:01:01 Hour cue", $text);
    }

    /**
     * language_from_filename() extracts known codes and returns null when missing or unknown.
     */
    public function test_language_from_filename(): void {
        $this->assertSame('en', captions::language_from_filename('safety.en.vtt'));
        $this->assertSame('hi', captions::language_from_filename('hi.vtt'));
        $this->assertSame('pt_br', captions::language_from_filename('safety.pt_br.srt'));
        $this->assertSame('pt_br', captions::language_from_filename('safety.pt-BR.srt'));
        $this->assertNull(captions::language_from_filename('captions.vtt'));
        $this->assertNull(captions::language_from_filename('no-code.vtt'));
        $this->assertNull(captions::language_from_filename('safety.zz.vtt'));
    }

    /**
     * get_tracks() sorts by filename, disambiguates duplicate labels, and keeps .srt URLs.
     */
    public function test_get_tracks(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $video = $this->getDataGenerator()->create_module('hndvideo', ['course' => $course->id]);
        $context = \context_module::instance($video->cmid);
        $fs = get_file_storage();

        $filenames = ['b.en.vtt', 'a.en.vtt', 'notes.vtt', 'c.hi.srt'];
        foreach ($filenames as $filename) {
            $fs->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'mod_hndvideo',
                'filearea' => 'captions',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => $filename,
            ], "WEBVTT\n\n00:00.000 --> 00:02.000\nLine\n");
        }

        $tracks = captions::get_tracks($context);
        $this->assertCount(4, $tracks);
        $this->assertSame(['a.en.vtt', 'b.en.vtt', 'c.hi.srt', 'notes.vtt'], array_column($tracks, 'filename'));

        $languages = get_string_manager()->get_list_of_languages();
        $this->assertSame($languages['en'] . ' (a.en.vtt)', $tracks[0]['label']);
        $this->assertSame($languages['en'] . ' (b.en.vtt)', $tracks[1]['label']);
        $this->assertSame($languages['hi'], $tracks[2]['label']);
        $this->assertSame('notes', $tracks[3]['label']);

        $this->assertSame('en', $tracks[0]['lang']);
        $this->assertSame('en', $tracks[0]['srclang']);
        $this->assertNull($tracks[3]['lang']);
        $this->assertNull($tracks[3]['srclang']);
        $this->assertStringEndsWith('/c.hi.srt', $tracks[2]['url']);
    }

    /**
     * preferred_index() matches exact language, base language, fallback 0, or -1 when empty.
     */
    public function test_preferred_index(): void {
        $this->assertSame(-1, captions::preferred_index([], 'en'));

        $tracks = [
            ['lang' => 'fr'],
            ['lang' => 'en'],
            ['lang' => 'en_us'],
        ];
        $this->assertSame(2, captions::preferred_index($tracks, 'en_us'));
        $this->assertSame(1, captions::preferred_index($tracks, 'en_gb'));
        $this->assertSame(0, captions::preferred_index($tracks, 'es'));

        $reverse = [
            ['lang' => 'fr'],
            ['lang' => 'en_us'],
        ];
        $this->assertSame(1, captions::preferred_index($reverse, 'en'));
    }
}
