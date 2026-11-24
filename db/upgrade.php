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
    if ($oldversion < 2026112403) {
        // Version 1.1.44: no database schema changes; capability context updated in db/access.php.
        upgrade_plugin_savepoint(true, 2026112403, 'local', 'chirpvoice');
    }

    if ($oldversion < 2026112404) {
        // Version 1.1.45: release number bump only, no database changes.
        upgrade_plugin_savepoint(true, 2026112404, 'local', 'chirpvoice');
    }

    return true;
}
