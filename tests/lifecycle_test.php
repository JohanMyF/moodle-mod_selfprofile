<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Check activity lifecycle and questionnaire limits.
 *
 * @package    mod_selfprofile
 * @copyright  2026 Johan Venter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_selfprofile;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Exercise the course and activity APIs on disposable data.
 */
#[CoversNothing]
final class lifecycle_test extends \advanced_testcase {
    /**
     * Create a course, instrument and partial learner response.
     *
     * @return array Course, activity and attempt ID.
     */
    private function sample(): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/course/modlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $activity = $generator->create_module('selfprofile', [
            'course' => $course->id,
            'jsonimport' => file_get_contents(__DIR__ . '/fixtures/reflection.json'),
        ]);
        $filter = ['selfprofileid' => $activity->id];
        $ids = array_keys($DB->get_records('selfprofile_statements', $filter, 'sortorder'));
        self::assertCount(2, $ids);
        $times = ['timecreated' => time(), 'timemodified' => time()];
        $attempt = $DB->insert_record('selfprofile_attempts', $times + $filter + [
            'userid' => $student->id,
            'status' => 'inprogress',
            'statementorderjson' => json_encode($ids),
        ]);
        $DB->insert_record('selfprofile_responses', $times + [
            'attemptid' => $attempt,
            'statementid' => $ids[0],
            'scalevalue' => 4,
        ]);
        return [$course, $activity, $attempt];
    }

    /**
     * A course duplicate carries content without copying private responses.
     */
    public function test_duplicate(): void {
        global $DB;
        [$course, $activity, $attempt] = $this->sample();
        $cm = get_fast_modinfo($course)->get_cm($activity->cmid);
        duplicate_module($course, $cm);
        $copies = $DB->get_records('selfprofile', ['course' => $course->id]);
        self::assertCount(2, $copies);
        unset($copies[$activity->id]);
        $copy = reset($copies);
        $filter = ['selfprofileid' => $copy->id];
        self::assertSame(1, $DB->count_records('selfprofile_categories', $filter));
        self::assertSame(2, $DB->count_records('selfprofile_statements', $filter));
        self::assertFalse($DB->record_exists('selfprofile_attempts', $filter));
        self::assertTrue($DB->record_exists('selfprofile_responses', ['attemptid' => $attempt]));
    }

    /**
     * A synchronous deletion removes dependent data.
     */
    public function test_delete(): void {
        global $DB;
        [, $activity, $attempt] = $this->sample();
        course_delete_module($activity->cmid, false);
        self::assertFalse($DB->record_exists('selfprofile', ['id' => $activity->id]));
        foreach (['categories', 'statements', 'attempts'] as $suffix) {
            self::assertFalse($DB->record_exists('selfprofile_' . $suffix, ['selfprofileid' => $activity->id]));
        }
        self::assertFalse($DB->record_exists('selfprofile_responses', ['attemptid' => $attempt]));
    }

    /**
     * A calendar-only reset must leave the questionnaire and saved answer intact.
     */
    public function test_calendar_reset(): void {
        global $DB;
        [$course, $activity, $attempt] = $this->sample();
        reset_course_userdata((object)['id' => $course->id, 'reset_events' => 1]);
        $filter = ['selfprofileid' => $activity->id];
        self::assertSame(2, $DB->count_records('selfprofile_statements', $filter));
        self::assertTrue($DB->record_exists('selfprofile_attempts', $filter + ['id' => $attempt]));
        self::assertTrue($DB->record_exists('selfprofile_responses', ['attemptid' => $attempt, 'scalevalue' => 4]));
    }

    /**
     * Check the statement limit and its first excluded value.
     */
    public function test_statement_limit(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/selfprofile/lib.php');
        $config = json_decode(file_get_contents(__DIR__ . '/fixtures/reflection.json'));
        $category = $config->categories[0];
        $category->statements = [];
        for ($i = 1; $i <= 500; $i++) {
            $category->statements[] = (object)['id' => 's' . $i, 'text' => 'Item ' . $i];
        }
        self::assertSame('', selfprofile_validate_schema_v2_json(json_encode($config)));
        $category->statements[] = (object)['id' => 's501', 'text' => 'Item 501'];
        self::assertSame('toomanystatements', selfprofile_validate_schema_v2_json(json_encode($config)));
    }
}
