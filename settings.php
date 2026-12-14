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
 * Administration settings for mod_hndvideo.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_heading(
        'mod_hndvideo/watermark_heading',
        get_string('watermark_heading', 'mod_hndvideo'),
        ''
    ));

    $settings->add(new admin_setting_configcheckbox(
        'mod_hndvideo/watermark',
        get_string('watermark', 'mod_hndvideo'),
        get_string('watermark_desc', 'mod_hndvideo'),
        0
    ));

    $settings->add(new admin_setting_configstoredfile(
        'mod_hndvideo/watermarkimage',
        get_string('watermarkimage', 'mod_hndvideo'),
        get_string('watermarkimage_desc', 'mod_hndvideo'),
        'watermarkimage',
        0,
        ['maxfiles' => 1, 'accepted_types' => ['.png', '.jpg', '.jpeg', '.webp']]
    ));

    $textoptions = [
        'fullname' => get_string('watermarktext_fullname', 'mod_hndvideo'),
        'username' => get_string('watermarktext_username', 'mod_hndvideo'),
        'sitename' => get_string('watermarktext_sitename', 'mod_hndvideo'),
        'custom' => get_string('watermarktext_custom', 'mod_hndvideo'),
    ];
    $settings->add(new admin_setting_configselect(
        'mod_hndvideo/watermarktext',
        get_string('watermarktext', 'mod_hndvideo'),
        get_string('watermarktext_desc', 'mod_hndvideo'),
        'fullname',
        $textoptions
    ));

    $settings->add(new admin_setting_configtext(
        'mod_hndvideo/watermarkcustom',
        get_string('watermarkcustom', 'mod_hndvideo'),
        get_string('watermarkcustom_desc', 'mod_hndvideo'),
        '',
        PARAM_RAW,
        60
    ));
    $settings->hide_if('mod_hndvideo/watermarkcustom', 'mod_hndvideo/watermarktext', 'neq', 'custom');

    $opacityoptions = [];
    for ($pct = 10; $pct <= 100; $pct += 10) {
        $opacityoptions[$pct] = get_string('watermarkopacity_option', 'mod_hndvideo', $pct);
    }
    $settings->add(new admin_setting_configselect(
        'mod_hndvideo/watermarkopacity',
        get_string('watermarkopacity', 'mod_hndvideo'),
        get_string('watermarkopacity_desc', 'mod_hndvideo'),
        30,
        $opacityoptions
    ));

    $sizeoptions = [
        'small' => get_string('watermarksize_small', 'mod_hndvideo'),
        'medium' => get_string('watermarksize_medium', 'mod_hndvideo'),
        'large' => get_string('watermarksize_large', 'mod_hndvideo'),
    ];
    $settings->add(new admin_setting_configselect(
        'mod_hndvideo/watermarksize',
        get_string('watermarksize', 'mod_hndvideo'),
        get_string('watermarksize_desc', 'mod_hndvideo'),
        'medium',
        $sizeoptions
    ));

    $positionoptions = [
        'moving' => get_string('watermarkposition_moving', 'mod_hndvideo'),
        'topleft' => get_string('watermarkposition_topleft', 'mod_hndvideo'),
        'topright' => get_string('watermarkposition_topright', 'mod_hndvideo'),
        'bottomleft' => get_string('watermarkposition_bottomleft', 'mod_hndvideo'),
        'bottomright' => get_string('watermarkposition_bottomright', 'mod_hndvideo'),
        'centre' => get_string('watermarkposition_centre', 'mod_hndvideo'),
    ];
    $settings->add(new admin_setting_configselect(
        'mod_hndvideo/watermarkposition',
        get_string('watermarkposition', 'mod_hndvideo'),
        get_string('watermarkposition_desc', 'mod_hndvideo'),
        'moving',
        $positionoptions
    ));
}
