# Changelog — AI SCORM Voiceover (local_chirpvoice)

## 1.2.14 (2026122415) — 2026-12-24

### Added — cached characters/words columns on the coverage report
- The report already tracked how many characters/words of each activity's narration the central
  service has actually confirmed cached (`segments::coverage()`'s `cachedchars`/`cachedwords`,
  computed from the `local_chirpvoice_segments` table's `wordcount`/`charcount` columns gated by
  its `cached` flag), but never displayed them. Added two columns -- Characters cached, Words
  cached -- next to the existing Characters/Words seen columns, with a matching site-wide total.
- Safe to show for every historical segment, including ones recorded before the 1.2.11 billing
  fix: `wordcount`/`charcount` were never corrupted, and `cached` has always meant "the server
  confirmed success," never a dollar amount -- unlike `creditscharged`, which 1.2.11 fixed.

## 1.2.13 (2026122414) — 2026-12-24

### Fixed — duplicate voiceover toolbar on pages that load the activity twice
- `amd/src/voiceover.js`'s `setup()` had no guard against running more than once per document.
  A host page that loads the same activity view twice (e.g. a course format's own in-page player
  frame alongside a direct view of the activity) ran this module's footer JS twice, and
  `buildToolbar()` created a second `#chirp-toolbar` element with no check for an existing one --
  visible as two stacked play bars, one correctly positioned by the host page's layout and a
  second left at the toolbar's own default fixed position underneath it.
- Fixed: `setup()` now returns immediately if `#chirp-toolbar` already exists in the document, so
  `init()` is safe to call more than once. No visible behaviour change when it only ever runs once.

## 1.2.12 (2026122413) — 2026-12-24

### Fixed
- Coverage report: the "Site-wide total" row was empty. It now adds up the characters and words seen.
- Coverage report: the status icons now look green, amber and red. They were so dark that they read
  as black.

### Changed
- Tidied the developer notes and code comments that ship with the plugin.

## 1.2.11 (2026122412) — 2026-12-24

### Fixed — credits-charged tracking was recording the wrong number entirely
- `ajax.php` recorded `local_chirpvoice_segments.creditscharged` from the chirp-tts service
  response's `credits` field. That field is the client's **total remaining account balance**
  after the charge, not the per-call charge -- the actual per-call charge is a separate field,
  `creditsUsed`. Because the plugin summed `credits` on every play, `creditscharged` was
  inflated by orders of magnitude and bore no relationship to a segment's actual character
  count.
- Fixed to read `creditsUsed` instead. No schema change; existing rows recorded under the old,
  incorrect reading are not retroactively corrected by this release -- only newly-recorded
  plays are accurate from this version on.

## 1.2.10 (2026122312) — 2026-12-23

### Changed — coverage report rebuilt to be honest, not just pretty
- The site-wide coverage report (`report.php`) showed numbers that could badly mislead an
  admin. Fixed:
  - **Characters/words seen** are now two plain running tallies ("2,446" / "371"), never a
    fraction like "371 of 371" or a progress bar. There is no reliable "real total" to show
    them against -- the plugin only ever sees text once a page has actually been opened, so a
    100%-complete-looking bar could previously appear after one person viewed one page out of
    fifty, with zero real narration ever produced.
  - **Status** is now a single icon, never a text badge, and reflects exactly one real,
    provable fact per activity, never word counts, the plugin's own local "seen this text
    before" flag, or Moodle's own activity-completion tracking:
    - Green tick -- a teacher played the activity through and clicked "Mark scan complete",
      and the central service confirmed every segment has durable audio.
    - Amber circle ("voiceover in progress") -- a scan was submitted but the central service
      found segments still missing audio.
    - Red cross -- no scan has ever been submitted for this activity's current package
      revision.
    Each icon's exact meaning is given in its hover tooltip.
  - **Action** shows a green tick (nothing left to do) in place of "Play it through" once
    Status is verified.
  - The real per-activity play count is deliberately left off this report, by request.
    Credits used and cost remain off the report too (confidential; unchanged from 1.2.7).
