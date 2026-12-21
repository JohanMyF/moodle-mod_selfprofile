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
 * Library functions for the SelfProfile activity module.
 *
 * @package    mod_selfprofile
 * @copyright  2026 Johan Venter
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds a new SelfProfile activity instance.
 *
 * @param stdClass $data Form data.
 * @param mod_selfprofile_mod_form|null $mform Moodle form.
 * @return int The new activity instance id.
 */
function selfprofile_add_instance(stdClass $data, ?mod_selfprofile_mod_form $mform = null): int {
    global $DB;

    $now = time();

    selfprofile_prepare_editor_fields($data);

    $record = new stdClass();
    $record->course = $data->course;
    $record->name = $data->name;
    $record->intro = $data->intro ?? '';
    $record->introformat = $data->introformat ?? FORMAT_HTML;
    $record->instructions = $data->instructions ?? '';
    $record->instructionsformat = $data->instructionsformat ?? FORMAT_HTML;
    $record->resultpreamble = $data->resultpreamble ?? '';
    $record->resultpreambleformat = $data->resultpreambleformat ?? FORMAT_HTML;
    $record->scalejson = '';
    $record->configjson = '';
    $record->showresults = !empty($data->showresults) ? 1 : 0;
    $record->timecreated = $now;
    $record->timemodified = $now;

    $id = $DB->insert_record('selfprofile', $record);

    $json = selfprofile_get_submitted_instrument_json($data);

    if ($json !== '') {
        selfprofile_import_json_from_form($id, $json);
    }

    return $id;
}

/**
 * Updates an existing SelfProfile activity instance.
 *
 * @param stdClass $data Form data.
 * @param mod_selfprofile_mod_form|null $mform Moodle form.
 * @return bool
 */
function selfprofile_update_instance(stdClass $data, ?mod_selfprofile_mod_form $mform = null): bool {
    global $DB;

    selfprofile_prepare_editor_fields($data);

    $record = new stdClass();
    $record->id = $data->instance;
    $record->course = $data->course;
    $record->name = $data->name;
    $record->intro = $data->intro ?? '';
    $record->introformat = $data->introformat ?? FORMAT_HTML;
    $record->instructions = $data->instructions ?? '';
    $record->instructionsformat = $data->instructionsformat ?? FORMAT_HTML;
    $record->resultpreamble = $data->resultpreamble ?? '';
    $record->resultpreambleformat = $data->resultpreambleformat ?? FORMAT_HTML;
    $record->showresults = !empty($data->showresults) ? 1 : 0;
    $record->timemodified = time();

    $DB->update_record('selfprofile', $record);

    $json = selfprofile_get_submitted_instrument_json($data);

    if ($json !== '') {
        selfprofile_import_json_from_form($record->id, $json);
    }

    return true;
}

/**
 * Deletes a SelfProfile activity instance.
 *
 * @param int $id Activity instance id.
 * @return bool
 */
function selfprofile_delete_instance(int $id): bool {
    global $DB;

    if (!$DB->record_exists('selfprofile', ['id' => $id])) {
        return false;
    }

    $attemptids = $DB->get_fieldset_select(
        'selfprofile_attempts',
        'id',
        'selfprofileid = ?',
        [$id]
    );

    if (!empty($attemptids)) {
        [$attemptsql, $attemptparams] = $DB->get_in_or_equal($attemptids, SQL_PARAMS_QM);
        $DB->delete_records_select('selfprofile_responses', 'attemptid ' . $attemptsql, $attemptparams);
    }

    $DB->delete_records('selfprofile_attempts', ['selfprofileid' => $id]);
    $DB->delete_records('selfprofile_statements', ['selfprofileid' => $id]);
    $DB->delete_records('selfprofile_categories', ['selfprofileid' => $id]);
    $DB->delete_records('selfprofile', ['id' => $id]);

    return true;
}

/**
 * Indicates support for Moodle features.
 *
 * @param string $feature Feature name.
 * @return bool|null
 */
function selfprofile_supports(string $feature): ?bool {
    switch ($feature) {
        case FEATURE_MOD_INTRO:
        case FEATURE_SHOW_DESCRIPTION:
        case FEATURE_BACKUP_MOODLE2:
            return true;

        case FEATURE_COMPLETION_TRACKS_VIEWS:
        case FEATURE_COMPLETION_HAS_RULES:
        case FEATURE_GRADE_HAS_GRADE:
        case FEATURE_GROUPS:
        case FEATURE_GROUPINGS:
            return false;

        default:
            return null;
    }
}

