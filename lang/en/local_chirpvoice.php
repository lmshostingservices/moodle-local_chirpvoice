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

/**
 * AI SCORM Voiceover - English language strings.
 *
 * @package    local_chirpvoice
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['allowedlanguages'] = 'Available languages';
$string['allowedlanguages_desc'] = 'Select which accent languages teachers can choose from in the voiceover toolbar. Hold Ctrl (or Cmd on Mac) to select multiple. All languages cost the same — credits are billed by paragraph length, not by which language or accent is used. <strong>Important:</strong> This setting controls the <em>speaking accent</em>, not content translation. The plugin always reads the original SCORM text (usually English) aloud — selecting French gives a French accent reading English words, not a French translation. Limiting languages reduces options for teachers without affecting quality. At least one language must be selected. Note: not all voice + language combinations are supported by Google — the API will return an error for unsupported combinations. Teachers can choose one of these accents for their course from the gear icon in the voiceover toolbar.';
$string['allowedvoices'] = 'Available voices';
$string['allowedvoices_desc'] = 'Select which Chirp 3 HD voice personalities teachers can choose from in the voiceover toolbar. Hold Ctrl (or Cmd on Mac) to select multiple. All voices cost the same — credits are billed by paragraph length, not by which voice is used. At least one voice must be selected.';
$string['apikey'] = 'API key';
$string['apikey_desc'] = 'Your LMS Labs API key. Find it in your LMS Labs account on lms-labs.com. Not needed if local_aiconfig is configured.';
$string['apiserver'] = 'API server URL';
$string['apiserver_desc'] = 'Base URL of the LMS Labs server. Leave as default unless you have a custom server.';
$string['availsettings'] = 'Credits &amp; availability';
$string['availsettings_desc'] = '<strong>Credit cost: 1-5 credits per paragraph, by length</strong> &mdash; each time a teacher or student clicks Play on a paragraph, credits are deducted from your LMS Labs balance the first time that exact paragraph, voice and speed is ever played; every identical repeat play after that, by any student on any site, is free, permanently. Enabling more voices and languages gives teachers more choice but does not change the per-paragraph cost. Restrict available voices and languages below to limit options shown in the toolbar.';
$string['backtocourse'] = 'Back to course';
$string['chirpvoice:use'] = 'Use the AI SCORM voiceover';
$string['chirpvoice:viewreport'] = 'View the site-wide AI SCORM Voiceover coverage report';
$string['connectionsettings'] = 'API connection';
$string['connectionsettings_desc'] = 'Credentials for the LMS Labs text-to-speech service. If the AI Config plugin (local_aiconfig) is installed and configured, these fields are used as fallback only.';
$string['coursesettingsdesc'] = 'Choose the voice and speaking accent for all voiceovers in this course. The voiceover always reads your SCORM content as written — this setting controls the accent, not the language of the content.';
$string['coursesettingsfooter'] = 'This setting affects the AI SCORM Voiceover toolbar on all SCORM activities in this course. Credit cost is billed by paragraph length, not by language. Language availability is further restricted by your site administrator\'s settings — you cannot add languages that are not enabled site-wide.';
$string['coursesettingslangdesc'] = 'Select the speaking accent for this course. The available accents are set by your site administrator.';
$string['coursesettingslangheading'] = 'Accent';
$string['coursesettingsonelang'] = 'Your administrator has only enabled one accent site-wide, so the accent cannot be changed here. Contact your administrator to enable additional accents.';
$string['coursesettingssave'] = 'Save settings';
$string['coursesettingssaved'] = 'Voiceover settings saved.';
$string['coursesettingstitle'] = 'AI SCORM Voiceover — course voice and accent';
$string['coursesettingsvoicedesc'] = 'Select the voice that will read the voiceover in this course. The available voices are set by your site administrator.';
$string['coursesettingsvoiceheading'] = 'Voice';
$string['defaultlanguage'] = 'Default language';
$string['defaultlanguage_desc'] = 'The language pre-selected in the toolbar. Must be one of the languages enabled in "Available languages" above.';
$string['defaultvoice'] = 'Default voice';
$string['defaultvoice_desc'] = 'The voice pre-selected in the toolbar when a teacher first opens a SCORM lesson. Must be one of the voices enabled in "Available voices" above.';
$string['enabled'] = 'Enable AI SCORM Voiceover';
$string['enabled_desc'] = 'When enabled, a voiceover toolbar appears on SCORM player pages. <strong>Cost: 1-5 credits per paragraph, by length</strong> (charged only the first time that exact paragraph, voice and speed is ever played — every identical repeat play after that, by any student on any site, is free, permanently). Credentials must be configured below (or via the AI Config plugin).';
$string['errorbadresponse'] = 'Invalid response from the voiceover service (HTTP {$a}).';
$string['errorinvalidrequest'] = 'Invalid request.';
$string['errorlanguage'] = 'The selected accent is not available for this course. Please contact your teacher or administrator.';
$string['errornetwork'] = 'Could not connect to the voiceover service.';
$string['errornopermission'] = 'You do not have permission to use the voiceover in this course.';
$string['errornotconfigured'] = 'AI SCORM Voiceover is not configured. Please set the Site ID and API key in the plugin settings (or in AI Config).';
$string['errornotext'] = 'No text provided.';
$string['errorscantoolarge'] = 'This activity has too many screens or segments to verify in one scan. Contact your site administrator.';
$string['errorsesskey'] = 'Your session has expired. Please reload the page.';
$string['faster'] = 'Faster playback';
$string['femalevoices'] = 'Female';
$string['geartitle'] = 'Set the voice and accent for this course. The accent changes how the text sounds; it does not translate the content.';
$string['lang_ar_xa'] = 'Arabic';
$string['lang_cs_cz'] = 'Czech (Czech Republic)';
$string['lang_da_dk'] = 'Danish (Denmark)';
$string['lang_de_de'] = 'German (Germany)';
$string['lang_en_au'] = 'English (Australia)';
$string['lang_en_gb'] = 'English (United Kingdom)';
$string['lang_en_us'] = 'English (United States)';
$string['lang_es_es'] = 'Spanish (Spain)';
$string['lang_es_us'] = 'Spanish (United States)';
$string['lang_fi_fi'] = 'Finnish (Finland)';
$string['lang_fil_ph'] = 'Filipino (Philippines)';
$string['lang_fr_fr'] = 'French (France)';
$string['lang_hi_in'] = 'Hindi (India)';
$string['lang_hu_hu'] = 'Hungarian (Hungary)';
$string['lang_id_id'] = 'Indonesian (Indonesia)';
$string['lang_it_it'] = 'Italian (Italy)';
$string['lang_ja_jp'] = 'Japanese (Japan)';
$string['lang_ko_kr'] = 'Korean (South Korea)';
$string['lang_ms_my'] = 'Malay (Malaysia)';
$string['lang_nb_no'] = 'Norwegian (Norway)';
$string['lang_nl_nl'] = 'Dutch (Netherlands)';
$string['lang_pl_pl'] = 'Polish (Poland)';
$string['lang_pt_br'] = 'Portuguese (Brazil)';
$string['lang_ru_ru'] = 'Russian (Russia)';
$string['lang_sv_se'] = 'Swedish (Sweden)';
$string['lang_th_th'] = 'Thai (Thailand)';
$string['lang_tr_tr'] = 'Turkish (Turkey)';
$string['lang_uk_ua'] = 'Ukrainian (Ukraine)';
$string['lang_vi_vn'] = 'Vietnamese (Vietnam)';
$string['lang_zh_cn'] = 'Chinese (Simplified)';
$string['lang_zh_tw'] = 'Chinese (Traditional)';
$string['loading'] = 'Loading…';
$string['malevoices'] = 'Male';
$string['msgaudiofailed'] = 'Audio could not be played. Please try again.';
$string['msgaudionotready'] = 'Audio not ready — click Play again.';
$string['msgbadresponse'] = 'Voiceover error: unexpected response from the server.';
$string['msgerror'] = 'Voiceover error: {$a}';
$string['msgnetwork'] = 'Voiceover could not connect. Please try again.';
$string['msgnocredits'] = 'Voiceover unavailable — out of credits. Please contact your administrator.';
$string['msgnotconfigured'] = 'Voiceover is not set up yet. Please contact your administrator.';
$string['msgnotext'] = 'No readable text found on this page.';
$string['msgscanerror'] = 'Could not verify coverage: {$a}';
$string['msgscanhint'] = 'Play through every screen in this activity first, then use this once you have reached the end.';
$string['msgscanincomplete'] = 'Not fully covered yet — {$a} segment(s) still need their audio confirmed. Keep playing through any unplayed screens, then mark scan complete again.';
$string['msgscanmarkcomplete'] = 'Mark scan complete';
$string['msgscansubmitting'] = 'Checking with the voiceover service…';
$string['msgscanverified'] = 'Verified — every segment on this activity has durable cached audio. Students will not trigger another charge.';
$string['msgtimeout'] = 'Voiceover timed out. Please try again.';
$string['pause'] = 'Pause';
$string['pausetitle'] = 'Pause or resume';
$string['play'] = 'Play';
$string['playtitle'] = 'Play all sections';
$string['plugindesc'] = 'Adds a floating AI voiceover toolbar to Articulate Rise 360 SCORM pages using Google Chirp 3 HD voices. Users can play individual paragraphs or the full page with high-quality text-to-speech. Requires an LMS Labs account and API credentials.';
$string['pluginname'] = 'AI SCORM Voiceover';
$string['privacy:metadata:lmslabs'] = 'To read a SCORM lesson page aloud, the plugin sends the visible text of that page and the chosen voice settings to the LMS Labs text-to-speech service (lms-labs.com). No information about the learner is sent. The generated audio is cached on that service, keyed only by the text, voice and speed used — never by learner, course or site — so the same page can be read aloud to other students afterwards without being generated (and billed) again; the cache entry itself does not store the page\'s text.';
$string['privacy:metadata:lmslabs:language'] = 'The language and accent chosen for the voice.';
$string['privacy:metadata:lmslabs:speakingrate'] = 'The speaking speed.';
$string['privacy:metadata:lmslabs:text'] = 'The visible text of the current SCORM lesson page.';
$string['privacy:metadata:lmslabs:voice'] = 'The voice chosen for the course.';
$string['reportcolaction'] = 'Action';
$string['reportcolactivity'] = 'SCORM activity';
$string['reportcolcachedchars'] = 'Characters cached';
$string['reportcolcachedwords'] = 'Words cached';
$string['reportcolchars'] = 'Characters seen';
$string['reportcolcourse'] = 'Course';
$string['reportcolstatus'] = 'Status';
$string['reportcolwords'] = 'Words seen';
$string['reportdesc'] = 'Every SCORM activity on this site: how much narration text the plugin has noticed so far (a running count, not a percentage — the real total is only known once an activity has been opened end to end), and whether a teacher has completed a full walkthrough confirmed by the central service as fully covered. Once an activity shows a green tick, every student plays its voiceover for free — the credits have already been spent.';
$string['reportfooter'] = 'A segment counts as covered once the AI voiceover service confirms it has produced (and cached) the audio — whether that happened just now or weeks ago. An activity only shows a green tick once a teacher has played it through from start to finish and clicked "Mark scan complete", and the central service has confirmed every segment it needed is covered. Nothing else on this page — word or character counts included — is proof of that on its own.';
$string['reportnoscorm'] = 'No SCORM activities were found on this site yet.';
$string['reportplaythrough'] = 'Play it through';
$string['reportstatusincompletelabel'] = 'Voiceover in progress';
$string['reportstatusincompletetooltip'] = 'Voiceover started but not finished yet — {$a} segment(s) still need their audio confirmed. Play through any remaining screens, then click Mark scan complete again.';
$string['reportstatusneverscannedtooltip'] = 'Nobody has played this through and clicked Mark scan complete yet.';
$string['reportstatusnotverifiedlabel'] = 'Not yet started';
$string['reportstatusverifiedlabel'] = 'Fully covered';
$string['reportstatusverifiedtooltip'] = 'Fully covered — a teacher played this through and clicked Mark scan complete, and every segment is confirmed to have durable audio. Students play it for free.';
$string['reporttitle'] = 'AI SCORM Voiceover — coverage report';
$string['reporttotalrow'] = 'Site-wide total';
$string['reportverifiedtick'] = 'Verified — fully covered, nothing to play through';
$string['resume'] = 'Resume';
$string['siteid'] = 'Site ID';
$string['siteid_desc'] = 'Your LMS Labs Site ID. Find it in your LMS Labs account on lms-labs.com. Not needed if local_aiconfig is configured.';
$string['slower'] = 'Slower playback';
$string['stop'] = 'Stop';
$string['stoptitle'] = 'Stop playback';
$string['toolbarlabel'] = 'Voiceover';
$string['voice_aoede'] = 'Aoede — warm, natural narrator';
$string['voice_charon'] = 'Charon — clear, authoritative';
$string['voice_fenrir'] = 'Fenrir — deep, measured';
$string['voice_kore'] = 'Kore — calm, professional';
$string['voice_leda'] = 'Leda — gentle, friendly';
$string['voice_orus'] = 'Orus — steady, precise';
$string['voice_puck'] = 'Puck — energetic, engaging';
$string['voice_zephyr'] = 'Zephyr — bright, upbeat';
$string['voicesettings'] = 'Default voice &amp; language';
