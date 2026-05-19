<?php
require('../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT);

$cm = get_coursemodule_from_id('ytwatch', $id, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$ytwatch = $DB->get_record('ytwatch', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);

$PAGE->set_url('/mod/ytwatch/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($ytwatch->name));
$PAGE->set_heading(format_string($course->fullname));

$isyoutube = (!isset($ytwatch->mediatype) || $ytwatch->mediatype === 'youtube');
$islocal = !$isyoutube;
$videoid = '';
$videourl = '';

if ($isyoutube) {
    preg_match('%(?:youtube(?:-nocookie)?\.com/(?:[^/]+/.+/|(?:v|e(?:mbed)?)/|.*[?&]v=)|youtu\.be/)([^"&?/\s]{11})%i', $ytwatch->youtubeurl, $match);
    $videoid = isset($match[1]) ? $match[1] : '';
} else {
    $fs = get_file_storage();
    $files = $fs->get_area_files($context->id, 'mod_ytwatch', 'localvideo', 0, 'sortorder', false);
    foreach ($files as $file) {
        if (!$file->is_directory()) {
            $videourl = moodle_url::make_pluginfile_url($file->get_contextid(), $file->get_component(), $file->get_filearea(), $file->get_itemid(), $file->get_filepath(), $file->get_filename())->out();
            break;
        }
    }
}

$progress = $DB->get_record('ytwatch_progress', ['ytwatchid' => $ytwatch->id, 'userid' => $USER->id]);
$startat = $progress ? $progress->lastposition : 0;
$iscompleted = $progress ? $progress->iscompleted : 0;
$extraattempts = $progress && isset($progress->extraattempts) ? $progress->extraattempts : 0;

$attemptcount = $DB->count_records('ytwatch_attempts', ['ytwatchid' => $ytwatch->id, 'userid' => $USER->id]);
$maxattempts = property_exists($ytwatch, 'maxattempts') ? $ytwatch->maxattempts : 0;
$effectivemax = ($maxattempts > 0) ? $maxattempts + $extraattempts : 0;

$totalwatched = $progress ? $progress->totalwatched : 0;
$timeleft = ($ytwatch->requiredtime > 0) ? max(0, $ytwatch->requiredtime - $totalwatched) : '--';
$progresspercent = ($ytwatch->requiredtime > 0) ? min(100, round(($totalwatched / $ytwatch->requiredtime) * 100)) : 0;

$currentattempt = $attemptcount + 1;
if ($effectivemax > 0 && $currentattempt > $effectivemax) {
    $currentattempt = $effectivemax;
}

if ($effectivemax > 0) {
    $a = new stdClass();
    $a->current = $currentattempt;
    $a->base = $maxattempts;
    $a->extra = $extraattempts;
    if ($extraattempts > 0) {
        $attempttext = get_string('attemptstatus_extra', 'mod_ytwatch', $a);
    } else {
        $a->max = $maxattempts;
        $attempttext = get_string('attemptstatus', 'mod_ytwatch', $a);
    }
} else {
    $attempttext = get_string('attemptstatusunlimited', 'mod_ytwatch', $currentattempt);
}

$PAGE->requires->js_call_amd('mod_ytwatch/player', 'init');

echo $OUTPUT->header();

if (!empty($ytwatch->intro)) {
    echo $OUTPUT->box(format_module_intro('ytwatch', $ytwatch, $cm->id), 'generalbox', 'intro');
}

if ($effectivemax > 0 && $attemptcount >= $effectivemax && !$iscompleted) {
    echo $OUTPUT->notification(get_string('lockedout', 'mod_ytwatch'), 'error');
} else {
    echo $OUTPUT->render_from_template('mod_ytwatch/player', [
        'cmid' => $cm->id,
        'isyoutube' => $isyoutube,
        'islocal' => $islocal,
        'videoid' => $videoid,
        'videourl' => $videourl,
        'startat' => $startat,
        'requiredtime' => $ytwatch->requiredtime,
        'totalwatched' => $totalwatched,
        'timeleft' => $timeleft,
        'progresspercent' => $progresspercent,
        'attempttext' => $attempttext,
        'iscompleted' => $iscompleted,
        'maxattempts' => $effectivemax,
        'currentattempt' => $currentattempt
    ]);
}

echo $OUTPUT->footer();