<?php
defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'YouTube Watch';
$string['modulename'] = 'YouTube Watch';
$string['modulenameplural'] = 'YouTube Watches';
$string['pluginadministration'] = 'YouTube Watch Administration';
$string['modulename_help'] = 'Use the YouTube Watch module to embed a video that strictly tracks how long a student watches it. The video has no navigation controls, preventing skipping ahead.';

// Form elements
$string['youtubeurl'] = 'YouTube URL or Video ID';
$string['youtubeurl_help'] = 'Paste the full YouTube URL (e.g., https://www.youtube.com/watch?v=XXXXXX) or just the video ID.';
$string['requiredtime'] = 'Required Watch Time (Seconds)';
$string['requiredtime_help'] = 'The exact number of unique seconds the student must watch the video to trigger completion.';

// Admin Reports
$string['reports'] = 'Watch Attempts Report';
$string['viewreports'] = 'View attempts report';
$string['attemptnum'] = 'Attempt #';
$string['timecreated'] = 'Started At';
$string['timemodified'] = 'Ended At';
$string['timespent'] = 'Time Watched (This Session)';
$string['timeleft'] = 'Time Remaining';
$string['totalwatched'] = 'Total Unique Time';
$string['status'] = 'Completion Status';
$string['completed'] = 'Completed';
$string['incomplete'] = 'Incomplete';

// Completion
$string['completionwatchtime'] = 'Student must watch the video for the required time';

$string['maxattempts'] = 'Maximum Attempts';
$string['maxattempts_help'] = 'The maximum number of times a student can open this activity. Enter 0 for unlimited. Once reached, they are locked out.';
$string['lockedout'] = 'You have reached the maximum number of attempts. This activity is now locked.';
$string['filterusers'] = 'Filter by User';
$string['completionwatchtime'] = 'Student must watch for the required time';

$string['attemptstatus'] = 'Attempt {$a->current} of {$a->max}';
$string['attemptstatusunlimited'] = 'Attempt {$a} (Unlimited)';
$string['timeremaining'] = 'Time remaining:';

$string['failed'] = 'Failed (Locked Out)';

$string['mediatype'] = 'Video Source';
$string['mediatype_youtube'] = 'YouTube Video';
$string['mediatype_local'] = 'Local Video File (MP4)';
$string['localvideo'] = 'Upload Video File';
$string['requiredtime_help'] = 'Enter the exact seconds required. If you enter 0, the timer will automatically read the file and sync to the full length of the video.';

$string['grantattempt'] = 'Grant +1 Attempt';
$string['attemptstatus_extra'] = 'Attempt {$a->current} of {$a->base} (+{$a->extra} Extra)';

$string['ytwatch:addinstance'] = 'Add a new YouTube Watch activity';
$string['ytwatch:manage'] = 'Manage YouTube Watch attempts and reports';