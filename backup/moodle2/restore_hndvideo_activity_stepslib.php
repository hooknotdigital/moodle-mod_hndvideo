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
 * Structure step to restore one hndvideo activity.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_hndvideo_activity_structure_step extends restore_activity_structure_step {
    /**
     * Defines paths to be restored.
     *
     * @return array
     */
    protected function define_structure(): array {
        $paths = [];
        $userinfo = $this->get_setting_value('userinfo');

        $paths[] = new restore_path_element('hndvideo', '/activity/hndvideo');
        if ($userinfo) {
            $paths[] = new restore_path_element('hndvideo_progress', '/activity/hndvideo/progresses/progress');
        }

        return $this->prepare_activity_structure($paths);
    }

    /**
     * Process the restored hndvideo instance record.
     *
     * @param array|object $data Restored XML data.
     * @return void
     */
    protected function process_hndvideo($data): void {
        global $DB;

        $data = (object)$data;
        $data->course = $this->get_courseid();
        if (!isset($data->sourcetype)) {
            $data->sourcetype = 'upload';
        }
        if (!isset($data->sourceref)) {
            $data->sourceref = '';
        }
        if ($data->sourcetype !== 'upload') {
            // A backup is not trusted: keep the link only when it reads back as the same video.
            $link = \mod_hndvideo\local\source::canonical_url((string)$data->sourcetype, (string)$data->sourceref);
            $parsed = \mod_hndvideo\local\source::parse((string)$data->sourcetype, $link);
            if ($parsed === null || $parsed['ref'] !== $data->sourceref) {
                $data->sourcetype = 'upload';
                $data->sourceref = '';
                $data->durationms = 0;
            }
        }
        if (!isset($data->pausehidden)) {
            $data->pausehidden = 1;
        }
        if (!isset($data->completionminutes)) {
            $data->completionminutes = 0;
        }
        if (!isset($data->chapters)) {
            $data->chapters = null;
        }
        if (!isset($data->captionsdefault)) {
            $data->captionsdefault = 0;
        }

        $newitemid = $DB->insert_record('hndvideo', $data);
        $this->apply_activity_instance($newitemid);
    }

    /**
     * Process a restored hndvideo_progress record.
     *
     * @param array|object $data Restored XML data.
     * @return void
     */
    protected function process_hndvideo_progress($data): void {
        global $DB;

        $data = (object)$data;
        $data->hndvideoid = $this->get_new_parentid('hndvideo');
        $data->userid = $this->get_mappingid('user', $data->userid);

        if (empty($data->userid)) {
            return;
        }

        if (!isset($data->playcounts)) {
            $data->playcounts = null;
        }
        if (!isset($data->activems)) {
            $data->activems = 0;
        }
        if (!isset($data->lastpagetoken)) {
            $data->lastpagetoken = '';
        }
        if (!isset($data->lastbatchno)) {
            $data->lastbatchno = 0;
        }

        $DB->insert_record('hndvideo_progress', $data);
    }

    /**
     * Restore intro and video files after structure execution.
     *
     * @return void
     */
    protected function after_execute(): void {
        $this->add_related_files('mod_hndvideo', 'intro', null);
        $this->add_related_files('mod_hndvideo', 'video', null);
        $this->add_related_files('mod_hndvideo', 'captions', null);
    }
}
