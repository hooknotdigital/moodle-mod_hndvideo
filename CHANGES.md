# Changelog

## 0.9.3 (2026-12-29)

* Saving an activity's settings while its completion settings are locked no longer removes the
  "Watched at least" and "Spent at least" rules. Before, any such save set both to none. **Please
  check your existing activities**: one that has automatic completion but neither rule may have lost
  it this way. Choose **Unlock completion settings**, set the rule again and save. Moodle then deletes
  the completion recorded for this activity, and for the course if the activity counts towards it, and
  works it out again. Completion dates can change, and completion that somebody set by hand is lost.
* One late or lost request no longer stops the rest of the video from counting. Time not used by one
  report stays available for the next ones from the same page, up to 33 minutes, which is as much as
  the page keeps while the connection is down.
* Where skipping ahead is not allowed, the message about a part that did not count now says how to go
  back to where counting stopped, and the learner can no longer move ahead of that point.
* The message about a part that did not count now goes away as soon as watching counts again.
* Where skipping ahead is not allowed, the video no longer resumes past the furthest point that
  counted.
* If the first request of a visit fails or is slow, watching is still saved. If saving keeps failing, the
  learner now sees a message, which stays until saving works again.
* Pressing play before the page has finished loading no longer leaves the video uncounted. Where
  skipping ahead is not allowed, the video goes back to the furthest point that counted.
* Where skipping ahead is not allowed, a move of less than a second ahead, or a browser that is slow to
  start the video, no longer leaves the rest of the video uncounted.
* Pressing play while the page is hidden, for example on the lock screen, no longer leaves the rest
  of the video uncounted. The learner is told that the hidden part did not count.
* When the length of the video changes, the saved percentages are worked out again for the new
  length. Completion that Moodle has already recorded stays as it is until the completion settings
  are unlocked. A learner who now meets the rule becomes complete the next time they play part of the
  video.
* Changing the video link in the settings now takes out the length of the old video at once and looks
  up the length of the new one. The length is also looked up when the form opens with a link and no
  length. A length you type for the new link stays when the form comes back with an error, even if it
  is the same as the old one.
* The help of the video file and the video link now says that parts watched in the old video go on
  counting when you replace the video.
* A saved length that is more than half a second too long is now corrected when a teacher opens the
  activity. Before, learners could stop at 99%.
* The chart in the report reads only the learners who have started, and only the data it needs.
* The position slider for YouTube videos now runs from left to right on right-to-left pages, like
  the progress bar.
* Clearer messages when the length is missing, when a Vimeo link is not accepted and when a video
  cannot be loaded. The activity chooser now names YouTube, Vimeo and direct links.
* The privacy information names every YouTube address the learner's browser uses, and the data export
  includes the last page token and batch number.
* Texts for screen readers only are now hidden by the plugin's own styles, because Moodle 6.0 gives up
  the class used before.

## 0.9.2 (2026-12-16)

* YouTube videos now play with the activity's own controls, the same on every site: play and
  pause, a position slider, sound, speed, captions when the video has them, and full screen.
  The speed list offers only the speeds that still count towards progress.
* To fit a YouTube video's picture to the player, the learner's browser asks youtube.com for the
  video's width and height, without cookies.
* A YouTube video has a Full screen button even when the watermark is off.
* When the browser cannot show the video full screen itself (on an iPhone, for example), the
  player now covers the whole window. Before, a strip of the page showed at the bottom.
* In browsers built into other apps, the Full screen button could do nothing at all. If the browser
  does not answer within a second, the player now covers the whole window instead.
* Default activity completion now keeps the "Watched at least" percentage. Before, saving it there
  stored 0%, so new videos started with requirements switched on and none chosen.
* If YouTube stops a video with a playback error, the player shows it as paused and the time
  watched ends there.

## 0.9.1 (2026-12-15)

* The video is now as large as the window allows. Before, on most laptop screens it was held to
  a short strip about 256 pixels high.
* When a YouTube video cannot play on other websites (its owner has turned off embedding, or it
  is private or deleted), the activity settings now say so as soon as you enter the link, and
  the activity page says so above the player: teachers are told how to allow embedding in
  YouTube Studio, learners are asked to tell their teacher.

## 0.9.0 (2026-12-14)

* New: a watermark over every video, set once for the whole site under **Site administration >
  Plugins > Activity modules > Video Progress**. It shows an uploaded logo (PNG, JPEG or WebP) or
  text: the viewer's full name, their username, the site name, or your own text with
  `{fullname}`, `{username}` and `{sitename}`. You choose its strength, size and position, or let
  it move to a new place every 20 seconds. It is off until you turn it on.
* When someone uses "Log in as", the watermark names the real person as well as the account.
* New capability `mod/hndvideo:nowatermark` for roles that should watch without the watermark. No
  role has it by default, so administrators see the watermark too.
* While the watermark is on, the player's own full-screen button is replaced by a **Full screen**
  button that keeps the watermark on top. On iPhone the video fills the page instead.

## 0.8.0 (2026-12-11)

First public version. Maturity is beta.

* Added a line under each Video Progress activity on the course page showing the video length
  (when known) and the user's watched percentage (when above 0%), loaded in one query per course.
* The resume banner now formats timestamps without leading zero-padding on single-digit minutes,
  matching every other time shown in the plugin.
* Learners who have watched for less than a minute now see "less than 1 min" instead of "0 min",
  as teachers do in the report.

## 0.7.0 (2026-12-10)

Seventh test build.

* Teachers can now upload WebVTT caption files in the activity settings under **Chapters and
  captions** (each must hold between 1 and 5000 captions), with an option to turn captions on when
  the video starts.
