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
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\local\time_format::class)]
/**
 * Unit tests for mod_hndvideo\local\time_format.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hndvideo\local\time_format
 */
final class time_format_test extends \basic_testcase {
    /**
     * clock() formats milliseconds as M:SS under an hour and H:MM:SS from an hour upwards.
     */
    public function test_clock(): void {
        $this->assertSame('0:00', time_format::clock(0));
        $this->assertSame('0:59', time_format::clock(59999));
        $this->assertSame('1:00', time_format::clock(60000));
        $this->assertSame('59:59', time_format::clock(3599000));
        $this->assertSame('1:00:00', time_format::clock(3600000));
        $this->assertSame('1:05:09', time_format::clock(3909000));
    }
}
