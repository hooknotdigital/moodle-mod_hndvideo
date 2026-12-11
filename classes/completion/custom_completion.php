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

declare(strict_types=1);

namespace mod_hndvideo\completion;

use core_completion\activity_custom_completion;

/**
 * Custom activity completion rules for mod_hndvideo.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class custom_completion extends activity_custom_completion {
    /**
     * Fetch the completion state for a custom completion rule.
     *
     * @param string $rule The completion rule name.
     * @return int COMPLETION_COMPLETE or COMPLETION_INCOMPLETE.
     */
    public function get_state(string $rule): int {
        global $DB;

        $this->validate_rule($rule);

        $rulemap = [
            'completionpercent' => ['setting' => 'completionpercent', 'progress' => 'percent', 'multiplier' => 1],
            'completionminutes' => ['setting' => 'completionminutes', 'progress' => 'activems', 'multiplier' => 60000],
        ];
        $spec = $rulemap[$rule];
        $settingfield = $spec['setting'];
        $progressfield = $spec['progress'];

        $hndvideo = $DB->get_record(
            'hndvideo',
            ['id' => $this->cm->instance],
            "id, durationms, {$settingfield}",
            MUST_EXIST
        );
        if ((int)$hndvideo->durationms <= 0 || (int)$hndvideo->$settingfield <= 0) {
            return COMPLETION_INCOMPLETE;
        }

        $progress = $DB->get_record(
            'hndvideo_progress',
            ['hndvideoid' => $hndvideo->id, 'userid' => $this->userid],
            "id, {$progressfield}"
        );
        $required = (int)$hndvideo->$settingfield * $spec['multiplier'];
        if ($progress && (int)$progress->$progressfield >= $required) {
            return COMPLETION_COMPLETE;
        }

        return COMPLETION_INCOMPLETE;
    }

    /**
     * Fetch the list of custom completion rules defined by this module.
     *
     * @return array
     */
    public static function get_defined_custom_rules(): array {
        return ['completionpercent', 'completionminutes'];
    }

    /**
     * Return human-readable descriptions of the custom completion rules.
     *
     * @return array
     */
    public function get_custom_rule_descriptions(): array {
        $customdata = method_exists($this->cm, 'get_custom_data')
            ? $this->cm->get_custom_data()
            : ($this->cm->customdata ?? []);
        $percent = (int)($customdata['customcompletionrules']['completionpercent'] ?? 0);
        $minutes = (int)($customdata['customcompletionrules']['completionminutes'] ?? 0);

        return [
            'completionpercent' => get_string('completiondetail:percent', 'mod_hndvideo', $percent),
            'completionminutes' => get_string('completiondetail:minutes', 'mod_hndvideo', $minutes),
        ];
    }

    /**
     * Return the display sort order of all completion rules for this module.
     *
     * @return array
     */
    public function get_sort_order(): array {
        return [
            'completionview',
            'completionpercent',
            'completionminutes',
        ];
    }
}
