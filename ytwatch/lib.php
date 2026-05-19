<?php
defined('MOODLE_INTERNAL') || die();

function ytwatch_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_INTRO: return true;
        case FEATURE_SHOW_DESCRIPTION: return true;
        case FEATURE_COMPLETION_TRACKS_VIEWS: return true;
        case FEATURE_COMPLETION_HAS_RULES: return true;
        case FEATURE_BACKUP_MOODLE2: return true;
        
        // GRADEBOOK FEATURES
        case FEATURE_GRADE_HAS_GRADE: return true;
        case FEATURE_GRADE_OUTCOMES: return true;
        
        default: return null;
    }
}

/**
 * Saves a new instance of the ytwatch into the database.
 */
function ytwatch_add_instance($ytwatch, $mform = null) {
    global $DB;

    $ytwatch->timecreated = time();
    $ytwatch->timemodified = $ytwatch->timecreated;
    
    if (empty($ytwatch->youtubeurl)) {
        $ytwatch->youtubeurl = '';
    }

    $ytwatch->id = $DB->insert_record('ytwatch', $ytwatch);

    // MOVE MP4 FROM DRAFT TO PERMANENT STORAGE
    if (isset($ytwatch->localvideo)) {
        $context = context_module::instance($ytwatch->coursemodule);
        file_save_draft_area_files($ytwatch->localvideo, $context->id, 'mod_ytwatch', 'localvideo', 0, ['subdirs' => 0, 'maxfiles' => 1]);
    }

    // GRADEBOOK TRIGGER
    ytwatch_grade_item_update($ytwatch);

    return $ytwatch->id;
}

/**
 * Updates an existing instance of the ytwatch in the database.
 */
function ytwatch_update_instance($ytwatch, $mform = null) {
    global $DB;

    $ytwatch->timemodified = time();
    $ytwatch->id = $ytwatch->instance;
    
    if (empty($ytwatch->youtubeurl)) {
        $ytwatch->youtubeurl = '';
    }

    if (isset($ytwatch->localvideo)) {
        $context = context_module::instance($ytwatch->coursemodule);
        file_save_draft_area_files($ytwatch->localvideo, $context->id, 'mod_ytwatch', 'localvideo', 0, ['subdirs' => 0, 'maxfiles' => 1]);
    }

    $result = $DB->update_record('ytwatch', $ytwatch);
    
    // GRADEBOOK TRIGGER
    ytwatch_grade_item_update($ytwatch);

    return $result;
}

/**
 * Removes an instance of the ytwatch from the database.
 */
function ytwatch_delete_instance($id) {
    global $DB;

    if (! $ytwatch = $DB->get_record('ytwatch', ['id' => $id])) {
        return false;
    }

    $DB->delete_records('ytwatch_attempts', ['ytwatchid' => $ytwatch->id]);
    $DB->delete_records('ytwatch_progress', ['ytwatchid' => $ytwatch->id]);
    $DB->delete_records('ytwatch', ['id' => $ytwatch->id]);

    return true;
}

/**
 * Extends the settings navigation with the ytwatch reports link.
 */
function ytwatch_extend_settings_navigation(settings_navigation $settings, navigation_node $ytwatchnode) {
    global $PAGE;

    if (!isset($PAGE->cm->id)) {
        return;
    }

    $context = context_module::instance($PAGE->cm->id);

    if (has_capability('mod/ytwatch:manage', $context)) {
        $url = new moodle_url('/mod/ytwatch/report.php', ['id' => $PAGE->cm->id]);
        
        $node = navigation_node::create(
            get_string('reports', 'mod_ytwatch'),
            $url,
            navigation_node::TYPE_SETTING,
            null,
            'ytwatchreport',
            new pix_icon('i/report', '')
        );

        $ytwatchnode->add_node($node);
    }
}

/**
 * Informs Moodle's core caching engine about our custom completion rules.
 */
function ytwatch_get_coursemodule_info($coursemodule) {
    global $DB;

    if (!$ytwatch = $DB->get_record('ytwatch', ['id' => $coursemodule->instance], 'id, name, intro, introformat')) {
        return false;
    }

    $result = new cached_cm_info();
    $result->name = $ytwatch->name;

    if ($coursemodule->showdescription) {
        $result->content = format_module_intro('ytwatch', $ytwatch, $coursemodule->id, false);
    }

    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $result->customdata['customcompletionrules']['completionwatchtime'] = 1;
    }

    return $result;
}

function mod_ytwatch_get_completion_active_rule_descriptions($course, $cm) {
    return [
        'completionwatchtime' => get_string('completionwatchtime', 'mod_ytwatch')
    ];
}

function ytwatch_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = array()) {
    if ($context->contextlevel != CONTEXT_MODULE) {
        return false;
    }

    require_login($course, true, $cm);

    if ($filearea !== 'localvideo') {
        return false;
    }

    $itemid = (int)array_shift($args);
    if ($itemid !== 0) {
        return false;
    }

    $fs = get_file_storage();
    $filename = array_pop($args);
    $filepath = $args ? '/'.implode('/', $args).'/' : '/';

    if (!$file = $fs->get_file($context->id, 'mod_ytwatch', $filearea, $itemid, $filepath, $filename) or $file->is_directory()) {
        return false;
    }

    send_stored_file($file, 86400, 0, $forcedownload, $options);
}

/**
 * Updates a grade in the Moodle Gradebook.
 */
function ytwatch_grade_item_update($ytwatch, $grades = null) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    $params = ['itemname' => $ytwatch->name, 'idnumber' => $ytwatch->coursemodule];

    if ($ytwatch->grade > 0) {
        $params['gradetype'] = GRADE_TYPE_VALUE;
        $params['grademax']  = $ytwatch->grade;
        $params['grademin']  = 0;
    } else {
        $params['gradetype'] = GRADE_TYPE_NONE;
    }

    if ($grades === 'reset') {
        $params['reset'] = true;
        $grades = null;
    }

    return grade_update('mod/ytwatch', $ytwatch->course, 'mod', 'ytwatch', $ytwatch->id, 0, $grades, $params);
}

/**
 * Pushes all grades to the Gradebook.
 */
function ytwatch_update_grades($ytwatch, $userid = 0, $nullifnone = true) {
    global $DB;
    
    if ($ytwatch->grade == 0) {
        ytwatch_grade_item_update($ytwatch);
        return;
    }
    
    $grades = [];
    if ($userid) {
        $sql = "SELECT userid, MAX(grade) AS finalgrade FROM {ytwatch_grades} WHERE ytwatchid = ? AND userid = ? GROUP BY userid";
        $records = $DB->get_records_sql($sql, [$ytwatch->id, $userid]);
    } else {
        $sql = "SELECT userid, MAX(grade) AS finalgrade FROM {ytwatch_grades} WHERE ytwatchid = ? GROUP BY userid";
        $records = $DB->get_records_sql($sql, [$ytwatch->id]);
    }
    
    foreach ($records as $record) {
        $grade = new stdClass();
        $grade->userid = $record->userid;
        $grade->rawgrade = $record->finalgrade;
        $grades[$record->userid] = $grade;
    }

    ytwatch_grade_item_update($ytwatch, $grades);
}