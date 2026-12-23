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
 * AI SCORM Voiceover - coverage-verify AJAX proxy.
 *
 * FEAT-CV-COVERAGEVERIFY: called once, by the voiceover toolbar's own "Mark scan complete"
 * action, after a human has played an activity all the way through. Submits every screen and
 * cache key the toolbar accumulated during that walkthrough to the central
 * chirp-coverage/verify endpoint and stores the authoritative result, which report.php then
 * reads back. This file never decides on its own that a scan is complete -- scanComplete is
 * whatever the toolbar (and so, ultimately, the person doing the walkthrough) asserts.
 *
 * @package    local_chirpvoice
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../config.php');

use local_chirpvoice\coverage_verifier;
use local_chirpvoice\options;

require_login(null, false, null, false, true);

header('Content-Type: application/json; charset=utf-8');

/**
 * Send a JSON error response and stop.
 *
 * @param string $message
 * @param int $status
 * @return void
 */
function local_chirpvoice_verify_error(string $message, int $status = 200): void {
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $message]);
    exit;
}

$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    local_chirpvoice_verify_error(get_string('errorinvalidrequest', 'local_chirpvoice'), 400);
}

if (!confirm_sesskey(clean_param($input['sesskey'] ?? '', PARAM_ALPHANUM))) {
    local_chirpvoice_verify_error(get_string('errorsesskey', 'local_chirpvoice'), 403);
}

$courseid = clean_param($input['courseid'] ?? 0, PARAM_INT);
$cmid = clean_param($input['cmid'] ?? 0, PARAM_INT);
$voice = clean_param($input['voice'] ?? '', PARAM_ALPHA);
$language = clean_param($input['language'] ?? '', PARAM_ALPHANUMEXT);
$speakingrate = (float) clean_param($input['speakingRate'] ?? 1, PARAM_FLOAT);
$scancomplete = !empty($input['scanComplete']);

if ($cmid <= 0) {
    local_chirpvoice_verify_error(get_string('errorinvalidrequest', 'local_chirpvoice'), 400);
}

// Same permission this activity's narration itself requires -- a walkthrough that is allowed
// to spend credits synthesising the audio is allowed to confirm it is now fully covered.
$context = ($courseid > SITEID) ? context_course::instance($courseid, IGNORE_MISSING) : context_system::instance();
if (!$context || !has_capability('local/chirpvoice:use', $context)) {
    local_chirpvoice_verify_error(get_string('errornopermission', 'local_chirpvoice'), 403);
}

if (!in_array($voice, options::allowed_voices(), true) || !in_array($language, options::course_languages($courseid), true)) {
    local_chirpvoice_verify_error(get_string('errorlanguage', 'local_chirpvoice'));
}

$rawscreens = is_array($input['screens'] ?? null) ? $input['screens'] : [];
$screens = [];
foreach ($rawscreens as $screen) {
    if (!is_array($screen) || empty($screen['screenId'])) {
        continue;
    }
    $cachekeys = is_array($screen['cacheKeys'] ?? null) ? $screen['cacheKeys'] : [];
    $screens[] = [
        'screenId' => clean_param((string) $screen['screenId'], PARAM_TEXT),
        'cacheKeys' => array_values(array_map(
            static fn($key) => clean_param((string) $key, PARAM_ALPHANUMEXT),
            $cachekeys
        )),
    ];
}

if (empty($screens)) {
    local_chirpvoice_verify_error(get_string('errorinvalidrequest', 'local_chirpvoice'), 400);
}

\core\session\manager::write_close();

$result = coverage_verifier::verify($cmid, $courseid, $voice, $language, $speakingrate, $screens, $scancomplete);

echo json_encode([
    'ok' => $result->status !== coverage_verifier::STATUS_ERROR,
    'status' => $result->status,
    'missingKeys' => $result->missingkeys,
    'screenCount' => $result->screencount,
    'error' => $result->error,
]);
