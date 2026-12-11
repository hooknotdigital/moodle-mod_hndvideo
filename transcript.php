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
 * Serves a plain-text transcript download for a Video Progress caption file.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');
require_once($CFG->libdir . '/filelib.php');

$id = required_param('id', PARAM_INT);
$filename = required_param('file', PARAM_FILE);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'hndvideo');
$hndvideo = $DB->get_record('hndvideo', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = \context_module::instance($cm->id);
require_capability('mod/hndvideo:view', $context);

$fs = get_file_storage();
$file = $fs->get_file($context->id, 'mod_hndvideo', 'captions', 0, '/', $filename);
if (!$file || $file->is_directory()) {
    throw new \moodle_exception('invalidparameter');
}

$cues = \mod_hndvideo\local\captions::parse($file->get_content());
$text = \mod_hndvideo\local\captions::to_text($cues);
$formattedname = format_string($hndvideo->name, true, ['context' => $context]);
$activityname = html_entity_decode(strip_tags($formattedname), ENT_QUOTES | ENT_HTML5, 'UTF-8');

send_file($text, clean_filename($activityname . ' transcript.txt'), 0, 0, true, true, 'text/plain');
