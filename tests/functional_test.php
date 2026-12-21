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
 * SelfProfile questionnaire and learner data tests.
 *
 * @package    mod_selfprofile
 * @copyright  2026 Johan Venter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_selfprofile;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\writer;
use mod_selfprofile\privacy\provider;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Check the activity using disposable courses and learners.
 */
#[CoversNothing]
final class functional_test extends \core_privacy\tests\provider_testcase {
    /**
     * Load the two-statement questionnaire.
     *
     * @return string JSON questionnaire.
     */
    private function instrument(): string {
        return file_get_contents(__DIR__ . '/fixtures/reflection.json');
    }

    /**
     * Create an activity with results enabled.
     *
     * @return \stdClass Activity record.
     */
    private function activity(): \stdClass {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        return $generator->create_module('selfprofile', [
            'course' => $course->id,
            'name' => 'Reflection exercise',
            'jsonimport' => $this->instrument(),
            'showresults' => 1,
        ]);
    }

    /**
     * Verify that import stores the scale and both scoring directions.
     */
    public function test_import(): void {
        global $DB;
        $activity = $this->activity();
        $filter = ['selfprofileid' => $activity->id];
        $category = $DB->get_record('selfprofile_categories', $filter, '*', MUST_EXIST);
        self::assertSame('Planning', $category->name);
        $filter['categoryid'] = $category->id;
        $items = $DB->get_records_menu('selfprofile_statements', $filter, 'sortorder', 'importid, scoringdirection');
        self::assertSame(['plan' => 'normal', 'delay' => 'reverse'], $items);
        $scale = $DB->get_field('selfprofile', 'scalejson', ['id' => $activity->id]);
        self::assertEquals(json_decode($this->instrument())->scale, json_decode($scale));
    }

    /**
     * Check invalid input before any questionnaire is replaced.
     */
    public function test_invalid_import(): void {
        global $DB;
        $activity = $this->activity();
        $data = json_decode($this->instrument());
        self::assertSame('invalidjson', selfprofile_validate_schema_v2_json('bad-json'));
        $data->categories[0]->statements[1]->id = 'plan';
        $invalid = json_encode($data);
        self::assertSame('missingstatements', selfprofile_validate_schema_v2_json($invalid));
        $filter = ['selfprofileid' => $activity->id];
        $before = $DB->get_records('selfprofile_statements', $filter, 'id');
        self::assertCount(2, $before);
        selfprofile_import_json_from_form($activity->id, $invalid);
        self::assertEquals($before, $DB->get_records('selfprofile_statements', $filter, 'id'));
    }

    /**
     * Reject repeated scale values and unsupported schema versions.
     */
    public function test_schema(): void {
        $this->activity();
        $data = json_decode($this->instrument());
        $data->scale[1]->value = $data->scale[0]->value;
        self::assertSame('missingscale', selfprofile_validate_schema_v2_json(json_encode($data)));
        $data->schemaVersion = 99;
        self::assertSame('invalidjsonschema', selfprofile_validate_schema_v2_json(json_encode($data)));
    }

    /**
     * Compare default learner and editing teacher capabilities.
     */
    public function test_roles(): void {
        $activity = $this->activity();
        $context = \context_module::instance($activity->cmid);
        $generator = $this->getDataGenerator();
        $student = $generator->create_user();
        $teacher = $generator->create_user();
        $generator->enrol_user($student->id, $activity->course, 'student');
        $generator->enrol_user($teacher->id, $activity->course, 'editingteacher');
        self::assertTrue(has_capability('mod/selfprofile:submit', $context, $student));
        foreach (['manage', 'export', 'viewreports'] as $permission) {
            $capability = 'mod/selfprofile:' . $permission;
            self::assertFalse(has_capability($capability, $context, $student), $permission);
            self::assertTrue(has_capability($capability, $context, $teacher), $permission);
        }
    }

