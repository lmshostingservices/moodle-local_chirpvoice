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
 * Built with the Moodle Design System (Badge, Link, Progress bar, Alert components) plus the
 * LMS Labs premium styling layer, loaded from report.css (not site-wide — this page only).
 * A results table has no MDS component, so it is an LMS Labs pattern (.lx-table) built from
 * MDS tokens, per that design system's own guidance for anything it doesn't cover.
 *
 * @package    local_chirpvoice
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_chirpvoice\segments;
use local_chirpvoice\coverage_verifier;

require_login();
admin_externalpage_setup('local_chirpvoice_report');

$context = context_system::instance();

$PAGE->requires->css('/local/chirpvoice/report.css');

/**
 * Render an MDS Badge: <span class="mds-badge badge mds-badge--{variant}">{label}</span>.
 *
 * @param string $label
 * @param string $variant One of primary, secondary, success, danger, warning, info.
 * @return string
 */
function local_chirpvoice_report_badge(string $label, string $variant): string {
    // Label is a get_string() result, already safe for direct HTML insertion (Moodle
    // convention) -- not re-escaped here, matching how every other page in this plugin uses it.
    return html_writer::span(
        $label,
        "mds-badge badge mds-badge--{$variant}"
    );
}

/**
 * Render an MDS Link (never Button, for navigation — see MDS Button rules): opens in a new
 * tab since it leaves the report to the real SCORM player.
 *
 * @param moodle_url $url
 * @param string $label
 * @return string
 */
function local_chirpvoice_report_link(moodle_url $url, string $label): string {
    // Label is already safe HTML (a get_string() result, or format_string() output for the
    // course-name link) -- both are Moodle's own "safe to print" contract, not re-escaped here.
    return html_writer::link(
        $url,
        html_writer::span($label, 'mds-link__label'),
        [
            'class' => 'mds-link mds-link--primary',
            'target' => '_blank',
            'rel' => 'noopener noreferrer',
        ]
    );
}

/**
 * Render an MDS Progress bar, inline-labelled ("1,234 / 5,000 words"), mapped to one of the
 * component's own visual states (empty / in-progress / completed) from count alone, exactly
 * as the component itself derives it from value vs max.
 *
 * @param int $cached
 * @param int $total
 * @return string
 */
function local_chirpvoice_report_progress(int $cached, int $total): string {
    $max = max($total, 1);
    $value = min($cached, $max);
    $fillpercent = $total > 0 ? ($value / $max) * 100 : 0;
    $status = $fillpercent <= 0 ? 'empty' : ($fillpercent >= 100 ? 'completed' : 'in-progress');

    $count = $total > 0
        ? get_string('reportwordsofwords', 'local_chirpvoice', (object) [
            'cached' => number_format($cached),
            'total' => number_format($total),
        ])
        : get_string('reportnotstarted', 'local_chirpvoice');

    $track = html_writer::div('', 'mds-progress-bar-fill progress-bar', [
        'style' => 'width:' . $fillpercent . '%',
    ]);
    $track = html_writer::div($track, 'mds-progress-bar-track progress', [
        'role' => 'progressbar',
        'aria-valuenow' => $value,
        'aria-valuemin' => 0,
        'aria-valuemax' => $max,
        'aria-label' => $count,
    ]);
    $countspan = html_writer::span(s($count), 'mds-progress-bar-count');

    return html_writer::div(
        $track . $countspan,
        "mds-progress-bar mds-progress-bar--label-inline mds-progress-bar--{$status}"
    );
}

/**
 * Render a non-dismissible MDS Alert (info variant), matching the component's own markup
 * exactly (icon-wrap + content + text, no dismiss control).
 *
 * @param string $message
 * @return string
 */
function local_chirpvoice_report_alert(string $message): string {
    $icon = html_writer::span('', 'mds-alert-icon');
    $iconwrap = html_writer::span($icon, 'mds-alert-icon-wrap', ['aria-hidden' => 'true']);
    // Message is a get_string() result, safe for direct HTML insertion per Moodle convention.
    $text = html_writer::tag('p', $message, ['class' => 'mds-alert-message']);
    $textwrap = html_writer::div($text, 'mds-alert-text', ['role' => 'status']);
    $content = html_writer::div($textwrap, 'mds-alert-content');
    return html_writer::div($iconwrap . $content, 'mds-alert alert mds-alert--info alert-info mds-alert--no-title');
}

echo $OUTPUT->header();

echo html_writer::start_div('lx-page mds-premium');
echo html_writer::start_div('lx-card');

echo $OUTPUT->heading(get_string('reporttitle', 'local_chirpvoice'));
echo html_writer::tag('p', get_string('reportdesc', 'local_chirpvoice'), ['class' => 'mds-text-subtle']);

$rows = segments::coverage();

if (!$rows) {
    echo local_chirpvoice_report_alert(get_string('reportnoscorm', 'local_chirpvoice'));
    echo html_writer::end_div();
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    exit;
}

