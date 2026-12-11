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
 * Upgrade steps for mod_hndvideo.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Execute mod_hndvideo database upgrades.
 *
 * @param int $oldversion Version currently installed in the database.
 * @return bool
 */
function xmldb_hndvideo_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026121000) {
        $table = new xmldb_table('hndvideo');

        $field = new xmldb_field('pausehidden', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '1', 'resume');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field(
            'completionminutes',
            XMLDB_TYPE_INTEGER,
            '4',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'completionpercent'
        );
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $table = new xmldb_table('hndvideo_progress');

        $field = new xmldb_field('activems', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'percent');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('lastpagetoken', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null, 'timelastreport');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('lastbatchno', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'lastpagetoken');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026121000, 'hndvideo');
    }

    if ($oldversion < 2026121001) {
        $table = new xmldb_table('hndvideo');

        $field = new xmldb_field('sourcetype', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, 'upload', 'introformat');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('sourceref', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'sourcetype');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026121001, 'hndvideo');
    }

    if ($oldversion < 2026121201) {
        $table = new xmldb_table('hndvideo_progress');
        $field = new xmldb_field('playcounts', XMLDB_TYPE_TEXT, null, null, null, null, null, 'ranges');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026121201, 'hndvideo');
    }

    if ($oldversion < 2026121301) {
        $table = new xmldb_table('hndvideo');
        $field = new xmldb_field('chapters', XMLDB_TYPE_TEXT, null, null, null, null, null, 'durationms');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026121301, 'hndvideo');
    }

    if ($oldversion < 2026121401) {
        $table = new xmldb_table('hndvideo');
        $field = new xmldb_field('captionsdefault', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'chapters');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026121401, 'hndvideo');
    }

    return true;
}
