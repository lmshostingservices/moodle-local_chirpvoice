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
 * AI SCORM Voiceover - site-wide coverage report.
 *
 * Lists every mod_scorm activity on the site with how many words of narration have been
 * requested so far and how many are confirmed covered (paid for and sitting in the central
 * LMS Labs cache, so every future student plays them for free). A green tick means someone
 * has walked the whole activity through once, start to finish, and nothing in it is still
 * waiting on credits. Opening the "Play it through" link takes an admin straight to the real
 * SCORM player so they (or whoever is doing the walkthrough) can do exactly that — this page
 * never drives the player itself, it only reads back what the player's own voiceover toolbar
 * has already reported.
 *
 * @package    local_chirpvoice
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_chirpvoice\segments;

admin_externalpage_setup('local_chirpvoice_report');

$context = context_system::instance();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('reporttitle', 'local_chirpvoice'));
echo html_writer::tag('p', get_string('reportdesc', 'local_chirpvoice'), ['class' => 'text-muted']);

$rows = segments::coverage();

if (!$rows) {
    echo $OUTPUT->notification(get_string('reportnoscorm', 'local_chirpvoice'), \core\output\notification::NOTIFY_INFO);
    echo $OUTPUT->footer();
    exit;
}

$table = new html_table();
$table->head = [
    get_string('reportcolcourse', 'local_chirpvoice'),
    get_string('reportcolactivity', 'local_chirpvoice'),
    get_string('reportcolprogress', 'local_chirpvoice'),
    get_string('reportcolstatus', 'local_chirpvoice'),
    get_string('reportcolaction', 'local_chirpvoice'),
];
$table->attributes['class'] = 'generaltable local-chirpvoice-report';

foreach ($rows as $row) {
    $courselink = html_writer::link(
        new moodle_url('/course/view.php', ['id' => $row->courseid]),
        format_string($row->coursefullname)
    );

    $activityname = format_string($row->name);

    if ((int) $row->totalwords === 0) {
        $progress = get_string('reportnotstarted', 'local_chirpvoice');
    } else {
        $progress = get_string('reportwordsofwords', 'local_chirpvoice', (object) [
            'cached' => number_format((int) $row->cachedwords),
            'total' => number_format((int) $row->totalwords),
        ]);
    }

    if ($row->fullycovered) {
        $status = html_writer::span(
            '✓ ' . get_string('reportfullycovered', 'local_chirpvoice'),
            'local-chirpvoice-covered text-success font-weight-bold'
        );
    } else if (!$row->hascompletion) {
        $status = html_writer::span(
            get_string('reportneedswalkthrough', 'local_chirpvoice'),
            'local-chirpvoice-pending text-muted'
        );
    } else {
        $status = html_writer::span(
            get_string('reportinprogress', 'local_chirpvoice'),
            'local-chirpvoice-pending text-warning'
        );
    }

    $playlink = html_writer::link(
        new moodle_url('/mod/scorm/view.php', ['id' => $row->cmid]),
        get_string('reportplaythrough', 'local_chirpvoice'),
        ['class' => 'btn btn-sm btn-primary', 'target' => '_blank']
    );

    $table->data[] = [$courselink, $activityname, $progress, $status, $playlink];
}

echo html_writer::table($table);

echo html_writer::tag(
    'p',
    get_string('reportfooter', 'local_chirpvoice'),
    ['class' => 'text-muted small mt-4 pt-3 border-top']
);

echo $OUTPUT->footer();