- Removed the manual coverage-override feature entirely (`override.php`, the
  `overrideusernames` setting, the `local/chirpvoice:overridecoverage` capability, and the
  four now-unused `source`/`overriddenby`/`overridenote`/`overriddenat` columns on
  `local_chirpvoice_coverage` -- never shipped live, so no migration needed). Decided
  unnecessary after investigation showed no mystery in coverage numbers, just old
  per-view billing predating this plugin's caching.
- Corrected `enabled_desc` and `availsettings_desc`, which wrongly said credits reset
  "per session" -- caching is permanent and cross-student: a paragraph is billed once, ever,
  and every identical repeat play by any student on any site after that is free.
- Added the missing `local/chirpvoice:viewreport` language string (pre-existing gap).

## 1.2.9 (2026122311) — 2026-12-23

### Fixed — critical: updating to 1.2.8 stopped the Moodle upgrade
- On any site that already had this plugin, updating to 1.2.8 stopped the whole Moodle upgrade
  with "column packagerevision cannot be modified. Dependency found with index". The upgrade now
  takes that index off, corrects the columns, and puts the index back.
- A site stuck on this error only needs 1.2.9 put in place and the upgrade run again. Nothing is
  lost. New installs of 1.2.8 were not affected.

## 1.2.8 (2026122310) — 2026-12-23

### Fixed — critical: upgrade could fail entirely on PostgreSQL
- `local_chirpvoice_coverage`'s `packagerevision` field (added in 1.2.7, already live) was
  `CHAR(255)` with an invalid empty-string default on a NOT NULL column. On PostgreSQL this
  made the table's `cmid_scope` unique index too wide for the database to create at all,
  aborting the ENTIRE Moodle upgrade with a fatal error -- not just this plugin. Caught by
  actually running a full Postgres install for the first time (previous releases were only
  lint-checked, never installed against a real database).
- Fixed in both places a site could be affected: the original 2026122308 (1.2.7) step, for any
  site that has not yet completed it, and a new 2026122310 step that shrinks/cleans up the
  column for any site that already has it from a successful 1.2.7 install (e.g. on MySQL,
  which tolerated the oversized column). `packagerevision` is now `CHAR(32)` everywhere
  (ample for a stringified Moodle revision number) with no invalid default.
- No functional or billing change; this only affects the database schema.

### Added — per-segment playback/charge tracking, going forward (FEAT-CV-SEGMENTTRACKING)
- Approved 23 Dec 2026: exact per-segment playback and charge tracking for every segment
  recorded from this version onward. **This does not and cannot recover history** -- existing
  rows (even ones with a cacheKey/packageRevision from 1.2.7) do not carry enough information
  to reconstruct exact play counts or credits charged, and are never guessed at; they stay
  exactly as they are.
- New columns on `local_chirpvoice_segments`: `voiceid`, `speakingrate`, `playcount`,
  `creditscharged`, `firstplayedat`, `lastplayedat`. `playcount` increments once per chirp-tts
  call the service confirmed succeeded (`ok: true`) for that exact segment, whether served
  fresh or from cache. `creditscharged` sums the exact `credits` figure the service's own
  response reported for each such call -- 0 on every cache-hit reply, the real charge only on
  the one call that paid for it -- never recomputed from current tariffs. A failed call counts
  neither a play nor a charge (a failed attempt is refunded server-side).
- Repeated/retried requests cannot inflate a charge: the server's own cache-key lease
  guarantees at most one call per cache key ever reports a nonzero charge, so summing
  whatever each response reports can never double-bill. See `segments::record()`'s docblock
  and `tests/segments_test.php` for the exact definitions and acceptance tests (newly
  generated segment, cache hit, repeated/retried requests, multiple voice settings for the
  same text, failed call).