/**
 * Serves plugin files.
 *
 * This first version does not serve uploaded plugin files.
 *
 * @param stdClass $course Course record.
 * @param stdClass $cm Course module record.
 * @param context $context Context.
 * @param string $filearea File area.
 * @param array $args File arguments.
 * @param bool $forcedownload Whether the file should be forced to download.
 * @param array $options Additional options.
 * @return false
 */
function selfprofile_pluginfile(
    stdClass $course,
    stdClass $cm,
    context $context,
    string $filearea,
    array $args,
    bool $forcedownload,
    array $options = []
): bool {
    return false;
}

/**
 * Converts editor fields from mod_form into database fields.
 *
 * @param stdClass $data Form data.
 * @return void
 */
function selfprofile_prepare_editor_fields(stdClass $data): void {
    if (isset($data->instructions_editor) && is_array($data->instructions_editor)) {
        $data->instructions = $data->instructions_editor['text'] ?? '';
        $data->instructionsformat = $data->instructions_editor['format'] ?? FORMAT_HTML;
    }

    if (isset($data->resultpreamble_editor) && is_array($data->resultpreamble_editor)) {
        $data->resultpreamble = $data->resultpreamble_editor['text'] ?? '';
        $data->resultpreambleformat = $data->resultpreamble_editor['format'] ?? FORMAT_HTML;
    }
}

/**
 * Gets the submitted instrument JSON from pasted JSON, uploaded JSON, or teacher builder fields.
 *
 * @param stdClass $data Form data.
 * @return string JSON string, or empty string if no instrument update was submitted.
 */
function selfprofile_get_submitted_instrument_json(stdClass $data): string {
    $json = trim((string) ($data->jsonimport ?? ''));

    if ($json !== '') {
        return $json;
    }

    if (!empty($data->jsonfile)) {
        $json = selfprofile_get_draft_file_content((int) $data->jsonfile);
        if (trim($json) !== '') {
            return trim($json);
        }
    }

    $scalebuilder = trim((string) ($data->scalebuilder ?? ''));
    $instrumentbuilder = trim((string) ($data->instrumentbuilder ?? ''));

    if ($scalebuilder !== '' || $instrumentbuilder !== '') {
        $built = selfprofile_build_json_from_teacher_fields(
            $data->name ?? 'SelfProfile',
            $data->instructions ?? '',
            $data->resultpreamble ?? '',
            $scalebuilder,
            $instrumentbuilder
        );

        if (empty($built['error']) && !empty($built['json'])) {
            return $built['json'];
        }
    }

    return '';
}

/**
 * Reads an uploaded JSON file from a Moodle draft file area.
 *
 * @param int $draftitemid Draft item id.
 * @return string File content or empty string.
 */
function selfprofile_get_draft_file_content(int $draftitemid): string {
    global $USER;

    if ($draftitemid <= 0 || empty($USER->id)) {
        return '';
    }

    $fs = get_file_storage();
    $usercontext = context_user::instance($USER->id);

    $files = $fs->get_area_files(
        $usercontext->id,
        'user',
        'draft',
        $draftitemid,
        'id DESC',
        false
    );

    foreach ($files as $file) {
        if (!$file->is_directory()) {
            return $file->get_content();
        }
    }

    return '';
}

/**
 * Split a scale line, keeping any further pipes in the label.
 *
 * @param string $line Nonempty scale row.
 * @param string $source Either editor or form.
 * @return array Parsed row or validation error.
 */
function selfprofile_scale_row(string $line, string $source): array {
    $parts = array_map('trim', explode('|', $line, 2));
    if (count($parts) !== 2 || $parts[1] === '') {
        return ['error' => 'invalidscalebuilder'];
    }
    $valid = $source === 'editor' ? preg_match('/^-?\d+$/', $parts[0]) : is_numeric($parts[0]);
    if (!$valid) {
        return ['error' => 'invalidscalebuilder'];
    }
    return ['value' => (int)$parts[0], 'label' => $parts[1]];
}

/**
 * Check sorted scale spacing and size.
 *
 * @param array $values Sorted integer scale points.
 * @return bool Whether the scale has two to ten equally spaced points.
 */
function selfprofile_even_scale(array $values): bool {
    $count = count($values);
    if ($count < 2 || $count > 10) {
        return false;
    }
    $step = $values[1] - $values[0];
    for ($i = 1; $i < $count; $i++) {
        if ($values[$i] - $values[$i - 1] !== $step) {
            return false;
        }
    }
    return $step > 0;
}

