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

/**
 * Library of interface functions and constants for mod_hndvideo.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * List of features supported in hndvideo module.
 *
 * @param string $feature FEATURE_xx constant for requested feature.
 * @return bool|string|null True if supported, null if unknown.
 */
function hndvideo_supports($feature) {
    switch ($feature) {
        case FEATURE_GRADE_HAS_GRADE:
        case FEATURE_GRADE_OUTCOMES:
            return false;
        case FEATURE_GROUPS:
        case FEATURE_GROUPINGS:
        case FEATURE_MOD_INTRO:
        case FEATURE_COMPLETION_TRACKS_VIEWS:
        case FEATURE_COMPLETION_HAS_RULES:
        case FEATURE_BACKUP_MOODLE2:
        case FEATURE_SHOW_DESCRIPTION:
            return true;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_CONTENT;
        default:
            return null;
    }
}

/**
 * Add a new hndvideo instance.
 *
 * @param stdClass $data Form or generator data.
 * @param mod_hndvideo_mod_form|null $mform Module form instance.
 * @return int New instance ID.
 */
function hndvideo_add_instance(stdClass $data, ?mod_hndvideo_mod_form $mform = null): int {
    global $DB;

    $now = \core\di::get(\core\clock::class)->time();
    $data->timecreated = $now;
    $data->timemodified = $now;
    $data->noskip = isset($data->noskip) ? (int)$data->noskip : 1;
    $data->maxspeed = isset($data->maxspeed) ? (int)$data->maxspeed : 150;
    $data->resume = isset($data->resume) ? (int)$data->resume : 1;
    $data->pausehidden = isset($data->pausehidden) ? (int)$data->pausehidden : 1;
    $data->completionpercent = isset($data->completionpercent) ? (int)$data->completionpercent : 0;
    $data->completionminutes = isset($data->completionminutes) ? (int)$data->completionminutes : 0;
    $data->chapters = \mod_hndvideo\local\chapters::normalise($data->chapters ?? null);
    $data->captionsdefault = !empty($data->captionsdefault) ? 1 : 0;

    $sourcetype = hndvideo_normalise_sourcetype($data->sourcetype ?? 'upload');
    $data->sourcetype = $sourcetype;
    if ($sourcetype === 'upload') {
        $data->sourceref = '';
        $data->durationms = isset($data->durationms) ? (int)$data->durationms : 0;
    } else {
        $data->sourceref = hndvideo_resolve_sourceref($sourcetype, $data);
        $data->durationms = hndvideo_resolve_external_duration($data);
    }

    $data->id = $DB->insert_record('hndvideo', $data);

    $cmid = (int)$data->coursemodule;
    $DB->set_field('course_modules', 'instance', $data->id, ['id' => $cmid]);

    if ($sourcetype === 'upload') {
        $durationms = hndvideo_save_video_and_read_duration($data, $cmid);
        if ($durationms > 0 || !empty($data->videofile)) {
            $data->durationms = $durationms;
            $DB->set_field('hndvideo', 'durationms', $durationms, ['id' => $data->id]);
        }
    } else {
        hndvideo_delete_video_files($cmid);
    }

    hndvideo_save_caption_files($data, $cmid);

    $completiontimeexpected = !empty($data->completionexpected) ? (int)$data->completionexpected : null;
    \core_completion\api::update_completion_date_event($cmid, 'hndvideo', $data->id, $completiontimeexpected);

    return $data->id;
}

/**
 * Update an existing hndvideo instance.
 *
 * @param stdClass $data Form data.
 * @param mod_hndvideo_mod_form|null $mform Module form instance.
 * @return bool True on success.
 */
