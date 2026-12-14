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

namespace mod_hndvideo\local;

/**
 * Watermark visibility, text and display configuration helper.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class watermark {
    /** @var array Allowed size setting values. */
    public const VALID_SIZES = ['small', 'medium', 'large'];

    /** @var array Allowed position setting values. */
    public const VALID_POSITIONS = ['moving', 'topleft', 'topright', 'bottomleft', 'bottomright', 'centre'];

    /** @var int Default watermark opacity percentage. */
    public const DEFAULT_OPACITY = 30;

    /** @var string Default watermark size. */
    public const DEFAULT_SIZE = 'medium';

    /** @var string Default watermark position. */
    public const DEFAULT_POSITION = 'moving';

    /** @var int Maximum character length of resolved watermark text. */
    public const MAX_TEXT_LENGTH = 100;

    /**
     * Return whether the watermark should be displayed for the current viewer in the activity context.
     *
     * @param \context_module $context Activity module context.
     * @return bool
     */
    public static function is_shown(\context_module $context): bool {
        global $USER;

        if (empty(get_config('mod_hndvideo', 'watermark'))) {
            return false;
        }
        if (!isloggedin() || isguestuser()) {
            return false;
        }

        // Check capability against the real person behind a "login as" session,
        // without the admin do-anything override so site administrators also see it.
        $realuser = \core\session\manager::is_loggedinas()
            ? \core\session\manager::get_realuser()
            : $USER;

        return !has_capability('mod/hndvideo:nowatermark', $context, $realuser, false);
    }

    /**
     * Resolve and normalise the watermark text for the current viewer.
     *
     * @return string
     */
    public static function text(): string {
        $mode = (string) get_config('mod_hndvideo', 'watermarktext');

        if ($mode === 'username') {
            $text = self::format_username();
        } else if ($mode === 'sitename') {
            $text = self::format_sitename();
        } else if ($mode === 'custom') {
            $custom = (string) get_config('mod_hndvideo', 'watermarkcustom');
            if (trim($custom) === '') {
                $text = self::format_fullname();
            } else {
                $text = strtr($custom, [
                    '{fullname}' => self::format_fullname(),
                    '{username}' => self::format_username(),
                    '{sitename}' => self::format_sitename(),
                ]);
            }
        } else {
            $text = self::format_fullname();
        }

        $text = strip_tags($text);
        $text = (string) preg_replace('/\s+/u', ' ', $text);
        $text = trim($text);

        return \core_text::substr($text, 0, self::MAX_TEXT_LENGTH);
    }

    /**
     * Return the uploaded watermark image stored file, or null if none is set.
     *
     * @return \stored_file|null
     */
    public static function get_image_file(): ?\stored_file {
        $fs = get_file_storage();
        $sysctx = \context_system::instance();
        $files = $fs->get_area_files(
            $sysctx->id,
            'mod_hndvideo',
            'watermarkimage',
            0,
            'id DESC',
            false
        );

        if (empty($files)) {
            return null;
        }

        return reset($files);
    }

    /**
     * Return the pluginfile URL for the uploaded watermark image, or null when none exists.
     *
     * @return \moodle_url|null
     */
    public static function image_url(): ?\moodle_url {
        $file = self::get_image_file();
        if (!$file) {
            return null;
        }

        return \moodle_url::make_pluginfile_url(
            \context_system::instance()->id,
            'mod_hndvideo',
            'watermarkimage',
            0,
            '/' . $file->get_timemodified() . '/',
            $file->get_filename()
        );
    }

    /**
     * Resolve a pluginfile request for the system-level watermarkimage file area.
     *
     * @param array $args Remaining path arguments passed to hndvideo_pluginfile.
     * @return \stored_file|null
     */
    public static function resolve_pluginfile(array $args): ?\stored_file {
        if (count($args) < 2) {
            return null;
        }

        $itemid = array_shift($args);
        if (!ctype_digit((string) $itemid) || (int) $itemid !== 0) {
            return null;
        }

        $filename = array_pop($args);
        if ($filename === null || $filename === '') {
            return null;
        }

        $fs = get_file_storage();
        $file = $fs->get_file(
            \context_system::instance()->id,
            'mod_hndvideo',
            'watermarkimage',
            0,
            '/',
            $filename
        );

        return $file ?: null;
    }

    /**
     * Build the player watermark configuration array, or null when not shown.
     *
     * @param \context_module $context Activity module context.
     * @return array|null
     */
    public static function config(\context_module $context): ?array {
        if (!self::is_shown($context)) {
            return null;
        }

        $opacityraw = get_config('mod_hndvideo', 'watermarkopacity');
        $opacitystr = is_scalar($opacityraw) ? trim((string) $opacityraw) : '';
        $opacitypct = self::DEFAULT_OPACITY;
        if ($opacitystr !== '' && ctype_digit($opacitystr)) {
            $parsed = (int) $opacitystr;
            if ($parsed >= 10 && $parsed <= 100) {
                $opacitypct = $parsed;
            }
        }

        $size = (string) get_config('mod_hndvideo', 'watermarksize');
        if (!in_array($size, self::VALID_SIZES, true)) {
            $size = self::DEFAULT_SIZE;
        }

        $position = (string) get_config('mod_hndvideo', 'watermarkposition');
        if (!in_array($position, self::VALID_POSITIONS, true)) {
            $position = self::DEFAULT_POSITION;
        }

        $imageurl = self::image_url();
        $image = $imageurl ? $imageurl->out(false) : '';

        return [
            'text' => ($image !== '') ? '' : self::text(),
            'image' => $image,
            'opacity' => round($opacitypct / 100, 2),
            'size' => $size,
            'position' => $position,
            'labels' => [
                'enter' => get_string('fullscreen', 'mod_hndvideo'),
                'exit' => get_string('exit_fullscreen', 'mod_hndvideo'),
            ],
        ];
    }

    /**
     * Format the viewer's full name, including the real user when logged in as someone else.
     *
     * @return string
     */
    private static function format_fullname(): string {
        global $USER;

        if (\core\session\manager::is_loggedinas()) {
            $realuser = \core\session\manager::get_realuser();
            return get_string('watermark_asuser', 'mod_hndvideo', (object) [
                'real' => fullname($realuser),
                'user' => fullname($USER),
            ]);
        }

        return fullname($USER);
    }

    /**
     * Format the viewer's username, including the real user when logged in as someone else.
     *
     * @return string
     */
    private static function format_username(): string {
        global $USER;

        if (\core\session\manager::is_loggedinas()) {
            $realuser = \core\session\manager::get_realuser();
            return get_string('watermark_asuser', 'mod_hndvideo', (object) [
                'real' => (string) $realuser->username,
                'user' => (string) $USER->username,
            ]);
        }

        return (string) $USER->username;
    }

    /**
     * Format the site full name as plain text suitable for textContent rendering.
     *
     * @return string
     */
    private static function format_sitename(): string {
        global $SITE;

        $formatted = format_string($SITE->fullname, true, ['context' => \context_system::instance()]);
        return html_entity_decode(strip_tags($formatted), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
