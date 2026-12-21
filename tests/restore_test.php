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
 * Restore SelfProfile activities in disposable Moodle courses.
 *
 * @package    mod_selfprofile
 * @copyright  2026 Johan Venter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_selfprofile;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Exercise Moodle's actual restore controller.
 */
#[CoversNothing]
final class restore_test extends \advanced_testcase {
    /**
     * Restore an activity and return its database ID.
     *
     * @param string $filename Backup file in the fixtures directory.
     * @param bool $users Include attempts.
     * @return int Restored activity ID.
     */
    private function restore_fixture(string $filename, bool $users): int {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $key = bin2hex(random_bytes(16));
        $directory = make_backup_temp_directory($key);
        $packer = get_file_packer('application/vnd.moodle.backup');
        $packer->extract_to_pathname(__DIR__ . '/fixtures/' . $filename, $directory);
        self::assertFileExists($directory . '/moodle_backup.xml');
        $controller = new \restore_controller(
            $key,
            $course->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_CURRENT_ADDING
        );
        try {
            $controller->get_plan()->get_setting('users')->set_value($users ? 1 : 0);
            $ok = $controller->execute_precheck();
            self::assertTrue($ok, json_encode($controller->get_precheck_results()));
            $controller->execute_plan();
        } finally {
            $controller->destroy();
        }
        $id = $DB->get_field('selfprofile', 'id', ['course' => $course->id], MUST_EXIST);
        $filter = ['selfprofileid' => $id];
        self::assertSame(4, $DB->count_records('selfprofile_categories', $filter));
        self::assertSame(20, $DB->count_records('selfprofile_statements', $filter));
        return (int)$id;
    }

    /**
     * Check the shuffled order and answer links against stable statement names.
     *
     * @param int $id Restored activity ID.
     * @param string $status Expected attempt status.
     * @param int $count Expected response count.
     */
    private function check_attempt(int $id, string $status, int $count): void {
        global $DB;
        $filter = ['selfprofileid' => $id];
        $attempt = $DB->get_record('selfprofile_attempts', $filter, '*', MUST_EXIST);
        self::assertSame($status, $attempt->status);
        $username = $DB->get_field('user', 'username', ['id' => $attempt->userid], MUST_EXIST);
        self::assertSame('fixturelearner', $username);
        $items = $DB->get_records_menu('selfprofile_statements', $filter, '', 'id, importid');
        $order = json_decode($attempt->statementorderjson);
        $expected = [
            'time_management_and_planning_5',
            'study_routines_and_readiness_1',
            'digital_focus_and_social_media_1',
            'study_routines_and_readiness_4',
            'time_management_and_planning_3',
            'time_management_and_planning_4',
            'active_learning_and_self_monitoring_2',
            'digital_focus_and_social_media_4',
            'active_learning_and_self_monitoring_4',
            'digital_focus_and_social_media_2',
            'study_routines_and_readiness_3',
            'study_routines_and_readiness_2',
            'time_management_and_planning_2',
            'time_management_and_planning_1',
            'active_learning_and_self_monitoring_3',
            'digital_focus_and_social_media_5',
            'active_learning_and_self_monitoring_5',
            'digital_focus_and_social_media_3',
            'active_learning_and_self_monitoring_1',
            'study_routines_and_readiness_5',
        ];
        self::assertCount(20, $order);
        $answers = $DB->get_records_menu(
            'selfprofile_responses',
            ['attemptid' => $attempt->id],
            '',
            'statementid, scalevalue'
        );
        self::assertCount($count, $answers);
        foreach ($expected as $position => $name) {
            $statementid = $order[$position];
            self::assertArrayHasKey($statementid, $items, 'Unmapped statement in saved order');
            self::assertSame($name, $items[$statementid]);
            if ($position < $count) {
                self::assertArrayHasKey($statementid, $answers);
                self::assertSame($position % 4, (int)$answers[$statementid]);
            }
        }
    }

    /**
     * Keep all submitted answers attached to the right statements.
     */
    public function test_submitted_restore(): void {
        $this->check_attempt($this->restore_fixture('reflection.mbz', true), 'submitted', 20);
    }

    /**
     * Keep the five saved answers and the order of unanswered items.
     */
    public function test_partial_restore(): void {
        $this->check_attempt($this->restore_fixture('partial.mbz', true), 'inprogress', 5);
    }

    /**
     * Restore the instrument without personal data.
     */
    public function test_without_users(): void {
        global $DB;
        $id = $this->restore_fixture('reflection.mbz', false);
        self::assertFalse($DB->record_exists('selfprofile_attempts', ['selfprofileid' => $id]));
        self::assertSame(0, $DB->count_records('selfprofile_responses'));
        self::assertFalse($DB->record_exists('user', ['username' => 'fixturelearner']));
    }
}