function hndvideo_update_instance(stdClass $data, ?mod_hndvideo_mod_form $mform = null): bool {
    global $DB;

    $data->timemodified = \core\di::get(\core\clock::class)->time();
    $data->id = (int)$data->instance;
    $data->noskip = isset($data->noskip) ? (int)$data->noskip : 1;
    $data->maxspeed = isset($data->maxspeed) ? (int)$data->maxspeed : 150;
    $data->resume = isset($data->resume) ? (int)$data->resume : 1;
    $data->pausehidden = isset($data->pausehidden) ? (int)$data->pausehidden : 1;
    foreach (['completionpercent', 'completionminutes'] as $rule) {
        // While the completion settings are locked the form does not send the rules. The saved ones then stay.
        if (isset($data->$rule)) {
            $data->$rule = (int)$data->$rule;
        } else {
            unset($data->$rule);
        }
    }
    $data->chapters = \mod_hndvideo\local\chapters::normalise($data->chapters ?? null);
    $data->captionsdefault = !empty($data->captionsdefault) ? 1 : 0;

    $cmid = (int)$data->coursemodule;
    $sourcetype = hndvideo_normalise_sourcetype($data->sourcetype ?? 'upload');
    $data->sourcetype = $sourcetype;

    if ($sourcetype === 'upload') {
        $data->sourceref = '';
        $data->durationms = hndvideo_save_video_and_read_duration($data, $cmid);
    } else {
        $data->sourceref = hndvideo_resolve_sourceref($sourcetype, $data);
        $data->durationms = hndvideo_resolve_external_duration($data);
        hndvideo_delete_video_files($cmid);
    }

    $olddurationms = (int)$DB->get_field('hndvideo', 'durationms', ['id' => $data->id], MUST_EXIST);
    $DB->update_record('hndvideo', $data);
    if ($data->durationms !== $olddurationms) {
        \mod_hndvideo\local\progress_manager::recalculate_totals($data->id, $data->durationms);
    }

    hndvideo_save_caption_files($data, $cmid);

    $completiontimeexpected = !empty($data->completionexpected) ? (int)$data->completionexpected : null;
    \core_completion\api::update_completion_date_event($cmid, 'hndvideo', $data->id, $completiontimeexpected);

    return true;
}

/**
 * Delete an hndvideo instance and its associated progress records.
 *
 * @param int $id Instance ID.
 * @return bool True on success, false if instance does not exist.
 */
function hndvideo_delete_instance(int $id): bool {
    global $DB;

    $hndvideo = $DB->get_record('hndvideo', ['id' => $id]);
    if (!$hndvideo) {
        return false;
    }

    if ($cm = get_coursemodule_from_instance('hndvideo', $id)) {
        \core_completion\api::update_completion_date_event($cm->id, 'hndvideo', $id, null);
    }

    $DB->delete_records('hndvideo_progress', ['hndvideoid' => $id]);
    $DB->delete_records('hndvideo', ['id' => $id]);

    return true;
}

/**
 * Save uploaded draft video file into module storage and read its duration in milliseconds.
 *
 * @param stdClass $data Submitted module data.
 * @param int $cmid Course module ID.
 * @return int Video duration in milliseconds, or 0 if unreadable or absent.
 */
function hndvideo_save_video_and_read_duration(stdClass $data, int $cmid): int {
    $context = \context_module::instance($cmid);
    if (!empty($data->videofile)) {
        file_save_draft_area_files(
            $data->videofile,
            $context->id,
            'mod_hndvideo',
            'video',
            0,
            ['subdirs' => 0, 'maxfiles' => 1]
        );
    }

    $file = hndvideo_get_video_file($context);
    if ($file === null) {
        return 0;
    }

    return \mod_hndvideo\local\duration_reader::from_stored_file($file);
}

/**
 * Save uploaded draft caption files into the module's captions file area.
 *
 * @param stdClass $data Submitted module data.
 * @param int $cmid Course module ID.
 * @return void
 */
function hndvideo_save_caption_files(stdClass $data, int $cmid): void {
    if (!empty($data->captionfiles)) {
        $context = \context_module::instance($cmid);
        file_save_draft_area_files(
            $data->captionfiles,
            $context->id,
            'mod_hndvideo',
            'captions',
            0,
            ['subdirs' => 0, 'maxfiles' => 10, 'maxbytes' => 1048576]
        );
    }
}

/**
 * Normalise a submitted source type string to one of the supported values.
 *
 * @param string $sourcetype Raw source type value.
 * @return string
 */
function hndvideo_normalise_sourcetype(string $sourcetype): string {
    if (in_array($sourcetype, ['upload', 'youtube', 'vimeo', 'url'], true)) {
        return $sourcetype;
    }
    return 'upload';
}

/**
 * Resolve sourceref from submitted sourcelink or pre-parsed sourceref.
 *
 * @param string $sourcetype Normalised source type.
 * @param stdClass $data Submitted activity data.
 * @return string
 */
