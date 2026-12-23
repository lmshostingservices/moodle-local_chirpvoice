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

namespace local_chirpvoice;

/**
 * FEAT-CV-COVERAGEVERIFY / FEAT-CV-SEGMENTTRACKING: maps local_chirpvoice_segments rows to
 * the central chirp-history/import payload.
 *
 * IMPORTANT, and the whole reason this class is careful rather than simple: the legacy
 * local_chirpvoice_segments schema (every row recorded before version 1.2.7) never stored a
 * per-segment cacheKey or packageRevision, and before 1.2.8 it never stored voiceId, speaking
 * rate, playCount, or exact creditsCharged either -- only cmid, courseid, a local SHA-1
 * seghash, wordcount, charcount, and a cached flag. The report has always RECOMPUTED a
 * "creditsused" figure live, from charcount and TODAY's pricing constants -- never the real
 * historical charge (which may have been billed under an earlier flat-rate pricing model;
 * this plugin's own CHANGELOG shows pricing changed at least twice). The server handover and
 * the chirp-history/import contract are both explicit: playCount and creditsCharged are
 * REQUIRED on every record, exactly as the service itself reported them -- never inferred
 * from current tariffs or today's cache contents. Those real historical values do not exist
 * in this plugin's database for any row recorded before cachekey/packagerevision/voiceid
 * started being stored together (1.2.8+), so this class never fabricates them -- it reports
 * such rows as NOT ELIGIBLE, left exactly as they are, rather than guessing.
 *
 * @package    local_chirpvoice
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class history_importer {
    /**
     * Every segment row on the site, split into eligible (can be honestly mapped to an
     * import record) and ineligible (missing data this plugin never tracked, and reason why).
     *
     * @return \stdClass {eligible: array, ineligible: array}
     */
    public static function plan(): \stdClass {
        global $DB;

        $rows = $DB->get_records('local_chirpvoice_segments');
        $eligible = [];
        $ineligible = [];

        foreach ($rows as $row) {
            $record = self::map_row($row);
            if ($record === null) {
                $ineligible[] = (object) [
                    'id' => $row->id,
                    'cmid' => $row->cmid,
                    'reason' => empty($row->cachekey)
                        ? 'no server-authoritative cacheKey on file (recorded before plugin ' .
                          'version 1.2.7, or the chirp-tts response carried none) -- this ' .
                          'plugin never retained the original text, and the old local seghash ' .
                          'is a SHA-1 of a different formula to the server\'s SHA-256 ' .
                          'cacheKey, so it cannot be recomputed or safely guessed'
                        : (empty($row->packagerevision)
                            ? 'missing packagerevision (recorded before plugin version 1.2.7)'
                            : 'missing voiceId/playCount/creditsCharged tracking (recorded ' .
                              'before plugin version 1.2.8, which added per-segment ' .
                              'playback/charge tracking) -- chirp-history/import requires ' .
                              'playCount and creditsCharged on every record, and this plugin ' .
                              'never tracked either value for rows recorded before that ' .
                              'version, so they cannot be supplied honestly'),
                ];
                continue;
            }
            $eligible[] = $record;
        }

        return (object) ['eligible' => $eligible, 'ineligible' => $ineligible];
    }

    /**
     * Maps one row to an import record, or null if it is missing data this class refuses to
     * invent. Eligible only once cachekey, packagerevision AND voiceid are all present --
     * together they mark a row recorded under 1.2.8+'s full per-segment tracking, so its
     * playcount/creditscharged are real tracked totals, not silently-zero schema defaults
     * left over from before that tracking existed.
     *
     * @param \stdClass $row
     * @return array|null
     */
    protected static function map_row(\stdClass $row): ?array {
        if (empty($row->cachekey) || empty($row->packagerevision) || empty($row->voiceid)) {
            return null;
        }

        // The voiceId is stored combined, e.g. "en-AU-Chirp3-HD-Aoede" -- language is the part
        // before "-Chirp3-HD-", same convention used throughout this plugin (ajax.php,
        // coverage_verifier.php).
        $language = strpos($row->voiceid, '-Chirp3-HD-') !== false
            ? strstr($row->voiceid, '-Chirp3-HD-', true)
            : null;

        $record = [
            // Required by chirp-history/import.
            'sourceRecordId' => 'local_chirpvoice_segments:' . $row->id,
            'sourceUpdatedAt' => gmdate('Y-m-d\TH:i:s.v\Z', (int) $row->timemodified),
            'cacheKey' => $row->cachekey,
            'playCount' => (int) $row->playcount,
            'creditsCharged' => (float) $row->creditscharged,
            // The audioStatus is "present" only once a confirmed successful response has been
            // seen for this segment (cached=1) -- "unknown" otherwise, never a guessed "missing".
            // The server's own import logic treats this as a starting signal it still verifies
            // independently (a report row alone never mints a free entitlement), so there is
            // no risk in reporting "present" from this plugin's own last-confirmed status.
            'audioStatus' => !empty($row->cached) ? 'present' : 'unknown',
            // Optional, but known exactly -- included rather than left out.
            'courseId' => (int) $row->courseid,
            'courseModuleId' => (int) $row->cmid,
            'packageRevision' => $row->packagerevision,
            'voiceId' => $row->voiceid,
            'speakingRate' => (float) $row->speakingrate,
            'textLength' => (int) $row->charcount,
        ];
        if ($language !== null && $language !== '') {
            $record['language'] = $language;
        }
        if (!empty($row->firstplayedat)) {
            $record['firstPlayedAt'] = gmdate('Y-m-d\TH:i:s.v\Z', (int) $row->firstplayedat);
        }
        if (!empty($row->lastplayedat)) {
            $record['lastPlayedAt'] = gmdate('Y-m-d\TH:i:s.v\Z', (int) $row->lastplayedat);
        }
        return $record;
    }

    /**
     * Submits a batch of already-mapped eligible records to chirp-history/import.
     *
     * @param array $records
     * @return \stdClass {ok, imported, duplicate, cacheEvidenceCounts, error}
     */
    public static function submit(array $records): \stdClass {
        [$siteid, $apikey] = options::credentials();
        $result = (object) [
            'ok' => false, 'imported' => 0, 'duplicate' => 0, 'cacheEvidenceCounts' => null, 'error' => '',
        ];

        if ($siteid === '' || $apikey === '') {
            $result->error = get_string('errornotconfigured', 'local_chirpvoice');
            return $result;
        }
        if (empty($records)) {
            $result->ok = true;
            return $result;
        }

        $apiserver = get_config('local_chirpvoice', 'apiserver') ?: 'https://lms-labs.com';
        $apiurl = rtrim($apiserver, '/') . '/api/moodle/chirp-history/import';

        $postdata = json_encode([
            'siteId' => $siteid,
            'apiKey' => $apikey,
            'records' => $records,
        ]);

        $curl = new \curl();
        $curl->setopt([
            'CURLOPT_TIMEOUT' => 60,
            'CURLOPT_HTTPHEADER' => ['Content-Type: application/json', 'Accept: application/json'],
        ]);
        $response = $curl->post($apiurl, $postdata);

        if ($curl->get_errno() || $response === false) {
            $result->error = get_string('errornetwork', 'local_chirpvoice');
            return $result;
        }

        $data = json_decode($response, true);
        if (!is_array($data)) {
            $result->error = 'Unexpected response from chirp-history/import';
            return $result;
        }

        $result->ok = true;
        $result->imported = (int) ($data['imported'] ?? 0);
        $result->duplicate = (int) ($data['duplicate'] ?? 0);
        $result->cacheEvidenceCounts = $data['cacheEvidenceCounts'] ?? null;
        return $result;
    }
}
