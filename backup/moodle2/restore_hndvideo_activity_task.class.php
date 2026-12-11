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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/hndvideo/backup/moodle2/restore_hndvideo_activity_stepslib.php');

/**
 * Restore task for mod_hndvideo.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_hndvideo_activity_task extends restore_activity_task {
    /**
     * Define specific settings for this activity.
     *
     * @return void
     */
    protected function define_my_settings(): void {
    }

    /**
     * Define restore steps for hndvideo.
     *
     * @return void
     */
    protected function define_my_steps(): void {
        $this->add_step(new restore_hndvideo_activity_structure_step('hndvideo_structure', 'hndvideo.xml'));
    }

    /**
     * Define contents in the activity that must be processed by the link decoder.
     *
     * @return array
     */
    public static function define_decode_contents(): array {
        $contents = [];
        $contents[] = new restore_decode_content('hndvideo', ['intro'], 'hndvideo');
        return $contents;
    }

    /**
     * Define the decoding rules for links belonging to the activity.
     *
     * @return array
     */
    public static function define_decode_rules(): array {
        $rules = [];
        $rules[] = new restore_decode_rule('HNDVIDEOVIEWBYID', '/mod/hndvideo/view.php?id=$1', 'course_module');
        $rules[] = new restore_decode_rule('HNDVIDEOINDEXBYID', '/mod/hndvideo/index.php?id=$1', 'course');
        return $rules;
    }

    /**
     * Define the restore log rules that will be applied by restore_logs_processor.
     *
     * @return array
     */
    public static function define_restore_log_rules(): array {
        $rules = [];
        $rules[] = new restore_log_rule('hndvideo', 'add', 'view.php?id={course_module}', '{hndvideo}');
        $rules[] = new restore_log_rule('hndvideo', 'update', 'view.php?id={course_module}', '{hndvideo}');
        $rules[] = new restore_log_rule('hndvideo', 'view', 'view.php?id={course_module}', '{hndvideo}');
        return $rules;
    }

    /**
     * Define the restore log rules for course-level logs.
     *
     * @return array
     */
    public static function define_restore_log_rules_for_course(): array {
        $rules = [];
        $rules[] = new restore_log_rule('hndvideo', 'view all', 'index.php?id={course}', null);
        return $rules;
    }
}