/**
 * Read a teacher scale using the original rules for each entry screen.
 *
 * @param string $text Scale rows.
 * @param string $source Either editor or form.
 * @return array Sorted scale or validation error.
 */
function selfprofile_read_scale(string $text, string $source): array {
    $scale = [];
    foreach (preg_split('/\R/u', trim($text)) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        $row = selfprofile_scale_row($line, $source);
        if (isset($row['error']) || isset($scale[$row['value']])) {
            return ['error' => 'invalidscalebuilder'];
        }
        if ($source === 'editor' && core_text::strlen($row['label']) > 100) {
            return ['error' => 'scalelabeltoolong'];
        }
        $row['label'] = clean_param($row['label'], PARAM_TEXT);
        $scale[$row['value']] = $row;
    }
    ksort($scale, SORT_NUMERIC);
    if (!selfprofile_even_scale(array_keys($scale))) {
        return ['error' => 'invalidscalebuilder'];
    }
    return ['scale' => array_values($scale)];
}

/**
 * Decode the two supported statement formats.
 *
 * @param array $parts Fields in a statement line.
 * @param string $categoryid Category identifier.
 * @param int $position One-based position within the category.
 * @return array Statement or validation error.
 */
function selfprofile_teacher_statement(array $parts, string $categoryid, int $position): array {
    $directions = ['normal', 'reverse'];
    if (in_array(strtolower($parts[2]), $directions, true)) {
        $id = selfprofile_make_shortname($categoryid . '_' . $position);
        $direction = strtolower($parts[2]);
        $offset = 3;
    } else {
        if (count($parts) < 5) {
            return ['error' => 'invalidinstrumentbuilder'];
        }
        $id = selfprofile_make_shortname($parts[2]);
        $direction = strtolower($parts[3]);
        $offset = 4;
    }
    if (!in_array($direction, $directions, true)) {
        return ['error' => 'invalidscoringdirection'];
    }
    $text = clean_param(implode('|', array_slice($parts, $offset)), PARAM_TEXT);
    if ($id === '' || $text === '') {
        return ['error' => 'invalidinstrumentbuilder'];
    }
    return ['id' => $id, 'text' => $text, 'scoringdirection' => $direction];
}

/**
 * Register the category before any of its statements are accepted.
 *
 * @param array $categories Existing categories.
 * @param string $id Normalised category ID.
 * @param array $parts Teacher-entered fields.
 * @return string Error key or empty string.
 */
function selfprofile_add_teacher_category(array &$categories, string $id, array $parts): string {
    if ($id === '' || isset($categories[$id])) {
        return 'invalidinstrumentbuilder';
    }
    $categories[$id] = [
        'id' => $id,
        'name' => clean_param($parts[2], PARAM_TEXT),
        'description' => clean_param($parts[3], PARAM_TEXT),
        'statements' => [],
    ];
    return '';
}

/**
 * Add one teacher-entered row to the ordered instrument.
 *
 * @param array $parts Trimmed fields.
 * @param array $categories Categories in insertion order.
 * @param array $seen Statement IDs already used across categories.
 * @return string Error key or empty string.
 */
function selfprofile_add_teacher_row(array $parts, array &$categories, array &$seen): string {
    if (count($parts) < 4) {
        return 'invalidinstrumentbuilder';
    }
    $type = strtolower($parts[0]);
    $id = selfprofile_make_shortname($parts[1]);
    if ($type === 'category') {
        return selfprofile_add_teacher_category($categories, $id, $parts);
    }
    if ($type !== 'statement' || !isset($categories[$id])) {
        return 'invalidinstrumentbuilder';
    }
    $position = count($categories[$id]['statements']) + 1;
    $item = selfprofile_teacher_statement($parts, $id, $position);
    if (isset($item['error'])) {
        return $item['error'];
    }
    if (isset($seen[$item['id']])) {
        return 'invalidinstrumentbuilder';
    }
    $seen[$item['id']] = true;
    $categories[$id]['statements'][] = $item;
    return '';
}

/**
 * Parse and validate categories in teacher-entered order.
 *
 * @param string $text Questionnaire lines.
 * @return array Categories or validation error.
 */
