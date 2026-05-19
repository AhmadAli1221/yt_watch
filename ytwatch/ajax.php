<?php
define('AJAX_SCRIPT', true);
require_once('../../config.php');
require_once($CFG->libdir . '/completionlib.php');

header('Content-Type: application/json; charset=utf-8');

try {
    $cmid            = required_param('cmid', PARAM_INT);
    $position        = required_param('position', PARAM_INT);
    $timespent       = required_param('timespent', PARAM_INT);
    $attemptid       = optional_param('attemptid', 0, PARAM_INT);
    $dynamicduration = optional_param('duration', 0, PARAM_INT);
    $is_ended        = optional_param('ended', 0, PARAM_INT);
    // NEW: JS sends this flag when the player just initialized a fresh attempt (isNewAttempt=1)
    // so we know NOT to restore lastposition from a previous session as the resume point.
    $is_new_attempt  = optional_param('is_new_attempt', 0, PARAM_INT);

    if ($timespent > 15) {
        $timespent = 15;
    }

    $cm      = get_coursemodule_from_id('ytwatch', $cmid, 0, false, MUST_EXIST);
    $course  = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
    $ytwatch = $DB->get_record('ytwatch', ['id' => $cm->instance], '*', MUST_EXIST);

    require_login($course, false, $cm, false, true);
    require_sesskey();

    $now           = time();
    $just_completed = false;

    $targettime = ($ytwatch->requiredtime > 0) ? $ytwatch->requiredtime : $dynamicduration;

    $progress = $DB->get_record('ytwatch_progress', ['ytwatchid' => $ytwatch->id, 'userid' => $USER->id]);

    if (!$progress) {
        $progress                = new stdClass();
        $progress->ytwatchid     = $ytwatch->id;
        $progress->userid        = $USER->id;
        $progress->lastposition  = $position;
        $progress->totalwatched  = $timespent;
        $progress->iscompleted   = 0;
        $progress->extraattempts = 0;

        if ($is_ended && $targettime > 0 && ($targettime - $progress->totalwatched) <= 3) {
            $progress->totalwatched = $targettime;
        }

        if ($targettime > 0 && $progress->totalwatched >= $targettime) {
            $progress->iscompleted = 1;
            $just_completed        = true;
        }

        $progress->timemodified = $now;
        $progress->id           = $DB->insert_record('ytwatch_progress', $progress);
    } else {
        // THE FIX: "Initialization Zero" Shield
        // Only update the resume point if:
        //   - position is meaningfully > 0, OR
        //   - the user actually earned time at position 0 (timespent > 0)
        //   - AND this is NOT flagged as a brand-new attempt start
        //     (new attempt should always start at 0, overwrite any stale lastposition)
        if ($is_new_attempt) {
            // User just started a fresh attempt – reset resume to start
            $progress->lastposition = 0;
        } elseif ($position > 0 || $timespent > 0) {
            $progress->lastposition = $position;
        }

        $progress->totalwatched += $timespent;

        if ($is_ended && $targettime > 0 && ($targettime - $progress->totalwatched) <= 3) {
            $progress->totalwatched = $targettime;
        }

        if ($targettime > 0 && $progress->totalwatched >= $targettime && $progress->iscompleted == 0) {
            $progress->iscompleted = 1;
            $just_completed        = true;
        }

        $progress->timemodified = $now;
        $DB->update_record('ytwatch_progress', $progress);
    }

    $is_now_completed = ($progress->iscompleted == 1 || $just_completed);

    if ($just_completed) {
        $completion = new completion_info($course);
        if ($completion->is_enabled($cm)) {
            $completion->update_state($cm, COMPLETION_COMPLETE, $USER->id);
        }
    }

    $maxattempts    = property_exists($ytwatch, 'maxattempts') ? $ytwatch->maxattempts : 0;
    $extraattempts  = isset($progress->extraattempts) ? $progress->extraattempts : 0;
    $effectivemax   = ($maxattempts > 0) ? $maxattempts + $extraattempts : 0;

    $current_count = $DB->count_records('ytwatch_attempts', ['ytwatchid' => $ytwatch->id, 'userid' => $USER->id]);
    $attemptnum    = $current_count;

    if (!$is_now_completed || $just_completed) {
        if (empty($attemptid)) {
            $attemptnum = $current_count + 1;

            if ($effectivemax > 0 && $attemptnum > $effectivemax && !$is_now_completed) {
                echo json_encode(['status' => 'lockedout']);
                die();
            }

            $attempt               = new stdClass();
            $attempt->ytwatchid    = $ytwatch->id;
            $attempt->userid       = $USER->id;
            $attempt->attemptnum   = $attemptnum;
            $attempt->timecreated  = $now;
            $attempt->timemodified = $now;
            $attempt->timespent    = $timespent;
            $attempt->timeleft     = max(0, $targettime - $progress->totalwatched);
            $attemptid             = $DB->insert_record('ytwatch_attempts', $attempt);
        } else {
            $attempt = $DB->get_record('ytwatch_attempts', ['id' => $attemptid]);
            if ($attempt) {
                $attemptnum             = $attempt->attemptnum;
                $attempt->timemodified  = $now;
                $attempt->timespent    += $timespent;
                $attempt->timeleft      = max(0, $targettime - $progress->totalwatched);
                $DB->update_record('ytwatch_attempts', $attempt);
            }
        }
    }

    $displaynum = ($effectivemax > 0 && $attemptnum > $effectivemax) ? $effectivemax : $attemptnum;
    if ($effectivemax > 0) {
        $a          = new stdClass();
        $a->current = $displaynum;
        $a->base    = $maxattempts;
        $a->extra   = $extraattempts;
        if ($extraattempts > 0) {
            $attempttext = get_string('attemptstatus_extra', 'mod_ytwatch', $a);
        } else {
            $a->max      = $maxattempts;
            $attempttext = get_string('attemptstatus', 'mod_ytwatch', $a);
        }
    } else {
        $attempttext = get_string('attemptstatusunlimited', 'mod_ytwatch', $displaynum);
    }

    echo json_encode([
        'status'       => 'success',
        'attemptid'    => $attemptid,
        'totalwatched' => $progress->totalwatched,
        'attempttext'  => $attempttext,
        'iscompleted'  => $progress->iscompleted,
    ]);
    die();

} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    die();
}