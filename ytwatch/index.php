<?php
require('../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT); // Course ID

$course = $DB->get_record('course', ['id' => $id], '*', MUST_EXIST);
require_course_login($course);
$PAGE->set_pagelayout('incourse');

$PAGE->set_url('/mod/ytwatch/index.php', ['id' => $id]);
$PAGE->set_title($course->fullname);
$PAGE->set_heading($course->fullname);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('modulenameplural', 'mod_ytwatch'));

// Get all instances of this module in the course
if (!$ytwatches = get_all_instances_in_course('ytwatch', $course)) {
    notice(get_string('thereareno', 'moodle', get_string('modulenameplural', 'mod_ytwatch')), new moodle_url('/course/view.php', ['id' => $course->id]));
}

$table = new html_table();
$table->attributes['class'] = 'generaltable mod_index';
$table->head  = [get_string('name')];
$table->align = ['left'];

foreach ($ytwatches as $ytwatch) {
    $url = new moodle_url('/mod/ytwatch/view.php', ['id' => $ytwatch->coursemodule]);
    $link = html_writer::link($url, $ytwatch->name);
    $table->data[] = [$link];
}

echo html_writer::table($table);
echo $OUTPUT->footer();