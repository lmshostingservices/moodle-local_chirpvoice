# Changelog — AI SCORM Voiceover (local_chirpvoice)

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
  length (no exact rate or multiplier disclosed, per the 1.2.4 confidentiality fix). No
  functional change.

## 1.2.4 (2026122304) — 2026-12-23

### Changed
- Removed the exact pricing-margin figures (Google's real per-character rate and our markup
  multiplier) from the admin-visible report description — confidential, not something this
  page should disclose. The report still explains that credits are billed by length.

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
- **Pricing moved from a flat 3-credits-per-paragraph charge to billing by character length**:
  3x what Google actually charges for Chirp 3 HD synthesis (its real cost is $30 per 1 million
  characters), with a 1-credit floor so no paragraph is ever free. A short heading now costs far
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