function hndvideo_resolve_sourceref(string $sourcetype, stdClass $data): string {
    if (isset($data->sourcelink) && trim((string)$data->sourcelink) !== '') {
        $parsed = \mod_hndvideo\local\source::parse($sourcetype, (string)$data->sourcelink);
        return $parsed ? $parsed['ref'] : '';
    }
    return (string)($data->sourceref ?? '');
}

/**
 * Resolve durationms for a non-upload source from submitted length or explicit durationms.
 *
 * @param stdClass $data Submitted activity data.
 * @return int
 */
function hndvideo_resolve_external_duration(stdClass $data): int {
    if (property_exists($data, 'length')) {
        $rawlength = trim((string)$data->length);
        if ($rawlength === '') {
            return 0;
        }
        return \mod_hndvideo\local\source::parse_length($rawlength) ?? 0;
    }
    return isset($data->durationms) ? max(0, (int)$data->durationms) : 0;
}

/**
 * Delete all files stored in the activity's video file area.
 *
 * @param int $cmid Course module ID.
 * @return void
 */
function hndvideo_delete_video_files(int $cmid): void {
    $context = \context_module::instance($cmid);
    get_file_storage()->delete_area_files($context->id, 'mod_hndvideo', 'video');
}

/**
 * Retrieve the single uploaded video stored_file for a module context, if present.
 *
 * @param context_module $context Module context.
 * @return stored_file|null
 */
function hndvideo_get_video_file(\context_module $context): ?\stored_file {
    $fs = get_file_storage();
    $files = $fs->get_area_files($context->id, 'mod_hndvideo', 'video', 0, 'sortorder DESC, id ASC', false);
    if (empty($files)) {
        return null;
    }
    return reset($files) ?: null;
}

/**
 * Add module information and custom completion rule data for course display.
 *
 * @param stdClass $coursemodule Course module record from database.
 * @return cached_cm_info|null
 */
function hndvideo_get_coursemodule_info($coursemodule): ?cached_cm_info {
    global $DB;

    $hndvideo = $DB->get_record(
        'hndvideo',
        ['id' => $coursemodule->instance],
        'id, name, intro, introformat, durationms, completionpercent, completionminutes'
    );
    if (!$hndvideo) {
        return null;
    }

    $result = new cached_cm_info();
    $result->name = $hndvideo->name;
    $result->customdata = ['durationms' => (int)$hndvideo->durationms];

    if ($coursemodule->showdescription) {
        $result->content = format_module_intro('hndvideo', $hndvideo, $coursemodule->id, false);
    }

    if ((int)$coursemodule->completion === COMPLETION_TRACKING_AUTOMATIC) {
        if ((int)$hndvideo->completionpercent > 0) {
            $result->customdata['customcompletionrules']['completionpercent'] = (int)$hndvideo->completionpercent;
        }
        if ((int)$hndvideo->completionminutes > 0) {
            $result->customdata['customcompletionrules']['completionminutes'] = (int)$hndvideo->completionminutes;
        }
    }

    return $result;
}

/**
 * Add video length and current user's watched percentage after the activity link on the course page.
 *
 * @param cm_info $cm Course module information.
 * @return void
 */
function hndvideo_cm_info_view(cm_info $cm): void {
    $customdata = $cm->customdata;
    $durationms = (is_array($customdata) && isset($customdata['durationms'])) ? (int)$customdata['durationms'] : 0;

    $userid = (int)$cm->get_modinfo()->get_user_id();
    $percent = 0;
    if ($userid > 0 && !isguestuser($userid)) {
        $progressmap = hndvideo_course_page_progress_cache((int)$cm->course, $userid);
        $percent = isset($progressmap[$cm->instance]) ? (int)$progressmap[$cm->instance] : 0;
    }

    if ($durationms > 0 && $percent > 0) {
        $text = get_string('coursepage_both', 'mod_hndvideo', (object)[
            'length' => \mod_hndvideo\local\time_format::clock($durationms),
            'percent' => $percent,
        ]);
    } else if ($durationms > 0) {
        $text = get_string('coursepage_length', 'mod_hndvideo', \mod_hndvideo\local\time_format::clock($durationms));
    } else if ($percent > 0) {
        $text = get_string('coursepage_watched', 'mod_hndvideo', $percent);
    } else {
        return;
    }

    $cm->set_after_link(\html_writer::span(s($text), 'mod-hndvideo-cmline small text-muted'));
}

