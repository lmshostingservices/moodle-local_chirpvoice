# PLUGIN_NOTES — AI SCORM Voiceover (local_chirpvoice)

## What it does
Adds a floating voiceover toolbar to Moodle's SCORM player for compatible Articulate Rise 360
content. A student/teacher clicks Play on a paragraph; the toolbar sends the visible text to
`ajax.php`, which forwards it to the central LMS Labs service (`POST /api/moodle/chirp-tts` on
`lms-labs.com`), which synthesises (Google Chirp 3 HD) or serves cached audio and returns it as
base64 MP3.

## Billing model (the part that causes support tickets)
- Charge is **per distinct segment** (voice + language + speaking rate + exact text), not per
  play. First-ever synthesis of a segment costs 3 credits; every later play of that same segment,
  by any student, on any later date, is free — the central service caches the audio.
- Credits are drawn from a **site-wide shared pool** (one LMS Labs Site ID / API key per Moodle
  site), shared across *every* AI feature on the site (this plugin, AI Slideshow, AI quiz tools,
  etc.) — not a per-course or per-plugin budget. A site can run low on credits from unrelated
  features and a delegate can be unpredictably "first" to hit an uncached segment when that
  happens — this produced the Dec 2026 Wilkinson Coutts complaint (a delegate hit "additional
  credits required" mid-course despite the client having paid in full).
- The service response's `cached` field does **not** mean "is this segment covered" — see
  Coverage report below, this is the one thing to get right every time.

## Coverage report (v1.2.0, Dec 2026)
Added because of the above complaint: there was no way to know ahead of time which SCORM
activities were fully paid-for/cached, so a client could hit the "pay again" wall unpredictably.

- **`classes/segments.php`** — ledger of every distinct segment ever sent for narration, per SCORM
  activity (`cmid`), stored in `local_chirpvoice_segments` (`cmid`, `seghash`, `wordcount`,
  `cached`). `seghash` mirrors the central service's own cache key formula
  (`voiceId::speakingRate::normalisedText`, sha1'd locally — doesn't need to match the service's
  actual hash algorithm, just needs to be internally consistent) so Moodle-side dedup lines up
  with the real cache 1:1.
- **Critical gotcha, already hit once in this plugin's own design**: `ajax.php` must call
  `segments::record()` with the response's **`ok`** field, never its **`cached`** field. The
  central service's `cached: false` on a *successful* response still means the segment is now
  covered — it just means *this* call is the one that paid for it (first-ever synthesis).
  `cached: true` only means *this particular play* was a free replay of an already-paid segment.
  Either way `ok: true` = covered from now on. Only `ok: false` (e.g. the insufficient-credits
  error) means genuinely not covered. Using the `cached` field directly would mean a single clean
  human walkthrough of a course (every segment synthesised exactly once, each returning
  `cached: false`) would never show as fully covered — exactly the bug this feature exists to
  prevent.
- A segment already marked covered is never un-marked by a later call (a transient service error
  on a replay doesn't erase proof the audio already exists).
- "Fully covered" (green tick) on the report = Moodle's own course-module completion record
  exists for that SCORM activity (someone has finished it, `completionstate` 1 or 2) **and**
  every segment ever logged for it has `cached = 1`. No new navigation/completion tracking was
  built — this reuses Moodle's existing SCORM completion.
- **No bot/automation drives the SCORM player.** Early design considered auto-clicking through
  Rise 360 screens to do the first walkthrough; rejected as too fragile (unverified Rise 360
  navigation markup, no live test site to confirm against) and unnecessary — a human (teacher/
  admin/client) just opens the real player once via the report's "Play it through" link and plays
  it normally; the existing toolbar logs coverage passively as it always has.
- Report page: `report.php`, registered under Site administration → Reports as
  `local_chirpvoice_report`, gated by a new capability `local/chirpvoice:viewreport` (manager
  archetype only — it's site-wide, spans every course).
- Quick Links (`block_aiplugin_nav`): `local_chirpvoice` is already registered there (settings,
  plugin-manager card, docs link). To surface this report in its Reports dropdown too, add
  `'report_url' => '/local/chirpvoice/report.php',` to the `local_chirpvoice` entry in
  `get_master_plugin_registry()` in `block_aiplugin_nav.php` — not yet done (separate repo/release
  from this plugin; see that repo's own notes once this ships).

## Outstanding before release
- **AMD build not regenerated.** `amd/src/voiceover.js` was edited (added `cmid` to both TTS
  request bodies so `ajax.php` can attribute a segment to a SCORM activity); `amd/build/
  voiceover.min.js` + `.map` are now stale. No Moodle core / Grunt toolchain was available in the
  environment that made this change — rebuild via the normal release pipeline (Moodle core's
  `grunt amd` or equivalent) before shipping, and verify the built file's CRC actually changed.
- `classes/hook/before_footer_html_generation.php` now also passes `cmId` in the JS config
  (`$PAGE->cm->id`) so the toolbar can send it.

## Key files
- `ajax.php` — AJAX proxy to the central TTS service; the only place credits are spent.
- `amd/src/voiceover.js` — toolbar UI/logic (DOM text extraction, play/pause, prefetch).
- `classes/options.php` — voice/language options, site credentials, course-level overrides.
- `classes/segments.php` — coverage ledger (see above).
- `course_settings.php` — teacher-facing per-course voice/accent picker.
- `report.php` — site-wide coverage report (admin).
- `db/install.xml` / `db/upgrade.php` — `local_chirpvoice_course_settings`,
  `local_chirpvoice_segments`.

## How to test
No live test site URL recorded yet for this plugin specifically — use the standard LMS Hosting
test Moodle (`moodle.cbplugins.com`) with a course containing a Rise 360 SCORM package and the
`lms-labs-test-account` test credentials. To exercise coverage tracking: play a SCORM activity's
voiceover through once as a different "first" user/session, confirm segments appear in
`local_chirpvoice_segments`, then open the report and confirm words-cached count and the
completion-gated green tick.

## Clients using this plugin
Wilkinson Coutts (Articulate Rise 360 SCORM training content) — source of the Dec 2026 complaint
that prompted the coverage report. Check Quick Links' installed-site list for others before
assuming this is the only one.
