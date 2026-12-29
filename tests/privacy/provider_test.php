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

namespace mod_hndvideo\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use mod_hndvideo\external\report_watched;
use mod_hndvideo\external\start_watching;

// The attribute comes first: Moodle 4.5 reads @covers from the docblock directly above the class.
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_hndvideo\privacy\provider::class)]
/**
 * Privacy provider tests for mod_hndvideo.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_hndvideo\privacy\provider
 */
final class provider_test extends provider_testcase {
    /**
     * Metadata declares the progress table and the two video services the learner's browser loads from.
     */
    public function test_get_metadata(): void {
        $collection = new collection('mod_hndvideo');
        $result = provider::get_metadata($collection);
        $items = $result->get_collection();
        $this->assertCount(3, $items);
        $this->assertSame('hndvideo_progress', $items[0]->get_name());
        $this->assertSame('youtube', $items[1]->get_name());
        $this->assertSame('vimeo', $items[2]->get_name());
        $this->assertArrayHasKey('ipaddress', $items[1]->get_privacy_fields());
        $youtubetext = get_string($items[1]->get_summary(), 'mod_hndvideo');
        foreach (['www.youtube-nocookie.com', 'www.youtube.com', 'i.ytimg.com'] as $host) {
            $this->assertStringContainsString($host, $youtubetext);
        }
        $privacyfields = $items[0]->get_privacy_fields();
        $this->assertArrayHasKey('playcounts', $privacyfields);
        $this->assertArrayHasKey('activems', $privacyfields);
        $this->assertArrayHasKey('lastpagetoken', $privacyfields);
        $this->assertArrayHasKey('lastbatchno', $privacyfields);
    }

    /**
     * Context lookup, userlist lookup, export, and targeted deletions work for learner progress.
     */
    public function test_export_and_delete_user_data(): void {
        global $DB;
        $this->resetAfterTest();

        $clock = $this->mock_clock_with_frozen();
        $course = $this->getDataGenerator()->create_course();
        $student1 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $student2 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $video = $this->getDataGenerator()->create_module('hndvideo', [
            'course' => $course->id,
            'durationms' => 12000,
        ]);
        $context = \context_module::instance($video->cmid);

        foreach ([$student1, $student2] as $student) {
            $this->setUser($student);
            start_watching::execute((int)$video->cmid);
            $clock->bump(5);
            report_watched::execute((int)$video->cmid, [
                ['startms' => 0, 'endms' => 4000, 'rate' => 100],
            ], 4000);
        }

        $contextlist = provider::get_contexts_for_userid((int)$student1->id);
        $this->assertEquals([$context->id], $contextlist->get_contextids());

        $userlist = new userlist($context, 'mod_hndvideo');
        provider::get_users_in_context($userlist);
        $userids = $userlist->get_userids();
        sort($userids);
        $expected = [(int)$student1->id, (int)$student2->id];
        sort($expected);
        $this->assertEquals($expected, $userids);

        // Export data for student1.
        $approvedlist = new approved_contextlist($student1, 'mod_hndvideo', [$context->id]);
        provider::export_user_data($approvedlist);
        $writer = writer::with_context($context);
        $this->assertTrue($writer->has_any_data());
        $exported = $writer->get_data([]);
        $this->assertSame(4000, $exported->progress->watchedms);
        $this->assertSame(4000, $exported->progress->activems);
        $expectedplaycounts = array_merge(array_fill(0, 33, 1), array_fill(33, 67, 0));
        $this->assertSame($expectedplaycounts, $exported->progress->playcounts);
        // Every stored field that the metadata declares is in the export; the user is the person asking.
        $declared = provider::get_metadata(new collection('mod_hndvideo'))->get_collection()[0]->get_privacy_fields();
        foreach (array_diff(array_keys($declared), ['userid']) as $field) {
            $this->assertObjectHasProperty($field, $exported->progress);
        }

        // Delete data for student1 only.
        provider::delete_data_for_user($approvedlist);
        $this->assertFalse($DB->record_exists('hndvideo_progress', [
            'hndvideoid' => $video->id,
            'userid' => $student1->id,
        ]));
        $this->assertTrue($DB->record_exists('hndvideo_progress', [
            'hndvideoid' => $video->id,
            'userid' => $student2->id,
        ]));

        // Delete data for student2 via approved_userlist.
        $approvedusers = new approved_userlist($context, 'mod_hndvideo', [(int)$student2->id]);
        provider::delete_data_for_users($approvedusers);
        $this->assertFalse($DB->record_exists('hndvideo_progress', ['hndvideoid' => $video->id]));

        // Re-create data and test delete_data_for_all_users_in_context.
        $this->setUser($student1);
        start_watching::execute((int)$video->cmid);
        provider::delete_data_for_all_users_in_context($context);
        $this->assertFalse($DB->record_exists('hndvideo_progress', ['hndvideoid' => $video->id]));
    }
}
