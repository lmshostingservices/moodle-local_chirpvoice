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
 * AI SCORM Voiceover - historical report backfill (FEAT-CV-COVERAGEVERIFY).
 *
 * Maps this site's local_chirpvoice_segments rows to the central chirp-history/import
 * contract and, with --confirm, submits the eligible ones. Dry-run by default: run it once
 * without --confirm first and read the summary, because most installs will find that NONE of
 * their existing rows are eligible (see classes/history_importer.php for exactly why -- the
 * legacy schema never stored a server-authoritative cacheKey, so there is nothing honest to
 * import for rows recorded before this plugin version).
 *
 * @package    local_chirpvoice
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_chirpvoice\history_importer;

[$options, $unrecognised] = cli_get_params(
    ['confirm' => false, 'help' => false],
    ['h' => 'help']
);

if ($unrecognised) {
    $unrecognised = implode(PHP_EOL, $unrecognised);
    cli_error(get_string('cliunknowoption', 'core_admin', $unrecognised));
}

if ($options['help']) {
    echo "AI SCORM Voiceover - historical report backfill\n\n" .
        "Options:\n" .
        " --confirm    Actually submit eligible records to chirp-history/import.\n" .
        "              Without this flag, only a dry-run summary is printed and\n" .
        "              nothing is sent.\n" .
        " -h, --help   Print this help.\n\n" .
        "Example:\n" .
        " \$ sudo -u www-data php cli/import_history.php\n" .
        " \$ sudo -u www-data php cli/import_history.php --confirm\n";
    exit(0);
}

$plan = history_importer::plan();

cli_writeln('Found ' . (count($plan->eligible) + count($plan->ineligible)) . ' segment row(s) total.');
cli_writeln(count($plan->eligible) . ' eligible for historical import (have a server cacheKey on file).');
cli_writeln(count($plan->ineligible) . ' NOT eligible -- will not be imported:');

$reasons = [];
foreach ($plan->ineligible as $row) {
    $reasons[$row->reason] = ($reasons[$row->reason] ?? 0) + 1;
}
foreach ($reasons as $reason => $count) {
    cli_writeln('  - ' . $count . ' row(s): ' . $reason);
}

if (empty($plan->eligible)) {
    cli_writeln('');
    cli_writeln('Nothing to submit. This is expected for any install upgrading from before ' .
        'version 2026122308 -- every pre-existing row predates cacheKey/packagerevision ' .
        'tracking, so there is no historical data here that can be honestly mapped to the ' .
        'import contract\'s required exact fields. No fabricated values have been sent.');
    exit(0);
}

if (!$options['confirm']) {
    cli_writeln('');
    cli_writeln('Dry run only -- re-run with --confirm to actually submit the ' .
        count($plan->eligible) . ' eligible record(s) above.');
    exit(0);
}

$result = history_importer::submit($plan->eligible);

if (!$result->ok) {
    cli_error('Submission failed: ' . $result->error);
}

cli_writeln('');
cli_writeln('Submitted. Imported: ' . $result->imported . ', duplicate (already imported): ' . $result->duplicate);
if ($result->cacheEvidenceCounts) {
    cli_writeln('Cache evidence counts: ' . json_encode($result->cacheEvidenceCounts));
    if (!empty($result->cacheEvidenceCounts['report_only'])) {
        cli_writeln('');
        cli_writeln('Note: ' . $result->cacheEvidenceCounts['report_only'] . ' record(s) came back ' .
            'as report_only -- kept for history, but NOT treated as proof the audio is still ' .
            'cached, so they do not by themselves protect anything from a future charge.');
    }
}
exit(0);
