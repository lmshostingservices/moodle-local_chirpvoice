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
 * Voice and accent options shared by the settings pages, the AJAX proxy and the toolbar.
 *
 * @package    local_chirpvoice
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class options {
    /** @var string[] All Chirp 3 HD voice names. */
    public const VOICES = ['Aoede', 'Charon', 'Fenrir', 'Kore', 'Leda', 'Orus', 'Puck', 'Zephyr'];

    /** @var string[] Female voices (used to group the course voice menu). */
    public const FEMALE_VOICES = ['Aoede', 'Kore', 'Leda', 'Zephyr'];

    /** @var string[] Male voices (used to group the course voice menu). */
    public const MALE_VOICES = ['Charon', 'Fenrir', 'Orus', 'Puck'];

    /** @var string[] All supported accent codes. */
    public const LANGUAGES = [
        'en-AU', 'en-US', 'en-GB', 'fr-FR', 'de-DE', 'es-ES', 'es-US', 'ja-JP',
        'ko-KR', 'pt-BR', 'zh-CN', 'zh-TW', 'ar-XA', 'hi-IN', 'it-IT', 'nl-NL',
        'pl-PL', 'ru-RU', 'sv-SE', 'tr-TR', 'uk-UA', 'vi-VN', 'th-TH', 'id-ID',
        'ms-MY', 'fil-PH', 'cs-CZ', 'da-DK', 'fi-FI', 'nb-NO', 'hu-HU',
    ];

    /** @var string[] Accents enabled when the administrator has not chosen any. */
    public const DEFAULT_LANGUAGES = ['en-AU', 'en-US', 'en-GB'];

    /**
     * Voice menu: voice name => description.
     *
     * @return array
     */
    public static function voice_options(): array {
        $options = [];
        foreach (self::VOICES as $voice) {
            $options[$voice] = get_string('voice_' . strtolower($voice), 'local_chirpvoice');
        }
        return $options;
    }

    /**
     * Accent menu: accent code => accent name.
     *
     * @return array
     */
    public static function language_options(): array {
        $options = [];
        foreach (self::LANGUAGES as $code) {
            $options[$code] = get_string('lang_' . strtolower(str_replace('-', '_', $code)), 'local_chirpvoice');
        }
        return $options;
    }

    /**
     * Voices enabled by the site administrator.
     *
     * @return string[]
     */
    public static function allowed_voices(): array {
        $raw = (string) get_config('local_chirpvoice', 'allowedvoices');
        $voices = array_values(array_intersect(self::split($raw), self::VOICES));
        return $voices ?: self::VOICES;
    }

    /**
     * Accents enabled by the site administrator.
     *
     * @return string[]
     */
    public static function allowed_languages(): array {
        $raw = (string) get_config('local_chirpvoice', 'allowedlanguages');
        if ($raw === '') {
            return self::DEFAULT_LANGUAGES;
        }
        $languages = array_values(array_intersect(self::split($raw), self::LANGUAGES));
        return $languages ?: ['en-AU'];
    }

    /**
     * Saved voice/accent settings for a course, or null.
     *
     * @param int $courseid
     * @return \stdClass|null
     */
    public static function course_settings(int $courseid): ?\stdClass {
        global $DB;
        if ($courseid <= SITEID) {
            return null;
        }
        $record = $DB->get_record('local_chirpvoice_course_settings', ['courseid' => $courseid]);
        return $record ?: null;
    }

    /**
     * Accents usable in a course: the teacher's choice limited to the admin-enabled list.
     *
     * @param int $courseid
     * @return string[]
     */
    public static function course_languages(int $courseid): array {
        $admin = self::allowed_languages();
        $settings = self::course_settings($courseid);
        if ($settings && !empty($settings->allowedlanguages)) {
            $course = array_values(array_intersect(self::split($settings->allowedlanguages), $admin));
            if ($course) {
                return $course;
            }
        }
        return $admin;
    }

    /**
     * The voice chosen for a course, if it is still enabled by the administrator.
     *
     * @param int $courseid
     * @return string Empty string when no course voice applies.
     */
    public static function course_voice(int $courseid): string {
        $settings = self::course_settings($courseid);
        if ($settings && !empty($settings->voice)) {
            $voice = trim($settings->voice);
            if (in_array($voice, self::allowed_voices(), true)) {
                return $voice;
            }
        }
        return '';
    }

    /**
     * Split a comma-separated config value into trimmed, non-empty items.
     *
     * @param string $value
     * @return string[]
     */
    public static function split(string $value): array {
        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }

    /**
     * Site ID and API key, from local_aiconfig when installed, otherwise this plugin's settings.
     *
     * @return array [siteid, apikey]
     */
    public static function credentials(): array {
        global $CFG;
        $siteid = '';
        $apikey = '';
        $aiconfiglib = $CFG->dirroot . '/local/aiconfig/lib.php';
        if (file_exists($aiconfiglib)) {
            require_once($aiconfiglib);
            if (function_exists('local_aiconfig_get_siteid')) {
                $siteid = (string) local_aiconfig_get_siteid();
            }
            if (function_exists('local_aiconfig_get_apikey')) {
                $apikey = (string) local_aiconfig_get_apikey();
            }
        }
        if ($siteid === '') {
            $siteid = (string) get_config('local_chirpvoice', 'siteid');
        }
        if ($apikey === '') {
            $apikey = (string) get_config('local_chirpvoice', 'apikey');
        }
        return [$siteid, $apikey];
    }
}