echo html_writer::start_div('lx-table-wrap');
echo html_writer::start_tag('table', ['class' => 'lx-table']);

echo html_writer::start_tag('thead');
echo html_writer::start_tag('tr');
// Credits used and cost are intentionally NOT shown on this report -- confidential, per
// Jamie's instruction (23 Dec 2026). segments::coverage() still computes them internally
// (used elsewhere), but this page never renders those figures.
$reportcolstrings = [
    'reportcolcourse', 'reportcolactivity', 'reportcolprogress', 'reportcolchars',
    'reportcolstatus', 'reportcolaction',
];
foreach ($reportcolstrings as $colstring) {
    echo html_writer::tag('th', get_string($colstring, 'local_chirpvoice'));
}
echo html_writer::end_tag('tr');
echo html_writer::end_tag('thead');

echo html_writer::start_tag('tbody');
foreach ($rows as $row) {
    $courselink = local_chirpvoice_report_link(
        new moodle_url('/course/view.php', ['id' => $row->courseid]),
        format_string($row->coursefullname)
    );

    // Format_string() already escapes for HTML output (its default 'escape' option) -- do not
    // re-escape, or entities like an apostrophe in a course/activity name show up doubled.
    $activityname = format_string($row->name);

    $progress = local_chirpvoice_report_progress((int) $row->cachedwords, (int) $row->totalwords);

    // Characters cached, of characters seen -- what credits/cost below are actually billed on,
    // not the word count above (which is just the completion gauge). totalchars is only known
    // once at least one segment has actually been sent for synthesis (client-side extraction
    // only sees the page currently rendered in the SCORM iframe, not the whole package), so a
    // real "0" here would be indistinguishable from "nobody has played this through yet" --
    // which reads to an admin as "there's no narration content", even on a course that plainly
    // has plenty. Mirror the progress bar's own fallback (get_string('reportnotstarted', ...)
    // above) instead of printing a literal "0 of 0". Get_string() output and
    // number_format()/string-concatenated figures are both already safe for direct HTML
    // insertion -- not re-escaped here, same convention as every other cell on this page.
    $charcell = $row->totalchars > 0
        ? get_string('reportcharsofchars', 'local_chirpvoice', (object) [
            'cached' => number_format((int) $row->cachedchars),
            'total' => number_format((int) $row->totalchars),
        ])
        : get_string('reportcharsnotstarted', 'local_chirpvoice');

    // FEAT-CV-COVERAGEVERIFY: "Fully covered" now means the central service has confirmed
    // every distinct cache key in a COMPLETE activity scan has a readable, persistent audio
    // object right now -- not just that this plugin has, at some point, locally seen every
    // segment it happened to notice. The old self-referential check (uncachedsegments === 0)
    // is kept only as the fallback "in progress" signal below, never as proof of coverage.
    $verified = coverage_verifier::current_for_cmid((int) $row->cmid);
    if ($verified && $verified->status === coverage_verifier::STATUS_VERIFIED) {
        $status = local_chirpvoice_report_badge(get_string('reportfullycovered', 'local_chirpvoice'), 'success');
    } else if ($verified && $verified->status === coverage_verifier::STATUS_INCOMPLETE) {
        $missingcount = $verified->missingkeys ? count(json_decode($verified->missingkeys, true) ?: []) : 0;
        $status = local_chirpvoice_report_badge(
            get_string('reportscanincomplete', 'local_chirpvoice', $missingcount),
            'warning'
        );
    } else if (!$row->hascompletion) {
        $status = local_chirpvoice_report_badge(get_string('reportneedswalkthrough', 'local_chirpvoice'), 'secondary');
    } else {
        $status = local_chirpvoice_report_badge(get_string('reportnotverified', 'local_chirpvoice'), 'warning');
    }

    $playlink = local_chirpvoice_report_link(
        new moodle_url('/mod/scorm/view.php', ['id' => $row->cmid]),
        get_string('reportplaythrough', 'local_chirpvoice')
    );

    echo html_writer::start_tag('tr');
    echo html_writer::tag('td', $courselink);
    echo html_writer::tag('td', $activityname);
    echo html_writer::tag('td', $progress);
    echo html_writer::tag('td', $charcell);
    echo html_writer::tag('td', $status);
    echo html_writer::tag('td', $playlink);
    echo html_writer::end_tag('tr');
}

echo html_writer::start_tag('tr', ['class' => 'lx-table-totalrow']);
echo html_writer::tag('td', get_string('reporttotalrow', 'local_chirpvoice'), ['colspan' => 3]);
echo html_writer::tag('td', '', ['colspan' => 3]);
echo html_writer::end_tag('tr');

echo html_writer::end_tag('tbody');

echo html_writer::end_tag('table');
echo html_writer::end_div();

echo html_writer::empty_tag('hr', ['class' => 'lx-divider']);
echo html_writer::tag('p', get_string('reportfooter', 'local_chirpvoice'), ['class' => 'mds-text-subtle']);

echo html_writer::end_div();
echo html_writer::end_div();

echo $OUTPUT->footer();
