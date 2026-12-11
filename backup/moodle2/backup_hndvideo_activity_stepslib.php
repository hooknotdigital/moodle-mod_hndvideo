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
 * Define the complete hndvideo structure for backup, with file and id annotations.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_hndvideo_activity_structure_step extends backup_activity_structure_step {
    /**
     * Defines the backup structure for hndvideo.
     *
     * @return backup_nested_element
     */
    protected function define_structure(): backup_nested_element {
        $userinfo = $this->get_setting_value('userinfo');

        $hndvideo = new backup_nested_element('hndvideo', ['id'], [
            'name',
            'intro',
            'introformat',
            'sourcetype',
            'sourceref',
            'noskip',
            'maxspeed',
            'resume',
            'pausehidden',
            'completionpercent',
            'completionminutes',
            'durationms',
            'chapters',
            'captionsdefault',
            'timecreated',
            'timemodified',
        ]);

        $progresses = new backup_nested_element('progresses');

        $progress = new backup_nested_element('progress', ['id'], [
            'userid',
            'ranges',
            'playcounts',
            'watchedms',
            'percent',
            'activems',
            'frontierms',
            'lastpositionms',
            'timelastreport',
            'lastpagetoken',
            'lastbatchno',
            'timecreated',
            'timemodified',
        ]);

        $hndvideo->add_child($progresses);
        $progresses->add_child($progress);

        $hndvideo->set_source_table('hndvideo', ['id' => backup::VAR_ACTIVITYID]);

        if ($userinfo) {
            $progress->set_source_table('hndvideo_progress', ['hndvideoid' => backup::VAR_PARENTID]);
        }

        $progress->annotate_ids('user', 'userid');

        $hndvideo->annotate_files('mod_hndvideo', 'intro', null);
        $hndvideo->annotate_files('mod_hndvideo', 'video', null);
        $hndvideo->annotate_files('mod_hndvideo', 'captions', null);

        return $this->prepare_activity_structure($hndvideo);
    }
}
