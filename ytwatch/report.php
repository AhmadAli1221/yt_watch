<?php
require('../../config.php');
require_once(__DIR__ . '/lib.php');
require_once($CFG->libdir . '/tablelib.php');

$id = required_param('id', PARAM_INT);
$download = optional_param('download', '', PARAM_ALPHA);
$action = optional_param('action', '', PARAM_ALPHA);
$grantuserid = optional_param('grantuserid', 0, PARAM_INT);

$cm = get_coursemodule_from_id('ytwatch', $id, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$ytwatch = $DB->get_record('ytwatch', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/ytwatch:manage', $context);

$url = new moodle_url('/mod/ytwatch/report.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(format_string($ytwatch->name) . ' Reports');
$PAGE->set_heading(format_string($course->fullname));

// --- HANDLE GRANT ATTEMPT ---
if ($action === 'grant' && $grantuserid && confirm_sesskey()) {
    $progress = $DB->get_record('ytwatch_progress', ['ytwatchid' => $ytwatch->id, 'userid' => $grantuserid]);
    if ($progress) {
        $progress->extraattempts += 1;
        $DB->update_record('ytwatch_progress', $progress);
        redirect($url, 'Granted 1 additional attempt to the user.', null, \core\output\notification::NOTIFY_SUCCESS);
    }
}
// ----------------------------

$sql = "SELECT a.*, u.firstname, u.lastname, u.email 
          FROM {ytwatch_attempts} a
          JOIN {user} u ON a.userid = u.id
         WHERE a.ytwatchid = :ytwatchid
      ORDER BY u.lastname, u.firstname, a.attemptnum ASC";

$attempts = $DB->get_records_sql($sql, ['ytwatchid' => $ytwatch->id]);
$maxattempts = property_exists($ytwatch, 'maxattempts') ? $ytwatch->maxattempts : 0;

$userattemptcounts = [];
foreach ($attempts as $attempt) {
    if (!isset($userattemptcounts[$attempt->userid])) {
        $userattemptcounts[$attempt->userid] = 0;
    }
    $userattemptcounts[$attempt->userid]++;
}

// Fetch all progress records to map extra attempts to users
$progressrecords = $DB->get_records('ytwatch_progress', ['ytwatchid' => $ytwatch->id], '', 'userid, extraattempts');

$csvdata = [];
$htmldata = [];
$currentuserid = 0;
$columns = ['User', 'Attempt #', 'Started At', 'Ended At', 'Time Spent (s)', 'Remaining (s)', 'Status', 'Actions'];

foreach ($attempts as $attempt) {
    $userattempts = $userattemptcounts[$attempt->userid];
    $extraattempts = isset($progressrecords[$attempt->userid]) ? $progressrecords[$attempt->userid]->extraattempts : 0;
    $effectivemax = ($maxattempts > 0) ? $maxattempts + $extraattempts : 0;
    
    $iscompleted = ($attempt->timeleft <= 0);
    $is_last_attempt = ($attempt->attemptnum == $userattempts);
    $islockedout = ($effectivemax > 0 && $userattempts >= $effectivemax && !$iscompleted && $is_last_attempt);

    if ($iscompleted) {
        $rawstatus = get_string('completed', 'mod_ytwatch');
        $badgestatus = '<span class="badge badge-success bg-success text-white" style="font-size:0.9rem;">' . $rawstatus . '</span>';
    } elseif ($islockedout) {
        $rawstatus = get_string('failed', 'mod_ytwatch');
        $badgestatus = '<span class="badge badge-danger bg-danger text-white" style="font-size:0.9rem;">' . $rawstatus . '</span>';
    } else {
        $rawstatus = get_string('incomplete', 'mod_ytwatch');
        $badgestatus = '<span class="badge badge-warning bg-warning text-dark" style="font-size:0.9rem;">' . $rawstatus . '</span>';
    }

    $fullname = fullname($attempt);
    if ($attempt->userid == $currentuserid) {
        $displayname = ''; 
        $actionlink = ''; 
    } else {
        $currentuserid = $attempt->userid;
        $displayname = '<strong>' . $fullname . '</strong>';
        
        $actionlink = '';
        if ($effectivemax > 0) {
            $granturl = new moodle_url('/mod/ytwatch/report.php', ['id' => $cm->id, 'action' => 'grant', 'grantuserid' => $attempt->userid, 'sesskey' => sesskey()]);
            $actionlink = '<a href="'.$granturl.'" class="btn btn-sm btn-outline-success">+1 Attempt</a>';
            if ($extraattempts > 0) {
                $displayname .= '<br><span class="badge badge-info bg-info text-dark" style="font-size:0.75rem;">+' . $extraattempts . ' Extra Attempts Granted</span>';
            }
        }
    }

    $csvdata[] = [
        $fullname, 
        $attempt->attemptnum,
        userdate($attempt->timecreated),
        userdate($attempt->timemodified),
        $attempt->timespent,
        $attempt->timeleft,
        $rawstatus,
        ''
    ];

    $htmldata[] = [
        $displayname,
        $attempt->attemptnum,
        userdate($attempt->timecreated),
        userdate($attempt->timemodified),
        $attempt->timespent,
        $attempt->timeleft,
        $badgestatus,
        $actionlink
    ];
}

if ($download) {
    $filename = clean_filename($course->shortname . '_' . $ytwatch->name . '_attempts');
    \core\dataformat::download_data($filename, $download, $columns, $csvdata);
    die;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(format_string($ytwatch->name) . ' Reports');
echo $OUTPUT->download_dataformat_selector(get_string('downloadas', 'table'), $url->out_omit_querystring(), 'download', $url->params());

$table = new html_table();
$table->head = $columns;
$table->data = $htmldata; 
echo html_writer::table($table);

echo $OUTPUT->footer();