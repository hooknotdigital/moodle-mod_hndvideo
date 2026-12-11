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

use mod_hndvideo\local\learner_report;

// The attribute comes first: Moodle 4.5 reads @covers from the docblock directly above the class.
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\output\report_table::class)]
/**
 * Unit tests for mod_hndvideo\output\report_table column formatting.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hndvideo\output\report_table
 */
final class report_table_test extends \advanced_testcase {
    /**
     * Build a report_table instance configured for HTML or CSV download formatting.
     *
     * @param string $download Download format key (empty string for HTML).
     * @return array [table, student, timestamp]
     */
    private function create_table(string $download = ''): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student', [
            'firstname' => 'Sam',
            'lastname' => 'Learner',
        ]);
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'name' => 'Demo / Video',
            'durationms' => 120000,
        ]);

        $cm = get_fast_modinfo($course)->get_cm($video->cmid);
        $context = \context_module::instance($cm->id);
        $record = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);

        $this->setUser($teacher);
        $report = new learner_report($record, $cm, $context, 0, learner_report::STATUS_ALL, '');
        $baseurl = new \moodle_url('/mod/hndvideo/report.php', ['id' => $cm->id]);

        // A download table writes its file header (for CSV, a byte order mark) as it starts.
        ob_start();
        $table = new report_table(
            'test-hndvideo-report-' . $cm->id . '-' . ($download !== '' ? $download : 'html'),
            $course,
            $cm,
            $record,
            $context,
            $report,
            $baseurl,
            $download,
            learner_report::STATUS_ALL,
            ''
        );
        $table->setup();
        ob_end_clean();

        return [$table, $student, 1765454400];
    }

    /**
     * Format columns in normal HTML mode, including reset action link and default sort order.
     */
    public function test_column_formatting_normal_mode(): void {
        $this->resetAfterTest();

        [$table, $student, $timestamp] = $this->create_table('');

        // Default sort order is lastname ASC then firstname ASC.
        $this->assertSame(['lastname' => SORT_ASC, 'firstname' => SORT_ASC], $table->get_sort_columns());
        $this->assertArrayHasKey('actions', $table->columns);

        // Watched bar.
        $watched = $table->col_watchedpercent((object)['watchedpercent' => 75]);
        $this->assertStringContainsString('75%', $watched);
        $this->assertStringContainsString('role="progressbar"', $watched);
        $this->assertStringContainsString('aria-valuenow="75"', $watched);
        $this->assertStringContainsString('class="progress', $watched);

        // Time watched.
        $this->assertSame('0 min', $table->col_timewatched((object)['timewatched' => 0]));
        $this->assertSame('Less than 1 min', $table->col_timewatched((object)['timewatched' => 30000]));
        $this->assertSame('12 min', $table->col_timewatched((object)['timewatched' => 720000]));

        // Stopped at.
        $this->assertSame('', $table->col_lastpositionms((object)['progressid' => null, 'lastpositionms' => 5000]));
        $this->assertSame('', $table->col_lastpositionms((object)['progressid' => 10, 'lastpositionms' => 0]));
        $this->assertSame('2:05', $table->col_lastpositionms((object)['progressid' => 10, 'lastpositionms' => 125000]));
        $this->assertSame('1:05:09', $table->col_lastpositionms((object)['progressid' => 10, 'lastpositionms' => 3909000]));

        // Last active.
        $this->assertSame('Never', $table->col_lastactive((object)['progressid' => null, 'lastactive' => 0]));
        $expecteddate = userdate($timestamp, get_string('strftimedatetimeshort', 'langconfig'));
        $this->assertSame($expecteddate, $table->col_lastactive((object)['progressid' => 10, 'lastactive' => $timestamp]));

        // Status badges.
        $this->assertStringContainsString('Not started', $table->col_status((object)['status' => 'notstarted']));
        $this->assertStringContainsString('In progress', $table->col_status((object)['status' => 'inprogress']));
        $this->assertStringContainsString('Finished', $table->col_status((object)['status' => 'finished']));
        $this->assertStringContainsString('badge', $table->col_status((object)['status' => 'finished']));

        // Fullname link and Actions reset link.
        $fullrow = clone $student;
        $fullrow->progressid = 10;
        $this->assertStringContainsString('/user/view.php', $table->col_fullname($fullrow));
        $this->assertStringContainsString('action=reset', $table->col_actions($fullrow));
        $this->assertStringContainsString('Reset', $table->col_actions($fullrow));
        $this->assertSame('', $table->col_actions((object)['id' => $student->id, 'progressid' => null]));
    }

    /**
     * Format columns as plain values in download mode and exclude Actions column.
     */
    public function test_column_formatting_download_mode(): void {
        $this->resetAfterTest();

        [$table, $student, $timestamp] = $this->create_table('csv');

        $this->assertSame('csv', $table->is_downloading());
        $this->assertArrayNotHasKey('actions', $table->columns);

        // Plain fullname.
        $this->assertSame('Sam Learner', $table->col_fullname($student));

        // Watched as a plain number.
        $this->assertSame('75', $table->col_watchedpercent((object)['watchedpercent' => 75]));

        // Time watched in minutes with one decimal.
        $this->assertSame('0.0', $table->col_timewatched((object)['timewatched' => 0]));
        $this->assertSame('0.5', $table->col_timewatched((object)['timewatched' => 30000]));
        $this->assertSame('12.0', $table->col_timewatched((object)['timewatched' => 720000]));

        // Stopped at as M:SS or H:MM:SS.
        $this->assertSame('', $table->col_lastpositionms((object)['progressid' => null, 'lastpositionms' => 0]));
        $this->assertSame('2:05', $table->col_lastpositionms((object)['progressid' => 10, 'lastpositionms' => 125000]));
        $this->assertSame('1:05:09', $table->col_lastpositionms((object)['progressid' => 10, 'lastpositionms' => 3909000]));

        // Last active empty for never, formatted date otherwise.
        $this->assertSame('', $table->col_lastactive((object)['progressid' => null, 'lastactive' => 0]));
        $expecteddate = userdate($timestamp, get_string('strftimedatetimeshort', 'langconfig'));
        $this->assertSame($expecteddate, $table->col_lastactive((object)['progressid' => 10, 'lastactive' => $timestamp]));

        // Plain status text.
        $this->assertSame('Not started', $table->col_status((object)['status' => 'notstarted']));
        $this->assertSame('In progress', $table->col_status((object)['status' => 'inprogress']));
        $this->assertSame('Finished', $table->col_status((object)['status' => 'finished']));
    }
}
