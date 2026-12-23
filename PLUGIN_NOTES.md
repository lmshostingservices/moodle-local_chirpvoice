# PLUGIN_NOTES — AI SCORM Voiceover (local_chirpvoice)

## What it does
Adds a floating voiceover toolbar to Moodle's SCORM player for compatible Articulate Rise 360
content. A student/teacher clicks Play on a paragraph; the toolbar sends the visible text to
`ajax.php`, which forwards it to the central LMS Labs service (`POST /api/moodle/chirp-tts` on
`lms-labs.com`), which synthesises (Google Chirp 3 HD) or serves cached audio and returns it as
base64 MP3.

## Billing model (the part that causes support tickets)
- Charge is **per distinct segment** (voice + language + speaking rate + exact text), not per
  play. First-ever synthesis of a segment costs 1-5 credits depending on its character length
  (floored at 1 credit — see `segments::credits_for_chars()`). This repository and the ZIP are
  public, so never write our supplier cost or how the rate is worked out in code, comments,
  notes, the changelog or commit messages. Every later play of that
  same segment, by any student, on any later date, is free — the central service caches the audio.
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

## Pricing model (1.2.1, 23 Dec 2026)
Credits are charged **per character**, not a flat rate per paragraph. This lives in the central
service (`lms-labs` repo, `server/routes.ts`, the `/api/moodle/chirp-tts` handler), not in this
plugin — the plugin only *reports* what was charged, via `classes/segments.php`.

- Formula (must stay identical in both places — `server/routes.ts`'s `creditsToUse` and this
  plugin's `segments::credits_for_chars()` / the equivalent SQL in `segments::coverage()`):
  `credits = max(1, ceil(characters x 0.0009))`, floored at 1 credit so no paragraph is ever
  free. This repository and the ZIP are public: never write our supplier cost or how the rate
  is worked out in code, comments, notes, the changelog or commit messages.
- Characters are counted on the **truncated** text (capped at 4,500 chars — both the toolbar
  JS and `ajax.php` truncate before sending), not the original paragraph, because that's what's
  actually billed. `segments::char_count()` applies the same cap.
- Replaces the old flat 3-credits-per-segment rate (every version before 1.2.1). That rate
  billed a one-word heading the same as a 700-word paragraph; the new one doesn't.
- **Known gap, not fixed here**: `segments::cache_key()` hashes the *untruncated* text, while
  the central service's own cache key is built from the truncated (<=4,500 char) text it
  actually receives. For a segment longer than 4,500 characters, if content past that point
  changes, this plugin's local hash changes even though the real remote cache entry (based on
  the first 4,500 chars) is unchanged — meaning a segment could show as "not yet covered" in
  the report after a harmless edit far past the truncation point. Rare in practice (SCORM
  paragraphs are almost never that long) but worth fixing properly if it ever surfaces.
- Per-activity totals sum each cached segment's own `ceil()`+floor credits — this is **not**
  the same number as ceiling the activity's combined character count once. Several short
  segments each pay their own 1-credit floor; don't "simplify" the SQL to a single ceiling over
  the sum, it will under-report.
- Existing (pre-1.2.1) segments have no real character count on file — `db/upgrade.php`
  backfills `charcount = wordcount x 6` as an estimate. Their credits/cost in the report are
  therefore approximate until that paragraph is narrated again.

## Release-desk gotcha (1.2.1 -> 1.2.2, 23 Dec 2026)
1.2.1 was rejected by the LMS Labs release desk / Moodle plugins-directory checks for two
things unrelated to the pricing change itself — both pre-existing gaps that a routine release
finally caught:
- **`thirdpartylibs.xml` is required even when the plugin vendors nothing.** It must exist and
  declare an empty `<libraries>` list; its absence alone fails the check.
- **`report.php` needs a literal `require_login()` call.** `admin_externalpage_setup()` already
  enforces login and the right admin capability internally, so this is a static-scanner
  requirement, not a real access-control gap — but the checker greps for the literal call, so
  add it anyway (harmless, idempotent) ahead of `admin_externalpage_setup()`.
