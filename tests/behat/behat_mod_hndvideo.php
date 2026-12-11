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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Behat step definitions for mod_hndvideo.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_hndvideo extends behat_base {
    /**
     * Record watched seconds for a named user through the module external web service.
     *
     * @Given /^"(?P<username>[^"]*)" has watched "(?P<seconds>\d+)" seconds of video "(?P<activity>[^"]*)"$/
     * @param string $username Username of the learner.
     * @param int $seconds Number of seconds watched from the start.
     * @param string $activityname Activity name.
     * @return void
     */
    public function user_has_watched_seconds_of_video(string $username, int $seconds, string $activityname): void {
        $this->record_user_watched_range($username, 0, $seconds, $activityname);
    }

    /**
     * Record a watched time range in seconds for a named user through report_watched.
     *
     * @When /^"(?P<username>[^"]*)" watches "(?P<start>\d+)" to "(?P<end>\d+)" seconds of video "(?P<activity>[^"]*)"$/
     * @param string $username Username of the learner.
     * @param int $startsec Start position in seconds.
     * @param int $endsec End position in seconds.
     * @param string $activityname Activity name.
     * @return void
     */
    public function user_watches_range_of_video(
        string $username,
        int $startsec,
        int $endsec,
        string $activityname
    ): void {
        $this->record_user_watched_range($username, $startsec, $endsec, $activityname);
    }

    /**
     * Record active watching seconds for a user in reports of at most the video's length from 0.
     *
     * @Given /^the user "(?P<username>[^"]*)" has spent "(?P<seconds>\d+)" seconds watching "(?P<activityname>[^"]*)"$/
     * @param string $username Username of the learner.
     * @param int $seconds Total seconds spent watching.
     * @param string $activityname Activity name.
     * @return void
     */
    public function user_has_spent_seconds_watching(
        string $username,
        int $seconds,
        string $activityname
    ): void {
        global $DB, $PAGE, $SITE, $USER;

        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);
        $hndvideo = $DB->get_record('hndvideo', ['name' => $activityname], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('hndvideo', $hndvideo->id, $hndvideo->course, false, MUST_EXIST);

        $durationms = (int)$hndvideo->durationms;
        if ($durationms <= 0 || $seconds <= 0) {
            return;
        }
        $chunkmaxms = min($durationms, \mod_hndvideo\local\progress_manager::MAX_SEGMENT_MS);
        $remainingms = $seconds * 1000;

        $origuser = $USER;
        \core\session\manager::set_user($user);

        try {
            \mod_hndvideo\external\start_watching::execute((int)$cm->id);

            while ($remainingms > 0) {
                $chunkms = min($remainingms, $chunkmaxms);
                $elapsedneeded = max(1, (int)ceil($chunkms / 1000.0));
                $now = \core\di::get(\core\clock::class)->time();
                $DB->set_field(
                    'hndvideo_progress',
                    'timelastreport',
                    $now - $elapsedneeded,
                    ['hndvideoid' => $hndvideo->id, 'userid' => $user->id]
                );

                \mod_hndvideo\external\report_watched::execute(
                    (int)$cm->id,
                    [['startms' => 0, 'endms' => $chunkms, 'rate' => 100]],
                    $chunkms
                );
                $remainingms -= $chunkms;
            }
        } finally {
            // The web service functions set the course and page of this process. Reset them to the site, as
            // core's cron does, or the next scenario's course (same id after the reset) is read from a stale copy.
            \core\session\manager::set_user($origuser);
            $PAGE = new \moodle_page();
            $PAGE->set_course($SITE);
        }
    }

    /**
     * Shared helper that records watched ranges through start_watching and report_watched.
     *
     * @param string $username Username of the learner.
     * @param int $startsec Start time in seconds.
     * @param int $endsec End time in seconds.
     * @param string $activityname Video Progress activity name.
     * @return void
     */
    private function record_user_watched_range(
        string $username,
        int $startsec,
        int $endsec,
        string $activityname
    ): void {
        global $DB, $PAGE, $SITE, $USER;

        $user = $DB->get_record('user', ['username' => $username], '*', MUST_EXIST);
        $hndvideo = $DB->get_record('hndvideo', ['name' => $activityname], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('hndvideo', $hndvideo->id, $hndvideo->course, false, MUST_EXIST);

        $origuser = $USER;
        \core\session\manager::set_user($user);

        try {
            \mod_hndvideo\external\start_watching::execute((int)$cm->id);

            $startms = $startsec * 1000;
            $endms = $endsec * 1000;
            $elapsedneeded = max(1, (int)ceil(($endms - $startms) / 1000.0));
            $now = \core\di::get(\core\clock::class)->time();
            $DB->set_field(
                'hndvideo_progress',
                'timelastreport',
                $now - $elapsedneeded,
                ['hndvideoid' => $hndvideo->id, 'userid' => $user->id]
            );

            \mod_hndvideo\external\report_watched::execute(
                (int)$cm->id,
                [['startms' => $startms, 'endms' => $endms, 'rate' => 100]],
                $endms
            );
        } finally {
            // The web service functions set the course and page of this process. Reset them to the site, as
            // core's cron does, or the next scenario's course (same id after the reset) is read from a stale copy.
            \core\session\manager::set_user($origuser);
            $PAGE = new \moodle_page();
            $PAGE->set_course($SITE);
        }
    }
}
