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
 * Initial regression checks for selfprofile.
 *
 * @package    mod_selfprofile
 * @copyright  2026 Johan Venter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_selfprofile;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Checks the installed activity and selected behaviour.
 */
#[CoversNothing]
final class sibling_test extends \advanced_testcase {
    /**
     * Confirm all expected tables exist.
     */
    public function test_installed_tables(): void {
        global $DB;
        $manager = $DB->get_manager();
        $tables = [
            'selfprofile',
            'selfprofile_categories',
            'selfprofile_statements',
            'selfprofile_attempts',
            'selfprofile_responses',
        ];
        foreach ($tables as $table) {
            self::assertTrue($manager->table_exists(new \xmldb_table($table)), $table);
        }
    }

    /**
     * Check the backup feature declaration.
     */
    public function test_backup_support(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/selfprofile/lib.php');
        self::assertTrue(selfprofile_supports(FEATURE_BACKUP_MOODLE2));
    }

    /**
     * Exercise an activity rule.
     */
    public function test_activity_rules(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/selfprofile/lib.php');
        self::assertSame('reverse', selfprofile_clean_scoringdirection('REVERSE'));
        self::assertSame('normal', selfprofile_clean_scoringdirection('unknown'));
        self::assertSame('item', selfprofile_make_shortname(''));
    }
}