/**
 * Load or reset the per-request map of watched percentages for Video Progress activities in a course.
 *
 * Only hndvideo_cm_info_view() and hndvideo_reset_course_page_cache() call this.
 *
 * @param int $courseid Course ID.
 * @param int $userid User ID.
 * @param bool $reset True to clear the static cache without querying.
 * @return array Map of hndvideoid => percent.
 */
function hndvideo_course_page_progress_cache(int $courseid, int $userid, bool $reset = false): array {
    global $DB;
    static $cache = [];

    if ($reset) {
        $cache = [];
        return [];
    }

    if (!isset($cache[$courseid][$userid])) {
        $sql = "SELECT p.hndvideoid, p.percent
                  FROM {hndvideo_progress} p
                  JOIN {hndvideo} h ON h.id = p.hndvideoid
                 WHERE h.course = :courseid AND p.userid = :userid";
        $cache[$courseid][$userid] = $DB->get_records_sql_menu($sql, [
            'courseid' => $courseid,
            'userid' => $userid,
        ]);
    }

    return $cache[$courseid][$userid];
}

/**
 * Reset the per-request course page progress cache. Used by the unit tests.
 *
 * @return void
 */
function hndvideo_reset_course_page_cache(): void {
    hndvideo_course_page_progress_cache(0, 0, true);
}

/**
 * Serve video files stored in mod_hndvideo file areas with HTTP range support.
 *
 * @param stdClass|null $course Course object.
 * @param stdClass|null $cm Course module object.
 * @param context $context Module or system context.
 * @param string $filearea File area name.
 * @param array $args Remaining URL path arguments.
 * @param bool $forcedownload Whether to force download.
 * @param array $options Additional options for send_stored_file.
 * @return bool|null False if file not found or access denied.
 */
function hndvideo_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB;

    if ($context->contextlevel == CONTEXT_SYSTEM) {
        if ($filearea !== 'watermarkimage') {
            return false;
        }
        require_login(null, false);
        if (isguestuser()) {
            return false;
        }
        $file = \mod_hndvideo\local\watermark::resolve_pluginfile($args);
        if (!$file || $file->is_directory()) {
            return false;
        }
        send_stored_file($file, DAYSECS, 0, false, $options);
    }

    if ($context->contextlevel != CONTEXT_MODULE) {
        return false;
    }

    require_course_login($course, true, $cm);
    if (!has_capability('mod/hndvideo:view', $context)) {
        return false;
    }

    if ($filearea !== 'video' && $filearea !== 'captions') {
        return false;
    }

    if ($filearea === 'video') {
        $hndvideo = $DB->get_record('hndvideo', ['id' => $cm->instance], 'id, sourcetype');
        if (!$hndvideo || ($hndvideo->sourcetype ?? 'upload') !== 'upload') {
            return false;
        }
    }

    $itemid = (int)array_shift($args);
    if ($itemid !== 0) {
        return false;
    }

    $filename = array_pop($args);
    if ($filename === null) {
        return false;
    }
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';

    $fs = get_file_storage();
    $file = $fs->get_file($context->id, 'mod_hndvideo', $filearea, $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }

    if ($filearea === 'captions' && strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION)) === 'srt') {
        $cues = \mod_hndvideo\local\captions::parse($file->get_content());
        $vtt = \mod_hndvideo\local\captions::to_vtt($cues);
        $vttname = preg_replace('/\.srt$/i', '.vtt', $file->get_filename());
        send_file($vtt, $vttname, 0, 0, true, false, 'text/vtt');
    }

    send_stored_file($file, null, 0, $forcedownload, $options);
}

/**
 * Trigger the course_module_viewed event, update view completion and start the record of a first visit.
 *
 * @param stdClass $hndvideo Instance record.
 * @param stdClass $course Course record.
 * @param stdClass|cm_info $cm Course module record.
 * @param context_module $context Module context.
 * @return void
 */
