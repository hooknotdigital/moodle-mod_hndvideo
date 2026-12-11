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
 * List of Video Progress instances in a course.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

$id = required_param('id', PARAM_INT);

$course = $DB->get_record('course', ['id' => $id], '*', MUST_EXIST);

require_course_login($course);
$PAGE->set_pagelayout('incourse');

$event = \mod_hndvideo\event\course_module_instance_list_viewed::create([
    'context' => \context_course::instance($course->id),
]);
$event->add_record_snapshot('course', $course);
$event->trigger();

$strplural = get_string('modulenameplural', 'mod_hndvideo');
$PAGE->set_url('/mod/hndvideo/index.php', ['id' => $id]);
$PAGE->set_title($course->shortname . ': ' . $strplural);
$PAGE->set_heading($course->fullname);
$PAGE->navbar->add($strplural);

echo $OUTPUT->header();
echo $OUTPUT->heading($strplural);

if (!$instances = get_all_instances_in_course('hndvideo', $course)) {
    notice(get_string('thereareno', 'moodle', $strplural), new \moodle_url('/course/view.php', ['id' => $course->id]));
}

$usesections = course_format_uses_sections($course->format);

$table = new html_table();
$table->attributes['class'] = 'generaltable mod_index';

if ($usesections) {
    $strsectionname = get_string('sectionname', 'format_' . $course->format);
    $table->head = [$strsectionname, get_string('name'), get_string('moduleintro')];
    $table->align = ['center', 'left', 'left'];
} else {
    $table->head = [get_string('lastmodified'), get_string('name'), get_string('moduleintro')];
    $table->align = ['left', 'left', 'left'];
}

$currentsection = '';
foreach ($instances as $hndvideo) {
    $cm = get_coursemodule_from_instance('hndvideo', $hndvideo->id);
    $link = html_writer::link(
        new \moodle_url('/mod/hndvideo/view.php', ['id' => $hndvideo->coursemodule]),
        format_string($hndvideo->name, true),
        $hndvideo->visible ? [] : ['class' => 'dimmed']
    );

    if ($usesections) {
        $printsection = '';
        if ($hndvideo->section !== $currentsection) {
            $printsection = get_section_name($course, $hndvideo->section);
            if ($currentsection !== '') {
                $table->data[] = 'hr';
            }
            $currentsection = $hndvideo->section;
        }
        $firstcol = $printsection;
    } else {
        $firstcol = html_writer::tag('span', userdate($hndvideo->timemodified), ['class' => 'smallinfo']);
    }

    $intro = format_module_intro('hndvideo', $hndvideo, $cm->id);
    $table->data[] = [$firstcol, $link, $intro];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
