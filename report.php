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
 * Lists every mod_scorm activity on the site with two kinds of fact, kept strictly separate
 * because they answer different questions: how much narration content the plugin has noticed
 * so far (a running tally, never a percentage -- the real total is only known once an activity
 * has actually been opened end to end, so there is no honest "X of Y" to show), and whether a
 * teacher has actually completed the one deliberate full walkthrough ("Mark scan complete")
 * that the central LMS Labs service has confirmed leaves nothing uncached. Only that second
 * fact ever earns the green tick (Status column) and the matching tick in the Action column --
 * nothing is inferred from word counts, from Moodle's own activity-completion tracking, or
 * from the plugin's own local "seen this text before" flag, since none of those prove real
 * audio was ever produced or billed (confirmed empty against live production data, 23 Dec 2026).
 *
 * Built with the Moodle Design System (Link, Alert components) plus the LMS Labs premium
 * styling layer, loaded from report.css (not site-wide — this page only). A results table and
 * a status/action icon both have no MDS component, so they are LMS Labs patterns (.lx-table,
 * .lx-status-icon, .lx-verified-tick) built from MDS tokens, per that design system's own
 * guidance for anything it doesn't cover.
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
 * Render the verified tick shown in the Action column once Status is Fully covered, in place
 * of the "Play it through" link -- there is nothing left to do, so no link is offered.
 *
 * @return string
 */
function local_chirpvoice_report_tick(): string {
    $icon = html_writer::tag('i', '', ['class' => 'fa fa-check', 'aria-hidden' => 'true']);
    $label = html_writer::span(get_string('reportverifiedtick', 'local_chirpvoice'), 'sr-only');
    return html_writer::span($icon . $label, 'lx-verified-tick');
}

/**
 * Render the Status cell as a single icon -- never a text badge. Three real states, each
 * tied to one specific, provable fact, never guessed from word counts or Moodle completion:
 *
 * - Green tick: a teacher played this through and clicked "Mark scan complete", and the
 *   central service confirmed every segment has durable audio.
 * - Amber "in progress": a teacher submitted a scan, but the central service found segments
 *   still missing audio -- a walkthrough has been started, just not finished successfully.
 * - Red cross: no scan has ever been submitted at all for this activity's current package
 *   revision.
 *
 * Each icon's exact meaning is given in its hover tooltip, so nothing is left to guesswork --
 * per Jamie's instruction (23 Dec 2026) that the icon itself stays simple.
 *
 * @param string $state One of 'verified', 'incomplete', 'never'.
 * @param int|null $missingcount Set only when $state is 'incomplete'.
 * @return string
 */