function hndvideo_view(stdClass $hndvideo, stdClass $course, $cm, \context_module $context): void {
    global $USER;

    $event = \mod_hndvideo\event\course_module_viewed::create([
        'objectid' => $hndvideo->id,
        'context' => $context,
    ]);
    $event->add_record_snapshot('course_modules', $cm);
    $event->add_record_snapshot('course', $course);
    $event->add_record_snapshot('hndvideo', $hndvideo);
    $event->trigger();

    $completion = new \completion_info($course);
    $completion->set_module_viewed($cm);

    // The time allowed for the first report of this visit counts from here, so what is watched is saved even when
    // the player's own call to start the session is late or fails.
    if (
        isloggedin()
        && !isguestuser()
        && (int)$hndvideo->durationms > 0
    ) {
        try {
            \mod_hndvideo\local\progress_manager::start_watching($hndvideo, (int)$USER->id);
        } catch (\moodle_exception $e) {
            // The page still opens; the player starts the session itself.
            debugging('Video Progress could not start the record: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}

/**
 * Add reset controls for mod_hndvideo on the course reset form.
 *
 * @param MoodleQuickForm $mform Course reset form.
 * @return void
 */
function hndvideo_reset_course_form_definition(&$mform): void {
    $mform->addElement('header', 'hndvideoheader', get_string('modulenameplural', 'mod_hndvideo'));
    $mform->addElement('checkbox', 'reset_hndvideo_progress', get_string('reset_progress', 'mod_hndvideo'));
}

/**
 * Return default values for mod_hndvideo on the course reset form.
 *
 * @param stdClass $course Course object.
 * @return array
 */
function hndvideo_reset_course_form_defaults($course): array {
    return ['reset_hndvideo_progress' => 1];
}

/**
 * Delete user watching progress for all hndvideo instances in a course when reset.
 *
 * @param stdClass $data Course reset form submission data.
 * @return array Status entries describing reset actions taken.
 */
function hndvideo_reset_userdata($data): array {
    global $DB;

    $status = [];
    if (!empty($data->reset_hndvideo_progress)) {
        $sql = "hndvideoid IN (SELECT id FROM {hndvideo} WHERE course = :courseid)";
        $DB->delete_records_select('hndvideo_progress', $sql, ['courseid' => $data->courseid]);
        $status[] = [
            'component' => get_string('modulenameplural', 'mod_hndvideo'),
            'item' => get_string('progress_deleted', 'mod_hndvideo'),
            'error' => false,
        ];
    }

    return $status;
}

/**
 * Return dynamic navigation information when needed.
 *
 * @param file_browser $browser File browser instance.
 * @param array $areas Available file areas.
 * @param stdClass $course Course object.
 * @param stdClass $cm Course module object.
 * @param context $context Target context.
 * @param string $filearea File area name.
 * @param int $itemid Item ID.
 * @param string $filepath File path.
 * @param string $filename File name.
 * @return stored_file|null
 */
function hndvideo_get_file_info($browser, $areas, $course, $cm, $context, $filearea, $itemid, $filepath, $filename) {
    return null;
}

/**
 * Return the list of file areas used by mod_hndvideo for backup/file browser.
 *
 * @param stdClass $course Course object.
 * @param stdClass $cm Course module object.
 * @param context $context Module context.
 * @return array
 */
function hndvideo_get_file_areas($course, $cm, $context): array {
    return [
        'video' => get_string('videofile', 'mod_hndvideo'),
        'captions' => get_string('captionfiles', 'mod_hndvideo'),
    ];
}

/**
 * Add the Report node to the Video Progress activity settings navigation.
 *
 * @param settings_navigation $settingsnav Settings navigation instance.
 * @param navigation_node $hndvideonode Module settings node.
 * @return void
 */
function hndvideo_extend_settings_navigation(settings_navigation $settingsnav, navigation_node $hndvideonode): void {
    $cm = $settingsnav->get_page()->cm;
    if ($cm && has_capability('mod/hndvideo:viewreport', $cm->context)) {
        $url = new moodle_url('/mod/hndvideo/report.php', ['id' => $cm->id]);
        $hndvideonode->add(
            get_string('report', 'mod_hndvideo'),
            $url,
            navigation_node::TYPE_SETTING,
            null,
            'mod_hndvideo_report'
        );
    }
}
