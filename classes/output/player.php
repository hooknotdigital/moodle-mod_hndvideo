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

namespace mod_hndvideo\output;

use mod_hndvideo\local\captions;
use mod_hndvideo\local\chapters;
use mod_hndvideo\local\range_set;
use mod_hndvideo\local\time_format;
use mod_hndvideo\local\watermark;
use renderable;
use renderer_base;
use templatable;

/**
 * Renderable video player and progress summary for mod_hndvideo.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class player implements renderable, templatable {
    /** @var \stdClass Activity instance record. */
    private \stdClass $hndvideo;

    /** @var \stdClass|\cm_info Course module record. */
    private $cm;

    /** @var string Direct pluginfile URL for the uploaded video, or empty if missing. */
    private string $videourl;

    /** @var string MIME type of the uploaded video file. */
    private string $mimetype;

    /** @var bool Whether the current user can manage activities in the module context. */
    private bool $canmanage;

    /** @var bool Whether the current user is a guest or not logged in. */
    private bool $isguest;

    /** @var \stdClass|null Saved progress record for the current user. */
    private ?\stdClass $progress;

    /** @var bool Whether the activity is already complete for this learner. */
    private bool $complete;

    /** @var string Embed URL for YouTube or Vimeo sources. */
    private string $embedurl;

    /** @var string Requested transcript caption filename. */
    private string $selectedtranscript;

    /**
     * Construct player renderable.
     *
     * @param \stdClass $hndvideo Activity instance record.
     * @param \stdClass|\cm_info $cm Course module record.
     * @param string $videourl Video URL.
     * @param string $mimetype Video MIME type.
     * @param bool $canmanage Whether current user can manage activities in this module context.
     * @param bool $isguest Whether current user is a guest or anonymous.
     * @param \stdClass|null $progress Saved progress record for logged-in user.
     * @param bool $complete Whether the activity is already complete for this learner.
     * @param string $embedurl Embed URL for YouTube or Vimeo sources.
     * @param string $selectedtranscript Requested transcript caption filename.
     */
    public function __construct(
        \stdClass $hndvideo,
        $cm,
        string $videourl,
        string $mimetype,
        bool $canmanage,
        bool $isguest,
        ?\stdClass $progress,
        bool $complete = false,
        string $embedurl = '',
        string $selectedtranscript = ''
    ) {
        $this->complete = $complete;
        $this->hndvideo = $hndvideo;
        $this->cm = $cm;
        $this->videourl = $videourl;
        $this->mimetype = $mimetype;
        $this->canmanage = $canmanage;
        $this->isguest = $isguest;
        $this->progress = $progress;
        $this->embedurl = $embedurl;
        $this->selectedtranscript = $selectedtranscript;
    }

    /**
     * Export data for templates/player.mustache.
     *
     * @param renderer_base $output Output renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $sourcetype = $this->hndvideo->sourcetype ?? 'upload';
        $sourceref = $this->hndvideo->sourceref ?? '';
        $isembed = ($sourcetype === 'youtube' || $sourcetype === 'vimeo');
        $embedurl = $this->embedurl;
        if ($isembed && $embedurl === '' && $sourceref !== '') {
            $embedurl = \mod_hndvideo\local\source::embed_url([
                'type' => $sourcetype,
                'ref' => $sourceref,
            ]);
        }

        $durationms = (int)$this->hndvideo->durationms;
        $hasvideo = $isembed ? ($embedurl !== '' && $sourceref !== '') : ($this->videourl !== '');
        $istracked = !$this->isguest && $durationms > 0;
        $showunreadablenotice = $this->canmanage && $durationms <= 0 && $hasvideo && $sourcetype === 'upload';
        $showunknownnotice = $this->canmanage && $durationms <= 0 && $hasvideo && $sourcetype !== 'upload';

        $rangesjson = $this->progress->ranges ?? '[]';
        $rangeset = range_set::from_json($rangesjson);
        $percent = $this->progress ? (int)$this->progress->percent : 0;
        $activems = $this->progress ? (int)$this->progress->activems : 0;
        $activeminutes = (int)floor($activems / 60000);
        $frontierms = $this->progress ? (int)$this->progress->frontierms : 0;
        $lastpositionms = $this->progress ? (int)$this->progress->lastpositionms : 0;
        if (!empty($this->hndvideo->noskip)) {
            // Nothing watched past the furthest counted point would count, so never start beyond it.
            $lastpositionms = min($lastpositionms, $frontierms);
        }
        $completionpercent = (int)$this->hndvideo->completionpercent;
        $completionminutes = (int)($this->hndvideo->completionminutes ?? 0);

        $segments = [];
        $formattedranges = [];
        if ($durationms > 0) {
            foreach ($rangeset->get_ranges() as [$startms, $endms]) {
                $clampedstart = max(0, min($startms, $durationms));
                $clampedend = max($clampedstart, min($endms, $durationms));
                $leftpct = round(($clampedstart * 100.0) / $durationms, 4);
                $widthpct = round((($clampedend - $clampedstart) * 100.0) / $durationms, 4);
                if ($widthpct > 0) {
                    $segments[] = [
                        'leftpct' => $leftpct,
                        'widthpct' => $widthpct,
                    ];
                }
                $formattedranges[] = [
                    'startms' => $clampedstart,
                    'endms' => $clampedend,
                ];
            }
        }

        $gaps = ($durationms > 0) ? $rangeset->get_gaps($durationms) : [];
        $gapcount = count($gaps);
        $aria = self::build_progress_aria($percent, $gapcount);

        $shouldresume = $istracked
            && !empty($this->hndvideo->resume)
            && $lastpositionms > 0
            && $lastpositionms < ($durationms - 5000);

        $resumetext = $shouldresume
            ? get_string('resuming_at', 'mod_hndvideo', time_format::clock($lastpositionms))
            : '';

        $context = \context_module::instance($this->cm->id);
        $chapterswithends = ($hasvideo && $durationms > 0)
            ? chapters::with_ends(chapters::parse($this->hndvideo->chapters ?? null), $durationms)
            : [];
        $haschapters = !empty($chapterswithends);
        $showchapterchecks = $istracked && !$this->canmanage;
        $initialposms = $shouldresume ? $lastpositionms : 0;

        $currentchapterindex = -1;
        foreach ($chapterswithends as $index => $chapter) {
            if ($chapter['startms'] <= $initialposms) {
                $currentchapterindex = $index;
            } else {
                break;
            }
        }

        $chaptersdata = [];
        $chaptermarkers = [];
        $configchapters = [];
        foreach ($chapterswithends as $index => $chapter) {
            // HTML for the list (printed raw in the template), plain text for the marker's tooltip and the JavaScript.
            $formattedtitle = format_string($chapter['title'], true, ['context' => $context]);
            $plaintitle = html_entity_decode(strip_tags($formattedtitle), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $watched = $showchapterchecks
                && chapters::watched_in_full($rangeset, $chapter['startms'], $chapter['endms']);
            $chaptersdata[] = [
                'startms' => $chapter['startms'],
                'endms' => $chapter['endms'],
                'starttime' => time_format::clock($chapter['startms']),
                'title' => $formattedtitle,
                'watched' => $watched,
                'iscurrent' => ($index === $currentchapterindex),
            ];
            $configchapters[] = [
                'startms' => $chapter['startms'],
                'endms' => $chapter['endms'],
                'title' => $plaintitle,
            ];
            if ($chapter['startms'] > 0) {
                $chaptermarkers[] = [
                    'leftpct' => round(($chapter['startms'] * 100.0) / $durationms, 4),
                    'plaintitle' => $plaintitle,
                ];
            }
        }
        $checkedicon = $showchapterchecks
            ? $output->pix_icon('i/checked', '', 'moodle', ['class' => 'text-success'])
            : '';

        $tracks = $hasvideo ? captions::get_tracks($context) : [];
        $preferredtrackindex = captions::preferred_index($tracks, current_language());
        $captionsdefault = !empty($this->hndvideo->captionsdefault);

        $captiontracks = [];
        if (!$isembed && $hasvideo) {
            foreach ($tracks as $index => $track) {
                $captiontracks[] = [
                    'url' => $track['url'],
                    'label' => $track['label'],
                    'srclang' => $track['srclang'] ?? '',
                    'isdefault' => $captionsdefault && ($index === $preferredtrackindex),
                ];
            }
        }

        // The form refuses files without captions, so every file is offered; only the chosen one is read.
        $transcripttracks = $tracks;
        $hastranscript = !empty($transcripttracks);
        $hastranscriptselect = false;
        $transcriptselect = '';
        $transcriptcues = [];
        $transcriptdownloadurl = '';

        if ($hastranscript) {
            $selectedtrack = null;
            if ($this->selectedtranscript !== '') {
                foreach ($transcripttracks as $track) {
                    if ($track['filename'] === $this->selectedtranscript) {
                        $selectedtrack = $track;
                        break;
                    }
                }
            }
            if ($selectedtrack === null) {
                $prefindex = captions::preferred_index($transcripttracks, current_language());
                $selectedtrack = $transcripttracks[$prefindex];
            }

            if (count($transcripttracks) > 1) {
                $selectoptions = [];
                foreach ($transcripttracks as $track) {
                    $selectoptions[$track['filename']] = $track['label'];
                }
                $selecturl = new \moodle_url('/mod/hndvideo/view.php', ['id' => $this->cm->id]);
                $singleselect = new \core\output\single_select(
                    $selecturl,
                    'transcript',
                    $selectoptions,
                    $selectedtrack['filename'],
                    null
                );
                $singleselect->set_label(
                    get_string('transcript_language', 'mod_hndvideo'),
                    ['class' => 'mod-hndvideo-unseen']
                );
                $transcriptselect = $output->render($singleselect);
                $hastranscriptselect = true;
            }

            $selectedcues = captions::parse($selectedtrack['file']->get_content());
            $hastranscript = !empty($selectedcues);
            foreach ($selectedcues as $cue) {
                $transcriptcues[] = [
                    'startms' => $cue['startms'],
                    'endms' => $cue['endms'],
                    'starttime' => time_format::clock($cue['startms']),
                    'text' => $cue['text'],
                ];
            }

            $transcriptdownloadurl = (new \moodle_url('/mod/hndvideo/transcript.php', [
                'id' => $this->cm->id,
                'file' => $selectedtrack['filename'],
            ]))->out(false);
        }

        $config = [
            'cmid' => (int)$this->cm->id,
            'sourcetype' => $sourcetype,
            'title' => format_string($this->hndvideo->name, true, ['context' => $context]),
            'durationms' => $durationms,
            'noskip' => !empty($this->hndvideo->noskip),
            'maxspeed' => (int)$this->hndvideo->maxspeed,
            'resume' => !empty($this->hndvideo->resume),
            'pausehidden' => !empty($this->hndvideo->pausehidden),
            'completionpercent' => $completionpercent,
            'completionminutes' => $completionminutes,
            'canmanage' => $this->canmanage,
            'isguest' => $this->isguest,
            'istracked' => $istracked,
            'ranges' => $formattedranges,
            'percent' => $percent,
            'activems' => $activems,
            'frontierms' => $frontierms,
            'lastpositionms' => $lastpositionms,
            'shouldresume' => $shouldresume,
            'complete' => $this->complete,
        ];
        if (!empty($configchapters)) {
            $config['chapters'] = $configchapters;
        }
        if ($isembed) {
            $config['embedurl'] = $embedurl;
            $config['videoid'] = $sourceref;
        }
        if ($sourcetype === 'youtube') {
            $config['fullscreenlabels'] = [
                'enter' => get_string('fullscreen', 'mod_hndvideo'),
                'exit' => get_string('exit_fullscreen', 'mod_hndvideo'),
            ];
        }
        $watermarkconfig = watermark::config($context);
        if ($watermarkconfig !== null) {
            $config['watermark'] = $watermarkconfig;
        }

        return [
            'cmid' => (int)$this->cm->id,
            'hasvideo' => $hasvideo,
            'isembed' => $isembed,
            'isyoutube' => $sourcetype === 'youtube',
            'isvimeo' => $sourcetype === 'vimeo',
            'videourl' => $this->videourl,
            'mimetype' => $this->mimetype,
            'showunreadablenotice' => $showunreadablenotice,
            'showunknownnotice' => $showunknownnotice,
            'isguest' => $this->isguest,
            'showprogress' => !$this->isguest && $durationms > 0 && $hasvideo,
            'percent' => $percent,
            'watchedtext' => get_string('watched_percent', 'mod_hndvideo', $percent),
            'hascompletionrule' => $completionpercent > 0,
            'neededtext' => $completionpercent > 0
                ? get_string('needed_to_complete', 'mod_hndvideo', $completionpercent)
                : '',
            'hasminutesrule' => $completionminutes > 0,
            'activeminutestext' => $completionminutes > 0
                ? (($activems > 0 && $activems < 60000)
                    ? get_string('active_minutes_lessthan1', 'mod_hndvideo')
                    : get_string('active_minutes', 'mod_hndvideo', $activeminutes))
                : '',
            'neededminutestext' => $completionminutes > 0
                ? get_string('needed_minutes', 'mod_hndvideo', $completionminutes)
                : '',
            'segments' => $segments,
            'chaptermarkers' => $chaptermarkers,
            'haschapters' => $haschapters,
            'showchapterchecks' => $showchapterchecks,
            'checkedicon' => $checkedicon,
            'chapters' => $chaptersdata,
            'captiontracks' => $captiontracks,
            'hastranscript' => $hastranscript,
            'hastranscriptselect' => $hastranscriptselect,
            'transcriptselect' => $transcriptselect,
            'transcriptcues' => $transcriptcues,
            'transcriptdownloadurl' => $transcriptdownloadurl,
            // A learner who has just chosen a transcript language should not have to open it again.
            'transcriptopen' => $this->selectedtranscript !== '',
            'progressaria' => $aria,
            'hasgaps' => $gapcount > 0,
            'shouldresume' => $shouldresume,
            'resumetext' => $resumetext,
            'configjson' => json_encode($config),
        ];
    }

    /**
     * Build a plain-language screen-reader summary of watched percentage and remaining gaps.
     *
     * @param int $percent Watched percentage (0..100).
     * @param int $gapcount Number of remaining unwatched gaps.
     * @return string
     */
    private static function build_progress_aria(int $percent, int $gapcount): string {
        if ($gapcount === 0) {
            return get_string('progress_aria_all_watched', 'mod_hndvideo', $percent);
        }
        if ($gapcount === 1) {
            return get_string('progress_aria_part_remaining', 'mod_hndvideo', (object)[
                'percent' => $percent,
                'gaps' => 1,
            ]);
        }
        return get_string('progress_aria_parts_remaining', 'mod_hndvideo', (object)[
            'percent' => $percent,
            'gaps' => $gapcount,
        ]);
    }
}
