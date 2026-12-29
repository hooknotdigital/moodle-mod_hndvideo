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
                self::set_last_report_time((int)$hndvideo->id, (int)$user->id, $now - $elapsedneeded);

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
     * Move the time of a learner's last report, so that the next report may hold that much watching, or none.
     *
     * @param int $hndvideoid Activity instance ID.
     * @param int $userid User ID.
     * @param int $time Time to store.
     * @return void
     */
    private static function set_last_report_time(int $hndvideoid, int $userid, int $time): void {
        global $DB;

        $conditions = ['hndvideoid' => $hndvideoid, 'userid' => $userid];
        $DB->set_field('hndvideo_progress', 'timelastreport', $time, $conditions);
        $DB->set_field('hndvideo_progress', 'timemodified', $time, $conditions);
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
            self::set_last_report_time((int)$hndvideo->id, (int)$user->id, $now - $elapsedneeded);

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

    /**
     * Play the video on the page, without sound, until it reaches a position. It keeps playing.
     *
     * @When /^I play the video until "(?P<seconds>\d+)" seconds$/
     * @param int $seconds Position in seconds.
     * @return void
     */
    public function i_play_the_video_until(int $seconds): void {
        $this->execute_script(
            "const v = document.querySelector('[data-region=\"video\"]'); v.muted = true; v.play();"
        );
        $reached = $this->getSession()->wait(
            ($seconds + 20) * 1000,
            "document.querySelector('[data-region=\"video\"]').currentTime >= {$seconds}"
        );
        if (!$reached) {
            throw new \Behat\Mink\Exception\ExpectationException(
                "The video did not reach {$seconds} seconds",
                $this->getSession()
            );
        }
    }

    /**
     * Start the video before the player's code runs, as on a slow connection, and then let the code run.
     *
     * The player on the page is replaced by a copy that has no code attached yet.
     *
     * @Given /^play is pressed "(?P<seconds>\d+)" seconds before the player of the video is ready$/
     * @param int $seconds How long the video plays before the player is ready.
     * @return void
     */
    public function play_is_pressed_before_the_player_is_ready(int $seconds): void {
        $this->execute_script(<<<'EOF'
            const player = document.querySelector('[data-region="video"]').closest('[data-config]');
            player.replaceWith(player.cloneNode(true));
        EOF);
        $this->i_play_the_video_until($seconds);
        $this->execute_script(<<<'EOF'
            const player = document.querySelector('[data-region="video"]').closest('[data-config]');
            require(['mod_hndvideo/player'], (module) => module.init(player.id));
        EOF);
        $this->wait_for_pending_js();
    }

    /**
     * Change the link in the settings form without an event, as when it is typed before the page's code has loaded.
     *
     * @Given /^the video link is changed to "(?P<link>[^"]*)" without the page noticing$/
     * @param string $link New link.
     * @return void
     */
    public function video_link_is_changed_without_the_page_noticing(string $link): void {
        $this->execute_script("document.querySelector('input[name=\"sourcelink\"]').value = " . json_encode($link) . ";");
    }

    /**
     * Pause the video on the page, which also sends what was watched.
     *
     * @When /^I pause the video$/
     * @return void
     */
    public function i_pause_the_video(): void {
        $this->execute_script("document.querySelector('[data-region=\"video\"]').pause();");
        $this->wait_for_pending_js();
    }

    /**
     * Move the video on the page to a position, as the player's own slider does.
     *
     * @When /^I move the video to "(?P<seconds>\d+)" seconds$/
     * @param int $seconds Position in seconds.
     * @return void
     */
    public function i_move_the_video_to(int $seconds): void {
        $this->execute_script("document.querySelector('[data-region=\"video\"]').currentTime = {$seconds};");
    }

    /**
     * Move the video on the page a little ahead of where it is.
     *
     * @When /^I move the video "(?P<milliseconds>\d+)" milliseconds ahead$/
     * @param int $milliseconds How far to move it.
     * @return void
     */
    public function i_move_the_video_ahead(int $milliseconds): void {
        $this->execute_script("document.querySelector('[data-region=\"video\"]').currentTime += {$milliseconds} / 1000;");
    }

    /**
     * Tell the page that it is hidden, as when the learner opens another tab, or that it is shown again.
     *
     * @When /^the video page is (?P<state>hidden|shown again)$/
     * @param string $state Either "hidden" or "shown again".
     * @return void
     */
    public function the_video_page_is(string $state): void {
        $hidden = $state === 'hidden' ? 'true' : 'false';
        $this->execute_script(
            "Object.defineProperty(document, 'hidden', {configurable: true, get: () => {$hidden}});"
            . "document.dispatchEvent(new Event('visibilitychange'));"
        );
    }

    /**
     * Make every request of the page fail, as after logging in again in another tab, or work again.
     *
     * @When /^requests from the video page (?P<state>fail|work again)$/
     * @param string $state Either "fail" or "work again".
     * @return void
     */
    public function requests_from_the_video_page(string $state): void {
        $this->execute_script($state === 'fail'
            ? "window.hndvideoTestKey = M.cfg.sesskey; M.cfg.sesskey = 'expired';"
            : "M.cfg.sesskey = window.hndvideoTestKey;");
    }

    /**
     * Make the call that starts a session fail, while the reports of what was watched still work.
     *
     * @Given /^the player of a video cannot start a session$/
     * @return void
     */
    public function player_cannot_start_a_session(): void {
        global $DB;

        $DB->delete_records('external_functions', ['name' => 'mod_hndvideo_start_watching']);
    }

    /**
     * Delete a learner's saved progress, as a teacher's reset does, while the learner may have the page open.
     *
     * @When /^the progress of "(?P<username>[^"]*)" in video "(?P<activity>[^"]*)" is deleted$/
     * @param string $username Username of the learner.
     * @param string $activityname Activity name.
     * @return void
     */
    public function progress_in_video_is_deleted(string $username, string $activityname): void {
        global $DB;

        $DB->delete_records('hndvideo_progress', [
            'hndvideoid' => $DB->get_field('hndvideo', 'id', ['name' => $activityname], MUST_EXIST),
            'userid' => $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST),
        ]);
    }

    /**
     * Put a learner's last report an hour ahead, so that no time has passed and the next part is refused as too fast.
     *
     * @Given /^no time has passed for "(?P<username>[^"]*)" in video "(?P<activity>[^"]*)"$/
     * @param string $username Username of the learner.
     * @param string $activityname Activity name.
     * @return void
     */
    public function no_time_has_passed_in_video(string $username, string $activityname): void {
        global $DB;

        self::set_last_report_time(
            (int)$DB->get_field('hndvideo', 'id', ['name' => $activityname], MUST_EXIST),
            (int)$DB->get_field('user', 'id', ['username' => $username], MUST_EXIST),
            \core\di::get(\core\clock::class)->time() + HOURSECS
        );
    }

    /**
     * Build the player's own controls on this page and check that the position slider runs from left to right.
     *
     * The controls are used for YouTube videos; a stand-in for the video keeps YouTube out of the test.
     *
     * @Then /^the position slider of the video controls should run from left to right$/
     * @return void
     */
    public function position_slider_should_run_left_to_right(): void {
        $this->execute_script(<<<'EOF'
            document.documentElement.dir = 'rtl';
            const embed = document.createElement('div');
            embed.id = 'hndvideo-test-controls';
            document.body.appendChild(embed);
            const media = {
                on: () => null, play: () => null, pause: () => null, seekMs: () => null, getRate: () => 100,
                isPaused: () => true, isEnded: () => false, getCurrentMs: () => 0, getDurationMs: () => 60000,
            };
            require(['mod_hndvideo/media/controls'], (controls) => controls.create(embed, media, {poster: '', maxRate: 0}));
        EOF);
        $slider = $this->find('css', '#hndvideo-test-controls .mod-hndvideo-seek');
        $direction = $this->evaluate_script(
            "return getComputedStyle(document.querySelector('#hndvideo-test-controls .mod-hndvideo-seek')).direction;"
        );
        if (!$slider || $direction !== 'ltr') {
            throw new \Behat\Mink\Exception\ExpectationException(
                "The position slider runs '{$direction}'",
                $this->getSession()
            );
        }
    }
}