function local_chirpvoice_report_status_icon(string $state, ?int $missingcount): string {
    if ($state === 'verified') {
        $icon = html_writer::tag('i', '', ['class' => 'fa fa-check', 'aria-hidden' => 'true']);
        $label = get_string('reportstatusverifiedlabel', 'local_chirpvoice');
        $tooltip = get_string('reportstatusverifiedtooltip', 'local_chirpvoice');
    } else if ($state === 'incomplete') {
        $icon = html_writer::tag('i', '', ['class' => 'fa fa-circle', 'aria-hidden' => 'true']);
        $label = get_string('reportstatusincompletelabel', 'local_chirpvoice');
        $tooltip = get_string('reportstatusincompletetooltip', 'local_chirpvoice', $missingcount);
    } else {
        $icon = html_writer::tag('i', '', ['class' => 'fa fa-xmark', 'aria-hidden' => 'true']);
        $label = get_string('reportstatusnotverifiedlabel', 'local_chirpvoice');
        $tooltip = get_string('reportstatusneverscannedtooltip', 'local_chirpvoice');
    }
    $srlabel = html_writer::span($label, 'sr-only');
    return html_writer::span($icon . $srlabel, "lx-status-icon lx-status-icon--{$state}", ['title' => s($tooltip)]);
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
// (used elsewhere), but this page never renders those figures. Real play counts (from
// Moodle's own SCORM tracking) are also deliberately left off this report -- per Jamie,
// 23 Dec 2026 -- even though segments::coverage() still returns them.
$reportcolstrings = [
    'reportcolcourse', 'reportcolactivity', 'reportcolchars', 'reportcolwords',
    'reportcolcachedchars', 'reportcolcachedwords', 'reportcolstatus', 'reportcolaction',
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

    // Characters/words seen so far -- plain running tallies, never a fraction. There is no
    // reliable "total" to show either against: the plugin only ever sees text once a page has
    // actually been opened in the SCORM player, so the real activity total is unknowable until
    // someone has walked the whole thing through. "X of Y" (or a progress bar that fills to
    // 100%) would imply a completeness check these numbers cannot honestly make.
    $charscell = number_format((int) $row->totalchars);
    $wordscell = number_format((int) $row->totalwords);

    // Characters/words of that running total which the central service has actually confirmed
    // cached (seg.cached = 1 rows only -- see segments::coverage()). Unlike the Status column,
    // this is safe to compute for every historical segment regardless of when it was recorded:
    // it reads only wordcount/charcount (never corrupted) gated by the cached flag (always an
    // honest "server confirmed success", never a dollar amount), so it carries no risk of the
    // creditscharged corruption fixed in 1.2.11. Added per Jamie's question, 24 Dec 2026.
    $cachedcharscell = number_format((int) $row->cachedchars);
    $cachedwordscell = number_format((int) $row->cachedwords);

    // FEAT-CV-COVERAGEVERIFY: "Fully covered" means the central service has confirmed every
    // distinct cache key in a COMPLETE activity scan has a readable, persistent audio object
    // right now -- a real teacher action ("Mark scan complete"), confirmed by the server. No
    // other signal on this page (word counts, the plugin's own local "seen this text before"
    // flag, Moodle's own activity-completion tracking) is ever used to infer this status --
    // confirmed tonight that none of those prove real audio was ever produced or billed.
    $verified = coverage_verifier::current_for_cmid((int) $row->cmid);
    $isverified = $verified && $verified->status === coverage_verifier::STATUS_VERIFIED;
    if ($isverified) {
        $status = local_chirpvoice_report_status_icon('verified', null);
    } else if ($verified && $verified->status === coverage_verifier::STATUS_INCOMPLETE) {
        $missingcount = $verified->missingkeys ? count(json_decode($verified->missingkeys, true) ?: []) : 0;
        $status = local_chirpvoice_report_status_icon('incomplete', $missingcount);
    } else {
        // No scan has ever been submitted for this activity's current package revision -- say
        // exactly that, and nothing more. Never guessed from word counts or completion state.
        $status = local_chirpvoice_report_status_icon('never', null);
    }

    // Once verified, there is nothing left to do -- show the tick, not another play-through
    // link.
    $actioncell = $isverified
        ? local_chirpvoice_report_tick()
        : local_chirpvoice_report_link(
            new moodle_url('/mod/scorm/view.php', ['id' => $row->cmid]),
            get_string('reportplaythrough', 'local_chirpvoice')
        );

    echo html_writer::start_tag('tr');
    echo html_writer::tag('td', $courselink);
    echo html_writer::tag('td', $activityname);
    echo html_writer::tag('td', $charscell);
    echo html_writer::tag('td', $wordscell);
    echo html_writer::tag('td', $cachedcharscell);
    echo html_writer::tag('td', $cachedwordscell);
    echo html_writer::tag('td', $status);
    echo html_writer::tag('td', $actioncell);
    echo html_writer::end_tag('tr');
}

echo html_writer::start_tag('tr', ['class' => 'lx-table-totalrow']);
echo html_writer::tag('td', get_string('reporttotalrow', 'local_chirpvoice'), ['colspan' => 2]);
echo html_writer::tag('td', number_format(array_sum(array_column($rows, 'totalchars'))));
echo html_writer::tag('td', number_format(array_sum(array_column($rows, 'totalwords'))));
echo html_writer::tag('td', number_format(array_sum(array_column($rows, 'cachedchars'))));
echo html_writer::tag('td', number_format(array_sum(array_column($rows, 'cachedwords'))));
echo html_writer::tag('td', '', ['colspan' => 2]);
echo html_writer::end_tag('tr');

echo html_writer::end_tag('tbody');

echo html_writer::end_tag('table');
echo html_writer::end_div();

echo html_writer::empty_tag('hr', ['class' => 'lx-divider']);
echo html_writer::tag('p', get_string('reportfooter', 'local_chirpvoice'), ['class' => 'mds-text-subtle']);

echo html_writer::end_div();
echo html_writer::end_div();

echo $OUTPUT->footer();
