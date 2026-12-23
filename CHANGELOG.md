# Changelog — AI SCORM Voiceover (local_chirpvoice)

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
