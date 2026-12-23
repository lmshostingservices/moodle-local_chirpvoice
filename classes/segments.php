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
     * Credits charged per character of narrated text, before rounding up to whole credits.
     * Must be kept identical to the rate the central chirp-tts service charges, or this
     * report will quote the wrong credits/cost.
     */
    const CREDITS_PER_CHAR = 0.0009;

    /**
     * USD per credit: the same flat rate in every LMS Labs credit bundle.
     */
    const PRICE_PER_CREDIT_USD = 0.10;

    /**
     * Credits the central service charges for synthesising one segment of this many
     * characters: max(1, ceil(chars x CREDITS_PER_CHAR)). Must stay identical to the
     * central service's own formula, or this will misquote real bills.
     *
     * @param int $chars
     * @return int
     */
    public static function credits_for_chars(int $chars): int {
        $credits = ceil($chars * self::CREDITS_PER_CHAR);
        return (int) max(1, $credits);
    }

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
     * Characters this segment is actually billed on. The toolbar (voiceover.js) and
     * ajax.php both cap a segment's text at 4500 characters before it is ever sent for
     * synthesis, so that — not the original paragraph's full length — is what the central
     * service's per-character charge is calculated on.
     *
     * @param string $text
     * @return int
     */
    public static function char_count(string $text): int {
        return \core_text::strlen(\core_text::substr($text, 0, 4500));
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
     * FEAT-CV-COVERAGEVERIFY: $cachekey should be the server's own cacheKey from the chirp-tts
     * response, not a locally-recomputed hash — this is what lets a later chirp-coverage/verify
     * call ask the central service about the exact same cache entry, with no risk of the local
     * SHA-1 seghash and the server's SHA-256 cacheKey ever disagreeing.
     *
     * FEAT-CV-SEGMENTTRACKING: $credits must be the exact per-call figure the chirp-tts
     * response itself reported (0 on a cache-hit reply, the real charge only on the one call
     * that actually paid for it) — never a value computed from current tariffs. A confirmed
     * successful call ($covered === true) counts as exactly one playback and adds exactly
     * that many credits to the running total, whether this is the first-ever synthesis or a
     * later cache replay; an unsuccessful call counts neither a play nor a charge (a failed
     * attempt is refunded server-side, so its real final cost is zero). Playcount and
     * creditscharged are only ever incremented/added here, never recomputed or reset — a
     * retried request that reaches this method twice for the same confirmed segment is
     * recording two real confirmed responses, not inflating a count: the server's own
     * cache-key lease already guarantees at most one of those two calls can ever report a
     * nonzero charge, so summing whatever it reports can never double-charge.
     *
     * @param int $cmid Course module id of the mod_scorm activity.
     * @param int $courseid
     * @param string $voiceid
     * @param string $text
     * @param float $speakingrate
     * @param bool $covered Whether the service's response for this exact request was a success
     *     (its `ok` field) — meaning this segment's audio now exists in the central cache.
     * @param string $cachekey The server's own cacheKey from the chirp-tts response, if present.
     * @param string $packagerevision mdl_scorm.revision at the time this segment was sent.
     * @param int $credits The exact credits the chirp-tts response reported were charged for
     *     THIS call (0 on a cache hit). Ignored unless $covered is true.
     * @return void
     */
    public static function record(
        int $cmid,
        int $courseid,
        string $voiceid,
        string $text,
        float $speakingrate,
        bool $covered,
        string $cachekey = '',
        string $packagerevision = '',
        int $credits = 0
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
            $dirty = false;
            if ($covered && !$existing->cached) {
                $existing->cached = 1;
                $dirty = true;
            }
            if ($cachekey !== '' && empty($existing->cachekey)) {
                $existing->cachekey = $cachekey;
                $dirty = true;
            }
            if ($packagerevision !== '' && empty($existing->packagerevision)) {
                $existing->packagerevision = $packagerevision;
                $dirty = true;
            }
            if ($voiceid !== '' && empty($existing->voiceid)) {
                $existing->voiceid = $voiceid;
                $existing->speakingrate = $speakingrate;
                $dirty = true;
            }
            if ($covered) {
                $existing->playcount = (int) $existing->playcount + 1;
                $existing->creditscharged = (float) $existing->creditscharged + max(0, $credits);
                $existing->lastplayedat = $now;
                if (empty($existing->firstplayedat)) {
                    $existing->firstplayedat = $now;
                }
                $dirty = true;
            }
            if ($dirty) {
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
            'charcount' => self::char_count($text),
            'cached' => $covered ? 1 : 0,
            'cachekey' => $cachekey !== '' ? $cachekey : null,
            'packagerevision' => $packagerevision !== '' ? $packagerevision : null,
            'voiceid' => $voiceid !== '' ? $voiceid : null,
            'speakingrate' => $speakingrate,
            'playcount' => $covered ? 1 : 0,
            'creditscharged' => $covered ? max(0, $credits) : 0,
            'firstplayedat' => $covered ? $now : null,
            'lastplayedat' => $covered ? $now : null,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * The mod_scorm instance's own revision field for a course module — the stable,
     * already-existing identifier (incremented by Moodle every time the SCORM package is
     * reuploaded) used as the "packageRevision" part of the coverage scope. No new tracking
     * mechanism was needed: mod_scorm already keeps exactly this.
     *
     * @param int $cmid
     * @return string Empty string if the course module is not a SCORM activity or was not found.
     */
    public static function package_revision_for_cmid(int $cmid): string {
        global $DB;
        if ($cmid <= 0) {
            return '';
        }
        $revision = $DB->get_field_sql(
            "SELECT s.revision
               FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module AND m.name = 'scorm'
               JOIN {scorm} s ON s.id = cm.instance
              WHERE cm.id = :cmid",
            ['cmid' => $cmid]
        );
        return $revision === false ? '' : (string) $revision;
    }

    /**
     * Coverage for every mod_scorm activity on the site: words found so far, words
     * confirmed cached, and whether a full, completed walkthrough exists with nothing
     * left uncached.
     *
     * @return \stdClass[] Rows keyed by cmid: cmid, courseid, coursefullname, scormid, name,
     *     totalwords, cachedwords, totalchars, cachedchars, hascompletion, fullycovered,
     *     creditsused, costusd.
     */
    public static function coverage(): array {
        global $DB;

        // Credits are charged per segment, each individually ceil()'d and floored at 1 — so
        // the right total is the SUM of every cached segment's own credits, not one ceiling
        // applied to the activity's combined character count (the two give different, and
        // for activities with several short segments, very different, answers). The per-row
        // expression below mirrors credits_for_chars() exactly; keep the two in sync.
        $ceilexpr = $DB->sql_ceil('seg.charcount * ' . self::CREDITS_PER_CHAR);
        $segmentcredits = "CASE WHEN $ceilexpr < 1 THEN 1 ELSE $ceilexpr END";

        $sql = "SELECT cm.id AS cmid,
                       c.id AS courseid,
                       c.fullname AS coursefullname,
                       s.id AS scormid,
                       s.name AS name,
                       COALESCE(SUM(seg.wordcount), 0) AS totalwords,
                       COALESCE(SUM(CASE WHEN seg.cached = 1 THEN seg.wordcount ELSE 0 END), 0) AS cachedwords,
                       COALESCE(SUM(seg.charcount), 0) AS totalchars,
                       COALESCE(SUM(CASE WHEN seg.cached = 1 THEN seg.charcount ELSE 0 END), 0) AS cachedchars,
                       COALESCE(SUM(CASE WHEN seg.cached = 0 THEN 1 ELSE 0 END), 0) AS uncachedsegments,
                       COALESCE(SUM(CASE WHEN seg.cached = 1 THEN $segmentcredits ELSE 0 END), 0) AS creditsused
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

        // Real historical play data, straight from Moodle's own SCORM tracking -- completely
        // independent of local_chirpvoice_coverage (the manual "Mark scan complete" table above).
        // The two answer different questions: this counts every attempt a student has ever
        // actually made, regardless of narration; the verification badge only ever reflects
        // whether someone has done one deliberate, complete walkthrough with the voiceover
        // toolbar open. A site can show hundreds of real plays here and still be "not yet
        // verified" above -- that is expected, not a bug, and this column exists so an admin can
        // see both facts at once instead of mistaking the badge for a measure of real usage.
        $scormids = array_unique(array_map(static function ($row): int {
            return (int) $row->scormid;
        }, $rows));
        $playcounts = [];
        if ($scormids) {
            // Moodle's SCORM tracking storage changed shape in the 4.3 refactor (MDL-70849):
            // older sites keep the single wide {scorm_scoes_track} table (userid, scormid,
            // attempt, timemodified all on one row); 4.3+ normalises into {scorm_attempt}
            // (userid, scormid, attempt -- no timestamp) joined to {scorm_scoes_value}
            // (attemptid, timemodified -- no scormid). Confirmed live on a real 4.3+ site
            // (wcet-online-training.bindt.org, 23 Dec 2026): {scorm_scoes_track} does not
            // exist there at all -- querying it is a fatal DB error, not an empty result, so
            // this MUST branch on which table actually exists rather than assume either one.
            // Wrapped in try/catch regardless: a played-count column is a nice-to-have, and
            // must never be able to take the whole coverage report down with it.
            try {
                [$scormsql, $scormparams] = $DB->get_in_or_equal($scormids, SQL_PARAMS_NAMED);
                $dbman = $DB->get_manager();
                if ($dbman->table_exists('scorm_scoes_track')) {
                    // Legacy schema (pre-4.3): one play = one distinct (user, attempt) pair
                    // that has left any SCO tracking data at all.
                    $sessionexpr = $DB->sql_concat('userid', "'-'", 'attempt');
                    $playcounts = $DB->get_records_sql(
                        "SELECT scormid,
                                COUNT(DISTINCT $sessionexpr) AS sessioncount,
                                MAX(timemodified) AS lastplayed
                           FROM {scorm_scoes_track}
                          WHERE scormid $scormsql
                       GROUP BY scormid",
                        $scormparams
                    );
                } else if ($dbman->table_exists('scorm_attempt') && $dbman->table_exists('scorm_scoes_value')) {
                    // Current schema (4.3+): same "one play = one distinct (user, attempt)"
                    // definition, timestamps now live on the normalised value table instead.
                    $sessionexpr = $DB->sql_concat('sa.userid', "'-'", 'sa.attempt');
                    $playcounts = $DB->get_records_sql(
                        "SELECT sa.scormid,
                                COUNT(DISTINCT $sessionexpr) AS sessioncount,
                                MAX(ssv.timemodified) AS lastplayed
                           FROM {scorm_attempt} sa
                           JOIN {scorm_scoes_value} ssv ON ssv.attemptid = sa.id
                          WHERE sa.scormid $scormsql
                       GROUP BY sa.scormid",
                        $scormparams
                    );
                }
            } catch (\Throwable $e) {
                // Degrade to "no play data available" rather than take the report down --
                // this column is informational only, never load-bearing.
                $playcounts = [];
            }
        }

        foreach ($rows as $cmid => $row) {
            $row->hascompletion = isset($completedcmids[$cmid]);
            $row->fullycovered = $row->hascompletion
                && (int) $row->totalwords > 0
                && (int) $row->uncachedsegments === 0;
            // Creditsused is already summed in SQL, one ceil-and-floor per cached segment.
            $row->creditsused = (int) $row->creditsused;
            $row->costusd = $row->creditsused * self::PRICE_PER_CREDIT_USD;

            $playinfo = $playcounts[$row->scormid] ?? null;
            $row->playcount = $playinfo ? (int) $playinfo->sessioncount : 0;
            $row->lastplayed = $playinfo ? (int) $playinfo->lastplayed : 0;
        }

        return $rows;
    }
}
