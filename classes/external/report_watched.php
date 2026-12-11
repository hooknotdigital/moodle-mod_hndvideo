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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_hndvideo\local\progress_manager;

/**
 * External function to report watched video segments and playback position.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_watched extends external_api {
    /**
     * Parameter definition for execute().
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module ID', VALUE_REQUIRED),
            'segments' => new external_multiple_structure(
                new external_single_structure([
                    'startms' => new external_value(PARAM_INT, 'Segment start in milliseconds'),
                    'endms' => new external_value(PARAM_INT, 'Segment end in milliseconds'),
                    'rate' => new external_value(PARAM_INT, 'Playback rate percentage (100 = 1x)'),
                ]),
                'Watched segments to validate (maximum 20 per call)',
                VALUE_REQUIRED
            ),
            'positionms' => new external_value(PARAM_INT, 'Current playback position in milliseconds', VALUE_DEFAULT, 0),
            'pagetoken' => new external_value(PARAM_ALPHANUM, 'Per-page token for duplicate batch detection', VALUE_DEFAULT, ''),
            'batchno' => new external_value(PARAM_INT, 'Sequential batch number within the page', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Validate and store watched video segments for the logged-in user.
     *
     * @param int $cmid Course module ID.
     * @param array $segments List of segment arrays (startms, endms, rate).
     * @param int $positionms Current playback position in milliseconds.
     * @param string $pagetoken Per-page token for duplicate batch detection.
     * @param int $batchno Sequential batch number within the page.
     * @return array Validation results and updated progress totals.
     */
    public static function execute(
        int $cmid,
        array $segments,
        int $positionms = 0,
        string $pagetoken = '',
        int $batchno = 0
    ): array {
        global $DB, $USER;

        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'segments' => $segments,
            'positionms' => $positionms,
            'pagetoken' => $pagetoken,
            'batchno' => $batchno,
        ]);

        if (count($params['segments']) > progress_manager::MAX_SEGMENTS) {
            throw new \invalid_parameter_exception('Maximum ' . progress_manager::MAX_SEGMENTS . ' segments allowed.');
        }

        [$course, $cm] = get_course_and_cm_from_cmid($params['cmid'], 'hndvideo');
        $context = \context_module::instance($cm->id);
        self::validate_context($context);

        if (!isloggedin() || isguestuser()) {
            throw new \require_login_exception('Guests cannot record video watching progress.');
        }
        require_capability('mod/hndvideo:view', $context);

        $hndvideo = $DB->get_record('hndvideo', ['id' => $cm->instance], '*', MUST_EXIST);
        $summary = progress_manager::report_watched(
            $hndvideo,
            $cm,
            $course,
            (int)$USER->id,
            $params['segments'],
            $params['positionms'],
            $params['pagetoken'],
            $params['batchno']
        );

        $formattedranges = [];
        foreach ($summary['ranges'] as [$startms, $endms]) {
            $formattedranges[] = [
                'startms' => $startms,
                'endms' => $endms,
            ];
        }

        return [
            'results' => $summary['results'],
            'ranges' => $formattedranges,
            'watchedms' => $summary['watchedms'],
            'percent' => $summary['percent'],
            'activems' => $summary['activems'],
            'frontierms' => $summary['frontierms'],
            'complete' => $summary['complete'],
        ];
    }

    /**
     * Return definition for execute().
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'results' => new external_multiple_structure(
                new external_single_structure([
                    'accepted' => new external_value(PARAM_BOOL, 'Whether the segment was accepted'),
                    'reason' => new external_value(PARAM_ALPHANUMEXT, 'Refusal reason code when not accepted'),
                ]),
                'Per-segment validation results'
            ),
            'ranges' => new external_multiple_structure(
                new external_single_structure([
                    'startms' => new external_value(PARAM_INT, 'Merged range start in milliseconds'),
                    'endms' => new external_value(PARAM_INT, 'Merged range end in milliseconds'),
                ]),
                'All merged watched ranges'
            ),
            'watchedms' => new external_value(PARAM_INT, 'Total unique watched milliseconds'),
            'percent' => new external_value(PARAM_INT, 'Percentage of video watched (0..100)'),
            'activems' => new external_value(PARAM_INT, 'Total active watching time in milliseconds'),
            'frontierms' => new external_value(PARAM_INT, 'Furthest continuous watched position from start in ms'),
            'complete' => new external_value(PARAM_BOOL, 'Whether completion criteria are satisfied'),
        ]);
    }
}
