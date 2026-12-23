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
 * Tests for the segments ledger, focused on FEAT-CV-COVERAGEVERIFY: storing the
 * server-authoritative cacheKey and packageRevision alongside each segment.
 *
 * @package    local_chirpvoice
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chirpvoice\segments
 */
final class segments_test extends \advanced_testcase {
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * A first-ever record() call stores the server's cacheKey and packageRevision exactly
     * as given -- never recomputed locally.
     */
    public function test_record_stores_server_cachekey_and_revision(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $scorm = $this->getDataGenerator()->create_module('scorm', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('scorm', $scorm->id, $course->id);

        segments::record(
            (int) $cm->id,
            (int) $course->id,
            'en-AU-Chirp3-HD-Aoede',
            'Some narrated text.',
            1.0,
            true,
            'abc123serverkey',
            'rev-5'
        );

        $row = $DB->get_record('local_chirpvoice_segments', ['cmid' => $cm->id]);
        $this->assertNotFalse($row);
        $this->assertSame('abc123serverkey', $row->cachekey);
        $this->assertSame('rev-5', $row->packagerevision);
        $this->assertEquals(1, $row->cached);
    }

    /**
     * A later call for the SAME segment with no cacheKey (e.g. an old client that has not
     * been upgraded yet) must never blank out a cacheKey already on file.
     */
    public function test_record_never_overwrites_existing_cachekey_with_blank(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $scorm = $this->getDataGenerator()->create_module('scorm', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('scorm', $scorm->id, $course->id);

        segments::record((int) $cm->id, (int) $course->id, 'en-AU-Chirp3-HD-Aoede', 'Text.', 1.0, true, 'realkey', 'rev-1');
        segments::record((int) $cm->id, (int) $course->id, 'en-AU-Chirp3-HD-Aoede', 'Text.', 1.0, true, '', '');

        $row = $DB->get_record('local_chirpvoice_segments', ['cmid' => $cm->id]);
        $this->assertSame('realkey', $row->cachekey);
        $this->assertSame('rev-1', $row->packagerevision);
    }

    /**
     * package_revision_for_cmid() reads mdl_scorm.revision -- the field Moodle already
     * increments on every SCORM reupload, reused here rather than inventing new tracking.
     */
    public function test_package_revision_for_cmid_reads_scorm_revision(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $scorm = $this->getDataGenerator()->create_module('scorm', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('scorm', $scorm->id, $course->id);

        $DB->set_field('scorm', 'revision', 7, ['id' => $scorm->id]);

        $this->assertSame('7', segments::package_revision_for_cmid((int) $cm->id));
    }

    public function test_package_revision_for_cmid_returns_empty_for_non_scorm_cmid(): void {
        $this->assertSame('', segments::package_revision_for_cmid(0));
        $this->assertSame('', segments::package_revision_for_cmid(999999));
    }

    /**
     * FEAT-CV-SEGMENTTRACKING: a newly-generated segment's first confirmed call records
     * exactly the credits the server reported, sets playcount to 1, and stamps
     * firstplayedat/lastplayedat to the same moment.
     */
    public function test_newly_generated_segment_records_exact_credits_and_first_play(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $scorm = $this->getDataGenerator()->create_module('scorm', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('scorm', $scorm->id, $course->id);

        segments::record(
            (int) $cm->id,
            (int) $course->id,
            'en-AU-Chirp3-HD-Aoede',
            'Brand new text.',
            1.0,
            true,
            'key-new',
            'rev-1',
            4
        );

        $row = $DB->get_record('local_chirpvoice_segments', ['cmid' => $cm->id]);
        $this->assertSame(1, (int) $row->playcount);
        $this->assertEqualsWithDelta(4.0, (float) $row->creditscharged, 0.001);
        $this->assertNotEmpty($row->firstplayedat);
        $this->assertSame($row->firstplayedat, $row->lastplayedat);
    }

    /**
     * FEAT-CV-SEGMENTTRACKING: a cache hit (the service reports credits: 0) still counts as a
     * real playback -- playcount increments -- but adds nothing to creditscharged, and
     * lastplayedat moves while firstplayedat stays put.
     */
    public function test_cache_hit_increments_playcount_without_adding_credits(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $scorm = $this->getDataGenerator()->create_module('scorm', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('scorm', $scorm->id, $course->id);

        segments::record(
            (int) $cm->id,
            (int) $course->id,
            'en-AU-Chirp3-HD-Aoede',
            'Repeated text.',
            1.0,
            true,
            'key-repeat',
            'rev-1',
            7
        );
        $first = $DB->get_record('local_chirpvoice_segments', ['cmid' => $cm->id]);

        // Simulate time passing so firstplayedat/lastplayedat would visibly differ if both moved.
        $DB->set_field('local_chirpvoice_segments', 'timemodified', $first->timemodified - 100, ['id' => $first->id]);
        $DB->set_field('local_chirpvoice_segments', 'firstplayedat', $first->firstplayedat - 100, ['id' => $first->id]);
        $DB->set_field('local_chirpvoice_segments', 'lastplayedat', $first->lastplayedat - 100, ['id' => $first->id]);

        // A later cache hit: service reports credits: 0 (free replay).
        segments::record(
            (int) $cm->id,
            (int) $course->id,
            'en-AU-Chirp3-HD-Aoede',
            'Repeated text.',
            1.0,
            true,
            'key-repeat',
            'rev-1',
            0
        );

        $row = $DB->get_record('local_chirpvoice_segments', ['cmid' => $cm->id]);
        $this->assertSame(2, (int) $row->playcount);
        $this->assertEqualsWithDelta(7.0, (float) $row->creditscharged, 0.001);
        $this->assertSame((int) $first->firstplayedat - 100, (int) $row->firstplayedat);
        $this->assertGreaterThan((int) $first->lastplayedat - 100, (int) $row->lastplayedat);
    }

    /**
     * FEAT-CV-SEGMENTTRACKING: retried/repeated requests must never create duplicate charge
     * records or inflate playback counts beyond the number of real confirmed responses --
     * summing the server's own exact per-call figure (0 on every retry that hit the cache)
     * can never double-charge, because the server itself guarantees only one call ever
     * reports a nonzero charge for a given cache key.
     */
    public function test_repeated_confirmed_calls_never_double_charge(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $scorm = $this->getDataGenerator()->create_module('scorm', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('scorm', $scorm->id, $course->id);

        // First call pays; every "retry" afterwards reports credits: 0, exactly as the real
        // server would for a cache hit on the same cache key.
        segments::record(
            (int) $cm->id,
            (int) $course->id,
            'en-AU-Chirp3-HD-Aoede',
            'Retried text.',
            1.0,
            true,
            'key-retry',
            'rev-1',
            3
        );
        for ($i = 0; $i < 4; $i++) {
            segments::record(
                (int) $cm->id,
                (int) $course->id,
                'en-AU-Chirp3-HD-Aoede',
                'Retried text.',
                1.0,
                true,
                'key-retry',
                'rev-1',
                0
            );
        }

        $row = $DB->get_record('local_chirpvoice_segments', ['cmid' => $cm->id]);
        $this->assertSame(5, (int) $row->playcount);
        $this->assertEqualsWithDelta(3.0, (float) $row->creditscharged, 0.001);
    }

    /**
     * FEAT-CV-SEGMENTTRACKING: a failed call (covered: false) is never counted as a playback
     * or a charge, even if a credits figure happened to be passed in -- a failed attempt is
     * refunded server-side, so its real final cost is zero.
     */
    public function test_failed_call_counts_neither_a_play_nor_a_charge(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $scorm = $this->getDataGenerator()->create_module('scorm', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('scorm', $scorm->id, $course->id);

        segments::record(
            (int) $cm->id,
            (int) $course->id,
            'en-AU-Chirp3-HD-Aoede',
            'Failed text.',
            1.0,
            false,
            '',
            '',
            5
        );

        $row = $DB->get_record('local_chirpvoice_segments', ['cmid' => $cm->id]);
        $this->assertSame(0, (int) $row->playcount);
        $this->assertEqualsWithDelta(0.0, (float) $row->creditscharged, 0.001);
        $this->assertNull($row->firstplayedat);
    }

    /**
     * FEAT-CV-SEGMENTTRACKING: the same text narrated with a different voice, language, or
     * speaking rate is a DIFFERENT segment (seghash includes voiceid+rate+text) -- each gets
     * its own independent playcount/creditscharged, never merged into one row.
     */
    public function test_multiple_voice_settings_for_same_text_are_tracked_separately(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $scorm = $this->getDataGenerator()->create_module('scorm', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('scorm', $scorm->id, $course->id);

        segments::record(
            (int) $cm->id,
            (int) $course->id,
            'en-AU-Chirp3-HD-Aoede',
            'Same text.',
            1.0,
            true,
            'key-au-aoede',
            'rev-1',
            2
        );
        segments::record(
            (int) $cm->id,
            (int) $course->id,
            'en-GB-Chirp3-HD-Puck',
            'Same text.',
            1.0,
            true,
            'key-gb-puck',
            'rev-1',
            2
        );
        segments::record(
            (int) $cm->id,
            (int) $course->id,
            'en-AU-Chirp3-HD-Aoede',
            'Same text.',
            1.5,
            true,
            'key-au-aoede-fast',
            'rev-1',
            2
        );

        $rows = $DB->get_records('local_chirpvoice_segments', ['cmid' => $cm->id]);
        $this->assertCount(3, $rows);
        foreach ($rows as $row) {
            $this->assertSame(1, (int) $row->playcount);
        }
    }
}
