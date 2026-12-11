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
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\local\play_counts::class)]
/**
 * Unit tests for mod_hndvideo\local\play_counts.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hndvideo\local\play_counts
 */
final class play_counts_test extends \basic_testcase {
    /**
     * Parsing handles null, empty, short, malformed, and valid 100-part strings.
     */
    public function test_parse(): void {
        $zeros = array_fill(0, 100, 0);

        $this->assertSame($zeros, play_counts::parse(null));
        $this->assertSame($zeros, play_counts::parse(''));
        $this->assertSame($zeros, play_counts::parse(implode(',', array_fill(0, 99, 1))));
        $this->assertSame($zeros, play_counts::parse(implode(',', array_merge(array_fill(0, 99, 1), ['x']))));
        $this->assertSame($zeros, play_counts::parse(implode(',', array_merge(array_fill(0, 99, 1), ['-1']))));

        $expected = [];
        for ($i = 0; $i < 100; $i++) {
            $expected[] = $i;
        }
        $this->assertSame($expected, play_counts::parse(implode(',', $expected)));
    }

    /**
     * One continuous play in 10-second segments adds exactly 1 to every part.
     */
    public function test_continuous_play_adds_one_per_part(): void {
        $durationms = 60000;
        $counts = play_counts::parse(null);

        for ($start = 0; $start < $durationms; $start += 10000) {
            $counts = play_counts::add_segment($counts, $start, $start + 10000, $durationms);
        }

        $this->assertSame(array_fill(0, 100, 1), $counts);
    }

    /**
     * Replaying a stretch adds 1 more only to parts whose midpoints it covers.
     */
    public function test_replay_adds_only_to_covered_midpoints(): void {
        $durationms = 60000;
        $counts = array_fill(0, 100, 1);

        // Midpoint of part i is (2*i + 1) * 300 ms: parts 20..39 lie in [12000, 24000).
        $counts = play_counts::add_segment($counts, 12000, 24000, $durationms);

        for ($i = 0; $i < 100; $i++) {
            $expected = ($i >= 20 && $i <= 39) ? 2 : 1;
            $this->assertSame($expected, $counts[$i], "Unexpected count at part {$i}");
        }
    }

    /**
     * A short segment covering no part midpoint adds nothing.
     */
    public function test_short_segment_covering_no_midpoint_adds_nothing(): void {
        $durationms = 60000;
        $counts = play_counts::parse(null);

        // Part 0 midpoint is 300 ms and part 1 midpoint is 900 ms.
        $after = play_counts::add_segment($counts, 400, 800, $durationms);
        $this->assertSame($counts, $after);
    }

    /**
     * Non-divisible durations count every part once over continuous segments and compute part starts accurately.
     */
    public function test_non_divisible_duration_and_part_start_ms(): void {
        $durationms = 61234;
        $counts = play_counts::parse(null);

        for ($start = 0; $start < $durationms; $start += 10000) {
            $counts = play_counts::add_segment($counts, $start, min($durationms, $start + 10000), $durationms);
        }

        $this->assertSame(array_fill(0, 100, 1), $counts);

        $this->assertSame(0, play_counts::part_start_ms(0, 60000));
        $this->assertSame(30000, play_counts::part_start_ms(50, 60000));
        $this->assertSame(59400, play_counts::part_start_ms(99, 60000));

        $this->assertSame(0, play_counts::part_start_ms(0, $durationms));
        $this->assertSame(30617, play_counts::part_start_ms(50, $durationms));
        $this->assertSame(60621, play_counts::part_start_ms(99, $durationms));
    }

    /**
     * Play counts stop at the 999 cap per part.
     */
    public function test_cap_at_999(): void {
        $durationms = 60000;
        $counts = array_fill(0, 100, 998);
        $counts[1] = 999;

        $counts = play_counts::add_segment($counts, 0, 10000, $durationms);
        $this->assertSame(999, $counts[0]);
        $this->assertSame(999, $counts[1]);

        $counts = play_counts::add_segment($counts, 0, 10000, $durationms);
        $this->assertSame(999, $counts[0]);
        $this->assertSame(999, $counts[1]);
    }
}
