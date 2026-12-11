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

require_once($CFG->dirroot . '/mod/hndvideo/backup/moodle2/backup_hndvideo_activity_stepslib.php');

/**
 * Provides the steps to perform one complete backup of a mod_hndvideo instance.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_hndvideo_activity_task extends backup_activity_task {
    /**
     * No specific settings for this activity.
     *
     * @return void
     */
    protected function define_my_settings(): void {
    }

    /**
     * Defines a backup step to store the instance data in the hndvideo.xml file.
     *
     * @return void
     */
    protected function define_my_steps(): void {
        $this->add_step(new backup_hndvideo_activity_structure_step('hndvideo_structure', 'hndvideo.xml'));
    }

    /**
     * Encodes URLs to index.php and view.php scripts.
     *
     * @param string $content Content containing links to be encoded.
     * @return string Content with encoded URLs.
     */
    public static function encode_content_links($content): string {
        global $CFG;

        $base = preg_quote($CFG->wwwroot, '/');

        $search = "/(" . $base . "\/mod\/hndvideo\/index.php\?id\=)([0-9]+)/";
        $content = preg_replace($search, '$@HNDVIDEOINDEXBYID*$2@$', $content);

        $search = "/(" . $base . "\/mod\/hndvideo\/view.php\?id\=)([0-9]+)/";
        $content = preg_replace($search, '$@HNDVIDEOVIEWBYID*$2@$', $content);

        return $content;
    }
}
