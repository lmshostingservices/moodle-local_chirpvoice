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
        // segment charge to a per-character one, so the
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

    if ($oldversion < 2026122308) {
        // Version 1.2.7 (FEAT-CV-COVERAGEVERIFY): charge-once-reliable coverage. The central
        // chirp-tts response now returns an authoritative cacheKey, and a new
        // chirp-coverage/verify endpoint can confirm a whole activity's audio is durably
        // cached. Add the two new columns to local_chirpvoice_segments (left NULL on existing
        // rows -- never backfilled with a locally-recomputed hash, see install.xml comment)
        // and the new local_chirpvoice_coverage table that records real verification results.
        $dbman = $DB->get_manager();

        $table = new xmldb_table('local_chirpvoice_segments');

        $cachekeyfield = new xmldb_field('cachekey', XMLDB_TYPE_CHAR, '64', null, null, null, null, 'cached');
        if (!$dbman->field_exists($table, $cachekeyfield)) {
            $dbman->add_field($table, $cachekeyfield);
        }

        // NOTE 23 Dec 2026: this field was originally CHAR(255). Shrunk to CHAR(32) here
        // (rather than only in a later step) because a site that has not yet completed this
        // very step -- e.g. one that hit the PostgreSQL index-width failure below -- will
        // replay this block verbatim; sites that already completed it successfully with the
        // old CHAR(255) are fixed up by the dedicated step 2026122310 further down.
        $revisionfield = new xmldb_field('packagerevision', XMLDB_TYPE_CHAR, '32', null, null, null, null, 'cachekey');
        if (!$dbman->field_exists($table, $revisionfield)) {
            $dbman->add_field($table, $revisionfield);
        }

        $coveragetable = new xmldb_table('local_chirpvoice_coverage');
        if (!$dbman->table_exists($coveragetable)) {
            // NOTE 23 Dec 2026: packagerevision was originally CHAR(255) with DEFAULT ''. On
            // PostgreSQL the resulting cmid_scope unique index below (cmid + packagerevision +
            // voiceid + speakingrate) exceeded the database's maximum index width and made
            // this whole create_table() call -- and therefore the entire site upgrade -- fail
            // with a fatal coding_exception. Shrunk to CHAR(32) (ample for a stringified
            // mdl_scorm.revision) and the invalid empty-string NOT NULL default removed here,
            // not just in install.xml, because any site that has not yet got past this step
            // (including one that just failed on the bug this fixes) will run this exact block
            // again. A site that already has the table with the old definition is corrected by
            // step 2026122310 below.
            $coveragetable->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $coveragetable->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $coveragetable->add_field('packagerevision', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
            $coveragetable->add_field('voiceid', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
            $coveragetable->add_field('speakingrate', XMLDB_TYPE_NUMBER, '10, 2', null, XMLDB_NOTNULL, null, '1');
            $coveragetable->add_field('status', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'incomplete');
            $coveragetable->add_field('screencount', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $coveragetable->add_field('missingkeys', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $coveragetable->add_field('timeverified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $coveragetable->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');

            $coveragetable->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $coveragetable->add_index('cmid_scope', XMLDB_INDEX_UNIQUE, ['cmid', 'packagerevision', 'voiceid', 'speakingrate']);

            $dbman->create_table($coveragetable);
        }

        upgrade_plugin_savepoint(true, 2026122308, 'local', 'chirpvoice');
    }

    if ($oldversion < 2026122309) {
        // Version 1.2.8 (FEAT-CV-SEGMENTTRACKING): per-segment playback/charge tracking going
        // forward, approved 23 Dec 2026 -- existing rows are left exactly as they are (see
        // install.xml comments: voiceid/cachekey/packagerevision together are the eligibility
        // marker, never backfilled with a guessed value for pre-existing rows).
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_chirpvoice_segments');

        $voiceidfield = new xmldb_field('voiceid', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'packagerevision');
        if (!$dbman->field_exists($table, $voiceidfield)) {
            $dbman->add_field($table, $voiceidfield);
        }

        $speakingratefield = new xmldb_field(
            'speakingrate',
            XMLDB_TYPE_NUMBER,
            '10, 2',
            null,
            XMLDB_NOTNULL,
            null,
            '1',
            'voiceid'
        );
        if (!$dbman->field_exists($table, $speakingratefield)) {
            $dbman->add_field($table, $speakingratefield);
        }

        $playcountfield = new xmldb_field(
            'playcount',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'speakingrate'
        );
        if (!$dbman->field_exists($table, $playcountfield)) {
            $dbman->add_field($table, $playcountfield);
        }

        $creditschargedfield = new xmldb_field(
            'creditscharged',
            XMLDB_TYPE_NUMBER,
            '10, 2',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'playcount'
        );
        if (!$dbman->field_exists($table, $creditschargedfield)) {
            $dbman->add_field($table, $creditschargedfield);
        }

        $firstplayedatfield = new xmldb_field(
            'firstplayedat',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            null,
            null,
            null,
            'creditscharged'
        );
        if (!$dbman->field_exists($table, $firstplayedatfield)) {
            $dbman->add_field($table, $firstplayedatfield);
        }

        $lastplayedatfield = new xmldb_field(
            'lastplayedat',
            XMLDB_TYPE_INTEGER,
            '10',
            null,
            null,
            null,
            null,
            'firstplayedat'
        );
        if (!$dbman->field_exists($table, $lastplayedatfield)) {
            $dbman->add_field($table, $lastplayedatfield);
        }

        upgrade_plugin_savepoint(true, 2026122309, 'local', 'chirpvoice');
    }

    if ($oldversion < 2026122310) {
        // Version 1.2.8 (bugfix, 23 Dec 2026): a site that already completed step 2026122308
        // before this fix existed has packagerevision as CHAR(255) with an invalid empty-string
        // NOT NULL default on local_chirpvoice_coverage (and CHAR(255) with no default on
        // local_chirpvoice_segments) -- shrink/clean them up now, matching the corrected
        // install.xml and the corrected 2026122308 step above. See the comments there: on
        // PostgreSQL this oversized column made the coverage table's cmid_scope unique index
        // too wide for the database to create at all.
        $dbman = $DB->get_manager();

        $segmentstable = new xmldb_table('local_chirpvoice_segments');
        $segmentsrevisionfield = new xmldb_field('packagerevision', XMLDB_TYPE_CHAR, '32', null, null, null, null, 'cachekey');
        if ($dbman->table_exists($segmentstable) && $dbman->field_exists($segmentstable, $segmentsrevisionfield)) {
            $dbman->change_field_precision($segmentstable, $segmentsrevisionfield);
        }

        $coveragetable = new xmldb_table('local_chirpvoice_coverage');
        if ($dbman->table_exists($coveragetable)) {
            // Moodle refuses to alter a column that an index uses, so the unique index comes off first
            // and goes back on once the columns are right. Without this the whole site upgrade stopped here.
            $scopeindex = new xmldb_index(
                'cmid_scope',
                XMLDB_INDEX_UNIQUE,
                ['cmid', 'packagerevision', 'voiceid', 'speakingrate']
            );
            if ($dbman->index_exists($coveragetable, $scopeindex)) {
                $dbman->drop_index($coveragetable, $scopeindex);
            }

            $coveragerevisionfield = new xmldb_field('packagerevision', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL, null, null);
            if ($dbman->field_exists($coveragetable, $coveragerevisionfield)) {
                $dbman->change_field_precision($coveragetable, $coveragerevisionfield);
                $dbman->change_field_default($coveragetable, $coveragerevisionfield);
            }

            $coveragevoiceidfield = new xmldb_field('voiceid', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
            if ($dbman->field_exists($coveragetable, $coveragevoiceidfield)) {
                $dbman->change_field_default($coveragetable, $coveragevoiceidfield);
            }

            if (!$dbman->index_exists($coveragetable, $scopeindex)) {
                $dbman->add_index($coveragetable, $scopeindex);
            }
        }

        upgrade_plugin_savepoint(true, 2026122310, 'local', 'chirpvoice');
    }

    return true;
}
