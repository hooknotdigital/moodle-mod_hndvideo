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

use mod_hndvideo\external\report_watched;
use mod_hndvideo\external\start_watching;

// The attribute comes first: Moodle 4.5 reads @covers from the docblock directly above the class.
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\local\learner_report::class)]
/**
 * Unit tests for mod_hndvideo\local\learner_report.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hndvideo\local\learner_report
 */
final class learner_report_test extends \advanced_testcase {
    /**
     * Record a watched range from 0ms to endms using a frozen clock.
     *
     * @param \core\clock $clock Frozen test clock.
     * @param \stdClass $user Learner user record.
     * @param int $cmid Course module id.
     * @param int $endms End playback position in milliseconds.
     * @return void
     */
    private function watch_from_start(\core\clock $clock, \stdClass $user, int $cmid, int $endms): void {
        $this->setUser($user);
        start_watching::execute($cmid);
        $clock->bump(max(1, (int)ceil($endms / 1000)));
        report_watched::execute($cmid, [
            ['startms' => 0, 'endms' => $endms, 'rate' => 100],
        ], $endms);
    }

    /**
     * Status computation with completion rules, learner exclusion rules, filters, summary, and user ids.
     */
    public function test_statuses_exclusions_filters_and_summary(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 10000,
            'noskip' => 1,
            'maxspeed' => 150,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionpercent' => 80,
        ]);

        // Learners representing each status.
        $norow = $this->getDataGenerator()->create_and_enrol($course, 'student', [
            'firstname' => 'Alice',
            'lastname' => 'Alpha',
        ]);
        $zero = $this->getDataGenerator()->create_and_enrol($course, 'student', [
            'firstname' => 'Bob',
            'lastname' => 'Beta',
        ]);
        $partial = $this->getDataGenerator()->create_and_enrol($course, 'student', [
            'firstname' => 'Cara',
            'lastname' => 'Gamma',
        ]);
        $finished = $this->getDataGenerator()->create_and_enrol($course, 'student', [
            'firstname' => 'Dan',
            'lastname' => 'Delta',
        ]);

        // Users who must never appear in the learner report.
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher', [
            'firstname' => 'Terry',
            'lastname' => 'Teacher',
        ]);
        $suspended = $this->getDataGenerator()->create_user(['firstname' => 'Sue', 'lastname' => 'Suspended']);
        $this->getDataGenerator()->enrol_user(
            $suspended->id,
            $course->id,
            'student',
            'manual',
            0,
            0,
            ENROL_USER_SUSPENDED
        );
        $deleted = $this->getDataGenerator()->create_and_enrol($course, 'student', [
            'firstname' => 'Del',
            'lastname' => 'User',
        ]);
        delete_user($deleted);

        // Zero-percent opened row.
        $this->setUser($zero);
        start_watching::execute((int)$video->cmid);

        // Partial watch: 50% (< 80% rule) -> in progress.
        $this->watch_from_start($clock, $partial, (int)$video->cmid, 5000);

        // Finished through percent rule: 80% (>= 80% rule) -> finished.
        $this->watch_from_start($clock, $finished, (int)$video->cmid, 8000);

        $this->setUser($teacher);
        $cm = get_fast_modinfo($course)->get_cm($video->cmid);
        $context = \context_module::instance($cm->id);
        $record = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);

        $allreport = new learner_report($record, $cm, $context, 0, learner_report::STATUS_ALL, '');
        [$fields, $from, $where, $params] = $allreport->get_sql();
        $rows = $DB->get_records_sql("SELECT {$fields} FROM {$from} WHERE {$where} ORDER BY u.lastname ASC", $params);

        $this->assertCount(4, $rows);
        $this->assertArrayHasKey($norow->id, $rows);
        $this->assertArrayHasKey($zero->id, $rows);
        $this->assertArrayHasKey($partial->id, $rows);
        $this->assertArrayHasKey($finished->id, $rows);
        $this->assertArrayNotHasKey($teacher->id, $rows);
        $this->assertArrayNotHasKey($suspended->id, $rows);
        $this->assertArrayNotHasKey($deleted->id, $rows);

        $this->assertSame(learner_report::STATUS_NOTSTARTED, $rows[$norow->id]->status);
        $this->assertSame(learner_report::STATUS_NOTSTARTED, $rows[$zero->id]->status);
        $this->assertSame(learner_report::STATUS_INPROGRESS, $rows[$partial->id]->status);
        $this->assertSame(learner_report::STATUS_FINISHED, $rows[$finished->id]->status);

        // Each status filter.
        $notstartedreport = new learner_report($record, $cm, $context, 0, learner_report::STATUS_NOTSTARTED, '');
        $this->assertEqualsCanonicalizing(
            [(int)$norow->id, (int)$zero->id],
            $notstartedreport->get_userids()
        );

        $inprogressreport = new learner_report($record, $cm, $context, 0, learner_report::STATUS_INPROGRESS, '');
        $this->assertSame([(int)$partial->id], $inprogressreport->get_userids());

        $finishedreport = new learner_report($record, $cm, $context, 0, learner_report::STATUS_FINISHED, '');
        $this->assertSame([(int)$finished->id], $finishedreport->get_userids());

        $notfinishedreport = new learner_report($record, $cm, $context, 0, learner_report::STATUS_NOTFINISHED, '');
        $this->assertEqualsCanonicalizing(
            [(int)$norow->id, (int)$zero->id, (int)$partial->id],
            $notfinishedreport->get_userids()
        );

        // Summary ignores status filter and search text (only uses group).
        // Percentages: 0, 0, 50, 80 -> average = 130 / 4 = 32.5 -> 33.
        $filteredwithsummary = new learner_report($record, $cm, $context, 0, learner_report::STATUS_FINISHED, 'Dan');
        $summary = $filteredwithsummary->get_summary();
        $this->assertSame([
            'total' => 4,
            'notstarted' => 2,
            'inprogress' => 1,
            'finished' => 1,
            'averagepercent' => 33,
        ], $summary);
    }

    /**
     * "Last active" is the time of the learner's last report, also when that report did not use all of its time.
     */
    public function test_last_active_is_the_time_of_the_last_report(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $video = $this->getDataGenerator()->create_module('hndvideo', ['course' => $course->id, 'durationms' => 10000]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->setUser($student);
        start_watching::execute((int)$video->cmid);
        $clock->bump(300);
        report_watched::execute((int)$video->cmid, [['startms' => 0, 'endms' => 5000, 'rate' => 100]], 5000);

        $cm = get_fast_modinfo($course)->get_cm($video->cmid);
        $record = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);
        $report = new learner_report($record, $cm, \context_module::instance($cm->id), 0, learner_report::STATUS_ALL, '');
        [$fields, $from, $where, $params] = $report->get_sql();
        $row = $DB->get_record_sql("SELECT {$fields} FROM {$from} WHERE {$where}", $params, MUST_EXIST);
        $this->assertSame($clock->time(), (int)$row->lastactive);
    }

    /**
     * When completion is enabled without Video Progress rules, 100% is finished and less is in progress.
     */
    public function test_status_without_custom_completion_rules(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 10000,
            'completion' => COMPLETION_TRACKING_MANUAL,
            'completionpercent' => 0,
            'completionminutes' => 0,
        ]);

        $almost = $this->getDataGenerator()->create_and_enrol($course, 'student', ['lastname' => 'Almost']);
        $complete = $this->getDataGenerator()->create_and_enrol($course, 'student', ['lastname' => 'Complete']);

        // Stopping 9.9 s into a 10 s video counts as the whole video (gaps of 500 ms or less at the end
        // count as watched), so the learner who is almost there stops at 9 s.
        $this->watch_from_start($clock, $almost, (int)$video->cmid, 9000);
        $this->watch_from_start($clock, $complete, (int)$video->cmid, 10000);

        $cm = get_fast_modinfo($course)->get_cm($video->cmid);
        $context = \context_module::instance($cm->id);
        $record = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);

        $report = new learner_report($record, $cm, $context, 0, learner_report::STATUS_ALL, '');
        [$fields, $from, $where, $params] = $report->get_sql();
        $rows = $DB->get_records_sql("SELECT {$fields} FROM {$from} WHERE {$where}", $params);

        $this->assertSame(90, (int)$rows[$almost->id]->watchedpercent);
        $this->assertSame(learner_report::STATUS_INPROGRESS, $rows[$almost->id]->status);
        $this->assertSame(100, (int)$rows[$complete->id]->watchedpercent);
        $this->assertSame(learner_report::STATUS_FINISHED, $rows[$complete->id]->status);
    }

    /**
     * Search matches first name, last name, "first last", case-insensitively, and escapes % and _ literally.
     */
    public function test_search_matching_and_like_escaping(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 10000,
        ]);

        $plain = $this->getDataGenerator()->create_and_enrol($course, 'student', [
            'firstname' => 'Helena',
            'lastname' => 'Vance',
        ]);
        $percentuser = $this->getDataGenerator()->create_and_enrol($course, 'student', [
            'firstname' => '100% Real',
            'lastname' => 'Score',
        ]);
        $underscoreuser = $this->getDataGenerator()->create_and_enrol($course, 'student', [
            'firstname' => 'Ada_Lovelace',
            'lastname' => 'Byron',
        ]);
        $similarunderscore = $this->getDataGenerator()->create_and_enrol($course, 'student', [
            'firstname' => 'AdaXLovelace',
            'lastname' => 'Smith',
        ]);

        $cm = get_fast_modinfo($course)->get_cm($video->cmid);
        $context = \context_module::instance($cm->id);
        global $DB;
        $record = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);

        // First name case-insensitive.
        $byfirst = new learner_report($record, $cm, $context, 0, learner_report::STATUS_ALL, 'HELEN');
        $this->assertSame([(int)$plain->id], $byfirst->get_userids());

        // Last name case-insensitive.
        $bylast = new learner_report($record, $cm, $context, 0, learner_report::STATUS_ALL, 'vAnC');
        $this->assertSame([(int)$plain->id], $bylast->get_userids());

        // A search for "first last" matches across the space.
        $byfull = new learner_report($record, $cm, $context, 0, learner_report::STATUS_ALL, 'helena van');
        $this->assertSame([(int)$plain->id], $byfull->get_userids());

        // Literal % must only match user containing '%', not everyone.
        $bypercent = new learner_report($record, $cm, $context, 0, learner_report::STATUS_ALL, '%');
        $this->assertSame([(int)$percentuser->id], $bypercent->get_userids());

        // Literal _ must match Ada_Lovelace, not AdaXLovelace.
        $byunderscore = new learner_report($record, $cm, $context, 0, learner_report::STATUS_ALL, 'Ada_L');
        $this->assertSame([(int)$underscoreuser->id], $byunderscore->get_userids());
        $this->assertNotContains((int)$similarunderscore->id, $byunderscore->get_userids());
    }

    /**
     * Separate groups filter learners, summaries, access checks, and get_userids spans all pages.
     */
    public function test_groups_and_all_pages_userids(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 10000,
        ]);

        $group1 = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Group A']);
        $group2 = $this->getDataGenerator()->create_group(['courseid' => $course->id, 'name' => 'Group B']);

        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $this->getDataGenerator()->create_group_member(['groupid' => $group1->id, 'userid' => $teacher->id]);

        $group1ids = [];
        for ($i = 1; $i <= 55; $i++) {
            $student = $this->getDataGenerator()->create_and_enrol($course, 'student', [
                'firstname' => 'Learner',
                'lastname' => sprintf('G1_%02d', $i),
            ]);
            $this->getDataGenerator()->create_group_member(['groupid' => $group1->id, 'userid' => $student->id]);
            $group1ids[] = (int)$student->id;
        }

        $g2student = $this->getDataGenerator()->create_and_enrol($course, 'student', [
            'firstname' => 'Outside',
            'lastname' => 'GroupB',
        ]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group2->id, 'userid' => $g2student->id]);

        $cm = get_fast_modinfo($course)->get_cm($video->cmid);
        $context = \context_module::instance($cm->id);
        $record = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);

        // Group 1 has 55 learners (> page size of 50), all returned by get_userids().
        $g1report = new learner_report($record, $cm, $context, (int)$group1->id, learner_report::STATUS_ALL, '');
        $this->assertEqualsCanonicalizing($group1ids, $g1report->get_userids());
        $this->assertCount(55, $g1report->get_userids());
        $this->assertSame(55, $g1report->get_summary()['total']);

        // Group 2 has 1 learner.
        $g2report = new learner_report($record, $cm, $context, (int)$group2->id, learner_report::STATUS_ALL, '');
        $this->assertSame([(int)$g2student->id], $g2report->get_userids());
        $this->assertSame(1, $g2report->get_summary()['total']);

        // Separate groups access check for non-editing teacher (lacks moodle/site:accessallgroups).
        $this->assertTrue($g1report->can_access_learner($group1ids[0], (int)$teacher->id));
        $this->assertFalse($g1report->can_access_learner((int)$g2student->id, (int)$teacher->id));
        $this->assertFalse($g1report->can_access_learner((int)$teacher->id, (int)$teacher->id));

        // Summary phrasing for 1 vs many.
        $one = learner_report::format_summary_sentences([
            'total' => 1,
            'finished' => 1,
            'inprogress' => 0,
            'notstarted' => 0,
            'averagepercent' => 100,
        ]);
        $this->assertSame('1 of 1 learner has finished.', $one['finished']);
        $this->assertSame('', $one['breakdown']);

        $many = learner_report::format_summary_sentences([
            'total' => 2,
            'finished' => 0,
            'inprogress' => 1,
            'notstarted' => 1,
            'averagepercent' => 25,
        ]);
        $this->assertSame('0 of 2 learners have finished.', $many['finished']);
        $this->assertSame('1 is in progress and 1 has not started.', $many['breakdown']);
        $this->assertSame('Average watched: 25%.', $many['average']);

        $someleft = learner_report::format_summary_sentences([
            'total' => 5,
            'finished' => 3,
            'inprogress' => 2,
            'notstarted' => 0,
            'averagepercent' => 80,
        ]);
        $this->assertSame('3 of 5 learners have finished.', $someleft['finished']);
        $this->assertSame('2 are in progress.', $someleft['breakdown']);
    }

    /**
     * The chart reads only learners who have started, without their names or email addresses.
     */
    public function test_watching_sql_reads_only_started_learners(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 10000,
        ]);
        $started = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $opened = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->watch_from_start($clock, $started, (int)$video->cmid, 5000);
        $this->setUser($opened);
        start_watching::execute((int)$video->cmid);

        $cm = get_fast_modinfo($course)->get_cm($video->cmid);
        $record = $DB->get_record('hndvideo', ['id' => $video->id], '*', MUST_EXIST);
        $report = new learner_report($record, $cm, \context_module::instance($cm->id));
        [$sql, $params] = $report->get_watching_sql();
        $rows = $DB->get_records_sql($sql, $params);

        $this->assertSame([(int)$started->id], array_map('intval', array_keys($rows)));
        $row = reset($rows);
        $this->assertSame(
            ['id', 'watchedms', 'lastpositionms', 'ranges', 'playcounts', 'status'],
            array_keys((array)$row)
        );
        $this->assertSame(learner_report::STATUS_INPROGRESS, $row->status);
    }
}
