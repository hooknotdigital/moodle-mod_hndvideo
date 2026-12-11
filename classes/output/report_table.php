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
use mod_hndvideo\local\time_format;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/tablelib.php');

/**
 * Report table displaying learners and their video watching progress.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_table extends \core_table\sql_table {
    /** @var int Number of rows shown per page. */
    public const PAGE_SIZE = 50;

    /** @var \stdClass Course record. */
    private \stdClass $course;

    /** @var \cm_info Course module info. */
    private \cm_info $cm;

    /** @var \context_module Module context. */
    private \context_module $context;

    /** @var array Identity field names shown to the current viewer. */
    private array $identityfields;

    /** @var bool Whether the viewer can reset a learner's progress. */
    private bool $canreset;

    /** @var string Active status filter preserved in reset links. */
    private string $status;

    /** @var string Active search filter preserved in reset links. */
    private string $search;

    /**
     * Constructor.
     *
     * @param string $uniqueid Unique table identifier.
     * @param \stdClass $course Course record.
     * @param \cm_info $cm Course module info.
     * @param \stdClass $hndvideo Activity record.
     * @param \context_module $context Module context.
     * @param learner_report $report Query builder instance.
     * @param \moodle_url $baseurl Base page URL including active filters.
     * @param string $download Download format key (empty string when displaying HTML).
     * @param string $status Active status filter.
     * @param string $search Active name search filter.
     */
    public function __construct(
        string $uniqueid,
        \stdClass $course,
        \cm_info $cm,
        \stdClass $hndvideo,
        \context_module $context,
        learner_report $report,
        \moodle_url $baseurl,
        string $download = '',
        string $status = learner_report::STATUS_ALL,
        string $search = ''
    ) {
        parent::__construct($uniqueid);

        $this->course = $course;
        $this->cm = $cm;
        $this->context = $context;
        $this->identityfields = $report->get_identity_fields();
        $this->canreset = has_capability('mod/hndvideo:resetprogress', $context);
        $this->status = $status;
        $this->search = $search;

        $filename = clean_filename($hndvideo->name) . '-progress';
        $this->is_downloading($download, $filename, get_string('report', 'mod_hndvideo'));
        $this->show_download_buttons_at([TABLE_P_TOP]);

        $columns = ['fullname'];
        $headers = [get_string('report_col_learner', 'mod_hndvideo')];

        foreach ($this->identityfields as $field) {
            $columns[] = $field;
            $headers[] = \core_user\fields::get_display_name($field);
        }

        $columns[] = 'watchedpercent';
        $headers[] = get_string('report_col_watched', 'mod_hndvideo');

        $columns[] = 'timewatched';
        $headers[] = get_string('report_col_timewatched', 'mod_hndvideo');

        $columns[] = 'lastpositionms';
        $headers[] = get_string('report_col_stoppedat', 'mod_hndvideo');

        $columns[] = 'lastactive';
        $headers[] = get_string('report_col_lastactive', 'mod_hndvideo');

        $columns[] = 'status';
        $headers[] = get_string('report_col_status', 'mod_hndvideo');

        if (!$this->is_downloading() && $this->canreset) {
            $columns[] = 'actions';
            $headers[] = get_string('actions');
        }

        $this->define_columns($columns);
        $this->define_headers($headers);
        $this->define_baseurl($baseurl);
        $this->define_header_column('fullname');

        $this->sortable(true, 'lastname', SORT_ASC);
        $this->no_sorting('lastpositionms');
        if (!$this->is_downloading() && $this->canreset) {
            $this->no_sorting('actions');
        }
        $this->collapsible(false);
        $this->set_attribute('class', 'generaltable generalbox hndvideo-report-table');

        [$fields, $from, $where, $params] = $report->get_sql();
        $this->set_sql($fields, $from, $where, $params);
    }

    /**
     * Include first name as a tie-breaker after the default last name sort.
     *
     * @return array
     */
    public function get_sort_columns(): array {
        $sortcols = parent::get_sort_columns();
        if (!array_key_exists('firstname', $sortcols)) {
            $sortcols['firstname'] = SORT_ASC;
        }
        return $sortcols;
    }

    /**
     * Format the learner full name (with course profile link and user picture in HTML mode).
     *
     * @param \stdClass $row Table row.
     * @return string
     */
    public function col_fullname($row): string {
        global $OUTPUT;

        if ($this->is_downloading()) {
            return fullname($row, has_capability('moodle/site:viewfullnames', $this->context));
        }

        return $OUTPUT->render(\core_user::get_profile_picture($row, null, [
            'courseid' => $this->course->id,
            'includefullname' => true,
        ]));
    }

    /**
     * Format user identity fields cleanly for both HTML and plain downloads.
     *
     * @param string $column Column name.
     * @param \stdClass $row Table row.
     * @return string
     */
    public function other_cols($column, $row): string {
        if (!in_array($column, $this->identityfields, true)) {
            return '';
        }

        $value = (string)($row->$column ?? '');
        if (!$this->is_downloading() || $this->export_class_instance()->supports_html()) {
            return s($value);
        }
        return $value;
    }

    /**
     * Format the watched percentage column.
     *
     * @param \stdClass $row Table row.
     * @return string
     */
    public function col_watchedpercent(\stdClass $row): string {
        $percent = max(0, min(100, (int)$row->watchedpercent));

        if ($this->is_downloading()) {
            return (string)$percent;
        }

        $label = \html_writer::span($percent . '%', 'hndvideo-report-percent');
        $bar = \html_writer::div('', 'progress-bar', [
            'role' => 'progressbar',
            'style' => 'width: ' . $percent . '%;',
            'aria-valuenow' => (string)$percent,
            'aria-valuemin' => '0',
            'aria-valuemax' => '100',
        ]);
        $track = \html_writer::div($bar, 'progress hndvideo-report-progress');

        return \html_writer::div($label . $track, 'hndvideo-report-watched');
    }

    /**
     * Format active time watched.
     *
     * @param \stdClass $row Table row.
     * @return string
     */
    public function col_timewatched(\stdClass $row): string {
        $activems = max(0, (int)$row->timewatched);

        if ($this->is_downloading()) {
            return number_format($activems / 60000, 1, '.', '');
        }

        if ($activems === 0) {
            return get_string('report_time_minutes', 'mod_hndvideo', 0);
        }
        if ($activems < 60000) {
            return get_string('report_time_lessthan1min', 'mod_hndvideo');
        }

        $minutes = (int)floor($activems / 60000);
        return get_string('report_time_minutes', 'mod_hndvideo', $minutes);
    }

    /**
     * Format the stopped-at playback position as M:SS or H:MM:SS, or empty if unstarted/0.
     *
     * @param \stdClass $row Table row.
     * @return string
     */
    public function col_lastpositionms(\stdClass $row): string {
        if (empty($row->progressid) || (int)$row->lastpositionms <= 0) {
            return '';
        }

        return time_format::clock((int)$row->lastpositionms);
    }

    /**
     * Format the last active timestamp.
     *
     * @param \stdClass $row Table row.
     * @return string
     */
    public function col_lastactive(\stdClass $row): string {
        if (empty($row->progressid) || (int)$row->lastactive <= 0) {
            return $this->is_downloading() ? '' : get_string('never');
        }

        return userdate((int)$row->lastactive, get_string('strftimedatetimeshort', 'langconfig'));
    }

    /**
     * Format the completion/progress status badge.
     *
     * @param \stdClass $row Table row.
     * @return string
     */
    public function col_status(\stdClass $row): string {
        $status = (string)$row->status;
        $labels = [
            learner_report::STATUS_FINISHED => get_string('report_status_finished', 'mod_hndvideo'),
            learner_report::STATUS_INPROGRESS => get_string('report_status_inprogress', 'mod_hndvideo'),
            learner_report::STATUS_NOTSTARTED => get_string('report_status_notstarted', 'mod_hndvideo'),
        ];
        $label = $labels[$status] ?? $labels[learner_report::STATUS_NOTSTARTED];

        if ($this->is_downloading()) {
            return $label;
        }

        $badgeclasses = [
            learner_report::STATUS_FINISHED => 'badge bg-success text-white',
            learner_report::STATUS_INPROGRESS => 'badge bg-info text-white',
            learner_report::STATUS_NOTSTARTED => 'badge bg-secondary text-dark',
        ];
        $class = $badgeclasses[$status] ?? $badgeclasses[learner_report::STATUS_NOTSTARTED];

        return \html_writer::span($label, $class);
    }

    /**
     * Format the row actions column with a reset link when a progress row exists.
     *
     * @param \stdClass $row Table row.
     * @return string
     */
    public function col_actions(\stdClass $row): string {
        if ($this->is_downloading() || !$this->canreset || empty($row->progressid)) {
            return '';
        }

        $params = [
            'id' => $this->cm->id,
            'action' => 'reset',
            'userid' => $row->id,
        ];
        if ($this->status !== learner_report::STATUS_ALL) {
            $params['status'] = $this->status;
        }
        if ($this->search !== '') {
            $params['search'] = $this->search;
        }

        $url = new \moodle_url('/mod/hndvideo/report.php', $params);
        return \html_writer::link($url, get_string('reset'));
    }
}
