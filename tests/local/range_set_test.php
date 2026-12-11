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
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\local\range_set::class)]
/**
 * Unit tests for mod_hndvideo\local\range_set.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hndvideo\local\range_set
 */
final class range_set_test extends \basic_testcase {
    /**
     * Empty range sets report zero totals, zero frontier, and a single full gap.
     */
    public function test_empty_range_set(): void {
        $set = new range_set();
        $this->assertSame([], $set->get_ranges());
        $this->assertSame('[]', $set->to_json());
        $this->assertSame(0, $set->get_total_ms());
        $this->assertSame(0, $set->get_frontier_ms());
        $this->assertSame([[0, 12000]], $set->get_gaps(12000));
        $this->assertSame([0, 12000], $set->get_first_gap_at_or_after(0, 12000));
        $this->assertSame([], $set->get_gaps(0));
    }

    /**
     * Overlapping and adjacent ranges within JOIN_GAP_MS merge while larger gaps stay separate.
     */
    public function test_merge_and_join_gap_threshold(): void {
        $set = new range_set();
        $set->add_range(5000, 8000);
        $set->add_range(1000, 3000);
        // Gap of 500 ms (3000..3500) joins into [1000, 4500].
        $set->add_range(3500, 4500);
        // Remaining gap of 500 ms (4500..5000) joins [1000, 4500] and [5000, 8000] into [1000, 8000].
        $this->assertSame([[1000, 8000]], $set->get_ranges());
        $this->assertSame(7000, $set->get_total_ms());

        // Gap of 501 ms (8000..8501) must remain separate.
        $set->add_range(8501, 10000);
        $this->assertSame([[1000, 8000], [8501, 10000]], $set->get_ranges());
        $this->assertSame(8499, $set->get_total_ms());
    }

    /**
     * Invalid or empty ranges are ignored cleanly.
     */
    public function test_invalid_ranges_ignored(): void {
        $set = new range_set();
        $set->add_range(4000, 4000);
        $set->add_range(5000, 3000);
        $set->add_range(-500, 1000);

        $this->assertSame([[0, 1000]], $set->get_ranges());
        $this->assertSame(1000, $set->get_total_ms());
    }

    /**
     * Frontier is the end of the range that starts the video, or 0 if nothing was watched from the start.
     */
    public function test_frontier_calculation(): void {
        $set = new range_set();
        $set->add_range(2000, 4000);
        $this->assertSame(0, $set->get_frontier_ms());

        // A gap of more than 500 ms keeps the two parts apart.
        $set->add_range(0, 1400);
        $this->assertSame(1400, $set->get_frontier_ms());

        $set->add_range(1400, 2000);
        $this->assertSame(4000, $set->get_frontier_ms());
    }

    /**
     * Browsers rarely start playing at exactly 0 ms: a first part starting within 500 ms still starts the video,
     * and a few milliseconds missed at the start or end are not a part still to watch.
     */
    public function test_tiny_gaps_at_start_and_end(): void {
        $set = new range_set([[2, 10316]]);
        $this->assertSame(10316, $set->get_frontier_ms());
        $this->assertSame([[10316, 60008]], $set->get_gaps(60008));

        $set->add_range(10316, 60000);
        $this->assertSame([], $set->get_gaps(60008));
        $this->assertNull($set->get_first_gap_at_or_after(0, 60008));

        $late = new range_set([[501, 4000]]);
        $this->assertSame(0, $late->get_frontier_ms());
        $this->assertSame([[0, 501]], $late->get_gaps(4000));
    }

    /**
     * Gaps and first-gap-at-or-after calculations behave accurately across segments.
     */
    public function test_gaps_and_first_gap_at_or_after(): void {
        $set = new range_set([[0, 3000], [6000, 9000]]);

        $this->assertSame([[3000, 6000], [9000, 12000]], $set->get_gaps(12000));
        $this->assertSame([3000, 6000], $set->get_first_gap_at_or_after(0, 12000));
        $this->assertSame([3000, 6000], $set->get_first_gap_at_or_after(3000, 12000));
        $this->assertSame([3000, 6000], $set->get_first_gap_at_or_after(4500, 12000));
        $this->assertSame([9000, 12000], $set->get_first_gap_at_or_after(7000, 12000));
        $this->assertNull($set->get_first_gap_at_or_after(12000, 12000));
    }

    /**
     * JSON deserialisation handles null, corrupt JSON, and round-tripping safely.
     */
    public function test_from_json_and_round_trip(): void {
        $this->assertSame([], range_set::from_json(null)->get_ranges());
        $this->assertSame([], range_set::from_json('')->get_ranges());
        $this->assertSame([], range_set::from_json('not-json')->get_ranges());

        $original = new range_set([[6000, 8000], [0, 2000], [1500, 3000]]);
        $restored = range_set::from_json($original->to_json());
        $this->assertSame([[0, 3000], [6000, 8000]], $restored->get_ranges());
    }

    /**
     * covers() checks start-inclusive, end-exclusive membership across ranges and gaps.
     */
    public function test_covers(): void {
        $empty = new range_set();
        $this->assertFalse($empty->covers(0));

        $set = new range_set([[1000, 3000], [6000, 9000]]);
        $this->assertFalse($set->covers(500));
        $this->assertTrue($set->covers(1000));
        $this->assertTrue($set->covers(1500));
        $this->assertFalse($set->covers(3000));
        $this->assertFalse($set->covers(4500));
        $this->assertTrue($set->covers(6000));
        $this->assertFalse($set->covers(9000));
    }

    /**
     * covered_ms() calculates watched milliseconds inside a half-open span [startms, endms).
     */
    public function test_covered_ms(): void {
        $empty = new range_set();
        $this->assertSame(0, $empty->covered_ms(0, 6000));

        $set = new range_set([[1000, 3000], [5000, 8000], [10000, 15000]]);
        $this->assertSame(0, $set->covered_ms(3000, 3000));
        $this->assertSame(0, $set->covered_ms(5000, 3000));
        $this->assertSame(0, $set->covered_ms(0, 1000));
        $this->assertSame(0, $set->covered_ms(15000, 18000));
        $this->assertSame(2000, $set->covered_ms(1000, 3000));
        // Span inside a single wider range [10000, 15000].
        $this->assertSame(2000, $set->covered_ms(11000, 13000));
        // Partial overlaps across multiple ranges: [2000, 3000) + [5000, 8000) + [10000, 11000).
        $this->assertSame(5000, $set->covered_ms(2000, 11000));
    }
}
