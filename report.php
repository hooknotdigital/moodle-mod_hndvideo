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
 * Displays the Video Progress learner report, downloads, and single-learner reset actions.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');
require_once($CFG->dirroot . '/mod/hndvideo/lib.php');
require_once($CFG->libdir . '/grouplib.php');

use mod_hndvideo\local\chapters;
use mod_hndvideo\local\heatmap;
use mod_hndvideo\local\learner_report;
use mod_hndvideo\local\play_counts;
use mod_hndvideo\local\progress_manager;
use mod_hndvideo\local\time_format;
use mod_hndvideo\output\report_table;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$userid = optional_param('userid', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);
$status = optional_param('status', learner_report::STATUS_ALL, PARAM_ALPHA);
$search = trim(optional_param('search', '', PARAM_RAW));
$download = optional_param('download', '', PARAM_ALPHA);

if (!in_array($status, learner_report::get_valid_statuses(), true)) {
    $status = learner_report::STATUS_ALL;
}

[$course, $cm] = get_course_and_cm_from_cmid($id, 'hndvideo');
$hndvideo = $DB->get_record('hndvideo', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = \context_module::instance($cm->id);
require_capability('mod/hndvideo:viewreport', $context);

$urlparams = ['id' => $cm->id];
if ($status !== learner_report::STATUS_ALL) {
    $urlparams['status'] = $status;
}
if ($search !== '') {
    $urlparams['search'] = $search;
}
$reporturl = new \moodle_url('/mod/hndvideo/report.php', $urlparams);

$groupmode = (int)groups_get_activity_groupmode($cm);
$groupid = groups_get_activity_group($cm, true);
$groupid = ($groupid === false) ? 0 : (int)$groupid;

$hasnogroups = false;
if ($groupmode === SEPARATEGROUPS && !has_capability('moodle/site:accessallgroups', $context)) {
    $allowedgroups = groups_get_all_groups($cm->course, $USER->id, $cm->groupingid, 'g.*', false, true);
    if (empty($allowedgroups)) {
        $hasnogroups = true;
    }
}

$report = new learner_report($hndvideo, $cm, $context, $groupid, $status, $search);

if ($action === 'reset') {
    require_capability('mod/hndvideo:resetprogress', $context);

    $targetuser = \core_user::get_user($userid, '*', MUST_EXIST);
    if (!$report->can_access_learner((int)$targetuser->id)) {
        throw new \moodle_exception('error_cannotresetuser', 'mod_hndvideo');
    }

    $canviewfullnames = has_capability('moodle/site:viewfullnames', $context);
    $fullname = fullname($targetuser, $canviewfullnames);

    if ($confirm) {
        require_sesskey();
        progress_manager::reset_user_progress($course, $cm, $hndvideo, $context, (int)$targetuser->id);
        redirect(
            $reporturl,
            get_string('report_reset_success', 'mod_hndvideo', s($fullname)),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }

    $PAGE->set_pagelayout('incourse');
    $PAGE->set_url(new \moodle_url('/mod/hndvideo/report.php', array_merge($urlparams, [
        'action' => 'reset',
        'userid' => $targetuser->id,
    ])));
    $PAGE->set_title($course->shortname . ': ' . format_string($hndvideo->name));
    $PAGE->set_heading(format_string($course->fullname));
    $PAGE->set_context($context);

    $confirmurl = new \moodle_url('/mod/hndvideo/report.php', array_merge($urlparams, [
        'action' => 'reset',
        'userid' => $targetuser->id,
        'confirm' => 1,
    ]));

    $confirmmessage = get_string('report_reset_confirm', 'mod_hndvideo', (object)[
        'fullname' => s($fullname),
        'activityname' => format_string($hndvideo->name, true, ['context' => $context]),
    ]);

    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('report', 'mod_hndvideo'), 2);
    echo $OUTPUT->confirm($confirmmessage, $confirmurl, $reporturl);
    echo $OUTPUT->footer();
    exit;
}

$PAGE->set_pagelayout('incourse');
$PAGE->set_url($reporturl);
$PAGE->set_title($course->shortname . ': ' . format_string($hndvideo->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$table = new report_table(
    'mod-hndvideo-report-' . $cm->id,
    $course,
    $cm,
    $hndvideo,
    $context,
    $report,
    $reporturl,
    $download,
    $status,
    $search
);

if ($table->is_downloading() && !$hasnogroups) {
    $table->out(report_table::PAGE_SIZE, false);
}

$event = \mod_hndvideo\event\report_viewed::create([
    'objectid' => $hndvideo->id,
    'context' => $context,
]);
$event->trigger();

$summary = $hasnogroups ? null : $report->get_summary();
$filteredids = (!$hasnogroups && $summary['total'] > 0) ? $report->get_userids() : [];
$recipientids = array_values(array_filter(
    $filteredids,
    static fn(int $uid): bool => $uid !== (int)$USER->id
));

$canbulkmessaging = !empty($CFG->messaging)
    && has_capability('moodle/site:sendmessage', \context_system::instance())
    && has_capability('moodle/course:bulkmessaging', \context_course::instance($course->id))
    && count($recipientids) >= 1;

if ($canbulkmessaging) {
    $PAGE->requires->js_call_amd('mod_hndvideo/report', 'init');
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('report', 'mod_hndvideo'), 2);

if ($hasnogroups) {
    echo $OUTPUT->notification(
        get_string('report_nogroup', 'mod_hndvideo'),
        \core\output\notification::NOTIFY_INFO,
        false
    );
    echo $OUTPUT->footer();
    exit;
}

groups_print_activity_menu($cm, $reporturl);

if ($summary['total'] === 0) {
    $emptykey = ($groupid > 0) ? 'report_nolearners_group' : 'report_nolearners_course';
    echo $OUTPUT->notification(
        get_string($emptykey, 'mod_hndvideo'),
        \core\output\notification::NOTIFY_INFO,
        false
    );
    echo $OUTPUT->footer();
    exit;
}

$sentences = learner_report::format_summary_sentences($summary);
$summarytext = implode(' ', array_filter([$sentences['finished'], $sentences['breakdown'], $sentences['average']]));
echo \html_writer::div(s($summarytext), 'hndvideo-report-summary mb-3');

echo \html_writer::start_tag('section', ['class' => 'hndvideo-report-heatmap mb-4']);
echo $OUTPUT->heading(get_string('report_heatmap_heading', 'mod_hndvideo'), 3);
echo \html_writer::tag('p', s(get_string('report_heatmap_scope', 'mod_hndvideo')), ['class' => 'text-muted mb-2']);

$durationms = (int)$hndvideo->durationms;
$heatmap = null;
$started = 0;
if ($durationms <= 0) {
    echo \html_writer::tag('p', s(get_string('report_heatmap_noduration', 'mod_hndvideo')), ['class' => 'mb-0']);
} else {
    $heatmap = new heatmap($hndvideo, $cm, $context, $groupid);
    $started = $heatmap->get_started();
    if ($started < heatmap::MIN_LEARNERS) {
        echo \html_writer::tag(
            'p',
            s(get_string('report_heatmap_notenough', 'mod_hndvideo', heatmap::MIN_LEARNERS)),
            ['class' => 'mb-0']
        );
    } else {
        $labels = [];
        for ($i = 0; $i < play_counts::PARTS; $i++) {
            $labels[] = time_format::clock(play_counts::part_start_ms($i, $durationms));
        }
        $chart = new \core\chart_line();
        $chart->set_labels($labels);
        $chart->add_series(new \core\chart_series(
            get_string('report_heatmap_series_reach', 'mod_hndvideo'),
            $heatmap->get_reach()
        ));
        $chart->add_series(new \core\chart_series(
            get_string('report_heatmap_series_rewatch', 'mod_hndvideo'),
            $heatmap->get_rewatchers()
        ));
        $yaxis = $chart->get_yaxis(0, true);
        $yaxis->set_min(0);
        if ($started <= 10) {
            $yaxis->set_stepsize(1);
        }

        echo \html_writer::div($OUTPUT->render($chart), 'hndvideo-heatmap-chart mb-3');

        $insights = [];
        $dropoff = $heatmap->get_dropoff();
        if ($dropoff !== null) {
            $insights[] = get_string('report_heatmap_dropoff', 'mod_hndvideo', (object)[
                'start' => time_format::clock($dropoff['startms']),
                'end' => time_format::clock($dropoff['endms']),
                'count' => $dropoff['count'],
                'inprogress' => $dropoff['inprogress'],
            ]);
        }

        $hotspots = $heatmap->get_hotspots();
        if (empty($hotspots)) {
            $insights[] = get_string('report_heatmap_nohotspots', 'mod_hndvideo');
        } else {
            foreach ($hotspots as $hotspot) {
                $insights[] = get_string('report_heatmap_hotspot', 'mod_hndvideo', (object)[
                    'start' => time_format::clock($hotspot['startms']),
                    'end' => time_format::clock($hotspot['endms']),
                    'peak' => $hotspot['peak'],
                    'started' => $started,
                ]);
            }
        }

        $insighthtml = '';
        foreach ($insights as $sentence) {
            $insighthtml .= \html_writer::tag('p', s($sentence), ['class' => 'mb-1']);
        }
        echo \html_writer::div($insighthtml, 'hndvideo-heatmap-insights');
    }
}
echo \html_writer::end_tag('section');

if ($durationms > 0 && $started >= 1 && $heatmap !== null) {
    $chapterswithends = chapters::with_ends(chapters::parse($hndvideo->chapters ?? null), $durationms);
    if (!empty($chapterswithends)) {
        $counts = $heatmap->get_chapter_counts($chapterswithends);
        $chaptertable = new \core_table\output\html_table();
        $chaptertable->attributes['class'] = 'generaltable hndvideo-chapters-table';
        $chaptertable->head = [
            get_string('report_chapter_col_chapter', 'mod_hndvideo'),
            get_string('report_chapter_col_watchedinfull', 'mod_hndvideo'),
        ];
        $chaptertable->data = [];
        $countkey = ($started === 1) ? 'report_chapter_watched_one' : 'report_chapter_watched_many';
        foreach ($chapterswithends as $index => $chapter) {
            $chaptername = time_format::clock($chapter['startms']) . ' '
                . format_string($chapter['title'], true, ['context' => $context]);
            $counttext = get_string($countkey, 'mod_hndvideo', (object)[
                'count' => $counts[$index] ?? 0,
                'started' => $started,
            ]);
            $chaptertable->data[] = [$chaptername, s($counttext)];
        }
        echo \html_writer::start_tag('section', ['class' => 'hndvideo-report-chapters mb-4']);
        echo $OUTPUT->heading(get_string('report_chapters_heading', 'mod_hndvideo'), 3);
        echo \html_writer::table($chaptertable);
        echo \html_writer::end_tag('section');
    }
}

$statusoptions = [
    learner_report::STATUS_ALL => get_string('report_filter_all', 'mod_hndvideo'),
    learner_report::STATUS_NOTFINISHED => get_string('report_filter_notfinished', 'mod_hndvideo'),
    learner_report::STATUS_NOTSTARTED => get_string('report_filter_notstarted', 'mod_hndvideo'),
    learner_report::STATUS_INPROGRESS => get_string('report_filter_inprogress', 'mod_hndvideo'),
    learner_report::STATUS_FINISHED => get_string('report_filter_finished', 'mod_hndvideo'),
];

$formcontent = '';
$formcontent .= \html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $cm->id]);

$statusfield = \html_writer::label(
    get_string('report_col_status', 'mod_hndvideo'),
    'hndvideo-report-status',
    true,
    ['class' => 'hndvideo-report-filter-label']
);
$statusfield .= \html_writer::select($statusoptions, 'status', $status, false, [
    'id' => 'hndvideo-report-status',
    'class' => 'form-control',
]);
$formcontent .= \html_writer::div($statusfield, 'hndvideo-report-filter-field');

$searchfield = \html_writer::label(
    get_string('report_search_label', 'mod_hndvideo'),
    'hndvideo-report-search',
    true,
    ['class' => 'hndvideo-report-filter-label']
);
$searchfield .= \html_writer::empty_tag('input', [
    'type' => 'text',
    'id' => 'hndvideo-report-search',
    'name' => 'search',
    'value' => $search,
    'placeholder' => get_string('report_search_label', 'mod_hndvideo'),
    'class' => 'form-control',
]);
$formcontent .= \html_writer::div($searchfield, 'hndvideo-report-filter-field');

$submitbtn = \html_writer::tag('button', get_string('report_filter_apply', 'mod_hndvideo'), [
    'type' => 'submit',
    'class' => 'btn btn-primary',
]);
$formcontent .= \html_writer::div($submitbtn, 'hndvideo-report-filter-submit');

echo \html_writer::tag('form', $formcontent, [
    'method' => 'get',
    'action' => (new \moodle_url('/mod/hndvideo/report.php'))->out(false),
    'class' => 'hndvideo-report-filters mb-3',
]);

if (empty($filteredids)) {
    echo $OUTPUT->notification(
        get_string('report_nomatch', 'mod_hndvideo'),
        \core\output\notification::NOTIFY_INFO,
        false
    );
    echo $OUTPUT->footer();
    exit;
}

if ($canbulkmessaging) {
    $count = count($recipientids);
    $buttonlabel = ($status === learner_report::STATUS_NOTFINISHED)
        ? get_string('report_message_notfinished', 'mod_hndvideo', $count)
        : get_string('report_message_learners', 'mod_hndvideo', $count);

    $button = \html_writer::tag('button', s($buttonlabel), [
        'type' => 'button',
        'class' => 'btn btn-secondary mb-3',
        'data-action' => 'hndvideo-bulk-message',
        'data-userids' => implode(',', $recipientids),
    ]);
    echo \html_writer::div($button, 'hndvideo-report-bulk-actions');
}

$table->out(report_table::PAGE_SIZE, false);
echo $OUTPUT->footer();