function selfprofile_teacher_categories(string $text): array {
    $categories = [];
    $seen = [];
    foreach (preg_split('/\R/u', trim($text)) as $line) {
        if (trim($line) === '') {
            continue;
        }
        $error = selfprofile_add_teacher_row(array_map('trim', explode('|', trim($line))), $categories, $seen);
        if ($error !== '') {
            return ['error' => $error];
        }
    }
    if (!$categories) {
        return ['error' => 'missingcategories'];
    }
    foreach ($categories as $category) {
        if (!$category['statements']) {
            return ['error' => 'missingstatements'];
        }
    }
    return ['categories' => array_values($categories)];
}

/**
 * Check an imported scale for valid and distinct numeric values.
 *
 * @param mixed $scale Decoded scale.
 * @return bool Whether all labels and values are present and valid.
 */
function selfprofile_valid_json_scale($scale): bool {
    if (!is_array($scale) || count($scale) < 2 || count($scale) > 10) {
        return false;
    }
    $seen = [];
    foreach ($scale as $item) {
        if (!isset($item->value, $item->label) || !is_numeric($item->value)) {
            return false;
        }
        $value = (int)$item->value;
        if (isset($seen[$value])) {
            return false;
        }
        $seen[$value] = true;
    }
    return true;
}

/**
 * Validate imported statements, enforcing uniqueness across categories.
 *
 * @param mixed $items Decoded statements.
 * @param array $seen Statement IDs from the entire questionnaire.
 * @return string Error key or empty string.
 */
function selfprofile_check_json_items($items, array &$seen): string {
    if (!is_array($items) || !$items) {
        return 'missingstatements';
    }
    foreach ($items as $item) {
        if (empty($item->id) || empty($item->text)) {
            return 'missingstatements';
        }
        $id = selfprofile_make_shortname($item->id);
        if ($id === '' || isset($seen[$id])) {
            return 'missingstatements';
        }
        $seen[$id] = true;
    }
    return '';
}

/**
 * Check category identifiers and total questionnaire size.
 *
 * @param mixed $categories Decoded category list.
 * @return string Error key or empty string.
 */
function selfprofile_check_json_categories($categories): string {
    if (!is_array($categories) || !$categories || count($categories) > 40) {
        return 'missingcategories';
    }
    $seen = [];
    $items = [];
    foreach ($categories as $category) {
        $id = selfprofile_json_category_id($category, $seen);
        if ($id === '') {
            return 'missingcategories';
        }
        $seen[$id] = true;
        $error = selfprofile_check_json_items($category->statements ?? null, $items);
        if ($error !== '') {
            return $error;
        }
    }
    return count($items) > 500 ? 'toomanystatements' : '';
}

/**
 * Read a category ID only when both required fields are available.
 *
 * @param mixed $category Decoded category.
 * @param array $seen Previously encountered identifiers.
 * @return string Normalised unique identifier or empty string.
 */
function selfprofile_json_category_id($category, array $seen): string {
    if (empty($category->id) || empty($category->name)) {
        return '';
    }
    $id = selfprofile_make_shortname($category->id);
    return isset($seen[$id]) ? '' : $id;
}

/**
 * Builds schemaVersion 2 JSON from teacher-friendly text fields.
 *
 * Scale format:
 * value|label
 *
 * Instrument format:
 * category|categoryid|Category name|Description
 * statement|categoryid|normal|Statement text
 * statement|categoryid|statementid|reverse|Statement text
 *
 * @param string $name Activity name.
 * @param string $instructions Student instructions.
 * @param string $resultpreamble Results preamble.
 * @param string $scalebuilder Scale lines.
 * @param string $instrumentbuilder Instrument lines.
 * @return array
 */
function selfprofile_build_json_from_teacher_fields(
    string $name,
    string $instructions,
    string $resultpreamble,
    string $scalebuilder,
    string $instrumentbuilder
): array {
    $scale = selfprofile_read_scale($scalebuilder, 'form');
    if (isset($scale['error'])) {
        return $scale + ['field' => 'scalebuilder'];
    }
    $instrument = selfprofile_teacher_categories($instrumentbuilder);
    if (isset($instrument['error'])) {
        return $instrument + ['field' => 'instrumentbuilder'];
    }

    $export = [
        'schema' => 'mod_selfprofile',
        'schemaVersion' => 2,
        'name' => clean_param($name, PARAM_TEXT),
        'instructions' => clean_text($instructions),
        'resultpreamble' => clean_text($resultpreamble),
        'scale' => $scale['scale'],
        'categories' => $instrument['categories'],
        'metadata' => [
            'createdBy' => 'mod_selfprofile_form_builder',
            'containsStudentData' => false,
        ],
    ];

    $json = json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if ($json === false) {
        return ['error' => 'invalidjson', 'field' => 'instrumentbuilder'];
    }

    return ['json' => $json];
}

