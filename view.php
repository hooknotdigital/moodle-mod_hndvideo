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
 * Displays a Video Progress activity instance.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');
require_once($CFG->dirroot . '/mod/hndvideo/lib.php');
require_once($CFG->libdir . '/grouplib.php');

$id = optional_param('id', 0, PARAM_INT);
$v = optional_param('v', 0, PARAM_INT);
$transcript = optional_param('transcript', '', PARAM_FILE);

if ($v) {
    $hndvideo = $DB->get_record('hndvideo', ['id' => $v], '*', MUST_EXIST);
    $course = $DB->get_record('course', ['id' => $hndvideo->course], '*', MUST_EXIST);
    $rawcm = get_coursemodule_from_instance('hndvideo', $hndvideo->id, $course->id, false, MUST_EXIST);
    $cm = get_fast_modinfo($course)->get_cm($rawcm->id);
} else {
    [$course, $cm] = get_course_and_cm_from_cmid($id, 'hndvideo');
    $hndvideo = $DB->get_record('hndvideo', ['id' => $cm->instance], '*', MUST_EXIST);
}

require_course_login($course, true, $cm);
$context = \context_module::instance($cm->id);
require_capability('mod/hndvideo:view', $context);

hndvideo_view($hndvideo, $course, $cm, $context);

$PAGE->set_url('/mod/hndvideo/view.php', ['id' => $cm->id]);
$PAGE->set_title($course->shortname . ': ' . format_string($hndvideo->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$sourcetype = $hndvideo->sourcetype ?? 'upload';
$sourceref = $hndvideo->sourceref ?? '';
$videourl = '';
$mimetype = '';
$embedurl = '';

if ($sourcetype === 'upload') {
    $file = hndvideo_get_video_file($context);
    if ($file !== null) {
        $videourl = \moodle_url::make_pluginfile_url(
            $context->id,
            'mod_hndvideo',
            'video',
            0,
            $file->get_filepath(),
            $file->get_filename()
        )->out(false);
        $mimetype = $file->get_mimetype();
    }
} else if ($sourcetype === 'url') {
    $videourl = $sourceref;
} else if ($sourcetype === 'youtube' || $sourcetype === 'vimeo') {
    if ($sourceref !== '') {
        $embedurl = \mod_hndvideo\local\source::embed_url([
            'type' => $sourcetype,
            'ref' => $sourceref,
        ]);
    }
}

$canmanage = has_capability('moodle/course:manageactivities', $context);
$isguest = !isloggedin() || isguestuser();
$progress = $isguest ? null : \mod_hndvideo\local\progress_manager::get_progress((int)$hndvideo->id, (int)$USER->id);

$player = new \mod_hndvideo\output\player(
    $hndvideo,
    $cm,
    $videourl,
    $mimetype,
    $canmanage,
    $isguest,
    $progress,
    !$isguest && \mod_hndvideo\local\progress_manager::is_user_complete($course, $cm, (int)$USER->id),
    $embedurl,
    $transcript
);

$teachersummaryhtml = '';
if (has_capability('mod/hndvideo:viewreport', $context)) {
    $groupmode = (int)groups_get_activity_groupmode($cm);
    $groupid = groups_get_activity_group($cm, true);
    $groupid = ($groupid === false) ? 0 : (int)$groupid;

    $hasnogroups = ($groupmode === SEPARATEGROUPS
        && !has_capability('moodle/site:accessallgroups', $context)
        && empty(groups_get_all_groups($cm->course, $USER->id, $cm->groupingid, 'g.*', false, true)));

    if (!$hasnogroups) {
        $report = new \mod_hndvideo\local\learner_report($hndvideo, $cm, $context, $groupid);
        $summary = $report->get_summary();
        if ($summary['total'] > 0) {
            $sentences = \mod_hndvideo\local\learner_report::format_summary_sentences($summary);
            $reporturl = new \moodle_url('/mod/hndvideo/report.php', ['id' => $cm->id]);
            $reportlink = \html_writer::link($reporturl, get_string('viewreport', 'mod_hndvideo'));
            $teachersummaryhtml = \html_writer::div(
                s($sentences['finished']) . ' ' . $reportlink,
                'mod-hndvideo-view-summary mb-3'
            );
        }
    }
}

echo $OUTPUT->header();
echo $teachersummaryhtml;
echo $OUTPUT->render($player);
echo $OUTPUT->footer();