- `cli/import_history.php` / `history_importer.php` now produce real eligible rows (and a
  full payload: `sourceRecordId`, `sourceUpdatedAt`, `cacheKey`, `playCount`,
  `creditsCharged`, `audioStatus`, plus `courseId`, `courseModuleId`, `packageRevision`,
  `voiceId`, `language`, `speakingRate`, `textLength`, `firstPlayedAt`, `lastPlayedAt`) for any
  row recorded under this version. Rows from before 1.2.8 (no voiceid) and before 1.2.7 (no
  cacheKey/packageRevision) are both still reported ineligible, with a reason naming which gap.
- Report (`report.php`): the Credits used and Cost columns are removed from the coverage
  report -- kept confidential, per instruction (23 Dec 2026). `segments::coverage()` still
  computes these internally; the report page simply no longer renders them.
- This approval and this version cover tracking only -- no plugin release, publication,
  commit, or push has been made as part of this change.

### Added — charge-once-reliable coverage (FEAT-CV-COVERAGEVERIFY)
- The coverage report's "Fully covered" badge previously meant only "this plugin has, at some
  point, locally recorded every segment it happened to notice" — it never actually confirmed
  the audio still existed in the central service's storage. It is now based on a real
  verification: once someone plays an activity all the way through, a new "Mark scan complete"
  toolbar action submits every screen and its exact cache key to the central
  chirp-coverage/verify endpoint, which checks App Storage directly and reports back
  verified/incomplete. Only a genuine "verified" result shows the green tick; a scan that is
  partial, failed, or missing audio shows "Scan incomplete" with a count, and an activity never
  scanned this way shows "Narrated — not yet verified" instead of a false green tick.
- `ajax.php` now forwards `courseId`, `courseModuleId` and `packageRevision` (read from
  `mdl_scorm.revision` — no new tracking mechanism needed) to the central chirp-tts call, and
  stores the server's own returned `cacheKey` against each segment, rather than only the local
  SHA-1 seghash. A verification is scoped to the SCORM's package revision, so a repackaged
  activity is never shown as covered until it is scanned again.
- New `local_chirpvoice_coverage` table records the latest verification result per
  activity/package-revision/voice/speed scope. New `cachekey`/`packagerevision` columns on
  `local_chirpvoice_segments` (left NULL on existing rows — never backfilled with a guessed
  value; see below).
- New `cli/import_history.php`: maps existing segment rows to the central
  chirp-history/import contract. In practice this will report 0 eligible rows on every site,
  including going forward under this version — not just upgrading installs. Confirmed with
  the server team on 23 Dec 2026: `playCount` and `creditsCharged` are required fields on
  every import record, not optional, and this plugin has never tracked either value per
  segment (only a site-wide "cached" flag and a live recomputed total from current pricing).
  No row can supply them honestly yet. Historical backfill stays a documented no-op until
  that tracking is added to the schema — see PLUGIN_NOTES.md.
- `coverage_verifier.php` response parsing corrected to the server's confirmed field names
  (`missingCacheKeys`, not `missingKeys`) and confirmed error shape (HTTP 503 +
  `retryable: true` for a storage outage). Added local pre-flight limits — 2,000 screens,
  5,000 cache keys per screen, 20,000 keys total per scan — so an oversized SCORM activity
  fails with a clear message instead of a request the server would reject anyway.

## 1.2.7 (2026122307) — 2026-12-23

### Changed
- Tidied the code and notes behind the coverage report's credit figures. The report shows the
  same credits and cost as before, and nothing about billing changes. Nothing to do after
  upgrading.

## 1.2.6 (2026122306) — 2026-12-23

### Fixed
- The coverage report's Characters column showed a literal "0 of 0 characters cached" for any
  SCORM activity nobody had played through yet — even one with substantial narration text —
  because the total is only known once a segment has actually been sent for synthesis. This
  read as "there's no content to narrate" when the real situation was "nobody's played it yet,
  so we don't know". The column now shows "Not played through yet" in that case, matching the
  wording the Progress column already used for the same situation. No change to what's counted
  or billed — this is a display fix only.

## 1.2.5 (2026122305) — 2026-12-23