/**
 * Check the component and version of a decoded questionnaire.
 *
 * @param stdClass $decoded Decoded root object.
 * @return bool Whether the schema is supported.
 */
function selfprofile_has_schema_v2(stdClass $decoded): bool {
    return ($decoded->schema ?? null) === 'mod_selfprofile' && (int)($decoded->schemaVersion ?? 0) === 2;
}

/**
 * Validates schemaVersion 2 JSON.
 *
 * @param string $json Raw JSON.
 * @return string Empty string if valid, otherwise language string key.
 */
function selfprofile_validate_schema_v2_json(string $json): string {
    $decoded = json_decode(trim($json));

    if (!is_object($decoded)) {
        return 'invalidjson';
    }

    if (!selfprofile_has_schema_v2($decoded)) {
        return 'invalidjsonschema';
    }

    if (!selfprofile_valid_json_scale($decoded->scale ?? null)) {
        return 'missingscale';
    }

    return selfprofile_check_json_categories($decoded->categories ?? null);
}

/**
 * Imports a schemaVersion 2 SelfProfile JSON structure submitted through the activity form.
 *
 * @param int $selfprofileid Activity instance id.
 * @param string $json Raw JSON from the form.
 * @return void
 */
function selfprofile_import_json_from_form(int $selfprofileid, string $json): void {
    global $DB;

    $json = trim($json);

    if (selfprofile_validate_schema_v2_json($json) !== '') {
        return;
    }

    $decoded = json_decode($json);

    $transaction = $DB->start_delegated_transaction();

    $DB->delete_records('selfprofile_statements', ['selfprofileid' => $selfprofileid]);
    $DB->delete_records('selfprofile_categories', ['selfprofileid' => $selfprofileid]);

    $scalejson = json_encode($decoded->scale);

    $update = new stdClass();
    $update->id = $selfprofileid;
    $update->scalejson = $scalejson ?: '';
    $update->configjson = $json;
    $update->timemodified = time();
    $DB->update_record('selfprofile', $update);

    $categorysort = 0;

    foreach ($decoded->categories as $category) {
        $categoryrecord = new stdClass();
        $categoryrecord->selfprofileid = $selfprofileid;
        $categoryrecord->shortname = selfprofile_make_shortname($category->id);
        $categoryrecord->name = clean_param((string) $category->name, PARAM_TEXT);
        $categoryrecord->description = clean_param((string) ($category->description ?? ''), PARAM_TEXT);
        $categoryrecord->sortorder = $categorysort++;
        $categoryrecord->timecreated = time();
        $categoryrecord->timemodified = time();

        $categoryid = $DB->insert_record('selfprofile_categories', $categoryrecord);

        $statementsort = 0;

        foreach ($category->statements as $statement) {
            $statementrecord = new stdClass();
            $statementrecord->selfprofileid = $selfprofileid;
            $statementrecord->categoryid = $categoryid;
            $statementrecord->importid = selfprofile_make_shortname($statement->id);
            $statementrecord->statement = clean_param((string) $statement->text, PARAM_TEXT);
            $statementrecord->scoringdirection = selfprofile_clean_scoringdirection($statement->scoringdirection ?? 'normal');
            $statementrecord->sortorder = $statementsort++;
            $statementrecord->enabled = 1;
            $statementrecord->timecreated = time();
            $statementrecord->timemodified = time();

            $DB->insert_record('selfprofile_statements', $statementrecord);
        }
    }

    $transaction->allow_commit();
}

/**
 * Cleans and normalises scoring direction.
 *
 * @param mixed $value Raw scoring direction.
 * @return string
 */
function selfprofile_clean_scoringdirection($value): string {
    $value = clean_param((string) $value, PARAM_ALPHA);
    $value = strtolower($value);

    if ($value === 'reverse') {
        return 'reverse';
    }

    return 'normal';
}

/**
 * Creates a stable shortname from imported JSON id values.
 *
 * @param mixed $value Raw id or name.
 * @return string
 */
function selfprofile_make_shortname($value): string {
    $shortname = clean_param((string) $value, PARAM_ALPHANUMEXT);
    $shortname = strtolower($shortname);

    if ($shortname === '') {
        $shortname = 'item';
    }

    return substr($shortname, 0, 100);
}
