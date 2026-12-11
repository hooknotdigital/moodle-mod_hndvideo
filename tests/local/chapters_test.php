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
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\local\chapters::class)]
/**
 * Unit tests for mod_hndvideo\local\chapters.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hndvideo\local\chapters
 */
final class chapters_test extends \basic_testcase {
    /**
     * parse() handles valid time formats, whitespace, Windows line endings, and skips malformed lines.
     */
    public function test_parse(): void {
        $this->assertSame([], chapters::parse(null));
        $this->assertSame([], chapters::parse("   \r\n  \n"));

        $input = implode("\r\n", [
            '0:00 Introduction',
            '',
            '  12:05   Safety   gear  ',
            '1:02:30 Questions',
            '75:00 Extended section',
            '1:30   ',
            '1:5 Single digit seconds',
            '0:60 Sixty seconds',
            '1:60:00 Sixty minutes with hours',
            'abc Not a chapter',
        ]);

        $expected = [
            ['startms' => 0, 'title' => 'Introduction'],
            ['startms' => 725000, 'title' => 'Safety   gear'],
            ['startms' => 3750000, 'title' => 'Questions'],
            ['startms' => 4500000, 'title' => 'Extended section'],
        ];

        $this->assertSame($expected, chapters::parse($input));
    }

    /**
     * validate() checks format, title length, increasing order, 50-chapter cap, and known video end.
     */
    public function test_validate(): void {
        $this->assertSame([], chapters::validate(null, 12000));
        $this->assertSame([], chapters::validate("   \r\n ", 12000));

        // Format, title length, ordering, and end-of-video errors each report their line number.
        $longtitle = str_repeat('a', 101);
        $text = implode("\n", [
            '0:00 Intro',
            '1:00 ' . $longtitle,
            'not valid',
            '0:30 Out of order',
            '14:10 After end',
        ]);
        $errors = chapters::validate($text, 720000);
        $this->assertCount(4, $errors);
        $this->assertSame('Line 2: keep the title to 100 characters or fewer.', $errors[0]);
        $this->assertSame('Line 3: start with a time such as 1:30, then the title.', $errors[1]);
        $this->assertSame('Line 4: each chapter must start after the one before it.', $errors[2]);
        $this->assertSame('Line 5: 14:10 is after the end of the video (12:00).', $errors[3]);

        // Equal timestamp to previous line is also refused.
        $same = chapters::validate("0:00 First\n0:00 Second", 60000);
        $this->assertSame(['Line 2: each chapter must start after the one before it.'], $same);

        // Start time equal to duration is refused when duration is known.
        $atend = chapters::validate("0:00 First\n12:00 At end", 720000);
        $this->assertSame(['Line 2: 12:00 is after the end of the video (12:00).'], $atend);

        // End-of-video check is skipped when duration is unknown (0).
        $this->assertSame([], chapters::validate("0:00 First\n14:10 Unknown end", 0));

        // Exact 100-character title is allowed.
        $this->assertSame([], chapters::validate('0:00 ' . str_repeat('x', 100), 60000));

        // 50 chapters allowed; 51 chapters produces one error.
        $lines50 = [];
        for ($i = 0; $i < 50; $i++) {
            $lines50[] = time_format::clock($i * 1000) . ' Chapter ' . ($i + 1);
        }
        $this->assertSame([], chapters::validate(implode("\n", $lines50), 600000));

        $lines51 = $lines50;
        $lines51[] = '0:50 Chapter 51';
        $this->assertSame(['Use 50 chapters or fewer.'], chapters::validate(implode("\n", $lines51), 600000));
    }

    /**
     * normalise() formats valid lines cleanly or returns null; with_ends() adds endms or returns empty at length 0.
     */
    public function test_normalise_and_with_ends(): void {
        $this->assertNull(chapters::normalise(null));
        $this->assertNull(chapters::normalise('   '));
        $this->assertNull(chapters::normalise('not a chapter'));

        $normalised = chapters::normalise("  00:00   Welcome \r\n 01:02:03  Closing  ");
        $this->assertSame("0:00 Welcome\n1:02:03 Closing", $normalised);

        $parsed = chapters::parse("0:00 Welcome\n0:06 Main part");
        $this->assertSame([], chapters::with_ends($parsed, 0));
        $this->assertSame([], chapters::with_ends([], 12000));
        $this->assertSame([
            ['startms' => 0, 'endms' => 6000, 'title' => 'Welcome'],
            ['startms' => 6000, 'endms' => 12000, 'title' => 'Main part'],
        ], chapters::with_ends($parsed, 12000));
    }

    /**
     * watched_in_full() enforces the 1000 ms allowance across exact, boundary, spanning, and empty range sets.
     */
    public function test_watched_in_full(): void {
        $empty = new range_set();
        $this->assertFalse(chapters::watched_in_full($empty, 0, 6000));
        $this->assertFalse(chapters::watched_in_full($empty, 0, 500));

        // Exact span watched.
        $exact = new range_set([[0, 6000]]);
        $this->assertTrue(chapters::watched_in_full($exact, 0, 6000));

        // Missing exactly 1000 ms is true.
        $missing1s = new range_set([[0, 5000]]);
        $this->assertTrue(chapters::watched_in_full($missing1s, 0, 6000));

        // Missing 1001 ms is false.
        $missing1001ms = new range_set([[0, 4999]]);
        $this->assertFalse(chapters::watched_in_full($missing1001ms, 0, 6000));

        // Range starting before and ending after the span covers it completely.
        $wider = new range_set([[1000, 11000]]);
        $this->assertTrue(chapters::watched_in_full($wider, 3000, 9000));
    }
}
