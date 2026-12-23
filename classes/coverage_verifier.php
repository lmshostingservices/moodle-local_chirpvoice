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
 * FEAT-CV-COVERAGEVERIFY: submits a complete activity scan (screen IDs + their exact cache
 * keys) to the central chirp-coverage/verify endpoint, and records the authoritative result.
 *
 * This is the piece that actually answers the question the old coverage() report could not:
 * not "has this plugin ever seen every segment locally", but "does the central service have
 * readable, persistent audio sitting in storage for every one of them, right now". The
 * server, not this plugin, is the source of truth for whether audio still exists.
 *
 * @package    local_chirpvoice
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class coverage_verifier {
    /** @var string Stored when the central call could not be completed at all (network/bad response). */
    const STATUS_ERROR = 'error';

    /** @var string Stored when scanComplete was true and every cache key had a readable object. */
    const STATUS_VERIFIED = 'verified';

    /** @var string Stored for a partial/failed scan, or a complete scan with missing audio. */
    const STATUS_INCOMPLETE = 'incomplete';

    /** @var int Server-enforced caps (confirmed via the LMS Labs server team, 23 Dec 2026):
     * at most this many screens, this many cache keys per screen, and this many cache keys
     * total may be submitted in one chirp-coverage/verify call. */
    const MAX_SCREENS = 2000;
    /** @var int */
    const MAX_KEYS_PER_SCREEN = 5000;
    /** @var int */
    const MAX_TOTAL_KEYS = 20000;

    /**
     * Submits one activity's full screen/segment manifest for verification and stores the
     * result. The caller (verify.php) is responsible for making sure $screens really is the
     * COMPLETE in-scope activity -- this class does not and cannot check that; it only ever
     * forwards whatever scanComplete the caller asserts, exactly as the server handover
     * requires ("scanComplete is an assertion from the Moodle crawler, not independent proof").
     *
     * @param int $cmid
     * @param int $courseid
     * @param string $voice e.g. Aoede
     * @param string $language e.g. en-AU
     * @param float $speakingrate
     * @param array $screens [{screenId: string, cacheKeys: string[]}, ...]
     * @param bool $scancomplete
     * @return \stdClass {status, missingkeys, screencount, error}
     */
    public static function verify(
        int $cmid,
        int $courseid,
        string $voice,
        string $language,
        float $speakingrate,
        array $screens,
        bool $scancomplete
    ): \stdClass {
        $packagerevision = segments::package_revision_for_cmid($cmid);
        $voiceid = $language . '-Chirp3-HD-' . $voice;

        [$siteid, $apikey] = options::credentials();
        $result = (object) [
            'status' => self::STATUS_ERROR,
            'missingkeys' => [],
            'screencount' => count($screens),
            'error' => '',
        ];

        if ($siteid === '' || $apikey === '') {
            $result->error = get_string('errornotconfigured', 'local_chirpvoice');
            return $result;
        }

        // Server-enforced limits (confirmed 23 Dec 2026): 2,000 screens, 5,000 keys per screen,
        // 20,000 keys total, 1 MB JSON body. Fail locally with a clear reason rather than
        // sending an oversized request the server would just reject -- a huge SCORM package
        // should not silently look like a network error.
        if (count($screens) > self::MAX_SCREENS) {
            $result->error = get_string('errorscantoolarge', 'local_chirpvoice');
            return $result;
        }
        $totalkeys = 0;
        foreach ($screens as $screen) {
            $keycount = count($screen['cacheKeys'] ?? []);
            if ($keycount > self::MAX_KEYS_PER_SCREEN) {
                $result->error = get_string('errorscantoolarge', 'local_chirpvoice');
                return $result;
            }
            $totalkeys += $keycount;
        }
        if ($totalkeys > self::MAX_TOTAL_KEYS) {
            $result->error = get_string('errorscantoolarge', 'local_chirpvoice');
            return $result;
        }

        $apiserver = get_config('local_chirpvoice', 'apiserver') ?: 'https://lms-labs.com';
        $apiurl = rtrim($apiserver, '/') . '/api/moodle/chirp-coverage/verify';

        $postdata = json_encode([
            'siteId' => $siteid,
            'apiKey' => $apikey,
            'courseId' => $courseid,
            'courseModuleId' => $cmid,
            'packageRevision' => $packagerevision,
            'voice' => $voice,
            'language' => $language,
            'speakingRate' => $speakingrate,
            'scanComplete' => $scancomplete,
            'screens' => array_values($screens),
        ]);

        $curl = new \curl();
        $curl->setopt([
            'CURLOPT_TIMEOUT' => 30,
            'CURLOPT_HTTPHEADER' => ['Content-Type: application/json', 'Accept: application/json'],
        ]);
        $response = $curl->post($apiurl, $postdata);

        if ($curl->get_errno() || $response === false) {
            $result->error = get_string('errornetwork', 'local_chirpvoice');
            self::store($cmid, $packagerevision, $voiceid, $speakingrate, $result);
            return $result;
        }

        $data = json_decode($response, true);
        if (!is_array($data)) {
            $httpcode = (int) ($curl->get_info()['http_code'] ?? 0);
            $result->error = get_string('errorbadresponse', 'local_chirpvoice', $httpcode);
            self::store($cmid, $packagerevision, $voiceid, $speakingrate, $result);
            return $result;
        }

        // A storage outage is a retryable service error (confirmed: HTTP 503 with
        // retryable: true) -- never store that as "incomplete", which would look like a real
        // finding instead of a transient failure.
        $httpcode = (int) ($curl->get_info()['http_code'] ?? 0);
        if ($httpcode === 503 || !empty($data['retryable'])) {
            $result->status = self::STATUS_ERROR;
            $result->error = (string) ($data['error'] ?? get_string('errornetwork', 'local_chirpvoice'));
            self::store($cmid, $packagerevision, $voiceid, $speakingrate, $result);
            return $result;
        }

        // Confirmed response shape: ok, status, complete, scanComplete, screenCount,
        // segmentCount, cachedSegments, missingCacheKeys, manifestHash on success; incomplete
        // results may carry reason (scan_incomplete, no_segments, missing_audio).
        $missing = is_array($data['missingCacheKeys'] ?? null) ? array_map('strval', $data['missingCacheKeys']) : [];
        $result->missingkeys = $missing;
        $result->reason = (string) ($data['reason'] ?? '');
        $result->status = (!empty($data['complete']) && ($data['status'] ?? '') === 'verified')
            ? self::STATUS_VERIFIED
            : self::STATUS_INCOMPLETE;

        self::store($cmid, $packagerevision, $voiceid, $speakingrate, $result);
        return $result;
    }

    /**
     * Upserts the one current coverage row for this activity/package-revision/voice scope.
     *
     * @param int $cmid
     * @param string $packagerevision
     * @param string $voiceid
     * @param float $speakingrate
     * @param \stdClass $result
     * @return void
     */
    protected static function store(
        int $cmid,
        string $packagerevision,
        string $voiceid,
        float $speakingrate,
        \stdClass $result
    ): void {
        global $DB;

        if ($result->status === self::STATUS_ERROR) {
            // A transient service error proves nothing one way or the other -- never overwrite
            // a previously-verified row (or write a new one) on the strength of a failed call.
            return;
        }

        $now = time();
        $existing = $DB->get_record('local_chirpvoice_coverage', [
            'cmid' => $cmid,
            'packagerevision' => $packagerevision,
            'voiceid' => $voiceid,
            'speakingrate' => $speakingrate,
        ]);

        $record = (object) [
            'cmid' => $cmid,
            'packagerevision' => $packagerevision,
            'voiceid' => $voiceid,
            'speakingrate' => $speakingrate,
            'status' => $result->status,
            'screencount' => $result->screencount,
            'missingkeys' => $result->missingkeys ? json_encode($result->missingkeys) : null,
            'timeverified' => $now,
        ];

        if ($existing) {
            $record->id = $existing->id;
            $DB->update_record('local_chirpvoice_coverage', $record);
        } else {
            $record->timecreated = $now;
            $DB->insert_record('local_chirpvoice_coverage', $record);
        }
    }

    /**
     * The current verified coverage row for a cmid, matched to its CURRENT package revision.
     * A stored verification against an OLD revision (the SCORM package has since been
     * reuploaded) is stale and must never be shown as covered -- this only ever returns a row
     * whose packagerevision still matches mdl_scorm.revision right now.
     *
     * @param int $cmid
     * @return \stdClass|null
     */
    public static function current_for_cmid(int $cmid): ?\stdClass {
        global $DB;
        $packagerevision = segments::package_revision_for_cmid($cmid);
        $rows = $DB->get_records('local_chirpvoice_coverage', [
            'cmid' => $cmid,
            'packagerevision' => $packagerevision,
        ], 'timeverified DESC', '*', 0, 1);
        return $rows ? reset($rows) : null;
    }
}
