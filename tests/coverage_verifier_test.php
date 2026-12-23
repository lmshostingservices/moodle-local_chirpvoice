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
 * Tests for coverage_verifier's storage/retrieval logic (FEAT-CV-COVERAGEVERIFY).
 *
 * The central HTTP call itself is not exercised here (no network in a unit test); what is
 * tested is the safety property that matters most once a result IS stored: a verification
 * against an old package revision must never be read back as covering the CURRENT package,
 * and a scan that never produced a 'verified' row must never be mistaken for one that did.
 *
 * @package    local_chirpvoice
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_chirpvoice\coverage_verifier
 */
final class coverage_verifier_test extends \advanced_testcase {
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
    }

    /**
     * Create a course with one SCORM activity for the tests below.
     *
     * @return array [course, cm, scorm]
     */
    protected function make_scorm(): array {
        $course = $this->getDataGenerator()->create_course();
        $scorm = $this->getDataGenerator()->create_module('scorm', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('scorm', $scorm->id, $course->id);
        return [$course, $cm, $scorm];
    }

    public function test_current_for_cmid_returns_null_when_never_verified(): void {
        [, $cm] = $this->make_scorm();
        $this->assertNull(coverage_verifier::current_for_cmid((int) $cm->id));
    }

    /**
     * A verified row stored against an OLD package revision must not be returned once the
     * SCORM package has since been reuploaded (mdl_scorm.revision incremented) -- a
     * repackaged activity needs a fresh scan, not a stale green tick.
     */
    public function test_stale_revision_is_never_returned_as_current(): void {
        global $DB;
        [, $cm, $scorm] = $this->make_scorm();

        $DB->set_field('scorm', 'revision', 1, ['id' => $scorm->id]);

        $DB->insert_record('local_chirpvoice_coverage', (object) [
            'cmid' => $cm->id,
            'packagerevision' => '1',
            'voiceid' => 'en-AU-Chirp3-HD-Aoede',
            'speakingrate' => 1.0,
            'status' => coverage_verifier::STATUS_VERIFIED,
            'screencount' => 5,
            'missingkeys' => null,
            'timeverified' => time(),
            'timecreated' => time(),
        ]);

        // The package has since been reuploaded -- revision bumped.
        $DB->set_field('scorm', 'revision', 2, ['id' => $scorm->id]);

        $this->assertNull(coverage_verifier::current_for_cmid((int) $cm->id));
    }

    /**
     * A verified row matching the CURRENT package revision is returned, status intact.
     */
    public function test_matching_revision_is_returned(): void {
        global $DB;
        [, $cm, $scorm] = $this->make_scorm();

        $DB->set_field('scorm', 'revision', 4, ['id' => $scorm->id]);

        $DB->insert_record('local_chirpvoice_coverage', (object) [
            'cmid' => $cm->id,
            'packagerevision' => '4',
            'voiceid' => 'en-AU-Chirp3-HD-Aoede',
            'speakingrate' => 1.0,
            'status' => coverage_verifier::STATUS_VERIFIED,
            'screencount' => 8,
            'missingkeys' => null,
            'timeverified' => time(),
            'timecreated' => time(),
        ]);

        $row = coverage_verifier::current_for_cmid((int) $cm->id);
        $this->assertNotNull($row);
        $this->assertSame(coverage_verifier::STATUS_VERIFIED, $row->status);
    }

    /**
     * An incomplete scan (partial traversal, or a complete one with missing audio) stores
     * its missing-key count rather than ever being conflated with a verified row.
     */
    public function test_incomplete_result_is_distinguishable_from_verified(): void {
        global $DB;
        [, $cm, $scorm] = $this->make_scorm();

        $DB->set_field('scorm', 'revision', 1, ['id' => $scorm->id]);

        $DB->insert_record('local_chirpvoice_coverage', (object) [
            'cmid' => $cm->id,
            'packagerevision' => '1',
            'voiceid' => 'en-AU-Chirp3-HD-Aoede',
            'speakingrate' => 1.0,
            'status' => coverage_verifier::STATUS_INCOMPLETE,
            'screencount' => 3,
            'missingkeys' => json_encode(['keyA', 'keyB']),
            'timeverified' => time(),
            'timecreated' => time(),
        ]);

        $row = coverage_verifier::current_for_cmid((int) $cm->id);
        $this->assertSame(coverage_verifier::STATUS_INCOMPLETE, $row->status);
        $this->assertCount(2, json_decode($row->missingkeys, true));
    }

    /**
     * An oversized scan (more screens than the server allows per call -- confirmed 23 Dec
     * 2026: 2,000 screens, 5,000 keys per screen, 20,000 keys total) must fail locally with a
     * clear error and never reach the network or write a coverage row -- sending it anyway
     * would just be rejected by the server after a round trip, and could look like a
     * transient network failure instead of a scan that is simply too big.
     */
    public function test_oversized_scan_is_rejected_locally_without_a_network_call(): void {
        global $DB;
        [$course, $cm] = $this->make_scorm();
        set_config('siteid', 'test-site', 'local_chirpvoice');
        set_config('apikey', 'test-key', 'local_chirpvoice');

        $screens = [];
        for ($i = 0; $i < coverage_verifier::MAX_SCREENS + 1; $i++) {
            $screens[] = ['screenId' => 'screen' . $i, 'cacheKeys' => ['key' . $i]];
        }

        $result = coverage_verifier::verify(
            (int) $cm->id,
            (int) $course->id,
            'Aoede',
            'en-AU',
            1.0,
            $screens,
            true
        );

        $this->assertSame(coverage_verifier::STATUS_ERROR, $result->status);
        $this->assertNotEmpty($result->error);
        $this->assertFalse($DB->get_record('local_chirpvoice_coverage', ['cmid' => $cm->id]));
    }
}
