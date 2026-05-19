<?php
require('../../config.php');
require_once(__DIR__ . '/lib.php');

$id         = required_param('id', PARAM_INT);   // cm id
$action     = optional_param('action', '', PARAM_ALPHA);
$questionid = optional_param('questionid', 0, PARAM_INT);

$cm      = get_coursemodule_from_id('ytwatch', $id, 0, false, MUST_EXIST);
$course  = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$ytwatch = $DB->get_record('ytwatch', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ytwatch:manage', $context);

$baseurl = new moodle_url('/mod/ytwatch/manage_questions.php', ['id' => $cm->id]);
$PAGE->set_url($baseurl);
$PAGE->set_title(format_string($ytwatch->name) . ' — Manage Questions');
$PAGE->set_heading(format_string($course->fullname));

// ── DELETE QUESTION ──────────────────────────────────────────────────────────
if ($action === 'deletequestion' && $questionid && confirm_sesskey()) {
    $DB->delete_records('ytwatch_options', ['questionid' => $questionid]);
    $DB->delete_records('ytwatch_question_responses', ['questionid' => $questionid]);
    $DB->delete_records('ytwatch_questions', ['id' => $questionid, 'ytwatchid' => $ytwatch->id]);
    redirect($baseurl, get_string('question_deleted', 'mod_ytwatch'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// ── DELETE OPTION ────────────────────────────────────────────────────────────
$optionid = optional_param('optionid', 0, PARAM_INT);
if ($action === 'deleteoption' && $optionid && confirm_sesskey()) {
    $DB->delete_records('ytwatch_options', ['id' => $optionid]);
    redirect($baseurl, get_string('option_deleted', 'mod_ytwatch'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// ── SAVE / UPDATE QUESTION ───────────────────────────────────────────────────
if ($action === 'savequestion' && confirm_sesskey()) {
    $questiontext = required_param('questiontext', PARAM_TEXT);
    $timestamp    = required_param('timestamp', PARAM_INT);
    $now          = time();

    if ($questionid) {
        // Update existing
        $q = $DB->get_record('ytwatch_questions', ['id' => $questionid, 'ytwatchid' => $ytwatch->id], '*', MUST_EXIST);
        $q->questiontext  = $questiontext;
        $q->timestamp     = $timestamp;
        $q->timemodified  = $now;
        $DB->update_record('ytwatch_questions', $q);
    } else {
        // Insert new
        $q = new stdClass();
        $q->ytwatchid    = $ytwatch->id;
        $q->questiontext = $questiontext;
        $q->timestamp    = $timestamp;
        $q->timecreated  = $now;
        $q->timemodified = $now;
        $questionid = $DB->insert_record('ytwatch_questions', $q);
    }
    redirect($baseurl, get_string('question_saved', 'mod_ytwatch'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// ── SAVE OPTION ──────────────────────────────────────────────────────────────
if ($action === 'saveoption' && confirm_sesskey()) {
    $qid        = required_param('qid', PARAM_INT);
    $optiontext = required_param('optiontext', PARAM_TEXT);
    $iscorrect  = optional_param('iscorrect', 0, PARAM_INT);
    $now        = time();

    // If marking as correct, clear previous correct answers for this question
    if ($iscorrect) {
        $DB->set_field('ytwatch_options', 'iscorrect', 0, ['questionid' => $qid]);
    }

    $editoptionid = optional_param('editoptionid', 0, PARAM_INT);
    if ($editoptionid) {
        $opt = $DB->get_record('ytwatch_options', ['id' => $editoptionid, 'questionid' => $qid], '*', MUST_EXIST);
        $opt->optiontext = $optiontext;
        $opt->iscorrect  = $iscorrect;
        $DB->update_record('ytwatch_options', $opt);
    } else {
        $opt = new stdClass();
        $opt->questionid = $qid;
        $opt->optiontext = $optiontext;
        $opt->iscorrect  = $iscorrect;
        $DB->insert_record('ytwatch_options', $opt);
    }
    redirect($baseurl, get_string('option_saved', 'mod_ytwatch'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// ─────────────────────────────────────────────────────────────────────────────
// RENDER
// ─────────────────────────────────────────────────────────────────────────────
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managequestions', 'mod_ytwatch'));

// Back link
echo html_writer::link(
    new moodle_url('/mod/ytwatch/view.php', ['id' => $cm->id]),
    '← ' . get_string('back_to_activity', 'mod_ytwatch'),
    ['class' => 'btn btn-secondary mb-3']
);

// ── ADD / EDIT QUESTION FORM ─────────────────────────────────────────────────
$editing_q = null;
if ($action === 'editquestion' && $questionid) {
    $editing_q = $DB->get_record('ytwatch_questions', ['id' => $questionid, 'ytwatchid' => $ytwatch->id]);
}

echo html_writer::start_tag('div', ['class' => 'card mb-4']);
echo html_writer::tag('div',
    html_writer::tag('h5', $editing_q ? get_string('edit_question', 'mod_ytwatch') : get_string('add_question', 'mod_ytwatch'), ['class' => 'mb-0']),
    ['class' => 'card-header']
);
echo html_writer::start_tag('div', ['class' => 'card-body']);

$form_action = new moodle_url('/mod/ytwatch/manage_questions.php');
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $form_action]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $cm->id]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'savequestion']);
if ($editing_q) {
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'questionid', 'value' => $editing_q->id]);
}

echo html_writer::start_tag('div', ['class' => 'form-group mb-3']);
echo html_writer::tag('label', get_string('question_text', 'mod_ytwatch'), ['for' => 'questiontext', 'class' => 'form-label']);
echo html_writer::tag('textarea', $editing_q ? s($editing_q->questiontext) : '', [
    'name'        => 'questiontext',
    'id'          => 'questiontext',
    'class'       => 'form-control',
    'rows'        => 3,
    'required'    => 'required',
    'placeholder' => get_string('question_text_placeholder', 'mod_ytwatch'),
]);
echo html_writer::end_tag('div');

echo html_writer::start_tag('div', ['class' => 'form-group mb-3']);
echo html_writer::tag('label', get_string('question_timestamp', 'mod_ytwatch'), ['for' => 'timestamp', 'class' => 'form-label']);
echo html_writer::tag('div',
    html_writer::empty_tag('input', [
        'type'        => 'number',
        'name'        => 'timestamp',
        'id'          => 'timestamp',
        'class'       => 'form-control',
        'min'         => '0',
        'required'    => 'required',
        'value'       => $editing_q ? $editing_q->timestamp : '',
        'placeholder' => get_string('question_timestamp_placeholder', 'mod_ytwatch'),
        'style'       => 'max-width:200px',
    ]) .
    html_writer::tag('small', get_string('question_timestamp_help', 'mod_ytwatch'), ['class' => 'form-text text-muted']),
    []
);
echo html_writer::end_tag('div');

echo html_writer::tag('button', $editing_q ? get_string('update_question', 'mod_ytwatch') : get_string('save_question', 'mod_ytwatch'), [
    'type'  => 'submit',
    'class' => 'btn btn-primary',
]);
if ($editing_q) {
    echo ' ';
    echo html_writer::link($baseurl, get_string('cancel', 'core'), ['class' => 'btn btn-secondary']);
}
echo html_writer::end_tag('form');
echo html_writer::end_tag('div'); // card-body
echo html_writer::end_tag('div'); // card

// ── LIST EXISTING QUESTIONS ───────────────────────────────────────────────────
$questions = $DB->get_records('ytwatch_questions', ['ytwatchid' => $ytwatch->id], 'timestamp ASC');

if (empty($questions)) {
    echo $OUTPUT->notification(get_string('no_questions_yet', 'mod_ytwatch'), 'info');
} else {
    foreach ($questions as $q) {
        $options = $DB->get_records('ytwatch_options', ['questionid' => $q->id]);

        echo html_writer::start_tag('div', ['class' => 'card mb-3 border-primary']);
        echo html_writer::start_tag('div', ['class' => 'card-header d-flex justify-content-between align-items-start']);

        // Question header
        $header_left = html_writer::tag('div',
            html_writer::tag('strong', format_string($q->questiontext)) .
            html_writer::tag('br', '') .
            html_writer::tag('small', get_string('question_at_second', 'mod_ytwatch', $q->timestamp), ['class' => 'text-muted'])
        );

        // Edit / Delete links
        $editurl   = new moodle_url($baseurl, ['action' => 'editquestion', 'questionid' => $q->id]);
        $deleteurl = new moodle_url($baseurl, ['action' => 'deletequestion', 'questionid' => $q->id, 'sesskey' => sesskey()]);
        $header_right = html_writer::tag('div',
            html_writer::link($editurl, get_string('edit'), ['class' => 'btn btn-sm btn-outline-secondary me-1']) .
            html_writer::link($deleteurl, get_string('delete'), [
                'class'   => 'btn btn-sm btn-outline-danger',
                'onclick' => "return confirm('" . get_string('confirm_delete_question', 'mod_ytwatch') . "');",
            ])
        );

        echo $header_left . $header_right;
        echo html_writer::end_tag('div'); // card-header

        echo html_writer::start_tag('div', ['class' => 'card-body']);

        // List options
        if (!empty($options)) {
            echo html_writer::tag('p', html_writer::tag('strong', get_string('options', 'mod_ytwatch')), []);
            echo html_writer::start_tag('ul', ['class' => 'list-group mb-3']);
            foreach ($options as $opt) {
                $badge = $opt->iscorrect
                    ? html_writer::tag('span', get_string('correct', 'mod_ytwatch'), ['class' => 'badge bg-success ms-2'])
                    : '';
                $del_opt_url = new moodle_url($baseurl, ['action' => 'deleteoption', 'optionid' => $opt->id, 'sesskey' => sesskey()]);
                $del_opt_link = html_writer::link($del_opt_url, '✕', [
                    'class'   => 'btn btn-sm btn-outline-danger ms-2',
                    'title'   => get_string('delete'),
                    'onclick' => "return confirm('" . get_string('confirm_delete_option', 'mod_ytwatch') . "');",
                ]);
                echo html_writer::tag('li',
                    s($opt->optiontext) . $badge . $del_opt_link,
                    ['class' => 'list-group-item d-flex justify-content-between align-items-center' . ($opt->iscorrect ? ' list-group-item-success' : '')]
                );
            }
            echo html_writer::end_tag('ul');
        } else {
            echo html_writer::tag('p', get_string('no_options_yet', 'mod_ytwatch'), ['class' => 'text-muted']);
        }

        // Add option form
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => $form_action, 'class' => 'row g-2 align-items-end']);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $cm->id]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'saveoption']);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'qid', 'value' => $q->id]);

        echo html_writer::start_tag('div', ['class' => 'col-md-6']);
        echo html_writer::empty_tag('input', [
            'type'        => 'text',
            'name'        => 'optiontext',
            'class'       => 'form-control form-control-sm',
            'placeholder' => get_string('option_text_placeholder', 'mod_ytwatch'),
            'required'    => 'required',
        ]);
        echo html_writer::end_tag('div');

        echo html_writer::start_tag('div', ['class' => 'col-auto d-flex align-items-center gap-2']);
        echo html_writer::tag('label',
            html_writer::empty_tag('input', ['type' => 'checkbox', 'name' => 'iscorrect', 'value' => '1', 'class' => 'form-check-input me-1']) .
            get_string('mark_correct', 'mod_ytwatch'),
            ['class' => 'form-check-label']
        );
        echo html_writer::end_tag('div');

        echo html_writer::start_tag('div', ['class' => 'col-auto']);
        echo html_writer::tag('button', get_string('add_option', 'mod_ytwatch'), ['type' => 'submit', 'class' => 'btn btn-sm btn-success']);
        echo html_writer::end_tag('div');

        echo html_writer::end_tag('form');
        echo html_writer::end_tag('div'); // card-body
        echo html_writer::end_tag('div'); // card
    }
}

echo $OUTPUT->footer();