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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/completionlib.php');
require_once($CFG->libdir . '/grouplib.php');

/**
 * Query builder for learner watching progress reports, summaries, downloads, and bulk messaging.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class learner_report {
    /** @var string Show all learners. */
    public const STATUS_ALL = 'all';

    /** @var string Show learners who have not finished (not started or in progress). */
    public const STATUS_NOTFINISHED = 'notfinished';

    /** @var string Show learners who have not started. */
    public const STATUS_NOTSTARTED = 'notstarted';

    /** @var string Show learners who are in progress. */
    public const STATUS_INPROGRESS = 'inprogress';

    /** @var string Show learners who have finished. */
    public const STATUS_FINISHED = 'finished';

    /** @var \stdClass Activity instance record. */
    private \stdClass $hndvideo;

    /** @var \cm_info Course module info. */
    private \cm_info $cm;

    /** @var \context_module Module context. */
    private \context_module $context;

    /** @var int Active group id, or 0 for all groups. */
    private int $groupid;

    /** @var string Active status filter. */
    private string $status;

    /** @var string Name search filter text. */
    private string $search;

    /** @var int Counter used to generate unique SQL aliases/parameter prefixes. */
    private static int $querycounter = 0;

    /**
     * Constructor.
     *
     * @param \stdClass $hndvideo Activity instance record.
     * @param \cm_info $cm Course module info.
     * @param \context_module $context Module context.
     * @param int $groupid Group id (0 for all).
     * @param string $status Status filter key.
     * @param string $search Name search text.
     */
    public function __construct(
        \stdClass $hndvideo,
        \cm_info $cm,
        \context_module $context,
        int $groupid = 0,
        string $status = self::STATUS_ALL,
        string $search = ''
    ) {
        $this->hndvideo = $hndvideo;
        $this->cm = $cm;
        $this->context = $context;
        $this->groupid = max(0, $groupid);
        $this->status = in_array($status, self::get_valid_statuses(), true) ? $status : self::STATUS_ALL;
        $this->search = trim($search);
    }

    /**
     * Return all valid status filter keys.
     *
     * @return array
     */
    public static function get_valid_statuses(): array {
        return [
            self::STATUS_ALL,
            self::STATUS_NOTFINISHED,
            self::STATUS_NOTSTARTED,
            self::STATUS_INPROGRESS,
            self::STATUS_FINISHED,
        ];
    }

    /**
     * Whether automatic completion with at least one Video Progress rule is active for this activity.
     *
     * @return bool
     */
    public function has_completion_rules(): bool {
        $completion = new \completion_info($this->cm->get_course());
        if ((int)$completion->is_enabled($this->cm) !== COMPLETION_TRACKING_AUTOMATIC) {
            return false;
        }
        return ((int)$this->hndvideo->completionpercent > 0 || (int)$this->hndvideo->completionminutes > 0);
    }

    /**
     * Return the user identity field names the current viewer is permitted to see.
     *
     * @return array
     */
    public function get_identity_fields(): array {
        return \core_user\fields::for_identity($this->context, false)
            ->get_required_fields([\core_user\fields::PURPOSE_IDENTITY]);
    }

    /**
     * Return SQL components (fields, from, where, params) for the report table.
     *
     * @return array Numerically indexed [fields, from, where, params].
     */
    public function get_sql(): array {
        $qp = self::next_query_prefix();

        $userfields = \core_user\fields::for_identity($this->context, false)
            ->with_userpic()
            ->with_name()
            ->get_sql('u', false, '', '', false);

        [$from, $where, $params] = $this->build_base_sql($qp);
        if ($userfields->joins !== '') {
            $from .= "\n" . $userfields->joins;
            $params = array_merge($params, $userfields->params);
        }

        [$filterwhere, $filterparams] = $this->build_filter_where($qp);
        if ($filterwhere !== '') {
            $where .= ' AND ' . $filterwhere;
            $params = array_merge($params, $filterparams);
        }

        [$statusselectsql, $statusselectparams] = $this->build_status_expression($qp . 'sel_');
        $params = array_merge($params, $statusselectparams);

        $fields = "{$userfields->selects},
                   hp.id AS progressid,
                   COALESCE(hp.watchedms, 0) AS watchedms,
                   COALESCE(hp.percent, 0) AS watchedpercent,
                   COALESCE(hp.activems, 0) AS timewatched,
                   COALESCE(hp.lastpositionms, 0) AS lastpositionms,
                   COALESCE(hp.timemodified, 0) AS lastactive,
                   {$statusselectsql} AS status";

        return [$fields, $from, $where, $params];
    }

    /**
     * Return SQL for the watching data of every learner in the group who has started, without their names.
     *
     * Status filter and name search are ignored.
     *
     * @return array Numerically indexed [sql, params].
     */
    public function get_watching_sql(): array {
        $qp = self::next_query_prefix();
        [$from, $where, $params] = $this->build_base_sql($qp);
        [$statussql, $statusparams] = $this->build_status_expression($qp . 'wat_');

        $sql = "SELECT u.id, hp.watchedms, hp.lastpositionms, hp.ranges, hp.playcounts, {$statussql} AS status
                  FROM {$from}
                 WHERE {$where} AND hp.watchedms > 0";

        return [$sql, array_merge($params, $statusparams)];
    }

    /**
     * Return summary counts and rounded average watched percentage for the current group only.
     *
     * Status filter and name search are ignored.
     *
     * @return array Keys: total, notstarted, inprogress, finished, averagepercent.
     */
    public function get_summary(): array {
        global $DB;

        $qp = self::next_query_prefix();
        [$from, $where, $params, $cannotmatch] = $this->build_base_sql($qp);

        if ($cannotmatch) {
            return [
                'total' => 0,
                'notstarted' => 0,
                'inprogress' => 0,
                'finished' => 0,
                'averagepercent' => 0,
            ];
        }

        [$statussql, $statusparams] = $this->build_status_expression($qp . 'sum_');
        $params = array_merge($params, $statusparams);

        $sql = "SELECT COUNT(1) AS total,
                       COALESCE(SUM(CASE WHEN lr.status = '" . self::STATUS_NOTSTARTED . "' THEN 1 ELSE 0 END), 0) AS notstarted,
                       COALESCE(SUM(CASE WHEN lr.status = '" . self::STATUS_INPROGRESS . "' THEN 1 ELSE 0 END), 0) AS inprogress,
                       COALESCE(SUM(CASE WHEN lr.status = '" . self::STATUS_FINISHED . "' THEN 1 ELSE 0 END), 0) AS finished,
                       COALESCE(SUM(lr.watchedpercent), 0) AS sumpercent
                  FROM (
                      SELECT {$statussql} AS status,
                             COALESCE(hp.percent, 0) AS watchedpercent
                        FROM {$from}
                       WHERE {$where}
                  ) lr";

        $record = $DB->get_record_sql($sql, $params);
        $total = $record ? (int)$record->total : 0;

        return [
            'total' => $total,
            'notstarted' => $record ? (int)$record->notstarted : 0,
            'inprogress' => $record ? (int)$record->inprogress : 0,
            'finished' => $record ? (int)$record->finished : 0,
            'averagepercent' => $total > 0 ? (int)round((int)$record->sumpercent / $total) : 0,
        ];
    }

    /**
     * Return user ids for every learner matching all active filters (across all pages).
     *
     * @return array List of integer user ids.
     */
    public function get_userids(): array {
        global $DB;

        $qp = self::next_query_prefix();
        [$from, $where, $params, $cannotmatch] = $this->build_base_sql($qp);
        if ($cannotmatch) {
            return [];
        }

        [$filterwhere, $filterparams] = $this->build_filter_where($qp);
        if ($filterwhere !== '') {
            $where .= ' AND ' . $filterwhere;
            $params = array_merge($params, $filterparams);
        }

        $sql = "SELECT u.id
                  FROM {$from}
                 WHERE {$where}
              ORDER BY u.lastname ASC, u.firstname ASC";

        $ids = $DB->get_fieldset_sql($sql, $params);
        return array_map('intval', $ids);
    }

    /**
     * Check whether a target user is an active learner visible to the actor in this activity.
     *
     * @param int $userid Target user id.
     * @param int $actorid Acting user id (defaults to current $USER).
     * @return bool
     */
    public function can_access_learner(int $userid, int $actorid = 0): bool {
        global $DB, $USER;

        if ($actorid <= 0) {
            $actorid = (int)$USER->id;
        }

        // Verify the target user is an active learner in this module regardless of the viewer's current group menu selection.
        $allgroupsreport = new self($this->hndvideo, $this->cm, $this->context, 0, self::STATUS_ALL, '');
        $qp = self::next_query_prefix();
        [$from, $where, $params, $cannotmatch] = $allgroupsreport->build_base_sql($qp);
        if ($cannotmatch) {
            return false;
        }

        $where .= " AND u.id = :{$qp}targetuserid";
        $params[$qp . 'targetuserid'] = $userid;

        if (!$DB->record_exists_sql("SELECT 1 FROM {$from} WHERE {$where}", $params)) {
            return false;
        }

        $groupmode = (int)groups_get_activity_groupmode($this->cm);
        if ($groupmode === SEPARATEGROUPS && !has_capability('moodle/site:accessallgroups', $this->context, $actorid)) {
            $actorgroups = groups_get_all_groups($this->cm->course, $actorid, $this->cm->groupingid, 'g.*', false, true);
            $targetgroups = groups_get_all_groups($this->cm->course, $userid, $this->cm->groupingid, 'g.*', false, true);
            return !empty(array_intersect_key($actorgroups, $targetgroups));
        }

        return true;
    }

    /**
     * Format human-readable summary sentences for the group summary counts.
     *
     * @param array $summary Summary array from get_summary().
     * @return array Keys: finished, breakdown (empty when everyone has finished), average.
     */
    public static function format_summary_sentences(array $summary): array {
        $total = (int)$summary['total'];
        $finished = (int)$summary['finished'];
        $inprogress = (int)$summary['inprogress'];
        $notstarted = (int)$summary['notstarted'];
        $averagepercent = (int)$summary['averagepercent'];

        $finishedparams = (object)[
            'finished' => $finished,
            'total' => $total,
        ];
        $finishedkey = ($total === 1) ? 'report_summary_finished_one' : 'report_summary_finished_many';

        $inprogressstr = ($inprogress === 1)
            ? get_string('report_summary_inprogress_one', 'mod_hndvideo', $inprogress)
            : get_string('report_summary_inprogress_many', 'mod_hndvideo', $inprogress);
        $notstartedstr = ($notstarted === 1)
            ? get_string('report_summary_notstarted_one', 'mod_hndvideo', $notstarted)
            : get_string('report_summary_notstarted_many', 'mod_hndvideo', $notstarted);

        // Leave out a part that is zero: "2 are in progress." rather than "2 are in progress and 0 have not started.".
        if ($inprogress > 0 && $notstarted > 0) {
            $breakdown = get_string('report_summary_breakdown', 'mod_hndvideo', (object)[
                'inprogress' => $inprogressstr,
                'notstarted' => $notstartedstr,
            ]);
        } else if ($inprogress > 0) {
            $breakdown = get_string('report_summary_breakdown_one', 'mod_hndvideo', $inprogressstr);
        } else if ($notstarted > 0) {
            $breakdown = get_string('report_summary_breakdown_one', 'mod_hndvideo', $notstartedstr);
        } else {
            $breakdown = '';
        }

        return [
            'finished' => get_string($finishedkey, 'mod_hndvideo', $finishedparams),
            'breakdown' => $breakdown,
            'average' => get_string('report_summary_average', 'mod_hndvideo', $averagepercent),
        ];
    }

    /**
     * Return a unique SQL prefix for one query invocation.
     *
     * @return string
     */
    private static function next_query_prefix(): string {
        self::$querycounter++;
        return 'lr' . self::$querycounter . '_';
    }

    /**
     * Build the base FROM, WHERE, and params shared across query methods.
     *
     * @param string $qp Unique prefix for aliases and parameter names.
     * @return array [from, where, params, cannotmatchanyrows].
     */
    private function build_base_sql(string $qp): array {
        $userprefix = $qp . 'eu_';
        $enrolledjoin = get_enrolled_with_capabilities_join(
            $this->context,
            $userprefix,
            'moodle/course:isincompletionreports',
            $this->groupid,
            true
        );

        $from = "{user} u
                 JOIN (SELECT DISTINCT {$userprefix}u.id
                         FROM {user} {$userprefix}u
                         {$enrolledjoin->joins}
                        WHERE {$enrolledjoin->wheres}) {$qp}eu ON {$qp}eu.id = u.id
            LEFT JOIN {hndvideo_progress} hp
                   ON hp.hndvideoid = :{$qp}hndvideoid AND hp.userid = u.id";

        $params = $enrolledjoin->params;
        $params[$qp . 'hndvideoid'] = $this->hndvideo->id;

        if ($this->has_completion_rules()) {
            $from .= "\n            LEFT JOIN {course_modules_completion} cmc
                   ON cmc.coursemoduleid = :{$qp}cmid AND cmc.userid = u.id";
            $params[$qp . 'cmid'] = $this->cm->id;
        }

        $where = $enrolledjoin->cannotmatchanyrows ? '1 = 0' : 'u.deleted = 0';

        return [$from, $where, $params, $enrolledjoin->cannotmatchanyrows];
    }

    /**
     * Build the SQL CASE expression calculating a learner's status.
     *
     * @param string $paramprefix Unique prefix for any bound parameters.
     * @return array [expression, params].
     */
    private function build_status_expression(string $paramprefix): array {
        if ($this->has_completion_rules()) {
            $p1 = $paramprefix . 'comp1';
            $p2 = $paramprefix . 'comp2';
            $expr = "CASE
                WHEN hp.id IS NULL OR hp.watchedms = 0 THEN '" . self::STATUS_NOTSTARTED . "'
                WHEN cmc.completionstate IN (:{$p1}, :{$p2}) THEN '" . self::STATUS_FINISHED . "'
                ELSE '" . self::STATUS_INPROGRESS . "'
            END";
            return [
                $expr,
                [
                    $p1 => COMPLETION_COMPLETE,
                    $p2 => COMPLETION_COMPLETE_PASS,
                ],
            ];
        }

        $expr = "CASE
            WHEN hp.id IS NULL OR hp.watchedms = 0 THEN '" . self::STATUS_NOTSTARTED . "'
            WHEN COALESCE(hp.percent, 0) >= 100 THEN '" . self::STATUS_FINISHED . "'
            ELSE '" . self::STATUS_INPROGRESS . "'
        END";

        return [$expr, []];
    }

    /**
     * Build WHERE fragments and params for status and name search filters.
     *
     * @param string $qp Unique prefix for parameter names.
     * @return array [where, params].
     */
    private function build_filter_where(string $qp): array {
        global $DB;

        $conditions = [];
        $params = [];

        if ($this->status !== self::STATUS_ALL) {
            [$statussql, $statusparams] = $this->build_status_expression($qp . 'flt_');
            $params = array_merge($params, $statusparams);

            if ($this->status === self::STATUS_NOTFINISHED) {
                $p1 = $qp . 'stnotstarted';
                $p2 = $qp . 'stinprogress';
                $conditions[] = "({$statussql}) IN (:{$p1}, :{$p2})";
                $params[$p1] = self::STATUS_NOTSTARTED;
                $params[$p2] = self::STATUS_INPROGRESS;
            } else {
                $p = $qp . 'stval';
                $conditions[] = "({$statussql}) = :{$p}";
                $params[$p] = $this->status;
            }
        }

        if ($this->search !== '') {
            $pattern = '%' . $DB->sql_like_escape($this->search) . '%';
            $fullnameexpr = $DB->sql_concat('u.firstname', "' '", 'u.lastname');
            $pfirst = $qp . 'searchfirst';
            $plast = $qp . 'searchlast';
            $pfull = $qp . 'searchfull';

            $firstlike = $DB->sql_like('u.firstname', ":{$pfirst}", false, false);
            $lastlike = $DB->sql_like('u.lastname', ":{$plast}", false, false);
            $fulllike = $DB->sql_like($fullnameexpr, ":{$pfull}", false, false);

            $conditions[] = "({$firstlike} OR {$lastlike} OR {$fulllike})";
            $params[$pfirst] = $pattern;
            $params[$plast] = $pattern;
            $params[$pfull] = $pattern;
        }

        return [implode(' AND ', $conditions), $params];
    }
}
