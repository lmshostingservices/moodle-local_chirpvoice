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
 * Tests for the historical-backfill mapper (FEAT-CV-COVERAGEVERIFY).
 *
 * The behaviour under test is as much about what is NEVER sent as what is: a legacy row
 * with no server cacheKey on file must come back ineligible, with a reason, rather than a
 * payload built from an invented or recomputed value.
 *
 * @package    local_chirpvoice
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chirpvoice\history_importer
 */
final class history_importer_test extends \advanced_testcase {
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Create a course with one SCORM activity for the tests below.
     *
     * @return array [course, cm]
     */
    protected function make_scorm(): array {
        $course = $this->getDataGenerator()->create_course();
        $scorm = $this->getDataGenerator()->create_module('scorm', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('scorm', $scorm->id, $course->id);
        return [$course, $cm];
    }

    /**
     * A row recorded before this plugin version (no cacheKey, no packageRevision -- the
     * normal state for every pre-upgrade row) must be reported ineligible, with a reason
     * naming exactly why, never silently dropped and never guessed at.
     */
    public function test_legacy_row_without_cachekey_is_ineligible(): void {
        [$course, $cm] = $this->make_scorm();

        // No cachekey/packagerevision passed -- exactly what every pre-upgrade row looks like.
        segments::record((int) $cm->id, (int) $course->id, 'en-AU-Chirp3-HD-Aoede', 'Legacy text.', 1.0, true);

        $plan = history_importer::plan();

        $this->assertCount(0, $plan->eligible);
        $this->assertCount(1, $plan->ineligible);
        $this->assertStringContainsString('no server-authoritative cacheKey', $plan->ineligible[0]->reason);
    }

    /**
     * A row that has cacheKey and packageRevision (recorded under 1.2.7, before
     * FEAT-CV-SEGMENTTRACKING's playcount/creditscharged tracking in 1.2.8) but no voiceid is
     * STILL ineligible: chirp-history/import requires playCount and creditsCharged on every
     * record, and a row from that in-between version never had them tracked.
     */
    public function test_row_with_cachekey_and_revision_but_no_segmenttracking_is_ineligible(): void {
        global $DB;
        [$course, $cm] = $this->make_scorm();

        segments::record(
            (int) $cm->id,
            (int) $course->id,
            'en-AU-Chirp3-HD-Aoede',
            'Narrated text.',
            1.0,
            true,
            'servercachekey123',
            'rev-3'
        );
        // Simulate a genuine 1.2.7-era row: cacheKey/packageRevision present, but recorded
        // before 1.2.8 added voiceid/playcount/creditscharged tracking.
        $DB->set_field('local_chirpvoice_segments', 'voiceid', null, ['cmid' => $cm->id]);

        $plan = history_importer::plan();

        $this->assertCount(0, $plan->eligible);
        $this->assertCount(1, $plan->ineligible);
        $this->assertStringContainsString('playCount and creditsCharged', $plan->ineligible[0]->reason);
    }

    /**
     * A row recorded under 1.2.8+ -- cacheKey, packageRevision AND voiceid all present -- is
     * eligible, and its mapped payload carries every field the server requires or can use,
     * each an exact tracked value, never a guess.
     */
    public function test_row_with_full_tracking_is_eligible_with_full_payload(): void {
        [$course, $cm] = $this->make_scorm();

        segments::record(
            (int) $cm->id,
            (int) $course->id,
            'en-AU-Chirp3-HD-Aoede',
            'Narrated text.',
            1.0,
            true,
            'servercachekey123',
            'rev-3',
            4
        );

        $plan = history_importer::plan();

        $this->assertCount(1, $plan->eligible);
        $this->assertCount(0, $plan->ineligible);

        $record = $plan->eligible[0];
        $this->assertSame('servercachekey123', $record['cacheKey']);
        $this->assertSame('rev-3', $record['packageRevision']);
        $this->assertSame((int) $cm->id, $record['courseModuleId']);
        $this->assertSame((int) $course->id, $record['courseId']);
        $this->assertSame(1, $record['playCount']);
        $this->assertEqualsWithDelta(4.0, $record['creditsCharged'], 0.001);
        $this->assertSame('present', $record['audioStatus']);
        $this->assertSame('en-AU-Chirp3-HD-Aoede', $record['voiceId']);
        $this->assertSame('en-AU', $record['language']);
        $this->assertEqualsWithDelta(1.0, $record['speakingRate'], 0.001);
        $this->assertArrayHasKey('sourceRecordId', $record);
        $this->assertArrayHasKey('sourceUpdatedAt', $record);
        $this->assertArrayHasKey('firstPlayedAt', $record);
        $this->assertArrayHasKey('lastPlayedAt', $record);
        $this->assertArrayHasKey('textLength', $record);
    }

    /**
     * Running plan() again for the same unchanged rows produces byte-identical mapped
     * records -- the mapping itself is pure and deterministic, so a repeat submission to
     * chirp-history/import (which is the server's job to deduplicate) is always sending the
     * same payload, never a drifting one.
     */
    public function test_plan_is_deterministic_across_repeat_calls(): void {
        [$course, $cm] = $this->make_scorm();
        segments::record((int) $cm->id, (int) $course->id, 'en-AU-Chirp3-HD-Aoede', 'Text.', 1.0, true, 'key1', 'rev-1');

        $first = history_importer::plan();
        $second = history_importer::plan();

        $this->assertEquals($first->eligible, $second->eligible);
        $this->assertEquals($first->ineligible, $second->ineligible);
    }

    /**
     * A row missing packageRevision but carrying a cacheKey is still ineligible -- both
     * fields are required for an honest mapping, not just the cacheKey.
     */
    public function test_row_with_cachekey_but_no_revision_is_ineligible(): void {
        global $DB;
        [$course, $cm] = $this->make_scorm();

        segments::record((int) $cm->id, (int) $course->id, 'en-AU-Chirp3-HD-Aoede', 'Text.', 1.0, true, 'key1', 'rev-1');
        $DB->set_field('local_chirpvoice_segments', 'packagerevision', null, ['cmid' => $cm->id]);

        $plan = history_importer::plan();

        $this->assertCount(0, $plan->eligible);
        $this->assertCount(1, $plan->ineligible);
    }
}
