# Video Progress (mod_hndvideo)

A Moodle activity module for uploaded MP4 and WebM videos, YouTube videos, Vimeo videos, and direct
MP4 or WebM links with server-validated watching progress, anti-skip enforcement, playback speed
limits, resume from the last position (or, where skipping ahead is not allowed, from the furthest
point that counted if that is earlier), and completion by share watched or time spent watching.

## Video sources and privacy

* **Upload a video file**: `.mp4` and `.webm` files uploaded to Moodle and served with HTTP
  byte-range seeking support. The video length is read on the server in pure PHP (`moov`/`mvhd`
  for MP4 and EBML `Segment`/`Info` for WebM) without external tools. The largest file a teacher can
  upload is set by the site and the course, not by this plugin. Other formats, such as `.mov` from
  an iPhone, need to be saved as MP4 first.
* **YouTube**: embeds videos from `youtube-nocookie.com` using the YouTube IFrame Player API.
  Public and unlisted videos both work, as long as the owner allows embedding (in YouTube
  Studio: the video's Details, Show more, Allow embedding). If a video cannot play on other
  websites, the settings form says so when the link is entered, and the activity page says so
  above the player.
* **Vimeo**: embeds videos from `player.vimeo.com` with Do Not Track (`dnt=1`) enabled,
  including unlisted videos with a hash.
* **Link to an MP4 or WebM file**: plays a direct `https://` link to an `.mp4` or `.webm` file
  in the standard HTML5 video player.

Watching tracking and completion rules require the video length. For uploaded files, the
length is read on the server when the file is saved. For YouTube, Vimeo, and direct links,
the length is read automatically in the teacher's browser on the settings form or when the
teacher opens the activity page, or it can be typed directly into the form.

## For site administrators: YouTube and Vimeo

A YouTube or Vimeo video plays in the learner's browser straight from that service, as any embedded
video does. The service receives the learner's IP address and browser details. Moodle sends it no
names, grades or other user data. For a YouTube video the learner's browser also asks youtube.com
for the video's width and height, without cookies, so the picture fits the player. It loads the
player script from www.youtube.com and the still picture from i.ytimg.com. The activity page shows a
line under the player linking to the YouTube Terms of Service and the Google Privacy Policy, or to
the Vimeo Privacy Policy, and the plugin declares both services in Moodle's privacy registry.

Mention YouTube and Vimeo in your site's own privacy policy if your teachers use them. For
training where you need full control over the video and its availability, upload the file or
link to a file on your own server instead. Blocking skips can be turned off per activity.

## Personal data

For each learner and activity, the plugin stores the parts watched, the percentage, the time spent
watching, the furthest point reached without a gap, the last position, how often each hundredth of
the video was played, and when the record was made and last changed. So that the same watching is
not counted twice, it also stores the time from which the next report is measured, a random code
for the open page and the number of that page's last report. All of it stays in your Moodle
database. It is included in Moodle's data export and deletion requests, and in course backups that
include user data.

## Features

* Uploaded `.mp4` and `.webm` video playback, YouTube, Vimeo, and direct MP4/WebM links.
* Server-side duration parsing in pure PHP for MP4 (`moov`/`mvhd`) and WebM
  (EBML `Segment`/`Info`) without external tools.
* Range-based unique watching tracking with server-side validation for segment
  bounds, maximum playback speed, skip prevention, and elapsed clock limits.
* Visual progress bar showing watched segments and remaining gaps, with
  keyboard and screen-reader support.
* Configurable completion rules: require watching at least a chosen percentage of
  the video, spending at least a chosen number of minutes actively watching, or both.
* Optional pause when the learner leaves the page. Time while the page is hidden never counts;
  picture-in-picture keeps counting.
* Watching is saved when the page is closed, and a report sent twice is counted once.
* Teacher report (`report.php`) listing enrolled learners, completion status, watched percentage,
  time watched, stopped position, and last active time, with group filtering, status and name
  filters, sorting, data downloads, bulk messaging via Moodle messaging, and single-learner
  progress reset.
* Activity page summary line for teachers showing how many learners have finished and linking
  to the report.
* Course page line under each activity showing the video length and the learner's watched
  percentage (when above zero).
* Full Moodle backup and restore (including user progress data), course reset,
  and Privacy API support.

## Teacher report

* **Who counts as a learner**: Users with an active enrolment in the course who hold the
  `moodle/course:isincompletionreports` capability in the activity context, matching Moodle's
  core activity completion report. Deleted users and suspended enrolments are never listed.
* **Status rules**:
  * **Not started**: The learner has no progress record yet, or has opened the activity with
    0 ms watched.
  * **Finished**: When automatic activity completion is enabled and at least one Video Progress
    completion rule (`completionpercent` or `completionminutes`) is set, the learner's completion
    record is complete or complete with pass. Otherwise (when no Video Progress completion rule
    is active), **Finished** means `percent >= 100`.
  * **In progress**: Any other learner with watched time above zero.
* **Downloads**: Export all matching rows (without paging) using Moodle's configured data
  formats (`CSV`, `Excel`, `HTML`, `JSON`, `ODS`).
* **Resetting one learner**: Users with `mod/hndvideo:resetprogress` can reset an individual
  learner's progress for the activity after confirmation. Their watched segments, active time,
  and last position are deleted, completion state is recalculated when automatic completion is
  enabled, and the `\mod_hndvideo\event\progress_reset` event is logged.
* **Bulk messaging**: Teachers with `moodle/site:sendmessage` (system) and
  `moodle/course:bulkmessaging` (course) when site messaging is enabled can message all learners
  matching the active report filters (excluding themselves) through Moodle's messaging modal.
* **Class heatmap ("Where learners watch")**:
  * **What it shows**: Above the report filters, a line chart shows two counts across 100 equal
    parts of the video: how many learners watched each part ("Learners who watched this part")
    and how many watched it more than once ("Learners who watched it more than once"). Below the
    chart, plain sentences highlight the 5-part window where most in-progress learners stopped
    (when at least 2 stopped in that window) and up to 3 rewatch hotspots where at least 20% of
    started learners (minimum 2) rewatched consecutive parts.
  * **How parts are counted**: The video is split into 100 equal parts. Whenever a watched
    segment is accepted by the server, 1 is added to every part whose midpoint falls inside that
    segment (capped at 999 per part). Refused and duplicate segments do not change the counts.
  * **Who counts**: Every active learner in the selected group who has started watching
    (`watchedms > 0`). Status filters and the name search box do not narrow the heatmap.
  * **Minimum learners**: The chart, drop-off window and hotspots appear once at least 3 learners
    in the selected group have started the video, and only when the video length is known.
  * **Video length changes**: If the stored video length is corrected later, the 100 parts and
    their timestamps shift to match the new length, while existing play counts remain in the
    hundredth-part slots recorded earlier.
  * **Replaced videos**: If you replace the video, the parts that learners watched in the old video
    go on counting. To start a learner from zero, reset their progress in the report.
* **By chapter**: When the activity has chapters, the video length is known, and at least one
  learner in the selected group has started watching, a "By chapter" table below the heatmap
  shows each chapter's start time and title alongside how many started learners have watched
  that chapter in full.

## Chapters

* **Writing chapters**: In the activity settings under **Chapters**, enter one chapter per line
  as a start time, a space, and a title (for example, `0:00 Introduction`, `1:30 Safety gear`,
  or `1:02:30 Questions`). Times use `M:SS`, `MM:SS`, or `H:MM:SS`, and minutes without hours
  can go above 59 (for example, `75:00`). Up to 50 chapters are allowed, each title up to 100
  characters, in strictly increasing time order and before the end of the video when its length
  is known.
* **What learners see**: When the video length is known, everyone viewing the activity sees a
  **Chapters** list below the progress panel (or below the video when no progress panel is
  shown) and thin markers on the progress bar for chapters starting after `0:00`. Selecting a
  chapter jumps to its start time without starting playback automatically. When skipping ahead
  is blocked, jumping past the furthest continuous watched point moves to that point instead
  and shows a notice. The chapter currently playing is highlighted.
* **Watched in full**: For tracked learners, each chapter shows a check icon once the total
  watched time inside that chapter's span reaches its length minus a 1-second allowance.

## Captions and transcript

* **Adding caption files**: In the activity settings under **Chapters and captions**, upload up to
  10 WebVTT (`.vtt`) caption files, up to 1 MB each. Moodle does not know the SubRip (`.srt`) file
  type, so save captions as WebVTT; most caption tools can, and YouTube offers it when you download
  captions. Each file must hold between 1 and 5000 captions.
* **Naming with a language code**: End the file name before the extension with a language code to
  label the track in the learner's language, for example `safety.en.vtt`, `hi.vtt`, or
  `safety.pt-BR.vtt`. Files without a recognised code use the file name without its extension. If
  two tracks share the same label, each label includes the file name in brackets.
* **What learners see by source type**:
  * **Uploaded videos and direct MP4/WebM links**: Each caption file is added as a `<track>`
    inside the video player. When **Turn captions on when the video starts** is ticked, the track
    matching the learner's language (or its base language, or else the first file) is enabled at
    the start.
  * **YouTube and Vimeo**: Caption files are used for the interactive transcript below the player,
    while the video's own YouTube or Vimeo captions can still be turned on in the player.
* **Interactive transcript**: When at least one caption file has cues, a collapsible **Transcript**
  section appears below the chapters (closed at first, and usable without JavaScript). Learners can
  filter lines with **Search the transcript** (case-insensitive, with live match counts), select a
  line to jump there (respecting the no-skip rule for tracked learners), switch language when
  multiple files exist, follow the currently playing line automatically while scrolling is not
  paused by hover or focus, and download the selected transcript as a `.txt` file.

## Watermark

The watermark puts a mark over the video picture. With a name or username, a screen recording shows
whose account it came from. It discourages copying; it cannot stop it.

* **Settings**: under **Site administration > Plugins > Activity modules > Video Progress**. They
  apply to every Video Progress activity on the site.
  * **Show a watermark over videos**: on or off. Off by default.
  * **Watermark image**: an optional PNG, JPEG or WebP logo, shown instead of text. A transparent
    background works best.
  * **Watermark text, when no image is uploaded**: the viewer's full name, their username, the site
    name, or custom text.
  * **Custom text**: up to 100 characters, with `{fullname}`, `{username}` and `{sitename}` filled
    in for each viewer, for example `{sitename} · {fullname}`.
  * **Strength**, **Size** and **Position**: 10% to 100%; small, medium or large; a corner, the
    centre, or moving to a new place every 20 seconds.
* **Who sees it**: every logged-in viewer, administrators included. Guests never do. Roles given
  `mod/hndvideo:nowatermark` (**Watch without the watermark**) do not; no role has it by default.
  During "Log in as" the mark names the real person as well as the account.
* **Full screen**: while the watermark is on, the player's own full-screen button is turned off and
  a **Full screen** button appears with the video instead, so the watermark stays on top. On
  iPhone, which only lets a video itself go full screen, the video fills the page.

## Requirements

* Moodle 4.5 to 5.3 (`2024100700`)
* PHP 8.1 or later
* A web browser for watching. The Moodle app cannot play this activity itself, so learners who use
  the app open it in their browser.

## Installation

1. Copy the plugin folder to `mod/hndvideo` (Moodle 4.5 and 5.0) or `public/mod/hndvideo` (Moodle 5.1 and later).
2. Visit **Site administration > Notifications** to complete the installation.

## Documentation and bug reports

The documentation is at <https://hooknotdigital.com/plugins/video-progress/>. Report problems in the
[GitHub issues](https://github.com/hooknotdigital/moodle-mod_hndvideo/issues); they are public, so
leave out learners' names and email addresses.

## Licence

GNU GPL v3 or later. Copyright (C) 2026 Rohin Grover.
