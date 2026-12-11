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
 * mod_hndvideo data generator class for automated tests.
 *
 * @package    mod_hndvideo
 * @category   test
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_hndvideo_generator extends testing_module_generator {
    /**
     * Create a Video Progress activity instance with an optional fixture video file.
     *
     * @param array|stdClass|null $record Instance data.
     * @param array|null $options Optional generator options (fixture, skipvideo, etc.).
     * @return stdClass Created hndvideo instance record.
     */
    public function create_instance($record = null, ?array $options = null): stdClass {
        global $CFG, $DB;

        $record = (object)(array)$record;
        $options = (array)$options;

        $defaults = [
            'sourcetype' => 'upload',
            'sourceref' => '',
            'noskip' => 1,
            'maxspeed' => 150,
            'resume' => 1,
            'pausehidden' => 1,
            'completionpercent' => 0,
            'completionminutes' => 0,
            'captionsdefault' => 0,
        ];
        foreach ($defaults as $key => $value) {
            if (!isset($record->$key)) {
                $record->$key = $value;
            }
        }
        if (isset($record->chapters) && is_string($record->chapters)) {
            $record->chapters = str_replace('\n', "\n", $record->chapters);
        }

        $fixturehint = null;
        if ($record->sourcetype === 'upload' && empty($options['skipvideo'])) {
            if (!empty($record->videofile) && is_string($record->videofile)) {
                $fixturehint = $record->videofile;
                unset($record->videofile);
            } else if (!empty($options['fixture'])) {
                $fixturehint = $options['fixture'];
            } else if (!isset($record->videofile)) {
                $fixturehint = 'sample-12s.mp4';
            }
        }

        $captionfixture = null;
        if (!empty($record->captionfile) && is_string($record->captionfile)) {
            $captionfixture = $record->captionfile;
            unset($record->captionfile);
        }

        $instance = parent::create_instance($record, $options);

        if ($fixturehint !== null) {
            $filepath = self::resolve_fixture_path($fixturehint, $CFG->dirroot);
            $context = \context_module::instance($instance->cmid);
            $fs = get_file_storage();
            $file = $fs->create_file_from_pathname([
                'contextid' => $context->id,
                'component' => 'mod_hndvideo',
                'filearea' => 'video',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => basename($filepath),
            ], $filepath);

            if (!isset($record->durationms)) {
                $durationms = \mod_hndvideo\local\duration_reader::from_stored_file($file);
                $instance->durationms = $durationms;
                $DB->set_field('hndvideo', 'durationms', $durationms, ['id' => $instance->id]);
            }
        }

        if ($captionfixture !== null) {
            $captionpath = self::resolve_fixture_path($captionfixture, $CFG->dirroot);
            $context = \context_module::instance($instance->cmid);
            $fs = get_file_storage();
            $fs->create_file_from_pathname([
                'contextid' => $context->id,
                'component' => 'mod_hndvideo',
                'filearea' => 'captions',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => basename($captionpath),
            ], $captionpath);
        }

        return $instance;
    }

    /**
     * Resolve a fixture name or relative path to an existing file on disk.
     *
     * @param string $hint Fixture filename or relative path.
     * @param string $dirroot Moodle dirroot path.
     * @return string
     */
    private static function resolve_fixture_path(string $hint, string $dirroot): string {
        if (file_exists($hint)) {
            return $hint;
        }
        $relative = $dirroot . '/' . ltrim($hint, '/');
        if (file_exists($relative)) {
            return $relative;
        }
        $infixtures = __DIR__ . '/../fixtures/' . basename($hint);
        if (file_exists($infixtures)) {
            return $infixtures;
        }
        throw new coding_exception('Fixture file not found: ' . $hint);
    }
}