* Uploaded videos and direct video links show the uploaded caption tracks inside the player,
  selecting the learner's language (or the first file) by default when enabled.
* Every video source with captions now displays a collapsible interactive **Transcript** below
  the player and chapters, with a language selector when multiple files are present, live
  case-insensitive search, clickable cue timestamps (respecting the no-skip rule), active cue
  highlighting and list auto-scroll, and a plain-text transcript download (`transcript.php`).
* Caption files and the new setting are included in backup and restore.

## 0.6.0 (2026-12-10)

Sixth test build.

* Teachers can now enter chapters for a video in the activity settings, one per line as a start
  time and a title (validated for format, order, title length, count limit and video length).
* Everyone viewing a video with chapters and a known length sees a clickable chapter list below
  the player and thin chapter markers on the progress bar. Selecting a chapter jumps to that
  point (respecting the no-skip rule for tracked learners), and the current chapter stays
  highlighted during playback.
* Tracked learners see a check icon on each chapter they have watched in full (within a
  1-second allowance), updated live after each progress report.
* Added a "By chapter" table to the teacher report showing how many started learners in the
  selected group have watched each chapter in full.
* Added the `chapters` field to the `hndvideo` table, its database upgrade step, and backup and
  restore support.

## 0.5.0 (2026-12-10)

Fifth test build.

* Added a "Where learners watch" section to the teacher report showing a line chart of how many
  started learners in the selected group watched each hundredth of the video and how many watched
  each part more than once.
* Added plain-English drop-off and rewatch hotspot sentences under the chart once at least 3
  learners in the group have started watching: where most learners who have not finished stopped,
  and up to 3 stretches watched more than once by many learners.
* Stored 100-part play counts on each learner's progress record (updated only for accepted
  segments), included them in Moodle privacy exports and user-data backups, and added the
  database upgrade step for existing sites.

## 0.4.0 (2026-12-10)

Fourth test build.

* Teachers now see a summary line above the player showing how many learners in the active group
  have finished and a link to open the Video Progress report, plus a Report link in the activity
  navigation.
* Added a learner progress report with group selection, a filter for status (all, not finished,
  not started, in progress, finished), a name search box, a group summary sentence with average
  watched share, and a sortable, paged table of learners showing watched percentage, time
  watched, stopped position, last active time and status.
* Added downloads using Moodle's data formats (such as CSV and spreadsheet downloads) containing
  plain values for every matching learner across all pages.
* Teachers with messaging permission can send a Moodle message directly from the report to all
  currently filtered learners, or specifically to those who have not finished.
* Teachers with reset permission can reset a single learner's progress after confirming, which
  deletes that learner's progress for the activity, recalculates their completion state and logs
  a reset event.
* The activity now has the standard group mode setting, so the report can show one group at a
  time; in separate groups, teachers see only the learners in their own groups.
* Another activity can be restricted until this one is complete, with Moodle's own "Activity
  completion" restriction (now covered by a test).

## 0.3.0 (2026-12-10)

Third test build.

* Teachers can now choose between uploading an MP4 or WebM file, pasting a YouTube link, pasting
  a Vimeo link (including unlisted links), or pasting a direct https link to an MP4 or WebM file.
* YouTube videos embed from youtube-nocookie.com and Vimeo videos embed with Do Not Track turned on.
* For YouTube, Vimeo and direct links, the settings form reads the video length in the teacher's
  browser, or the teacher can type it in. If the length was left empty, the player saves it when
  a teacher opens the activity.
* Watching progress, anti-skip protection, speed limits, pause when hidden, resume, and both
  completion rules work across all four sources. On YouTube, a jump made while the video is
  paused is caught as soon as it plays again.
* A teacher's player also corrects a stored length that is more than one second wrong.
* The watching session now starts when the page is ready, not at the first play, so on a slow
  server the first part watched is no longer refused as too fast. Opening the page as a learner
  now creates a progress record at 0%.
* Under a YouTube or Vimeo player, a line links to that service's terms and privacy policy, and
  both services are declared in Moodle's privacy registry.
* Restoring a backup checks its video link again and falls back to an empty upload if the link
  is not valid.
* The plugin now includes the GPL licence text.

## 0.2.0 (2026-12-10)

Second test build.

* New completion rule: spend at least a set number of minutes watching. Only time the video really played at an
  allowed speed counts, and watching a part again counts too. Paused time, hidden time and time played too fast
  do not. It can be used alone or with the percentage rule; learners see their time and the time needed.
* The video pauses when the learner switches to another tab or minimises the window, and says so when they come
  back (can be turned off). Picture-in-picture keeps playing and counting.
* What played just before the learner closed the page is now saved, and a report that is sent twice is
  counted once.
* The progress bar now sits right under the video, so it can be seen without scrolling.
* The notice about a video whose length could not be read now shows to everyone who can edit activities.

## 0.1.0 (2026-12-09)

First test build.

* Upload an MP4 or WebM video and set the share of it learners must watch to complete the activity.
* Only parts the learner really watched count. Parts played faster than the allowed speed, parts skipped over
  and parts recorded faster than they could have been watched do not count, and the learner is told why.
* Learners can skip back freely, but only skip ahead to parts they have already watched (can be turned off).
* Learners see a bar of what they have watched, the share needed, and a button to jump to the next part they
  have not watched. They pick up where they stopped when they come back.
* The length of the video is read on the server when it is uploaded, so nothing depends on the browser.
* Works with backup and restore, course reset and the privacy tools. Tested on Moodle 4.5 and 5.3.
