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
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy Subsystem implementation for mod_hndvideo.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describe the personal data stored by mod_hndvideo.
     *
     * When the video watermark is enabled, the viewer's name or username may be
     * shown over the video to that viewer only; nothing for the watermark is stored.
     *
     * @param collection $collection Metadata collection to populate.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            'hndvideo_progress',
            [
                'userid' => 'privacy:metadata:hndvideo_progress:userid',
                'ranges' => 'privacy:metadata:hndvideo_progress:ranges',
                'playcounts' => 'privacy:metadata:hndvideo_progress:playcounts',
                'watchedms' => 'privacy:metadata:hndvideo_progress:watchedms',
                'percent' => 'privacy:metadata:hndvideo_progress:percent',
                'activems' => 'privacy:metadata:hndvideo_progress:activems',
                'frontierms' => 'privacy:metadata:hndvideo_progress:frontierms',
                'lastpositionms' => 'privacy:metadata:hndvideo_progress:lastpositionms',
                'timelastreport' => 'privacy:metadata:hndvideo_progress:timelastreport',
                'lastpagetoken' => 'privacy:metadata:hndvideo_progress:lastpagetoken',
                'lastbatchno' => 'privacy:metadata:hndvideo_progress:lastbatchno',
                'timecreated' => 'privacy:metadata:hndvideo_progress:timecreated',
                'timemodified' => 'privacy:metadata:hndvideo_progress:timemodified',
            ],
            'privacy:metadata:hndvideo_progress'
        );

        // Videos from YouTube and Vimeo play in the learner's browser straight from those services.
        $collection->add_external_location_link('youtube', [
            'ipaddress' => 'privacy:metadata:youtube:ipaddress',
            'videoid' => 'privacy:metadata:youtube:videoid',
        ], 'privacy:metadata:youtube');
        $collection->add_external_location_link('vimeo', [
            'ipaddress' => 'privacy:metadata:vimeo:ipaddress',
            'videoid' => 'privacy:metadata:vimeo:videoid',
        ], 'privacy:metadata:vimeo');

        return $collection;
    }

    /**
     * Get the list of contexts containing user progress for a given user.
     *
     * @param int $userid User ID to search.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();

        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {hndvideo} hv ON hv.id = cm.instance
                  JOIN {hndvideo_progress} hp ON hp.hndvideoid = hv.id
                 WHERE hp.userid = :userid";

        $params = [
            'contextlevel' => CONTEXT_MODULE,
            'modname' => 'hndvideo',
            'userid' => $userid,
        ];

        $contextlist->add_from_sql($sql, $params);
        return $contextlist;
    }

    /**
     * Get the list of users who have progress data within a module context.
     *
     * @param userlist $userlist Userlist to populate.
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }

        $sql = "SELECT hp.userid
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {hndvideo} hv ON hv.id = cm.instance
                  JOIN {hndvideo_progress} hp ON hp.hndvideoid = hv.id
                 WHERE cm.id = :cmid";

        $userlist->add_from_sql('userid', $sql, [
            'modname' => 'hndvideo',
            'cmid' => $context->instanceid,
        ]);
    }

    /**
     * Export all user data for the contexts approved in the contextlist.
     *
     * @param approved_contextlist $contextlist Approved contexts for export.
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        if ($contextlist->count() === 0) {
            return;
        }

        $user = $contextlist->get_user();
        [$insql, $inparams] = $DB->get_in_or_equal($contextlist->get_contextids(), SQL_PARAMS_NAMED);

        $sql = "SELECT ctx.id AS contextid,
                       hp.ranges,
                       hp.playcounts,
                       hp.watchedms,
                       hp.percent,
                       hp.activems,
                       hp.frontierms,
                       hp.lastpositionms,
                       hp.timelastreport,
                       hp.lastpagetoken,
                       hp.lastbatchno,
                       hp.timecreated,
                       hp.timemodified
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {hndvideo_progress} hp ON hp.hndvideoid = cm.instance AND hp.userid = :userid
                 WHERE ctx.id {$insql}";

        $params = array_merge($inparams, [
            'contextlevel' => CONTEXT_MODULE,
            'modname' => 'hndvideo',
            'userid' => $user->id,
        ]);

        $records = $DB->get_records_sql($sql, $params);
        foreach ($records as $record) {
            $context = \context::instance_by_id($record->contextid);
            $contextdata = helper::get_context_data($context, $user);
            helper::export_context_files($context, $user);

            $contextdata->progress = (object)[
                'ranges' => $record->ranges ?? '[]',
                'playcounts' => \mod_hndvideo\local\play_counts::parse($record->playcounts ?? null),
                'watchedms' => (int)$record->watchedms,
                'percent' => (int)$record->percent,
                'activems' => (int)$record->activems,
                'frontierms' => (int)$record->frontierms,
                'lastpositionms' => (int)$record->lastpositionms,
                'timelastreport' => $record->timelastreport ? transform::datetime((int)$record->timelastreport) : '',
                'lastpagetoken' => $record->lastpagetoken,
                'lastbatchno' => (int)$record->lastbatchno,
                'timecreated' => $record->timecreated ? transform::datetime((int)$record->timecreated) : '',
                'timemodified' => $record->timemodified ? transform::datetime((int)$record->timemodified) : '',
            ];

            writer::with_context($context)->export_data([], $contextdata);
        }
    }

    /**
     * Delete all user data for every user in the given context.
     *
     * @param \context $context Target context.
     * @return void
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;

        if (!$context instanceof \context_module) {
            return;
        }

        $cm = get_coursemodule_from_id('hndvideo', $context->instanceid);
        if (!$cm) {
            return;
        }

        $DB->delete_records('hndvideo_progress', ['hndvideoid' => $cm->instance]);
    }

    /**
     * Delete all user data for a single user across their approved contexts.
     *
     * @param approved_contextlist $contextlist Approved contexts and user.
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;

        if ($contextlist->count() === 0) {
            return;
        }

        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }
            $cm = get_coursemodule_from_id('hndvideo', $context->instanceid);
            if ($cm) {
                $DB->delete_records('hndvideo_progress', [
                    'hndvideoid' => $cm->instance,
                    'userid' => $userid,
                ]);
            }
        }
    }

    /**
     * Delete data for multiple users within a single context.
     *
     * @param approved_userlist $userlist Context and approved user IDs.
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;

        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }

        $userids = $userlist->get_userids();
        if (empty($userids)) {
            return;
        }

        $cm = get_coursemodule_from_id('hndvideo', $context->instanceid);
        if (!$cm) {
            return;
        }

        [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params = array_merge($userparams, ['hndvideoid' => $cm->instance]);
        $DB->delete_records_select('hndvideo_progress', "hndvideoid = :hndvideoid AND userid {$usersql}", $params);
    }
}
