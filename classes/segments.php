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
 * Coverage ledger: which voiceover segments a SCORM activity has, and whether each one
 * has ever been confirmed cached by the LMS Labs chirp-tts service.
 *
 * Nothing here decides whether a segment is cached — that answer always comes from the
 * service's own response (the `cached` flag on every /api/moodle/chirp-tts reply). This
 * class only remembers what the service has already told ajax.php, so the coverage report
 * can show real numbers instead of making anyone guess or re-check by replaying audio.
 *
 * @package    local_chirpvoice
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class segments {
    /**
     * Builds the same cache key the central chirp-tts service uses, so a segment here
     * lines up with the service's own cache entry.
     *
     * @param string $voiceid e.g. en-AU-Chirp3-HD-Aoede
     * @param string $text The narrated text (not yet truncated or normalised).
     * @param float $speakingrate
     * @return string sha1 hash
     */
    public static function cache_key(string $voiceid, string $text, float $speakingrate): string {
        $normalised = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        return sha1($voiceid . '::' . self::rate_string($speakingrate) . '::' . $normalised);
    }

    /**
     * Matches JavaScript's String(Number) for a speaking rate, so the hash lines up
     * whichever side (browser or PHP) computes it.
     *
     * @param float $rate
     * @return string
     */
    protected static function rate_string(float $rate): string {
        if ($rate == (int) $rate) {
            return (string) (int) $rate;
        }
        return rtrim(rtrim(sprintf('%.10f', $rate), '0'), '.');
    }

    /**
     * Counts words the same simple way for every segment, so totals are comparable.
     *
     * @param string $text
     * @return int
     */
    public static function word_count(string $text): int {
        $normalised = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if ($normalised === '') {
            return 0;
        }
        return count(preg_split('/\s+/u', $normalised));
    }

    /**
     * Records (or updates) one segment's coverage for a SCORM activity.
     *
     * Call this once per chirp-tts request, after the service has answered, with whether that
     * request succeeded (the response's own `ok` field) — NOT the response's `cached` field.
     * `cached: false` on a successful response still means the segment now has audio: it just
     * means THIS call is the one that paid for it (first-ever synthesis). `cached: true` means
     * someone else already paid and this play was free. Either way, success means the segment
     * is now sitting in the central cache for every future student. Only a failed call (`ok:
     * false` — e.g. the insufficient-credits error) means the segment is still not covered.
     * A segment already marked covered is never un-marked by a later call — a service error on
     * a replay doesn't erase previous proof that the audio exists.
     *
     * @param int $cmid Course module id of the mod_scorm activity.
     * @param int $courseid
     * @param string $voiceid
     * @param string $text
     * @param float $speakingrate
     * @param bool $covered Whether the service's response for this exact request was a success
     *     (its `ok` field) — meaning this segment's audio now exists in the central cache.
     * @return void
     */
    public static function record(
        int $cmid,
        int $courseid,
        string $voiceid,
        string $text,
        float $speakingrate,
        bool $covered
    ): void {
        global $DB;

        if ($cmid <= 0) {
            // No course module id was sent (e.g. an old cached page before the upgrade). Nothing to log against.
            return;
        }

        $seghash = self::cache_key($voiceid, $text, $speakingrate);
        $now = time();

        $existing = $DB->get_record('local_chirpvoice_segments', ['cmid' => $cmid, 'seghash' => $seghash]);
        if ($existing) {
            if ($covered && !$existing->cached) {
                $existing->cached = 1;
                $existing->timemodified = $now;
                $DB->update_record('local_chirpvoice_segments', $existing);
            }
            return;
        }

        $DB->insert_record('local_chirpvoice_segments', (object) [
            'cmid' => $cmid,
            'courseid' => $courseid,
            'seghash' => $seghash,
            'wordcount' => self::word_count($text),
            'cached' => $covered ? 1 : 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * Coverage for every mod_scorm activity on the site: words found so far, words
     * confirmed cached, and whether a full, completed walkthrough exists with nothing
     * left uncached.
     *
     * @return \stdClass[] Rows keyed by cmid: cmid, courseid, coursefullname, scormid, name,
     *     totalwords, cachedwords, hascompletion, fullycovered.
     */
    public static function coverage(): array {
        global $DB;

        $sql = "SELECT cm.id AS cmid,
                       c.id AS courseid,
                       c.fullname AS coursefullname,
                       s.id AS scormid,
                       s.name AS name,
                       COALESCE(SUM(seg.wordcount), 0) AS totalwords,
                       COALESCE(SUM(CASE WHEN seg.cached = 1 THEN seg.wordcount ELSE 0 END), 0) AS cachedwords,
                       COALESCE(SUM(CASE WHEN seg.cached = 0 THEN 1 ELSE 0 END), 0) AS uncachedsegments
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = 'scorm'
                  JOIN {scorm} s ON s.id = cm.instance
                  JOIN {course} c ON c.id = cm.course
             LEFT JOIN {local_chirpvoice_segments} seg ON seg.cmid = cm.id
                 WHERE cm.deletioninprogress = 0
              GROUP BY cm.id, c.id, c.fullname, s.id, s.name
              ORDER BY c.fullname, s.name";

        $rows = $DB->get_records_sql($sql);
        if (!$rows) {
            return [];
        }

        $cmids = array_keys($rows);
        [$insql, $inparams] = $DB->get_in_or_equal($cmids, SQL_PARAMS_NAMED);
        $completed = $DB->get_records_sql(
            "SELECT DISTINCT coursemoduleid
               FROM {course_modules_completion}
              WHERE coursemoduleid $insql AND completionstate IN (1, 2)",
            $inparams
        );
        $completedcmids = array_flip(array_keys($completed));

        foreach ($rows as $cmid => $row) {
            $row->hascompletion = isset($completedcmids[$cmid]);
            $row->fullycovered = $row->hascompletion
                && (int) $row->totalwords > 0
                && (int) $row->uncachedsegments === 0;
        }

        return $rows;
    }
}
