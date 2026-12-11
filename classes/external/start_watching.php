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
use mod_hndvideo\local\progress_manager;

/**
 * External function to start or resume a video watching session.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class start_watching extends external_api {
    /**
     * Parameter definition for execute().
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module ID', VALUE_REQUIRED),
        ]);
    }

    /**
     * Create the progress record if needed and set timelastreport to the current clock time.
     *
     * @param int $cmid Course module ID.
     * @return array Array with timelastreport.
     */
    public static function execute(int $cmid): array {
        global $DB, $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
        ]);

        [$course, $cm] = get_course_and_cm_from_cmid($params['cmid'], 'hndvideo');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);

        if (!isloggedin() || isguestuser()) {
            throw new \require_login_exception('Guests cannot record video watching progress.');
        }
        require_capability('mod/hndvideo:view', $context);

        $hndvideo = $DB->get_record('hndvideo', ['id' => $cm->instance], '*', MUST_EXIST);
        $progress = progress_manager::start_watching($hndvideo, (int)$USER->id);

        return [
            'timelastreport' => (int)$progress->timelastreport,
        ];
    }

    /**
     * Return definition for execute().
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'timelastreport' => new external_value(PARAM_INT, 'Server timestamp recorded for session start'),
        ]);
    }
}