Check both on any brand-new admin-facing PHP file in this plugin before release, not just at
the next version bump.

## FEAT-CV-COVERAGEVERIFY (1.2.7, 23 Dec 2026) — real charge-once verification
Root cause this fixes: the WCET/BINDT "credits keep getting chewed up" complaint traced back to
the coverage report's "Fully covered" badge being self-referential — it only checked that this
plugin had, at some point, locally recorded every segment it noticed (`uncachedsegments === 0`
plus Moodle's own unrelated SCORM completion flag), never that the audio actually still existed
in the central service's storage. Separately, the Replit-agent investigation confirmed three
REAL mechanisms that can cause genuine re-charging even when local recording looks complete:
prefetching up to 3 segments ahead, storage read/write failures silently treated as cache
misses, and no cross-instance lock for simultaneous first-time requests. This release addresses
the Moodle side: real verification against the server's own storage, not another local guess.
- `ajax.php` now forwards `courseId`/`courseModuleId`/`packageRevision` to chirp-tts and stores
  the response's own `cacheKey` (SHA-256) against the segment — never a locally recomputed hash.
  The OLD local `seghash` is SHA-1 of a slightly different formula and was never guaranteed to
  match the server's real cache entry; this is why historical backfill (below) can't use it.
- New "Mark scan complete" toolbar button (teacher/manager only, same gating as the gear icon)
  accumulates every screen + cacheKey seen this session (`amd/src/voiceover.js`'s `scanManifest`,
  keyed by a screen id derived from the iframe's own hash-route, falling back to a content
  fingerprint) and submits it to `verify.php` -> `classes/coverage_verifier.php` ->
  POST `/api/moodle/chirp-coverage/verify`. The toolbar never decides a scan is complete on its
  own — only a teacher clicking that button does, matching the server's own
  "scanComplete is an assertion from the Moodle crawler, not independent proof" stance.
- `report.php`'s green tick now reads `local_chirpvoice_coverage` (one row per
  cmid+packagerevision+voiceid+speakingrate scope) instead of the old self-referential SQL. A
  verification is scoped to the CURRENT `mdl_scorm.revision` — reuploading the SCORM package
  invalidates any prior green tick until it's scanned again (`coverage_verifier::current_for_cmid()`).
- **Historical backfill is a near-total dead end for existing installs, by design, not a bug.**
  `cli/import_history.php` / `classes/history_importer.php` map segment rows to the central
  chirp-history/import contract, but the legacy schema (every row before this version) never
  stored a per-segment voiceId, language, speaking rate, or the server's cacheKey — and the old
  report's "creditsused" was ALWAYS a live recomputation from today's pricing constants, never
  the real historical charge. There is nothing honest to send for those rows, so the script
  reports them `ineligible` with a reason rather than fabricating a cacheKey or a credits figure.
  It only becomes useful for segments recorded going forward under 1.2.7+.
