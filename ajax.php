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
 * AI SCORM Voiceover - AJAX proxy.
 *
 * Receives text-to-speech requests from the toolbar, checks the user may use the
 * voiceover in the course, and forwards them to the LMS Labs chirp-tts endpoint.
 *
 * @package    local_chirpvoice
 * @copyright  2026 AI Grader
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

use local_chirpvoice\options;

require_login(null, false, null, false, true);

header('Content-Type: application/json; charset=utf-8');

/**
 * Send a JSON error response and stop.
 *
 * @param string $message Error message shown to the user.
 * @param int $status HTTP status code.
 * @return void
 */
function local_chirpvoice_ajax_error(string $message, int $status = 200): void {
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $message]);
    exit;
}

// The toolbar posts a JSON body, so values are read from it and cleaned with clean_param().
$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    local_chirpvoice_ajax_error(get_string('errorinvalidrequest', 'local_chirpvoice'), 400);
}

if (!confirm_sesskey(clean_param($input['sesskey'] ?? '', PARAM_ALPHANUM))) {
    local_chirpvoice_ajax_error(get_string('errorsesskey', 'local_chirpvoice'), 403);
}

$text = trim(clean_param($input['text'] ?? '', PARAM_TEXT));
$voice = clean_param($input['voice'] ?? '', PARAM_ALPHA);
$language = clean_param($input['language'] ?? '', PARAM_ALPHANUMEXT);
$courseid = clean_param($input['courseid'] ?? 0, PARAM_INT);
$speakingrate = clean_param($input['speakingRate'] ?? 1, PARAM_FLOAT);
$speakingrate = max(0.25, min(2.0, (float) $speakingrate));

// The voiceover runs inside a course, so check the capability there.
$context = ($courseid > SITEID) ? context_course::instance($courseid, IGNORE_MISSING) : context_system::instance();
if (!$context || !has_capability('local/chirpvoice:use', $context)) {
    local_chirpvoice_ajax_error(get_string('errornopermission', 'local_chirpvoice'), 403);
}

if (core_text::strlen($text) < 2) {
    local_chirpvoice_ajax_error(get_string('errornotext', 'local_chirpvoice'));
}

$allowedvoices = options::allowed_voices();
if (!in_array($voice, $allowedvoices, true)) {
    // Fall back to the first allowed voice rather than blocking playback.
    $voice = $allowedvoices[0];
}

if (!in_array($language, options::course_languages($courseid), true)) {
    local_chirpvoice_ajax_error(get_string('errorlanguage', 'local_chirpvoice'));
}

[$siteid, $apikey] = options::credentials();
if ($siteid === '' || $apikey === '') {
    local_chirpvoice_ajax_error(get_string('errornotconfigured', 'local_chirpvoice'));
}

$apiserver = get_config('local_chirpvoice', 'apiserver') ?: 'https://lms-labs.com';
$apiurl = rtrim($apiserver, '/') . '/api/moodle/chirp-tts';

$postdata = json_encode([
    'siteId' => $siteid,
    'apiKey' => $apikey,
    'text' => core_text::substr($text, 0, 4500),
    'voice' => $voice,
    'language' => $language,
    'speakingRate' => $speakingrate,
]);

// Release the session lock before the slow external call.
\core\session\manager::write_close();

$curl = new curl();
$curl->setopt([
    'CURLOPT_TIMEOUT' => 30,
    'CURLOPT_HTTPHEADER' => ['Content-Type: application/json', 'Accept: application/json'],
]);
$response = $curl->post($apiurl, $postdata);

if ($curl->get_errno() || $response === false) {
    local_chirpvoice_ajax_error(get_string('errornetwork', 'local_chirpvoice'));
}

$data = json_decode($response, true);
if (!is_array($data)) {
    $httpcode = (int) ($curl->get_info()['http_code'] ?? 0);
    local_chirpvoice_ajax_error(get_string('errorbadresponse', 'local_chirpvoice', $httpcode));
}

// Pass the service response through (ok, audioContent, error, credits).
echo json_encode($data);