    /**
     * Store a partial attempt for a synthetic learner.
     *
     * @param \stdClass $activity Activity record.
     * @param int $userid Learner identifier.
     * @param int $value Selected scale value.
     * @return int Attempt identifier.
     */
    private function answer(\stdClass $activity, int $userid, int $value): int {
        global $DB;
        $filter = ['selfprofileid' => $activity->id];
        $ids = array_keys($DB->get_records('selfprofile_statements', $filter, 'sortorder'));
        self::assertCount(2, $ids);
        $times = ['timecreated' => time(), 'timemodified' => time()];
        $attemptid = $DB->insert_record('selfprofile_attempts', $times + $filter + [
            'userid' => $userid,
            'status' => 'inprogress',
            'statementorderjson' => json_encode($ids),
        ]);
        $DB->insert_record('selfprofile_responses', $times + [
            'attemptid' => $attemptid,
            'statementid' => $ids[0],
            'scalevalue' => $value,
        ]);
        return $attemptid;
    }

    /**
     * Export only the selected learner's answer.
     */
    public function test_personal_export(): void {
        $activity = $this->activity();
        $context = \context_module::instance($activity->cmid);
        $student = $this->getDataGenerator()->create_user();
        $this->answer($activity, $student->id, 5);
        $this->answer($activity, $this->getDataGenerator()->create_user()->id, 1);
        provider::export_user_data(new approved_contextlist($student, 'mod_selfprofile', [$context->id]));
        $data = writer::with_context($context)->get_data([get_string('pluginname', 'mod_selfprofile')]);
        self::assertSame('inprogress', $data->status);
        self::assertCount(1, $data->responses);
        $response = (array)$data->responses[0];
        self::assertSame(5, (int)$response['scalevalue']);
    }

    /**
     * Erase one learner while retaining the other learner and instrument.
     */
    public function test_personal_erasure(): void {
        global $DB;
        $activity = $this->activity();
        $context = \context_module::instance($activity->cmid);
        $student = $this->getDataGenerator()->create_user();
        $first = $this->answer($activity, $student->id, 5);
        $second = $this->answer($activity, $this->getDataGenerator()->create_user()->id, 1);
        provider::delete_data_for_user(new approved_contextlist($student, 'mod_selfprofile', [$context->id]));
        self::assertFalse($DB->record_exists('selfprofile_attempts', ['id' => $first]));
        self::assertFalse($DB->record_exists('selfprofile_responses', ['attemptid' => $first]));
        self::assertTrue($DB->record_exists('selfprofile_attempts', ['id' => $second]));
        self::assertTrue($DB->record_exists('selfprofile_responses', ['attemptid' => $second, 'scalevalue' => 1]));
        self::assertSame(2, $DB->count_records('selfprofile_statements', ['selfprofileid' => $activity->id]));
    }

    /**
     * Verify sorted scales, both statement formats and embedded separators.
     */
    public function test_teacher_rows(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/selfprofile/lib.php');
        $rows = "category|plan|Planning|Practice\nstatement|plan|normal|One|two\nstatement|plan|late|reverse|Delay";
        $result = selfprofile_build_json_from_teacher_fields('Demo', '', '', "3|High\n1|Low\n2|Middle", $rows);
        self::assertArrayHasKey('json', $result);
        self::assertSame('', selfprofile_validate_schema_v2_json($result['json']));
        $data = json_decode($result['json']);
        self::assertSame([1, 2, 3], array_column($data->scale, 'value'));
        $items = $data->categories[0]->statements;
        self::assertSame('plan_1', $items[0]->id);
        self::assertSame('One|two', $items[0]->text);
        self::assertSame('late', $items[1]->id);
        self::assertSame('reverse', $items[1]->scoringdirection);
    }

    /**
     * Preserve validation messages for uneven scales and invalid teacher rows.
     */
    public function test_teacher_errors(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/selfprofile/lib.php');
        $scale = "1|Low\n2|High";
        $category = "category|plan|Planning|Practice\n";
        $rows = $category . "statement|plan|x|normal|One\nstatement|plan|x|reverse|Two";
        $duplicate = selfprofile_build_json_from_teacher_fields('Demo', '', '', $scale, $rows);
        self::assertSame('invalidinstrumentbuilder', $duplicate['error']);
        $invalid = $category . 'statement|plan|x|sideways|One';
        $direction = selfprofile_build_json_from_teacher_fields('Demo', '', '', $scale, $invalid);
        self::assertSame('invalidscoringdirection', $direction['error']);
        $uneven = selfprofile_read_scale("1|A\n2|B\n4|C", 'editor');
        self::assertSame('invalidscalebuilder', $uneven['error']);
        $long = selfprofile_read_scale("1|A\n2|" . str_repeat('b', 101), 'editor');
        self::assertSame('scalelabeltoolong', $long['error']);
    }
}
