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

namespace local_chirpvoice\hook;

use local_chirpvoice\options;

/**
 * Adds the AI SCORM Voiceover toolbar to the SCORM player page.
 *
 * @package    local_chirpvoice
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class before_footer_html_generation {
    /**
     * Hook callback for core\hook\output\before_footer_html_generation.
     *
     * @param \core\hook\output\before_footer_html_generation $hook The hook object.
     * @return void
     */
    public static function callback(\core\hook\output\before_footer_html_generation $hook): void {
        global $PAGE, $SCRIPT;

        if (!get_config('local_chirpvoice', 'enabled')) {
            return;
        }

        // Only the SCORM player page contains lesson content to read.
        if ($PAGE->pagetype !== 'mod-scorm-player' && $SCRIPT !== '/mod/scorm/player.php') {
            return;
        }

        $courseid = (int) ($PAGE->course->id ?? 0);
        $cmid = (int) ($PAGE->cm->id ?? 0);
        $context = ($courseid > SITEID) ? \context_course::instance($courseid, IGNORE_MISSING) : null;
        if (!$context || !has_capability('local/chirpvoice:use', $context)) {
            return;
        }

        [$siteid, $apikey] = options::credentials();
        $canmanage = has_capability('moodle/course:manageactivities', $context);
        // The teacher's saved accent, if it is still enabled by the administrator.
        $courselanguage = '';
        $settings = options::course_settings($courseid);
        if ($settings && !empty($settings->allowedlanguages)) {
            $saved = array_intersect(options::split($settings->allowedlanguages), options::allowed_languages());
            $courselanguage = $saved ? reset($saved) : '';
        }

        $config = [
            'proxyUrl' => (new \moodle_url('/local/chirpvoice/ajax.php'))->out(false),
            // FEAT-CV-COVERAGEVERIFY: used by the "Mark scan complete" action, teachers/
            // managers only (gated the same way as the existing gear icon below).
            'verifyUrl' => (new \moodle_url('/local/chirpvoice/verify.php'))->out(false),
            'sesskey' => sesskey(),
            'defaultVoice' => get_config('local_chirpvoice', 'voice') ?: 'Aoede',
            'defaultLanguage' => get_config('local_chirpvoice', 'language') ?: 'en-AU',
            'courseLanguage' => $courselanguage,
            'courseVoice' => options::course_voice($courseid),
            'allowedVoices' => implode(',', options::allowed_voices()),
            'allowedLanguages' => implode(',', options::allowed_languages()),
            'hasCredentials' => ($siteid !== '' && $apikey !== ''),
            'courseId' => $courseid,
            'cmId' => $cmid,
            'canManageCourse' => $canmanage,
            'courseSettingsUrl' => $canmanage
                ? (new \moodle_url('/local/chirpvoice/course_settings.php', ['courseid' => $courseid]))->out(false)
                : '',
        ];

        $PAGE->requires->strings_for_js([
            'toolbarlabel', 'play', 'pause', 'resume', 'stop', 'loading', 'slower', 'faster',
            'playtitle', 'pausetitle', 'stoptitle', 'geartitle',
            'msgnotconfigured', 'msgnocredits', 'msgerror', 'msgnotext', 'msgbadresponse',
            'msgnetwork', 'msgtimeout', 'msgaudionotready', 'msgaudiofailed',
            'msgscanmarkcomplete', 'msgscansubmitting', 'msgscanverified', 'msgscanincomplete',
            'msgscanerror', 'msgscanhint',
        ], 'local_chirpvoice');
        $PAGE->requires->js_call_amd('local_chirpvoice/voiceover', 'init', [$config]);
    }
}
