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
 * AI SCORM Voiceover - course voice and accent settings for teachers.
 *
 * Teachers with moodle/course:manageactivities choose the voice and speaking accent
 * used by the voiceover in their course, from the options the administrator has enabled.
 *
 * @package    local_chirpvoice
 * @copyright  2026 AI Grader
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_chirpvoice\options;

$courseid = required_param('courseid', PARAM_INT);
$saved = optional_param('saved', 0, PARAM_BOOL);

$course = get_course($courseid);
$context = context_course::instance($course->id);

require_login($course);
require_capability('moodle/course:manageactivities', $context);

$pageurl = new moodle_url('/local/chirpvoice/course_settings.php', ['courseid' => $course->id]);
$PAGE->set_url($pageurl);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('coursesettingstitle', 'local_chirpvoice'));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

// Options the administrator has enabled.
$allowedvoices = options::allowed_voices();
$allowedlangs = options::allowed_languages();
$voicenames = array_intersect_key(options::voice_options(), array_flip($allowedvoices));
$langnames = array_intersect_key(options::language_options(), array_flip($allowedlangs));

// Current values: the saved course setting, else the site default, else the first allowed option.
$existing = options::course_settings($course->id);

$currentvoice = options::course_voice($course->id);
if ($currentvoice === '') {
    $sitevoice = get_config('local_chirpvoice', 'voice') ?: 'Aoede';
    $currentvoice = in_array($sitevoice, $allowedvoices, true) ? $sitevoice : $allowedvoices[0];
}

$currentlang = '';
if ($existing && !empty($existing->allowedlanguages)) {
    $savedlangs = array_values(array_intersect(options::split($existing->allowedlanguages), $allowedlangs));
    $currentlang = $savedlangs[0] ?? '';
}
if ($currentlang === '') {
    $sitelang = get_config('local_chirpvoice', 'language') ?: 'en-AU';
    $currentlang = in_array($sitelang, $allowedlangs, true) ? $sitelang : $allowedlangs[0];
}

// Save.
if (optional_param('savesettings', false, PARAM_BOOL) && confirm_sesskey()) {
    $submittedvoice = optional_param('coursevoice', '', PARAM_ALPHA);
    if (!in_array($submittedvoice, $allowedvoices, true)) {
        $submittedvoice = $currentvoice;
    }

    // The accent menu is disabled (and not submitted) when only one accent is enabled.
    $submittedlang = optional_param('courselang', $currentlang, PARAM_ALPHANUMEXT);
    if (!in_array($submittedlang, $allowedlangs, true)) {
        $submittedlang = $currentlang;
    }

    $now = time();
    if ($existing) {
        $existing->voice = $submittedvoice;
        $existing->allowedlanguages = $submittedlang;
        $existing->timemodified = $now;
        $DB->update_record('local_chirpvoice_course_settings', $existing);
    } else {
        $DB->insert_record('local_chirpvoice_course_settings', (object) [
            'courseid' => $course->id,
            'voice' => $submittedvoice,
            'allowedlanguages' => $submittedlang,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }

    redirect(new moodle_url($pageurl, ['saved' => 1]));
}

// Voice menu grouped into female and male voices.
$voicegroups = [];
foreach (['femalevoices' => options::FEMALE_VOICES, 'malevoices' => options::MALE_VOICES] as $groupkey => $groupvoices) {
    $groupoptions = array_intersect_key($voicenames, array_flip($groupvoices));
    if ($groupoptions) {
        $voicegroups[] = [get_string($groupkey, 'local_chirpvoice') => $groupoptions];
    }
}

$onelang = count($langnames) <= 1;

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('coursesettingstitle', 'local_chirpvoice'));
echo html_writer::tag('p', get_string('coursesettingsdesc', 'local_chirpvoice'), ['class' => 'text-muted']);

if ($saved) {
    echo $OUTPUT->notification(get_string('coursesettingssaved', 'local_chirpvoice'), \core\output\notification::NOTIFY_SUCCESS);
}

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false), 'class' => 'local-chirpvoice-settings']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'savesettings', 'value' => 1]);

// Voice.
echo html_writer::start_tag('fieldset', ['class' => 'border rounded p-3 mb-3']);
echo html_writer::tag('legend', get_string('coursesettingsvoiceheading', 'local_chirpvoice'), ['class' => 'w-auto px-2 h5']);
echo html_writer::tag('p', get_string('coursesettingsvoicedesc', 'local_chirpvoice'), ['class' => 'text-muted']);
echo html_writer::label(get_string('coursesettingsvoiceheading', 'local_chirpvoice'), 'local_chirpvoice_voice', false, [
    'class' => 'visually-hidden sr-only',
]);
echo html_writer::select($voicegroups, 'coursevoice', $currentvoice, false, [
    'id' => 'local_chirpvoice_voice',
    'class' => 'form-select custom-select w-100',
]);
echo html_writer::end_tag('fieldset');

// Accent.
echo html_writer::start_tag('fieldset', ['class' => 'border rounded p-3 mb-3']);
echo html_writer::tag('legend', get_string('coursesettingslangheading', 'local_chirpvoice'), ['class' => 'w-auto px-2 h5']);
echo html_writer::tag('p', get_string('coursesettingslangdesc', 'local_chirpvoice'), ['class' => 'text-muted']);
echo html_writer::label(get_string('coursesettingslangheading', 'local_chirpvoice'), 'local_chirpvoice_lang', false, [
    'class' => 'visually-hidden sr-only',
]);
$langattributes = ['id' => 'local_chirpvoice_lang', 'class' => 'form-select custom-select w-100'];
if ($onelang) {
    $langattributes['disabled'] = 'disabled';
}
echo html_writer::select($langnames, 'courselang', $currentlang, false, $langattributes);
if ($onelang) {
    echo $OUTPUT->notification(get_string('coursesettingsonelang', 'local_chirpvoice'), \core\output\notification::NOTIFY_INFO);
}
echo html_writer::end_tag('fieldset');

// Buttons.
echo html_writer::start_div('d-flex align-items-center gap-3');
echo html_writer::tag('button', get_string('coursesettingssave', 'local_chirpvoice'), [
    'type' => 'submit',
    'class' => 'btn btn-primary me-3 mr-3',
]);
echo html_writer::link(
    new moodle_url('/course/view.php', ['id' => $course->id]),
    get_string('backtocourse', 'local_chirpvoice')
);
echo html_writer::end_div();

echo html_writer::end_tag('form');

echo html_writer::tag(
    'p',
    get_string('coursesettingsfooter', 'local_chirpvoice'),
    ['class' => 'text-muted small mt-4 pt-3 border-top']
);

echo $OUTPUT->footer();
