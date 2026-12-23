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
 * AI SCORM Voiceover - upgrade steps.
 *
 * @package    local_chirpvoice
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the local_chirpvoice plugin.
 *
 * @param int $oldversion The version being upgraded from.
 * @return bool
 */
function xmldb_local_chirpvoice_upgrade($oldversion) {
    global $DB;

    if ($oldversion < 2026112403) {
        // Version 1.1.44: no database schema changes; capability context updated in db/access.php.
        upgrade_plugin_savepoint(true, 2026112403, 'local', 'chirpvoice');
    }

    if ($oldversion < 2026112404) {
        // Version 1.1.45: release number bump only, no database changes.
        upgrade_plugin_savepoint(true, 2026112404, 'local', 'chirpvoice');
    }

    if ($oldversion < 2026122300) {
        // Version 1.2.0: coverage report. New ledger table of every segment the plugin has
        // ever sent for narration, per SCORM activity, and whether it is cached yet.
        $dbman = $DB->get_manager();

        $table = new xmldb_table('local_chirpvoice_segments');

        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('seghash', XMLDB_TYPE_CHAR, '40', null, XMLDB_NOTNULL, null, null);
            $table->add_field('wordcount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('cached', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

            $table->add_index('cmid_seghash', XMLDB_INDEX_UNIQUE, ['cmid', 'seghash']);
            $table->add_index('courseid', XMLDB_INDEX_NOTUNIQUE, ['courseid']);

            $dbman->create_table($table);
        }

        upgrade_plugin_savepoint(true, 2026122300, 'local', 'chirpvoice');
    }

    if ($oldversion < 2026122301) {
        // Version 1.2.1: the central chirp-tts service moved from a flat 3-credits-per-
        // segment charge to a per-character one (3x Google's real Chirp 3 HD cost), so the
        // report now needs each segment's actual character count to quote real credits/cost.
        $dbman = $DB->get_manager();

        $table = new xmldb_table('local_chirpvoice_segments');
        $field = new xmldb_field('charcount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'wordcount');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);

            // Backfill existing rows with an estimate (6 characters per word, including the
            // space) -- exact character counts were not tracked before this version, so
            // pre-upgrade cached segments show an estimated credits/cost figure until that
            // paragraph is narrated again (which recomputes the real count exactly).
            $DB->execute(
                "UPDATE {local_chirpvoice_segments} SET charcount = wordcount * 6 WHERE wordcount > 0"
            );
        }

        upgrade_plugin_savepoint(true, 2026122301, 'local', 'chirpvoice');
    }

    return true;
}