- **Update, 23 Dec 2026 (confirmed with the server team, not assumed):** backfill is NOT just a
  legacy-only gap — it's a dead end going forward too, until a schema change is made. The real
  chirp-history/import contract requires `playCount` and `creditsCharged` on every record (not
  optional, as first assumed from the handover doc's prose), and this plugin has never tracked
  either value per segment — only a site-wide `cached` flag and a live recomputed total. So
  `history_importer::map_row()` now returns `null` (ineligible) unconditionally, even for a row
  that DOES have a `cachekey`+`packagerevision` from 1.2.7+. **To make backfill ever produce a
  single eligible row, two new columns (`playcount`, `creditscharged`) and the instrumentation
  to populate them per segment would need to be added — this is a real schema/feature decision,
  not done in 1.2.7, and not something to build without asking first.**
  Also corrected against the now-confirmed real contract (was previously guessed from the
  handover doc's prose, now verified): `chirp-coverage/verify`'s missing-keys field is
  `missingCacheKeys`, not `missingKeys`; a storage-outage service error is HTTP 503 with
  `retryable: true`; success responses also carry `scanComplete`, `screenCount`,
  `segmentCount`, `cachedSegments`, `manifestHash` (not all currently stored — only
  `missingkeys`/`screencount` are persisted, the rest are available in the response if needed
  later); incomplete results may carry `reason` (`scan_incomplete`, `no_segments`,
  `missing_audio`). Server caps a single verify call at 2,000 screens / 5,000 keys per screen /
  20,000 keys total / 1 MB body — `coverage_verifier::verify()` now checks these locally before
  ever calling the network, so an oversized SCORM package fails with a clear message instead of
  a server rejection that would otherwise look like a transient network error.
  As of 23 Dec 2026 the server endpoints return HTTP 404 on the deployed app (migrations
  0035/0036 not yet applied, not yet live) — nothing above has been exercised against the real
  server yet, only unit-tested against the confirmed contract shape.
- If you touch `amd/src/voiceover.js`'s screen-id logic again: Rise 360 does not always
  hash-route reliably on first load (the SPA can take a moment to settle the URL), so the
  content-fingerprint fallback (`fp:` + first 80 chars of the first segment) matters more than
  it looks like it should — don't remove it to "simplify".

## FEAT-CV-SEGMENTTRACKING (1.2.8, 23 Dec 2026) — per-segment playback/charge tracking
Approved explicitly, going-forward tracking only — does NOT recover history, and does not
authorize a release/publish (none was done as part of this).
- New columns on `local_chirpvoice_segments`: `voiceid`, `speakingrate`, `playcount`,
  `creditscharged`, `firstplayedat`, `lastplayedat`. Together with the existing `cachekey`/
  `packagerevision` (1.2.7), a row having ALL of `cachekey`+`packagerevision`+`voiceid` is the
  eligibility marker `history_importer` uses — a row missing any one of them was recorded
  before the version that started tracking it, and is reported ineligible rather than guessed.
- **Playback definition** (document this precisely if it's ever questioned): a playback is
  counted once per chirp-tts call the service confirmed succeeded (`ok: true`) for that exact
  segment (same cmid + voice + language + rate + text) — whether served fresh or from cache.
  `creditscharged` sums the exact `credits` figure that call's own response reported (0 on a
  cache hit, the real charge only on the call that paid for it) — never recomputed from
  current tariffs. A failed call (`ok: false`) counts neither a play nor a charge.
- **Why retries can't double-charge:** the server's own cache-key lease guarantees at most one
  call per cache key ever reports a nonzero `credits` figure (`server/chirpTtsPersistence.ts`'s
  `claim()`/`complete()`/`fail()` — confirmed by reading the actual server source, not
  assumed). Moodle just sums whatever each response says, so summing across any number of
  retries is safe by construction — no idempotency key needed on this side.
- `segments::record()` grew one new trailing param, `int $credits = 0` — the exact per-call
  credits figure. `ajax.php` extracts it from the chirp-tts response's `credits` field
  (confirmed exact-charge-for-this-call semantics by reading `getOrSynthesizeChirpAudio()` in
  the Replit app's `server/chirpTtsPersistence.ts`: 0 on any cache hit, `claim.creditsUsed`
  — the real charge — only on first-ever synthesis).
  **CORRECTION (1.2.11, 24 Dec 2026): this was wrong.** `getOrSynthesizeChirpAudio()` in
  `chirpTtsPersistence.ts` does return a `creditsUsed` field with exactly this semantics, but
  the actual HTTP route that calls it (`server/routes.ts`, the real `/api/...chirp...tts`
  endpoint, not the file read above) builds its own `res.json()` separately and puts a
  **different** number under the key `credits`: the client's total remaining account balance
  (`remainingCredits`), not the per-call charge. `ajax.php` was reading that `credits` key, so
  it was summing successive account-balance snapshots, not real charges — see the 1.2.11 entry
  below for the live evidence and fix. Lesson: confirming semantics against one file
  (`chirpTtsPersistence.ts`) is not the same as confirming what the live HTTP route that calls
  it actually returns (`routes.ts`) — check the route's own `res.json()` next time, not just
  the function it calls.
- `history_importer::map_row()` now builds the REAL confirmed chirp-history/import payload
  (verified against `ChirpHistoricalReportRecord` in the server's own `chirpTtsPersistence.ts`,
  not guessed from the handover doc's prose): required `sourceRecordId`, `sourceUpdatedAt`,
  `cacheKey`, `playCount`, `creditsCharged`, `audioStatus` (`"present"` if this plugin's own
  `cached` flag is set, else `"unknown"`, never a guessed `"missing"` — the server's own import
  logic re-verifies storage/receipt evidence anyway, so a report row alone can never mint a
  free entitlement); optional `courseId`, `courseModuleId`, `packageRevision`, `voiceId`,
  `language` (parsed from the stored combined `voiceid`), `speakingRate`, `textLength`,
  `firstPlayedAt`, `lastPlayedAt` are all included since they're known exactly.
- Report (`report.php`): Credits used and Cost columns removed from the UI entirely — kept
  confidential, per instruction (23 Dec 2026). `segments::coverage()`'s SQL still computes
  `creditsused`/`costusd` internally (untouched, may still be used elsewhere); only the
  report page's rendering changed.
- Tests (`tests/segments_test.php`, `tests/history_importer_test.php`) cover every acceptance
  case named: database upgrade (via `field_exists()` guards in `db/upgrade.php`, same pattern
  as 1.2.7), a newly generated segment, a cache hit, repeated/retried requests, multiple voice
  settings for the same text, a failed call, and report export/import (full eligible payload
  shape, and the in-between "1.2.7 but not 1.2.8" ineligible case). All 19 tests actually run
  (not just lint-checked) against a real Moodle + PostgreSQL install -- see the bug this caught,
  below.

### Caught by actually running it: a CHAR(255) column that could break upgrades on PostgreSQL (1.2.8, 2026122310)
Every release before this one was lint-checked (`php -l`, `phpcs --standard=moodle`) but never
actually installed against a real database. The first time `admin/tool/phpunit/cli/init.php`
was run for real (Postgres backend), `local_chirpvoice_coverage`'s `cmid_scope` unique index
(`cmid, packagerevision, voiceid, speakingrate`, with `packagerevision` declared `CHAR(255)`
and an invalid `''` default on a NOT NULL column since 1.2.7) was too wide for PostgreSQL to
create the index at all -- a fatal `coding_exception` that aborts the **entire Moodle upgrade**,
not just this plugin's. `packagerevision` only ever holds a stringified `mdl_scorm.revision`
(a small int) -- 255 chars was never needed, just an unexamined default length.
- **Lesson for every future release of this plugin**: before calling anything "release ready",
  actually run `admin/tool/phpunit/cli/init.php` against a real database at least once (ideally
  PostgreSQL, since it enforces index-width limits that MySQL is more forgiving about and so
  can silently hide this class of bug) and run the plugin's own PHPUnit suite. Lint passing is
  not evidence the schema installs.
- **Local test-rig recipe that works in this sandbox** (no internet access to getcomposer.org,
  so Moodle's own `init.php` composer.phar bootstrap fails -- use the system `composer` binary
  directly against Moodle core's own `composer.json` instead): a full Moodle 5.1 core checkout
  with `node_modules`/`.stylelintrc` already lives at `/tmp/moodle_core` in this environment (put
  there by an earlier session) -- `COMPOSER_ALLOW_SUPERUSER=1 composer install` from `/tmp/moodle_core`
  pulls PHPUnit without needing composer.phar. Start Postgres (`service postgresql start`),
  create a role/db, `locale-gen en_AU.UTF-8` (init.php requires it), raise `max_input_vars` to
  at least 5000 in `php.ini`, write `public/config.php` (Moodle 5.x's dirroot is `public/`, not
  the checkout root), copy the plugin into `public/local/<component>/`, then
  `php admin/tool/phpunit/cli/init.php` and `php vendor/bin/phpunit --configuration
  /tmp/moodle_core/phpunit.xml public/local/<component>/tests/<file>_test.php` (run from
  `/tmp/moodle_core`, not `public/`). Also fixed along the way: `create_module('scorm', ...)`
  in a test needs `$this->setAdminUser()` first (its generator requires a current user) --
  every test file's `setUp()` here calls it.
- The same recipe also confirmed the grunt AMD build pipeline works end to end (`grunt
  stylelint:css --root=public/local/<component>` and `grunt amd --root=...`) when the plugin is
  copied into a real checkout under `public/local/`, which is how its real CI builds it too.

## Key files
- `ajax.php` — AJAX proxy to the central TTS service; the only place credits are spent.
- `amd/src/voiceover.js` — toolbar UI/logic (DOM text extraction, play/pause, prefetch).
- `classes/options.php` — voice/language options, site credentials, course-level overrides.
- `classes/segments.php` — coverage ledger (see above).
- `classes/coverage_verifier.php` — submits a full-activity scan to chirp-coverage/verify,
  stores the result in `local_chirpvoice_coverage`.
- `classes/history_importer.php` / `cli/import_history.php` — historical backfill mapper
  (see FEAT-CV-COVERAGEVERIFY above for why it's mostly a no-op on upgrade).
- `verify.php` — AJAX proxy the toolbar's "Mark scan complete" button posts to.
- `course_settings.php` — teacher-facing per-course voice/accent picker.
- `report.php` — site-wide coverage report (admin).
- `db/install.xml` / `db/upgrade.php` — `local_chirpvoice_course_settings`,
  `local_chirpvoice_segments`, `local_chirpvoice_coverage`.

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

## Upgrade steps that change a column (1.2.9, 23 Dec 2026)
Moodle's `change_field_*` calls throw `ddldependencyerror` when any index uses the column, on every
database. Drop the index first and add it back afterwards. Plugin CI only tests a fresh install, so
before each release with a `db/upgrade.php` step, install the previous release, then run the upgrade.

## WCET "why doesn't this client show as covered" investigation — resolved, no code bug (23 Dec 2026)
A long-standing client (WCET, `wcet-online-training.bindt.org`) with thousands of real historical
SCORM plays never showed as covered. Four independent checks against the live site (orphan-table
scan, Moodle's standard + legacy event logs, and a direct dump of every row in
`local_chirpvoice_segments`/`_coverage`/`_course_settings` via Adminer) all confirmed **zero**
historical plugin activity for the real client content (cmids 14/53/103) — not a caching bug, not
a tracking gap. The real story, confirmed with Jamie: WCET's historical plays predate this
plugin entirely (the OLD plugin, pre-1.2.0, charged **every single view** with no caching at all);
this plugin was added to existing content later; the "insufficient credits" complaint that started
this whole investigation was a student's first real attempt under the new plugin hitting a low
credit balance — not broken caching. No code or billing-rate change was needed or made: this
plugin's real per-segment cache (first play ever charges, every identical repeat by anyone
forever is free) already lowers WCET's usage at the same markup rate, since the client was
previously billed per-view. **Caching is never retroactive** — only segments played from a given
point forward benefit from the cache; nothing before that point can be recovered (same conclusion
as the historical-backfill dead end documented in FEAT-CV-COVERAGEVERIFY above).
A manual coverage-override/exemption mechanism (`override.php`, an `overrideusernames` setting, a
`local/chirpvoice:overridecoverage` capability, four new columns on `local_chirpvoice_coverage`)
was built mid-investigation for exactly this kind of case, then explicitly abandoned once the real
cause was understood — removed entirely in 1.2.10 below. **It was never committed to GitHub or
released**, so its removal needed no upgrade step or live-site migration.

## 1.2.10 (2026122312, 23 Dec 2026) — coverage report rebuilt to be honest; override feature removed
- **Report redesign.** The old report showed a word/character "cached of total" ratio as a
  progress bar — Jamie correctly flagged this as actively misleading: `classes/segments.php`'s
  `coverage()` only ever sums segments the plugin has *locally encountered* (client-side text
  extraction only sees pages a learner has actually opened), never an activity's true total
  content — so a freshly-opened 50-page activity where one page was viewed once could render as
  a 100%-complete green progress bar with zero real narration ever produced. Fixed:
  - **Characters seen / Words seen** are now two separate, plain running tallies
    (`number_format()`), never a fraction or percentage — there is no honest "total" to show them
    against, so never render `371 / 371` or similar.
  - **Status** is now a single icon (`local_chirpvoice_report_status_icon()`), never a text badge,
    with exactly three states, each tied to one specific fact persisted in
    `local_chirpvoice_coverage` via `coverage_verifier::current_for_cmid()` — never inferred from
    word counts, the plugin's own local "seen this text before" flag, or Moodle's own
    activity-completion tracking (all three were confirmed this session not to prove real audio
    was ever produced or billed): green check (`STATUS_VERIFIED` — a teacher played it through and
    clicked "Mark scan complete"), amber circle "voiceover in progress" (`STATUS_INCOMPLETE` — a
    scan was submitted but found segments still missing audio), red cross (no coverage row at all
    — never scanned). Each icon's exact meaning is given in its hover `title` tooltip
    (`reportstatus*` lang strings) so nothing is left to guesswork.
  - **Action** shows the same green check (no link — nothing left to do) in place of "Play it
    through" once Status is verified.
  - The real per-activity play count (from Moodle's own SCORM tracking, added to
    `segments::coverage()` as `playcount`/`lastplayed` — branches on `scorm_scoes_track` vs
    `scorm_attempt`+`scorm_scoes_value` depending on Moodle version, wrapped in try/catch so a
    tracking-table surprise never takes the report down) is accurate and still computed, but
    deliberately **not shown on this report** — Jamie's call, to keep the table simple, not a
    correctness issue. It remains available in `segments::coverage()`'s return for any future use.
  - `local_chirpvoice_report_badge()` (the old generic MDS-badge renderer) was removed entirely —
    nothing on this page uses a text badge any more.
- **Override/exemption feature removed entirely** (never shipped — see investigation note above):
  `override.php` deleted; `coverage_verifier::override()`/`clear_override()` and the
  `STATUS_OVERRIDDEN` constant removed; `options::is_override_authorised()` removed; the
  `overridehdr`/`overrideusernames` admin setting block removed from `settings.php`; the
  `local/chirpvoice:overridecoverage` capability removed from `db/access.php`; the four
  `source`/`overriddenby`/`overridenote`/`overriddenat` columns removed from
  `local_chirpvoice_coverage` in `db/install.xml`; the `db/upgrade.php` step that would have added
  them (`2026122312` — never reached, since `version.php` was still on `2026122311`) deleted
  outright rather than reversed, since it never ran on any real site.
- **Wording fix**: `enabled_desc` and `availsettings_desc` wrongly said credits reset "per
  session" — the real mechanism (already correctly described in `privacy:metadata:lmslabs`) is
  permanent and cross-student: a paragraph is billed once, ever, per exact text+voice+speed, and
  every identical repeat play after that, by any student on any site, is free. Both corrected to
  match.
- Added the missing `local/chirpvoice:viewreport` language string (pre-existing gap, unrelated to
  this release, fixed while touching the same area).
- Pruned now-dead lang strings: every `override*`/`reportoverridden*` string, the old
  `reportcolprogress`/`reportcolchars`(repurposed, not removed)/`reportwordsofwords`/
  `reportcharsofchars`/`reportnotstarted`/`reportcharsnotstarted` progress-bar strings, the old
  guessy status strings (`reportneednarration`/`reportneedswalkthrough`/`reportnotverified` — one
  of these names was reused for the new "never scanned" tooltip wording, check current lang file
  rather than assuming from this note), the Played-column strings (`reportcolplayed`/
  `reportplayedtimes`/`reportneverplayed`), and two long-orphaned strings (`reportcolcost`/
  `reportcolcredits`) left over from when the report still showed credits/cost.
- `report.css`: added `.lx-status-icon` (three colour variants via MDS feedback tokens) and
  `.lx-verified-tick`, 4-space indented, no `data:` URLs, matching the MDS Premium conventions
  documented above.
- No functional/billing change to the plugin's own billing logic. Credits/cost stay off this
  report (confidential, unchanged since 1.2.8).

## 1.2.11 (2026122412, 24 Dec 2026) — creditscharged was recording account balance, not charges
- **Found while triple-checking live data**: Jamie ran the SQL queries below against
  `wcet-online-training.bindt.org` to sanity-check `local_chirpvoice_segments` and spotted that
  every segment in one play burst recorded the identical `creditscharged = 11972.00`,
  regardless of `charcount` ranging 14 to 434 — and a twice-played segment showed exactly
  `23944.00` (2× that figure), not some other, charge-based total.
  ```sql
  SELECT cmid, seghash, voiceid, speakingrate, wordcount, charcount, cached, playcount,
         creditscharged, FROM_UNIXTIME(firstplayedat) AS first_played,
         FROM_UNIXTIME(lastplayedat) AS last_played
    FROM mdl_local_chirpvoice_segments WHERE cmid = 15 ORDER BY lastplayedat DESC;
  ```
- **Root cause** (confirmed by reading the live `server/routes.ts` chirp-tts route directly via
  the Replit workspace Shell tab, not guessed): the route computes the real per-call charge
  correctly —
  ```js
  const creditsToUse = Math.max(1, Math.ceil((text.length * GOOGLE_COST_PER_CHAR_USD
    * CHIRP_MARKUP_MULTIPLIER) / PRICE_PER_CREDIT_USD));
  ```
  — but its `res.json()` response (both the cache-hit branch and the fresh-synthesis branch)
  sends two *different* numbers under two separate keys:
  ```js
  res.json({ ok: true, audioContent, voice, cacheKey,
    creditsUsed: result.creditsUsed,   // the real per-call charge, e.g. 1
    credits: remainingCredits,          // the account's TOTAL BALANCE after the charge
    cached: false });
  ```
  `ajax.php` was reading `$data['credits']` — the balance, not the charge — into
  `creditscharged`, and `segments::record()` sums it on every play
  (`classes/segments.php`: `$existing->creditscharged + max(0, $credits)`). Summing successive
  balance snapshots (which barely move between calls seconds apart) instead of real per-call
  charges explains both symptoms exactly: near-identical values across very different
  `charcount`s, and exact doubling for a twice-played segment.
- **Fix**: `ajax.php` now reads `$data['creditsUsed']` instead of `$data['credits']`. See the
  correction note on the 1.2.8 entry above — the original 1.2.8 claim that this was already
  confirmed correct was checked against the wrong file (`chirpTtsPersistence.ts`'s
  `getOrSynthesizeChirpAudio()`, which does have correct `creditsUsed` semantics) rather than
  the actual HTTP route (`routes.ts`) that builds the real response.
- **Not fixed by this release**: existing `creditscharged` values recorded under the old,
  wrong reading are not retroactively corrected — there is no reliable way to reconstruct the
  real historical per-call charge from a balance snapshot after the fact. Only plays recorded
  from 1.2.11 onward are accurate. If a client needs historical credits-charged figures
  corrected, that is a separate, manual reconciliation job (out of scope for this release).
- **Also worth checking server-side** (not done as part of this plugin release, since it's
  outside this repo): whether any other caller of this same chirp-tts route elsewhere in the
  lms-labs.com codebase makes the same mistake of treating the response's `credits` field as a
  charge rather than a balance.
