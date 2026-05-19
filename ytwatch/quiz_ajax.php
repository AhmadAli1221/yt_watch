<?php
define('AJAX_SCRIPT', true);
require_once('../../config.php');
require_once($CFG->libdir . '/gradelib.php');

header('Content-Type: application/json; charset=utf-8');

try {
    $cmid       = required_param('cmid', PARAM_INT);
    $questionid = required_param('questionid', PARAM_INT);
    $optionid   = required_param('optionid', PARAM_INT);
    $attemptid  = optional_param('attemptid', 0, PARAM_INT);

    $cm      = get_coursemodule_from_id('ytwatch', $cmid, 0, false, MUST_EXIST);
    $course  = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
    $ytwatch = $DB->get_record('ytwatch', ['id' => $cm->instance], '*', MUST_EXIST);

    require_login($course, false, $cm, false, true);
    require_sesskey();

    // Validate option belongs to question
    $option = $DB->get_record('ytwatch_options', ['id' => $optionid, 'questionid' => $questionid], '*', MUST_EXIST);
    $question = $DB->get_record('ytwatch_questions', ['id' => $questionid, 'ytwatchid' => $ytwatch->id], '*', MUST_EXIST);

    $now = time();

    // Check if already answered this question in this attempt
    $existing = $DB->get_record('ytwatch_question_responses', [
        'ytwatchid'  => $ytwatch->id,
        'userid'     => $USER->id,
        'questionid' => $questionid,
        'attemptid'  => $attemptid,
    ]);

    if ($existing) {
        // Already answered - just return the previous result (idempotent)
        echo json_encode([
            'status'    => 'already_answered',
            'iscorrect' => (bool)$existing->iscorrect,
            'correct_optionid' => (int)$DB->get_field('ytwatch_options', 'id', ['questionid' => $questionid, 'iscorrect' => 1]),
        ]);
        die();
    }

    // Save response
    $response = new stdClass();
    $response->ytwatchid  = $ytwatch->id;
    $response->userid     = $USER->id;
    $response->questionid = $questionid;
    $response->optionid   = $optionid;
    $response->attemptid  = $attemptid;
    $response->iscorrect  = (int)$option->iscorrect;
    $response->timecreated = $now;
    $DB->insert_record('ytwatch_question_responses', $response);

    // --- Recalculate grade for this attempt ---
    // Get all questions for this activity
    $all_questions = $DB->get_records('ytwatch_questions', ['ytwatchid' => $ytwatch->id], 'timestamp ASC');
    $total_questions = count($all_questions);

    if ($total_questions > 0) {
        // Count correct answers for this user in this attempt
        $correct_count = $DB->count_records('ytwatch_question_responses', [
            'ytwatchid' => $ytwatch->id,
            'userid'    => $USER->id,
            'attemptid' => $attemptid,
            'iscorrect' => 1,
        ]);
        $answered_count = $DB->count_records('ytwatch_question_responses', [
            'ytwatchid' => $ytwatch->id,
            'userid'    => $USER->id,
            'attemptid' => $attemptid,
        ]);

        // Only push final grade when all questions answered (or if no quiz grading desired partially)
        $grade_percent = round(($correct_count / $total_questions) * 100, 5);

        // Upsert into ytwatch_grades
        $attempt_record = ($attemptid > 0) ? $DB->get_record('ytwatch_attempts', ['id' => $attemptid]) : null;
        $attemptnum     = $attempt_record ? $attempt_record->attemptnum : 1;

        $grade_record = $DB->get_record('ytwatch_grades', [
            'ytwatchid'  => $ytwatch->id,
            'userid'     => $USER->id,
            'attemptnum' => $attemptnum,
        ]);

        $max_grade = isset($ytwatch->grade) ? $ytwatch->grade : 100;
        $raw_grade = ($grade_percent / 100) * $max_grade;

        if ($grade_record) {
            $grade_record->grade        = $raw_grade;
            $grade_record->timemodified = $now;
            $DB->update_record('ytwatch_grades', $grade_record);
        } else {
            $g = new stdClass();
            $g->ytwatchid   = $ytwatch->id;
            $g->userid      = $USER->id;
            $g->attemptnum  = $attemptnum;
            $g->grade       = $raw_grade;
            $g->timecreated = $now;
            $g->timemodified = $now;
            $DB->insert_record('ytwatch_grades', $g);
        }

        // Push best grade to gradebook
        ytwatch_update_grades($ytwatch, $USER->id);
    }

    // Return correct option id so JS can highlight correct answer
    $correct_option = $DB->get_record('ytwatch_options', ['questionid' => $questionid, 'iscorrect' => 1], 'id');

    echo json_encode([
        'status'           => 'success',
        'iscorrect'        => (bool)$option->iscorrect,
        'correct_optionid' => $correct_option ? (int)$correct_option->id : 0,
    ]);
    die();

} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    die();
}