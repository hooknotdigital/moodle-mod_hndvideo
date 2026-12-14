<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Language strings for mod_hndvideo.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['active_minutes'] = 'Time spent watching: {$a} min';
$string['active_minutes_lessthan1'] = 'Time spent watching: less than 1 min';
$string['activity_completed'] = 'Activity completed.';
$string['caption_error_nocues'] = 'No captions found in {$a}. Check it is a WebVTT file.';
$string['caption_error_toomany'] = '{$a} has more than 5000 captions.';
$string['captionfiles'] = 'Captions';
$string['captionfiles_help'] = 'WebVTT (.vtt) files, up to 10. Most caption tools can save this format, and YouTube offers it when you download captions. End the file name with a language code to label it, for example safety.en.vtt or safety.hi.vtt. Uploads and video links show them as captions in the player; for YouTube and Vimeo they are used for the transcript, and the video service\'s own captions stay available in its player.';
$string['captionsdefault'] = 'Turn captions on when the video starts';
$string['captionsdefault_help'] = 'Captions in the learner\'s language, or else the first file, are switched on at the start. Learners can still turn them off in the player.';
$string['chapter_error_afterend'] = 'Line {$a->line}: {$a->time} is after the end of the video ({$a->end}).';
$string['chapter_error_format'] = 'Line {$a}: start with a time such as 1:30, then the title.';
$string['chapter_error_order'] = 'Line {$a}: each chapter must start after the one before it.';
$string['chapter_error_titlelength'] = 'Line {$a}: keep the title to 100 characters or fewer.';
$string['chapter_error_toomany'] = 'Use 50 chapters or fewer.';
$string['chapter_watched'] = 'watched';
$string['chapters'] = 'Chapters';
$string['chapters_help'] = 'One chapter per line: the start time, a space, then the title. For example:<br>0:00 Introduction<br>1:30 Safety gear<br>12:05 Questions<br>Times are minutes and seconds, or hours, minutes and seconds (1:02:30). Leave empty for no chapters.';
$string['chaptersandcaptions'] = 'Chapters and captions';
$string['completiondetail:minutes'] = 'Spend at least {$a} min watching';
$string['completiondetail:percent'] = 'Watch at least {$a}% of the video';
$string['completionminutes'] = 'Spent at least';
$string['completionminutes_help'] = 'Counts the time the video was really playing at an allowed speed. Watching a part again counts. Time while the page was hidden, paused or played too fast does not count.';
$string['completionminutes_invalid'] = 'Enter a whole number of minutes from 1 to 600.';
$string['completionminutes_unit'] = 'minutes';
$string['completionminuteslabel'] = 'Spent at least this many minutes watching';
$string['completionpercent'] = 'Watched at least';
$string['completionpercent_help'] = 'Learners must watch at least this percentage of the video to complete this activity.';
$string['completionpercent_invalid'] = 'Please enter a whole number from 1 to 100.';
$string['completionpercent_noduration'] = 'The length of this video could not be read, so percentage-based completion cannot be enabled.';
$string['completionpercentlabel'] = 'Watched at least this percentage of the video';
$string['coursepage_both'] = '{$a->length} video · Watched {$a->percent}%';
$string['coursepage_length'] = '{$a} video';
$string['coursepage_watched'] = 'Watched {$a}%';
$string['error_cannotresetuser'] = 'You cannot reset progress for this user.';
$string['eventcoursemoduleinstancelistviewed'] = 'Course module instance list viewed';
$string['eventcoursemoduleviewed'] = 'Course module viewed';
$string['eventprogressreset'] = 'Progress reset';
$string['eventreportviewed'] = 'Report viewed';
$string['exit_fullscreen'] = 'Exit full screen';
$string['fullscreen'] = 'Full screen';
$string['guest_notice'] = 'Log in to have your watching recorded.';
$string['hidden_not_counted'] = 'The part that played while this page was hidden did not count.';
$string['hndvideo:addinstance'] = 'Add a new Video Progress activity';
$string['hndvideo:nowatermark'] = 'Watch without the watermark';
$string['hndvideo:resetprogress'] = 'Reset a learner\'s progress in Video Progress';
$string['hndvideo:view'] = 'View Video Progress';
$string['hndvideo:viewreport'] = 'View the Video Progress report';
$string['length'] = 'Length of the video';
$string['length_corrected'] = 'The length of this video was corrected to {$a}.';
$string['length_found'] = 'Length found: {$a}.';
$string['length_help'] = 'Filled in for you from the video when you enter the link. If it stays empty, type the length as minutes and seconds, for example 12:30, or hours, minutes and seconds, for example 1:05:00.';
$string['length_invalid'] = 'Enter the length as minutes and seconds, for example 12:30.';
$string['length_not_found'] = 'The length could not be found. Type it in.';
$string['length_saved'] = 'The length of this video was saved as {$a}, so watching is now tracked.';
$string['length_unavailable'] = 'This video cannot play on other websites, so learners will not be able to watch it here. Its owner may have turned off embedding, or it may be private or deleted. If it is your video, open it in YouTube Studio, select Show more, tick Allow embedding and save.';
$string['maxspeed'] = 'Highest speed that still counts';
$string['maxspeed_help'] = 'Watching played faster than this speed does not count towards progress.';
$string['modulename'] = 'Video Progress';
$string['modulename_help'] = 'The Video Progress module lets teachers upload an MP4 or WebM video and track watched parts, optionally stopping learners from skipping ahead and setting a watched percentage for completion.';
$string['modulename_link'] = 'mod/hndvideo/view';
$string['modulenameplural'] = 'Video Progress activities';
$string['needed_minutes'] = 'Needed to complete: {$a} min';
$string['needed_to_complete'] = 'Needed to complete: {$a}%';
$string['next_unwatched'] = 'Go to the next part you have not watched';
$string['no_video_file'] = 'No video file has been uploaded for this activity.';
$string['noskip'] = 'Stop skipping ahead to parts not watched yet';
$string['noskip_help'] = 'When enabled, learners can only skip to parts of the video they have already watched.';
$string['paused_hidden'] = 'The video paused because you left the page.';
$string['pausehidden'] = 'Pause the video when the learner leaves the page';
$string['pausehidden_help'] = 'The video pauses when the learner switches to another tab or minimises the window. Time while the page is hidden never counts, whatever this setting is.';
$string['percent_symbol'] = '%';
$string['played_by_vimeo'] = 'This video plays from Vimeo.';
$string['played_by_youtube'] = 'This video plays from YouTube.';
$string['pluginadministration'] = 'Video Progress administration';
$string['pluginname'] = 'Video Progress';
$string['policy_google_privacy'] = 'Google Privacy Policy';
$string['policy_vimeo_privacy'] = 'Vimeo Privacy Policy';
$string['policy_youtube_terms'] = 'YouTube Terms of Service';
$string['privacy:metadata:hndvideo_progress'] = 'Stores each learner\'s video watching progress, including watched time ranges and last playback position. When the video watermark is enabled, the viewer\'s name or username may be shown over the video to that viewer only; nothing for the watermark is stored.';
$string['privacy:metadata:hndvideo_progress:activems'] = 'Total active watching time in milliseconds.';
$string['privacy:metadata:hndvideo_progress:frontierms'] = 'Furthest continuous position watched from the start in milliseconds.';
$string['privacy:metadata:hndvideo_progress:lastbatchno'] = 'Sequence number of the last processed progress report batch.';
$string['privacy:metadata:hndvideo_progress:lastpagetoken'] = 'Token identifying the page of the last progress report.';
$string['privacy:metadata:hndvideo_progress:lastpositionms'] = 'Last playback position in milliseconds.';
$string['privacy:metadata:hndvideo_progress:percent'] = 'Percentage of the video watched.';
$string['privacy:metadata:hndvideo_progress:playcounts'] = 'How many times each hundredth of the video was played.';
$string['privacy:metadata:hndvideo_progress:ranges'] = 'JSON list of watched start and end positions in milliseconds.';
$string['privacy:metadata:hndvideo_progress:timecreated'] = 'Time when the progress record was created.';
$string['privacy:metadata:hndvideo_progress:timelastreport'] = 'Time of the last progress report.';
$string['privacy:metadata:hndvideo_progress:timemodified'] = 'Time when the progress record was last updated.';
$string['privacy:metadata:hndvideo_progress:userid'] = 'The ID of the user whose progress is recorded.';
$string['privacy:metadata:hndvideo_progress:watchedms'] = 'Total unique milliseconds watched.';
$string['privacy:metadata:vimeo'] = 'When an activity plays a video from Vimeo, the learner\'s browser loads it from Vimeo with Do Not Track on. Vimeo receives what any embedded video receives. Moodle sends Vimeo no user data.';
$string['privacy:metadata:vimeo:ipaddress'] = 'The IP address and browser details of the learner\'s device.';
$string['privacy:metadata:vimeo:videoid'] = 'The video being played.';
$string['privacy:metadata:youtube'] = 'When an activity plays a video from YouTube, the learner\'s browser loads it from youtube-nocookie.com. YouTube receives what any embedded video receives. Moodle sends YouTube no user data.';
$string['privacy:metadata:youtube:ipaddress'] = 'The IP address and browser details of the learner\'s device.';
$string['privacy:metadata:youtube:videoid'] = 'The video being played.';
$string['progress_aria_all_watched'] = 'Watched {$a}%. All parts watched.';
$string['progress_aria_part_remaining'] = 'Watched {$a->percent}%. 1 part not watched yet.';
$string['progress_aria_parts_remaining'] = 'Watched {$a->percent}%. {$a->gaps} parts not watched yet.';
$string['progress_deleted'] = 'All video watching progress deleted';
$string['refused_clock'] = 'This part did not count because it was recorded faster than it could have been watched. Keep the video playing normally.';
$string['refused_invalid'] = 'This part could not be recorded.';
$string['refused_skip'] = 'This part did not count because skipping ahead is not allowed.';
$string['refused_speed'] = 'This part did not count because it played at {$a->rate}x. Allowed: up to {$a->maxspeed}x.';
$string['refused_untracked'] = 'Watching is not tracked because the video length could not be read.';
$string['report'] = 'Report';
$string['report_chapter_col_chapter'] = 'Chapter';
$string['report_chapter_col_watchedinfull'] = 'Watched in full';
$string['report_chapter_watched_many'] = '{$a->count} of {$a->started} learners';
$string['report_chapter_watched_one'] = '{$a->count} of {$a->started} learner';
$string['report_chapters_heading'] = 'By chapter';
$string['report_col_lastactive'] = 'Last active';
$string['report_col_learner'] = 'Learner';
$string['report_col_status'] = 'Status';
$string['report_col_stoppedat'] = 'Stopped at';
$string['report_col_timewatched'] = 'Time watched';
$string['report_col_watched'] = 'Watched';
$string['report_filter_all'] = 'All learners';
$string['report_filter_apply'] = 'Apply';
$string['report_filter_finished'] = 'Finished';
$string['report_filter_inprogress'] = 'In progress';
$string['report_filter_notfinished'] = 'Not finished';
$string['report_filter_notstarted'] = 'Not started';
$string['report_heatmap_dropoff'] = 'Most learners who have not finished stopped between {$a->start} and {$a->end} ({$a->count} of {$a->inprogress}).';
$string['report_heatmap_heading'] = 'Where learners watch';
$string['report_heatmap_hotspot'] = '{$a->start} to {$a->end} was watched more than once by up to {$a->peak} of {$a->started} learners.';
$string['report_heatmap_noduration'] = 'The video length is not known yet, so there is no timeline to show.';
$string['report_heatmap_nohotspots'] = 'No part has been watched more than once by many learners yet.';
$string['report_heatmap_notenough'] = 'This appears once {$a} learners have started the video.';
$string['report_heatmap_scope'] = 'Based on every learner in the selected group who has started the video.';
$string['report_heatmap_series_reach'] = 'Learners who watched this part';
$string['report_heatmap_series_rewatch'] = 'Learners who watched it more than once';
$string['report_message_learners'] = 'Message these learners ({$a})';
$string['report_message_notfinished'] = 'Message learners who have not finished ({$a})';
$string['report_nogroup'] = 'You are not in a group, so there are no learners to show.';
$string['report_nolearners_course'] = 'No learners are enrolled in this course yet.';
$string['report_nolearners_group'] = 'There are no learners in this group.';
$string['report_nomatch'] = 'No learners match these filters.';
$string['report_reset_confirm'] = 'Reset the progress of {$a->fullname} in {$a->activityname}? Their watched parts, time watched and last position are deleted, and the activity is marked not complete for them if its completion depends on watching. This cannot be undone.';
$string['report_reset_success'] = 'The progress of {$a} was reset.';
$string['report_search_label'] = 'Search by name';
$string['report_status_finished'] = 'Finished';
$string['report_status_inprogress'] = 'In progress';
$string['report_status_notstarted'] = 'Not started';
$string['report_summary_average'] = 'Average watched: {$a}%.';
$string['report_summary_breakdown'] = '{$a->inprogress} and {$a->notstarted}.';
$string['report_summary_breakdown_one'] = '{$a}.';
$string['report_summary_finished_many'] = '{$a->finished} of {$a->total} learners have finished.';
$string['report_summary_finished_one'] = '{$a->finished} of {$a->total} learner has finished.';
$string['report_summary_inprogress_many'] = '{$a} are in progress';
$string['report_summary_inprogress_one'] = '{$a} is in progress';
$string['report_summary_notstarted_many'] = '{$a} have not started';
$string['report_summary_notstarted_one'] = '{$a} has not started';
$string['report_time_lessthan1min'] = 'Less than 1 min';
$string['report_time_minutes'] = '{$a} min';
$string['reset_progress'] = 'Delete all video watching progress';
$string['resume'] = 'Start where the learner stopped last time';
$string['resume_help'] = 'When enabled, playback resumes from the learner\'s last stopped position.';
$string['resuming_at'] = 'Starting where you stopped, at {$a}.';
$string['search:activity'] = 'Video Progress';
$string['skip_blocked'] = 'You can skip ahead only to parts you have watched.';
$string['sourcelink'] = 'Video link';
$string['sourcelink_help'] = 'Paste the full link to a video on YouTube or Vimeo, or a direct https link to an MP4 or WebM file.';
$string['sourcelink_invalid_url'] = 'Enter a full https link that ends in .mp4 or .webm.';
$string['sourcelink_invalid_vimeo'] = 'Enter a full link to a video on Vimeo.';
$string['sourcelink_invalid_youtube'] = 'Enter a full link to a video on YouTube.';
$string['sourcetype'] = 'Video source';
$string['sourcetype_help'] = 'Upload a video file: upload an MP4 or WebM file from your computer. YouTube: paste a link to a YouTube video. Vimeo: paste a link to a Vimeo video. Link to an MP4 or WebM file: paste a direct https link to an MP4 or WebM video file.';
$string['sourcetype_upload'] = 'Upload a video file';
$string['sourcetype_url'] = 'Link to an MP4 or WebM file';
$string['sourcetype_vimeo'] = 'Vimeo';
$string['sourcetype_youtube'] = 'YouTube';
$string['speed100'] = '1x';
$string['speed125'] = '1.25x';
$string['speed150'] = '1.5x';
$string['speed200'] = '2x';
$string['speed_warning'] = 'Parts played faster than {$a}x do not count.';
$string['start_from_beginning'] = 'Start from the beginning';
$string['transcript'] = 'Transcript';
$string['transcript_download'] = 'Download transcript (.txt)';
$string['transcript_found_many'] = '{$a} lines found';
$string['transcript_found_none'] = 'No lines found';
$string['transcript_found_one'] = '1 line found';
$string['transcript_language'] = 'Transcript language';
$string['transcript_search'] = 'Search the transcript';
$string['unknown_duration_notice'] = 'The length of this video is not known yet, so watching cannot be tracked. Play it here for a moment, or enter the length in the settings.';
$string['unreadable_duration_notice'] = 'The length of this video could not be read, so watching cannot be tracked. Save it as MP4 (H.264) or WebM and upload it again.';
$string['video_load_error'] = 'The video could not be loaded. Check your connection and reload the page.';
$string['video_unavailable'] = 'This video cannot play here. Its owner may have turned off playing it on other websites, or it may be private or deleted. Please tell your teacher.';
$string['video_unavailable_manage'] = 'This video cannot play here. Its owner may have turned off playing it on other websites, or it may be private or deleted. If it is your video, open it in YouTube Studio, select Show more, tick Allow embedding and save.';
$string['videofile'] = 'Video file';
$string['videofile_help'] = 'Upload an MP4 (.mp4) or WebM (.webm) video file.';
$string['videofile_invalidtype'] = 'Only MP4 (.mp4) and WebM (.webm) video files are supported.';
$string['videofile_required'] = 'Please upload a video file.';
$string['viewreport'] = 'View report';
$string['watched_percent'] = 'Watched {$a}%';
$string['watermark'] = 'Show a watermark over videos';
$string['watermark_asuser'] = '{$a->real} (as {$a->user})';
$string['watermark_desc'] = 'Shows a mark over every video saying whose account is watching, to discourage screen recording.';
$string['watermark_heading'] = 'Watermark';
$string['watermarkcustom'] = 'Custom text';
$string['watermarkcustom_desc'] = 'Text shown when Custom text is chosen. Available placeholders: {fullname}, {username} and {sitename}, for example {sitename} · {fullname}.';
$string['watermarkimage'] = 'Watermark image';
$string['watermarkimage_desc'] = 'When an image is uploaded it is shown instead of the text; a logo with a transparent background works best.';
$string['watermarkopacity'] = 'Strength';
$string['watermarkopacity_desc'] = 'Opacity of the watermark shown over the video.';
$string['watermarkopacity_option'] = '{$a}%';
$string['watermarkposition'] = 'Position';
$string['watermarkposition_bottomleft'] = 'Bottom left';
$string['watermarkposition_bottomright'] = 'Bottom right';
$string['watermarkposition_centre'] = 'Centre';
$string['watermarkposition_desc'] = 'Where the watermark appears over the video.';
$string['watermarkposition_moving'] = 'Moves to a new place every 20 seconds';
$string['watermarkposition_topleft'] = 'Top left';
$string['watermarkposition_topright'] = 'Top right';
$string['watermarksize'] = 'Size';
$string['watermarksize_desc'] = 'Size of the watermark relative to the video picture.';
$string['watermarksize_large'] = 'Large';
$string['watermarksize_medium'] = 'Medium';
$string['watermarksize_small'] = 'Small';
$string['watermarktext'] = 'Watermark text, when no image is uploaded';
$string['watermarktext_custom'] = 'Custom text';
$string['watermarktext_desc'] = 'Text shown over the video when no watermark image is uploaded.';
$string['watermarktext_fullname'] = 'The viewer\'s full name';
$string['watermarktext_sitename'] = 'The site name';
$string['watermarktext_username'] = 'The viewer\'s username';
