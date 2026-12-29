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

require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Activity settings form for mod_hndvideo.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_hndvideo_mod_form extends moodleform_mod {
    /**
     * Defines form elements for creating and editing a Video Progress activity.
     *
     * @return void
     */
    public function definition(): void {
        global $CFG, $COURSE, $PAGE;

        $mform = $this->_form;

        $mform->addElement('header', 'general', get_string('general', 'form'));

        $sourceoptions = [
            'upload' => get_string('sourcetype_upload', 'mod_hndvideo'),
            'youtube' => get_string('sourcetype_youtube', 'mod_hndvideo'),
            'vimeo' => get_string('sourcetype_vimeo', 'mod_hndvideo'),
            'url' => get_string('sourcetype_url', 'mod_hndvideo'),
        ];
        $mform->addElement('select', 'sourcetype', get_string('sourcetype', 'mod_hndvideo'), $sourceoptions);
        $mform->setDefault('sourcetype', 'upload');
        $mform->addHelpButton('sourcetype', 'sourcetype', 'mod_hndvideo');

        $mform->addElement('text', 'name', get_string('name'), ['size' => '64']);
        if (!empty($CFG->formatstringstriptags)) {
            $mform->setType('name', PARAM_TEXT);
        } else {
            $mform->setType('name', PARAM_CLEANHTML);
        }
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $this->standard_intro_elements();

        $filemanageroptions = [
            'subdirs' => 0,
            'maxbytes' => get_max_upload_file_size($CFG->maxbytes, $COURSE->maxbytes),
            'maxfiles' => 1,
            'accepted_types' => ['.mp4', '.webm'],
        ];
        $mform->addElement('filemanager', 'videofile', get_string('videofile', 'mod_hndvideo'), null, $filemanageroptions);
        $mform->addHelpButton('videofile', 'videofile', 'mod_hndvideo');
        $mform->hideIf('videofile', 'sourcetype', 'noteq', 'upload');

        $mform->addElement('text', 'sourcelink', get_string('sourcelink', 'mod_hndvideo'), ['size' => '64']);
        $mform->setType('sourcelink', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('sourcelink', 'sourcelink', 'mod_hndvideo');
        $mform->hideIf('sourcelink', 'sourcetype', 'eq', 'upload');

        $mform->addElement('text', 'length', get_string('length', 'mod_hndvideo'), ['size' => '12']);
        $mform->setType('length', PARAM_RAW_TRIMMED);
        $mform->addHelpButton('length', 'length', 'mod_hndvideo');
        $mform->hideIf('length', 'sourcetype', 'eq', 'upload');

        // The saved video and its length. After an error the form shows the link that was sent, not the saved one.
        $savedtype = (string)($this->current->sourcetype ?? '');
        $savedms = (int)($this->current->durationms ?? 0);
        $PAGE->requires->js_call_amd('mod_hndvideo/form_length', 'init', [
            $savedtype,
            \mod_hndvideo\local\source::canonical_url($savedtype, (string)($this->current->sourceref ?? '')),
            $savedms > 0 ? \mod_hndvideo\local\source::format_length($savedms) : '',
        ]);

        $mform->addElement('header', 'hndvideosettings', get_string('modulename', 'mod_hndvideo'));

        $mform->addElement('selectyesno', 'noskip', get_string('noskip', 'mod_hndvideo'));
        $mform->setDefault('noskip', 1);
        $mform->addHelpButton('noskip', 'noskip', 'mod_hndvideo');

        $speedoptions = [
            100 => get_string('speed100', 'mod_hndvideo'),
            125 => get_string('speed125', 'mod_hndvideo'),
            150 => get_string('speed150', 'mod_hndvideo'),
            200 => get_string('speed200', 'mod_hndvideo'),
        ];
        $mform->addElement('select', 'maxspeed', get_string('maxspeed', 'mod_hndvideo'), $speedoptions);
        $mform->setDefault('maxspeed', 150);
        $mform->addHelpButton('maxspeed', 'maxspeed', 'mod_hndvideo');

        $mform->addElement('selectyesno', 'resume', get_string('resume', 'mod_hndvideo'));
        $mform->setDefault('resume', 1);
        $mform->addHelpButton('resume', 'resume', 'mod_hndvideo');

        $mform->addElement('selectyesno', 'pausehidden', get_string('pausehidden', 'mod_hndvideo'));
        $mform->setDefault('pausehidden', 1);
        $mform->addHelpButton('pausehidden', 'pausehidden', 'mod_hndvideo');

        $mform->addElement('header', 'chaptersheader', get_string('chaptersandcaptions', 'mod_hndvideo'));
        $mform->setExpanded('chaptersheader', false);
        $mform->addElement('textarea', 'chapters', get_string('chapters', 'mod_hndvideo'), ['rows' => 6]);
        $mform->setType('chapters', PARAM_RAW);
        $mform->addHelpButton('chapters', 'chapters', 'mod_hndvideo');

        $captionoptions = [
            'subdirs' => 0,
            'maxbytes' => 1048576,
            'maxfiles' => 10,
            'accepted_types' => ['.vtt'],
        ];
        $mform->addElement('filemanager', 'captionfiles', get_string('captionfiles', 'mod_hndvideo'), null, $captionoptions);
        $mform->addHelpButton('captionfiles', 'captionfiles', 'mod_hndvideo');

        $mform->addElement('advcheckbox', 'captionsdefault', get_string('captionsdefault', 'mod_hndvideo'));
        $mform->setDefault('captionsdefault', 0);
        $mform->addHelpButton('captionsdefault', 'captionsdefault', 'mod_hndvideo');

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * Prepare draft file area and completion defaults when editing an activity.
     *
     * @param array $defaultvalues Default form values passed by reference.
     * @return void
     */
    public function data_preprocessing(&$defaultvalues): void {
        if ($this->current->instance) {
            $draftitemid = file_get_submitted_draft_itemid('videofile');
            file_prepare_draft_area(
                $draftitemid,
                $this->context->id,
                'mod_hndvideo',
                'video',
                0,
                ['subdirs' => 0, 'maxfiles' => 1]
            );
            $defaultvalues['videofile'] = $draftitemid;

            $captionsdraftitemid = file_get_submitted_draft_itemid('captionfiles');
            file_prepare_draft_area(
                $captionsdraftitemid,
                $this->context->id,
                'mod_hndvideo',
                'captions',
                0,
                ['subdirs' => 0, 'maxfiles' => 10, 'maxbytes' => 1048576]
            );
            $defaultvalues['captionfiles'] = $captionsdraftitemid;

            $sourcetype = $defaultvalues['sourcetype'] ?? 'upload';
            $sourceref = $defaultvalues['sourceref'] ?? '';
            if ($sourcetype !== 'upload') {
                $defaultvalues['sourcelink'] = \mod_hndvideo\local\source::canonical_url($sourcetype, $sourceref);
                $durationms = (int)($defaultvalues['durationms'] ?? 0);
                $defaultvalues['length'] = $durationms > 0
                    ? \mod_hndvideo\local\source::format_length($durationms)
                    : '';
            }
        }

        $suffix = $this->get_suffix();
        $enabledkey = 'completionpercentenabled' . $suffix;
        $percentkey = 'completionpercent' . $suffix;
        $defaultvalues[$enabledkey] = !empty($defaultvalues[$percentkey]) ? 1 : 0;
        if (empty($defaultvalues[$percentkey])) {
            $defaultvalues[$percentkey] = 80;
        }

        $minutesenabledkey = 'completionminutesenabled' . $suffix;
        $minuteskey = 'completionminutes' . $suffix;
        $defaultvalues[$minutesenabledkey] = !empty($defaultvalues[$minuteskey]) ? 1 : 0;
        if (empty($defaultvalues[$minuteskey])) {
            $defaultvalues[$minuteskey] = 5;
        }
    }

    /**
     * Add custom percentage and minutes completion rules to the module form.
     *
     * @return array List of added form group element names.
     */
    public function add_completion_rules(): array {
        $mform = $this->_form;
        $suffix = $this->get_suffix();
        $enabledkey = 'completionpercentenabled' . $suffix;
        $percentkey = 'completionpercent' . $suffix;
        $groupkey = 'completionpercentgroup' . $suffix;

        $group = [];
        $group[] = $mform->createElement(
            'checkbox',
            $enabledkey,
            '',
            get_string('completionpercent', 'mod_hndvideo')
        );
        $group[] = $mform->createElement(
            'text',
            $percentkey,
            '',
            ['size' => 3]
        );
        $group[] = $mform->createElement(
            'static',
            'completionpercentsymbol' . $suffix,
            '',
            get_string('percent_symbol', 'mod_hndvideo')
        );

        $mform->setType($percentkey, PARAM_RAW);
        $mform->addGroup($group, $groupkey, get_string('completionpercentlabel', 'mod_hndvideo'), [' '], false);
        $mform->addHelpButton($groupkey, 'completionpercent', 'mod_hndvideo');
        $mform->disabledIf($percentkey, $enabledkey, 'notchecked');

        $minutesenabledkey = 'completionminutesenabled' . $suffix;
        $minuteskey = 'completionminutes' . $suffix;
        $minutesgroupkey = 'completionminutesgroup' . $suffix;

        $minutesgroup = [];
        $minutesgroup[] = $mform->createElement(
            'checkbox',
            $minutesenabledkey,
            '',
            get_string('completionminutes', 'mod_hndvideo')
        );
        $minutesgroup[] = $mform->createElement(
            'text',
            $minuteskey,
            '',
            ['size' => 3]
        );
        $minutesgroup[] = $mform->createElement(
            'static',
            'completionminutesunit' . $suffix,
            '',
            get_string('completionminutes_unit', 'mod_hndvideo')
        );

        $mform->setType($minuteskey, PARAM_RAW);
        $mform->addGroup($minutesgroup, $minutesgroupkey, get_string('completionminuteslabel', 'mod_hndvideo'), [' '], false);
        $mform->addHelpButton($minutesgroupkey, 'completionminutes', 'mod_hndvideo');
        $mform->disabledIf($minuteskey, $minutesenabledkey, 'notchecked');

        return [$groupkey, $minutesgroupkey];
    }

    /**
     * Determine whether any custom completion rule is enabled in submitted data.
     *
     * @param array $data Submitted form data.
     * @return bool
     */
    public function completion_rule_enabled($data): bool {
        $suffix = $this->get_suffix();
        $percentenabled = !empty($data['completionpercentenabled' . $suffix])
            && (int)($data['completionpercent' . $suffix] ?? 0) > 0;
        $minutesenabled = !empty($data['completionminutesenabled' . $suffix])
            && (int)($data['completionminutes' . $suffix] ?? 0) > 0;

        return $percentenabled || $minutesenabled;
    }

    /**
     * Normalise custom completion values after validation.
     *
     * @param stdClass $data Form data object.
     * @return void
     */
    public function data_postprocessing($data): void {
        parent::data_postprocessing($data);

        $suffix = $this->get_suffix();
        $enabledkey = 'completionpercentenabled' . $suffix;
        $percentkey = 'completionpercent' . $suffix;
        $minutesenabledkey = 'completionminutesenabled' . $suffix;
        $minuteskey = 'completionminutes' . $suffix;

        if (!empty($data->completionunlocked)) {
            // On the Default activity completion page every field name ends with the suffix, this one too.
            $completion = $data->{'completion' . $suffix} ?? null;
            $autocompletion = !empty($completion) && ((int)$completion === COMPLETION_TRACKING_AUTOMATIC);
            if (empty($data->$enabledkey) || !$autocompletion) {
                $data->$percentkey = 0;
            } else {
                $data->$percentkey = (int)trim((string)$data->$percentkey);
            }
            if (empty($data->$minutesenabledkey) || !$autocompletion) {
                $data->$minuteskey = 0;
            } else {
                $data->$minuteskey = (int)trim((string)$data->$minuteskey);
            }
        }
    }

    /**
     * Validate uploaded video file, extension, duration, and completion rules.
     *
     * @param array $data Form data.
     * @param array $files Uploaded files array.
     * @return array Validation errors keyed by element name.
     */
    public function validation($data, $files): array {
        global $USER;

        $errors = parent::validation($data, $files);
        $sourcetype = (string)($data['sourcetype'] ?? 'upload');
        $durationms = 0;
        $hasvalidfile = false;

        if ($sourcetype === 'upload') {
            if ($this->_form->elementExists('videofile')) {
                $draftitemid = (int)($data['videofile'] ?? 0);
                $usercontext = \context_user::instance($USER->id);
                $fs = get_file_storage();
                $draftfiles = $draftitemid > 0
                    ? $fs->get_area_files($usercontext->id, 'user', 'draft', $draftitemid, 'id', false)
                    : [];

                if (empty($draftfiles)) {
                    $errors['videofile'] = get_string('videofile_required', 'mod_hndvideo');
                } else {
                    $file = reset($draftfiles);
                    $ext = strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
                    if (!in_array($ext, ['mp4', 'webm'], true)) {
                        $errors['videofile'] = get_string('videofile_invalidtype', 'mod_hndvideo');
                    } else {
                        $hasvalidfile = true;
                        $durationms = \mod_hndvideo\local\duration_reader::from_stored_file($file);
                    }
                }
            }
        } else {
            $sourcelink = trim((string)($data['sourcelink'] ?? ''));
            $parsed = \mod_hndvideo\local\source::parse($sourcetype, $sourcelink);
            if ($parsed === null) {
                $invalidkeys = [
                    'youtube' => 'sourcelink_invalid_youtube',
                    'vimeo' => 'sourcelink_invalid_vimeo',
                    'url' => 'sourcelink_invalid_url',
                ];
                $errorkey = $invalidkeys[$sourcetype] ?? 'sourcelink_invalid_url';
                $errors['sourcelink'] = get_string($errorkey, 'mod_hndvideo');
            }

            $rawlength = trim((string)($data['length'] ?? ''));
            if ($rawlength !== '') {
                $parsedlength = \mod_hndvideo\local\source::parse_length($rawlength);
                if ($parsedlength === null) {
                    $errors['length'] = get_string('length_invalid', 'mod_hndvideo');
                } else {
                    $durationms = $parsedlength;
                }
            }
        }

        $needsdurationcheck = ($sourcetype !== 'upload') || $hasvalidfile;
        // Only a link has a field to type the length in.
        $isupload = ($sourcetype === 'upload');

        $suffix = $this->get_suffix();
        $enabledkey = 'completionpercentenabled' . $suffix;
        $percentkey = 'completionpercent' . $suffix;
        $groupkey = 'completionpercentgroup' . $suffix;

        if (!empty($data[$enabledkey])) {
            $rawpercent = trim((string)($data[$percentkey] ?? ''));
            if (!preg_match('/^\d+$/', $rawpercent) || (int)$rawpercent < 1 || (int)$rawpercent > 100) {
                $errors[$groupkey] = get_string('completionpercent_invalid', 'mod_hndvideo');
            } else if ($needsdurationcheck && $durationms <= 0) {
                $errors[$groupkey] = get_string($isupload ? 'completionpercent_noduration' : 'length_needed', 'mod_hndvideo');
            }
        }

        $minutesenabledkey = 'completionminutesenabled' . $suffix;
        $minuteskey = 'completionminutes' . $suffix;
        $minutesgroupkey = 'completionminutesgroup' . $suffix;

        if (!empty($data[$minutesenabledkey])) {
            $rawminutes = trim((string)($data[$minuteskey] ?? ''));
            if (!preg_match('/^\d+$/', $rawminutes) || (int)$rawminutes < 1 || (int)$rawminutes > 600) {
                $errors[$minutesgroupkey] = get_string('completionminutes_invalid', 'mod_hndvideo');
            } else if ($needsdurationcheck && $durationms <= 0) {
                $errors[$minutesgroupkey] = get_string(
                    $isupload ? 'completionminutes_noduration' : 'length_needed',
                    'mod_hndvideo'
                );
            }
        }

        $chaptererrors = \mod_hndvideo\local\chapters::validate(
            isset($data['chapters']) ? (string)$data['chapters'] : null,
            $durationms
        );
        if (!empty($chaptererrors)) {
            $errors['chapters'] = implode('<br>', array_map('s', $chaptererrors));
        }

        if ($this->_form->elementExists('captionfiles')) {
            $captiondraftid = (int)($data['captionfiles'] ?? 0);
            if ($captiondraftid > 0) {
                $usercontext = \context_user::instance($USER->id);
                $fs = get_file_storage();
                $captionfiles = $fs->get_area_files(
                    $usercontext->id,
                    'user',
                    'draft',
                    $captiondraftid,
                    'filename ASC, id ASC',
                    false
                );
                $captionerrors = [];
                foreach ($captionfiles as $captionfile) {
                    $cues = \mod_hndvideo\local\captions::parse($captionfile->get_content());
                    $filename = $captionfile->get_filename();
                    if (empty($cues)) {
                        $captionerrors[] = s(get_string('caption_error_nocues', 'mod_hndvideo', $filename));
                    } else if (count($cues) > \mod_hndvideo\local\captions::MAX_CUES) {
                        $captionerrors[] = s(get_string('caption_error_toomany', 'mod_hndvideo', $filename));
                    }
                }
                if (!empty($captionerrors)) {
                    $errors['captionfiles'] = implode('<br>', $captionerrors);
                }
            }
        }

        return $errors;
    }
}
