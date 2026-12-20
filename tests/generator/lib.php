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
 * Test data generator for SelfProfile.
 *
 * @package    mod_selfprofile
 * @copyright  2026 Johan Venter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Create an empty activity using the standard module defaults.
 */
class mod_selfprofile_generator extends testing_module_generator {
    /**
     * Create a SelfProfile instance for a test course.
     *
     * @param array|stdClass|null $record Activity settings.
     * @param array $options Course module options.
     * @return stdClass Created activity.
     */
    public function create_instance($record = null, $options = []): stdClass {
        return parent::create_instance($record, $options);
    }
}