### Fixed
- Five remaining mentions of the old flat "3 credits per paragraph" rate — in the plugin's
  `README.md` (feeds the Marketplace/docs description) and four admin-settings help strings
  (`allowedlanguages_desc`, `allowedvoices_desc`, `availsettings_desc`, `coursesettingsfooter`,
  `enabled_desc`) — were left over from before the per-character pricing change in 1.2.0 and
  still told site admins the old flat rate. Reworded to say credits are billed by paragraph
  length. No functional change.

## 1.2.4 (2026122304) — 2026-12-23

### Changed
- Simplified the report description. It still explains that credits are billed by length.

## 1.2.3 (2026122303) — 2026-12-23

### Fixed
- Report page line spacing: the Link ("Play it through"), Badge (status) and Button components
  in `report.css` all paired 16px/14px type with a 12px line-height (the `-xs` token meant for
  dense static text), which clipped descenders and rendered the text cramped. Switched each to
  the line-height matching its own font size. Also fixed the status Badge's `align-self:
  flex-start`, which stopped it stretching but also knocked it off the row's vertical centre —
  changed to `align-self: center`.

## 1.2.2 (2026122302) — 2026-12-23

### Fixed
- Added the required `thirdpartylibs.xml` (declaring no vendored third-party libraries — all
  narration is synthesised by the external LMS Labs chirp-tts service, reached only over HTTP).
- Added an explicit `require_login()` call at the top of `report.php`, ahead of
  `admin_externalpage_setup()`. `admin_externalpage_setup()` already enforces login and the
  right admin capability on its own, so behaviour is unchanged — this satisfies the Moodle
  plugins directory's automated check, which looks for the literal call.
- No functional or pricing change versus 1.2.1 — this release exists only to pass the Moodle
  Marketplace / plugin-release checks that 1.2.1 was rejected on.

## 1.2.1 (2026122301) — 2026-12-23

### Changed
- **Pricing moved from a flat 3-credits-per-paragraph charge to billing by character length**,
  with a 1-credit floor so no paragraph is ever free. A short heading now costs far
  less than a long paragraph did under the old flat rate; the longest possible paragraph (capped
  at 4,500 characters) now costs 5 credits instead of 3. This is a server-side change to the
  central chirp-tts service — no plugin update is required for the new rate to take effect, but
  this version is needed for the coverage report to show the real figures (see below).
- The coverage report now shows **Characters**, **Credits used** and **Cost** per activity, plus
  a site-wide total row, computed from each segment's own character count — not a flat multiply,
  since credits now vary by length. Each cached segment's credits are its own ceil(characters x
  rate), floored at 1, summed per activity; this is not the same as costing the activity's whole
  character count at once, and will not match a simpler calculation.

### Database
- New `charcount` column on `local_chirpvoice_segments` (characters a segment is billed on,
  capped at 4,500 to match what the toolbar and `ajax.php` actually send for synthesis).
  Existing rows are backfilled with an estimate (6 characters per word) since exact character
  counts were not tracked before this version — their reported credits/cost are an estimate
  until that paragraph is narrated again, which records the exact count.

## 1.2.0 (2026122300) — 2026-12-23

### Added
- New site-wide coverage report (Site administration → Reports → "AI SCORM Voiceover — coverage
  report"): lists every SCORM activity on the site with words of narration generated so far,
  words confirmed cached (free for every future student), and a green tick once the activity has
  been played through in full with nothing left uncached. A "Play it through" button opens the
  real SCORM player so an admin or teacher can do that walkthrough themselves.
- Added so a client can tell, before a delegate hits it, whether a course's voiceover still needs
  "paying off" — prompted by a support case where a delegate hit an unexpected "additional
  credits required" message partway through a paid-up course.

### Changed
- The toolbar now tells `ajax.php` which SCORM activity (course module) a voiceover request
  belongs to, so coverage can be tracked per activity. No change to playback, pricing or the
  toolbar's appearance.
- The new report is built with the Moodle Design System plus LMS Labs' premium styling layer
  (its own `report.css`, loaded only on this page), not plain Moodle admin-table styling.

### Nothing to do after upgrading
The new report has no data until segments start being logged going forward; existing voiceover
playback is unaffected.

## 1.1.47 (2026120900) — 2026-12-09

### Changed
- Privacy: the plugin now tells Moodle's privacy tools exactly what it sends to the LMS Labs text-to-speech service (the visible lesson text and the chosen voice, language and speed). No learner information is sent and nothing is stored.
- Maturity is now Stable.
- Settings text now says LMS Labs instead of the old AI Grader name.
- Nothing to do after upgrading.

## 1.1.46 (2026120700) — 2026-12-07

### Changed
- Supports Moodle 5.3. The declared supported range now runs to Moodle 5.3 (tested on 5.3.2), so the plugins overview no longer warns that this plugin does not support the site's Moodle version. Also tidies the code so it passes Moodle's own plugin checks (code style, documentation and build files only; no change to how it works). Nothing to do after upgrading.

## 1.1.45 (2026112404) — 2026-11-24
- Re-release of the 1.1.44 changes below under a higher version number. No code or database changes.

## 1.1.44 (2026112403) — 2026-11-24
- **Security:** the `local/chirpvoice:use` capability is now enforced. The toolbar only appears, and `ajax.php` only accepts requests, for users who have it in the course (students, teachers and managers by default). The capability is now defined at course level.
- **Fix:** on the course voice and accent page, Save was disabled when only one accent was enabled, so teachers could not change the voice. Fixed.
- **Settings:** the API key is now a masked password field; Site ID uses PARAM_TEXT instead of PARAM_RAW_TRIMMED.
- **Strings:** all user-facing text (toolbar, error messages, voice and accent names) now comes from the language file. The language file uses single-line strings in alphabetical order.
- **Code quality:** voice and accent lists moved into one shared class (`\local_chirpvoice\options`) instead of four copies; course settings page rebuilt with `html_writer` and standard Moodle styles; GPL header and PHPDoc on every PHP file; `$_SERVER` access removed; unused JavaScript removed. Passes the moodle and moodle-extra coding standards with no errors or warnings.
- **Requirements:** `requires` set to Moodle 4.3 (the toolbar uses the 4.3 hook system), `supported` 4.3–5.0.
- Removed the empty `thirdpartylibs.xml`.
- No database schema changes.

## 1.1.43 (2026112402) — 2026-11-24
- Full README.md with summary, description, features, requirements, installation and configuration. No code or database changes.

## 1.1.42 (2026112401) — 2026-11-24
- Re-release of the 1.1.41 fixes below under a new version number. No code or database changes.

## 1.1.41 (2026112400) — 2026-11-24
- **Fix:** Pressing Play while the SCORM lesson is still loading no longer does nothing. The click is queued (button shows "Loading…") and playback starts automatically once the lesson content is detected. Previously it only worked after a page refresh.
- **Fix:** Errors are visible again in the toolbar: out of credits, not configured, connection problems, timeouts and "no readable text".
- **Change:** The toolbar is no longer shown on the SCORM "Enter" page (`mod/scorm/view.php`), which never contains lesson content. It now only appears in the SCORM player.
- **Fix:** Version number bumped (1.1.40 had shipped with the 1.1.38 version number), so Moodle runs the upgrade and purges JavaScript caches.
- No database changes.

## 1.1.40 (2026072600)
- Status text removed from the student toolbar.

## 1.1.38 (2026072600)
- Removed legacy `local_chirpvoice_before_footer()` callback; the toolbar is injected via the Moodle 4.3+ hook only.

## 1.1.32
- Mac Safari playback fix (waits for AudioContext resume); "not configured" check before calling the API.

## 1.1.18 – 1.1.25
- Speed control via Google TTS speakingRate (no pitch shift); prefetching to remove gaps between headings and paragraphs.

## 1.1.0 – 1.1.17
- Rise 360 nested-iframe detection, toolbar-only playback with paragraph highlighting, image captions and labels skipped.

## 1.0.8
- Per-course voice and accent settings for teachers (`local_chirpvoice_course_settings` table).
