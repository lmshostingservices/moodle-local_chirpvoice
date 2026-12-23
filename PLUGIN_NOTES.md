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
- Built with the Moodle Design System (`@moodlehq/design-system`, pulled 5.7.0) plus the LMS
  Labs premium layer, per the `moodle-design-system-premium` skill — not plain Bootstrap/
  `html_table`. `report.css` (loaded only on this page via `$PAGE->requires->css()`, not
  site-wide) was assembled by hand from the npm package's compiled CSS for Badge, Button, Link,
  Progress bar and Alert (component markup reproduced server-side in `report.php` to match each
  component's exact class structure — see each component's compiled `.js` in the package for the
  canonical class list if rebuilding this). `report.php` uses Link, not Button, for the two
  navigation links ("Play it through", course name) — MDS's own rule is Button is never for
  navigation. A results table has no MDS component, so it's an LMS Labs pattern (`.lx-table`)
  built from MDS tokens, per that skill's guidance for anything MDS doesn't cover.
  - **Icons**: MDS ships Alert's category icons as inline `data:image/svg+xml` CSS, which
    Moodle's plugin CI rejects (`function-url-scheme-disallowed-list`). Extracted all 4
    (info/success/warning/danger) to `pix/alerticon-<variant>-<hash>.svg` and rewrote the CSS to
    `url([[pix:local_chirpvoice|<name>]])`, Moodle's own pix-resolution syntax. Only `alert-info`
    is actually used on this page (the "no SCORM activities" empty state) but all 4 were
    extracted since the shipped CSS must pass CI regardless of which variant is exercised at
    runtime.
  - 4-space indentation applied by hand (MDS ships 2-space) — Moodle plugin CI requires 4.
    Checked for syntax validity with generic `stylelint` (no rules), not Moodle's actual
    plugin-CI stylelint config, since no `stylelint-config-moodle`-equivalent package is
    published to npm — **run the real Moodle plugin CI stylelint pass before release** and fix
    anything it flags that a bare syntax check wouldn't catch (one-declaration-per-line, brace
    placement, hex length, etc.).
  - Escaping: `format_string()` and `get_string()` output is already safe for direct HTML
    insertion by Moodle convention (format_string's default `escape` option) — the helper
    functions in `report.php` (badge/link/alert) deliberately do NOT call `s()` on their label/
    message params, to avoid double-escaping entities (an early draft got this wrong — caught
    before release, not after).
- **The AMD build must come from Moodle's real `grunt amd`, not hand-rolled terser.** Every CI run
  on this feature failed with "File is stale and needs to be rebuilt" because the first build of
  `amd/build/voiceover.min.js` was produced by installing `terser` directly and reproducing the
  license-comment/source-map convention by hand (no Moodle/Grunt toolchain was available at the
  time). That output differs from Moodle's own `rollup` + `uglify-es`-based build in two ways
  that matter: it strips the AMD module name from `define(...)` (real Moodle output is
  `define("local_chirpvoice/voiceover",[],...)`, not `define([],...)`), and it mangles every local
  variable to a single letter (real Moodle output keeps readable names like `MCfg`, `toolbar`,
  `segments`). Fixed by cloning `moodle/moodle` (branch matching the CI matrix), `npm ci` at the
  Moodle root, copying the plugin into `public/local/chirpvoice/`, and running the component's own
  `grunt amd` from inside that directory — this is what CI actually runs, so it's the only build
  that reliably passes the staleness check. Also confirmed this way: `grunt css` (real Moodle
  stylelint) passes `report.css` cleanly, matching the earlier generic-stylelint check.
- **phpcs**: the real Moodle CodeSniffer standard (not available locally without network access
  to Packagist, which this environment's proxy blocks) was obtained by cloning
  `PHPCSStandards/PHP_CodeSniffer` (tag matching moodle-cs's `composer.json` constraint, not the
  archived `squizlabs/PHP_CodeSniffer` repo, whose tags stop at 3.7.2), `moodlehq/moodle-cs`,
  `PHPCSStandards/PHPCSExtra` and `PHPCSStandards/PHPCSUtils` directly from GitHub, then wiring
  them together with `phpcs --config-set installed_paths`. Found and fixed: inline comments
  starting with a lowercase `$variable` reference (must start with a capital letter), a
  multi-line `foreach` whose array literal was spelled directly in the control structure's
  parentheses (PSR12 forbids this — extract to a local variable first), and a docblock line over
  132 characters. All verified zero errors/warnings after the fix.
- **`db/upgrade.php` needs `global $DB;`** — `xmldb_local_chirpvoice_upgrade()` called
  `$DB->get_manager()` with no `global $DB;` declaration, so `$DB` was null inside the function
  and every upgrade past 1.2.0 fatal-errored ("Call to a member function get_manager() on null")
  the moment Moodle tried to run it. This shipped in the original 1.2.0 commit and was only
  caught by actually running the upgrade on `moodle.cbplugins.com`, not by `php -l` or review —
  neither catches a missing `global` declaration, since the code is syntactically valid either
  way. Fixed by adding `global $DB;` as the function's first line. Lesson: any new
  `db/upgrade.php` step that touches `$DB` must be exercised on a real site before release, not
  just lint-checked.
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
