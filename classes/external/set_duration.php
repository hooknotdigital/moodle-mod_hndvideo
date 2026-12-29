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

namespace mod_hndvideo\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * External function to save or correct video duration detected in a teacher's browser.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class set_duration extends external_api {
    /** @var int Minimum accepted duration in milliseconds (1 second). */
    public const MIN_DURATION_MS = 1000;

    /** @var int Maximum accepted duration in milliseconds (24 hours). */
    public const MAX_DURATION_MS = 86400000;

    /** @var int Tolerance in milliseconds before a stored duration that is too short is corrected. */
    public const DIFF_TOLERANCE_MS = 1000;

    /**
     * Parameter definition for execute().
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module ID', VALUE_REQUIRED),
            'durationms' => new external_value(PARAM_INT, 'Video duration in milliseconds', VALUE_REQUIRED),
        ]);
    }

    /**
     * Store or correct durationms for a non-upload activity when called by an editing user.
     *
     * @param int $cmid Course module ID.
     * @param int $durationms Detected duration in milliseconds.
     * @return array Array containing changed flag and stored durationms.
     */
    public static function execute(int $cmid, int $durationms): array {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'durationms' => $durationms,
        ]);

        [$unusedcourse, $cm] = get_course_and_cm_from_cmid($params['cmid'], 'hndvideo');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);

        if (!isloggedin() || isguestuser()) {
            throw new \require_login_exception('Guests cannot update video duration.');
        }
        require_capability('moodle/course:manageactivities', $context);

        $newduration = (int)$params['durationms'];
        if ($newduration < self::MIN_DURATION_MS || $newduration > self::MAX_DURATION_MS) {
            throw new \invalid_parameter_exception('Duration must be between 1000 and 86400000 milliseconds.');
        }

        $hndvideo = $DB->get_record('hndvideo', ['id' => $cm->instance], '*', MUST_EXIST);
        if (($hndvideo->sourcetype ?? 'upload') === 'upload') {
            throw new \invalid_parameter_exception('Duration cannot be set from browser for uploaded videos.');
        }

        $stored = (int)$hndvideo->durationms;
        // Time past the real end can never be watched. A stored length that is too long by more than the gap
        // the watched ranges ignore would stop every learner at 99%.
        $changed = ($stored === 0)
            || ($newduration - $stored > self::DIFF_TOLERANCE_MS)
            || ($stored - $newduration > \mod_hndvideo\local\range_set::JOIN_GAP_MS);

        if ($changed) {
            $now = \core\di::get(\core\clock::class)->time();
            $DB->update_record('hndvideo', (object)[
                'id' => $hndvideo->id,
                'durationms' => $newduration,
                'timemodified' => $now,
            ]);
            $stored = $newduration;
            \mod_hndvideo\local\progress_manager::recalculate_totals((int)$hndvideo->id, $newduration);
            // The course page shows the length from the cached course information.
            \course_modinfo::purge_course_module_cache($cm->course, $cm->id);
            rebuild_course_cache($cm->course, false, true);
        }

        return [
            'changed' => $changed,
            'durationms' => $stored,
        ];
    }

    /**
     * Return definition for execute().
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'changed' => new external_value(PARAM_BOOL, 'Whether the stored duration was updated'),
            'durationms' => new external_value(PARAM_INT, 'Stored video duration in milliseconds'),
        ]);
    }
}
