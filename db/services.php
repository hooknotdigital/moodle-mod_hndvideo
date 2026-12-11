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
 * External service definitions for mod_hndvideo.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_hndvideo_start_watching' => [
        'classname' => 'mod_hndvideo\external\start_watching',
        'methodname' => 'execute',
        'description' => 'Start or resume a video watching session and record the server start time.',
        'type' => 'write',
        'capabilities' => 'mod/hndvideo:view',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'mod_hndvideo_report_watched' => [
        'classname' => 'mod_hndvideo\external\report_watched',
        'methodname' => 'execute',
        'description' => 'Report watched video segments and current playback position.',
        'type' => 'write',
        'capabilities' => 'mod/hndvideo:view',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'mod_hndvideo_set_duration' => [
        'classname' => 'mod_hndvideo\external\set_duration',
        'methodname' => 'execute',
        'description' => 'Save or correct the stored duration for an external or linked video.',
        'type' => 'write',
        'capabilities' => 'moodle/course:manageactivities',
        'ajax' => true,
        'loginrequired' => true,
    ],
];
