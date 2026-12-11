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

namespace mod_hndvideo\local;

/**
 * Pure parser, formatter, and track helpers for WebVTT and SubRip captions.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class captions {
    /** @var int Maximum number of cues allowed in a single caption file. */
    public const MAX_CUES = 5000;

    /** @var string Regex matching a trimmed WebVTT timing line. */
    private const VTT_TIMING_PATTERN =
        '/^(?:(\d+):)?([0-5]\d):([0-5]\d)\.(\d{3})[ \t]+-->[ \t]+(?:(\d+):)?([0-5]\d):([0-5]\d)\.(\d{3})(?:[ \t]+.*)?$/';

    /** @var string Regex matching a trimmed SubRip timing line. */
    private const SRT_TIMING_PATTERN =
        '/^(\d+):([0-5]\d):([0-5]\d)[,.](\d{3})[ \t]+-->[ \t]+(\d+):([0-5]\d):([0-5]\d)[,.](\d{3})(?:[ \t]+.*)?$/';

    /**
     * Parse WebVTT or SubRip caption content into sorted cue entries.
     *
     * @param string $content Raw WebVTT or SubRip file contents.
     * @return array List of ['startms' => int, 'endms' => int, 'text' => string].
     */
    public static function parse(string $content): array {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        if (trim($content) === '') {
            return [];
        }

        $firstline = explode("\n", $content, 2)[0];
        $isvtt = str_starts_with($firstline, 'WEBVTT');
        $blocks = self::split_blocks($content);

        if ($isvtt) {
            // Skip the WEBVTT header block.
            array_shift($blocks);
            $cues = self::parse_vtt_blocks($blocks);
        } else {
            $cues = self::parse_srt_blocks($blocks);
        }

        usort($cues, static fn(array $a, array $b): int => $a['startms'] <=> $b['startms']);
        return $cues;
    }

    /**
     * Format parsed cues as a WebVTT document.
     *
     * @param array $cues List of ['startms' => int, 'endms' => int, 'text' => string].
     * @return string
     */
    public static function to_vtt(array $cues): string {
        $output = "WEBVTT\n\n";
        foreach ($cues as $cue) {
            $start = self::format_vtt_time((int)$cue['startms']);
            $end = self::format_vtt_time((int)$cue['endms']);
            $text = htmlspecialchars((string)$cue['text'], ENT_NOQUOTES, 'UTF-8');
            $output .= "{$start} --> {$end}\n{$text}\n\n";
        }
        return $output;
    }

    /**
     * Format parsed cues as a plain-text transcript with start timestamps.
     *
     * @param array $cues List of ['startms' => int, 'endms' => int, 'text' => string].
     * @return string
     */
    public static function to_text(array $cues): string {
        $lines = [];
        foreach ($cues as $cue) {
            $lines[] = time_format::clock((int)$cue['startms']) . ' ' . $cue['text'];
        }
        return implode("\n", $lines);
    }

    /**
     * Extract a Moodle language code from a caption filename when present and known.
     *
     * @param string $filename Caption filename.
     * @return string|null Normalised lower-case code with underscores, or null.
     */
    public static function language_from_filename(string $filename): ?string {
        $stem = pathinfo($filename, PATHINFO_FILENAME);
        if ($stem === '') {
            return null;
        }

        $dotpos = strrpos($stem, '.');
        $candidate = ($dotpos === false) ? $stem : substr($stem, $dotpos + 1);
        $code = str_replace('-', '_', strtolower($candidate));

        // Require a 2-letter ISO 639-1 base and, if present, a 2-letter/3-digit region or Chinese script subtag
        // so hyphenated filenames such as no-code.vtt are not misread as Norwegian.
        if (!preg_match('/^[a-z]{2}(?:_(?:[a-z]{2}|\d{3}|hans|hant))?$/', $code)) {
            return null;
        }

        $base = explode('_', $code, 2)[0];
        $languages = get_string_manager()->get_list_of_languages();
        return array_key_exists($base, $languages) ? $code : null;
    }

    /**
     * Return caption track metadata for all files stored in an activity's captions area.
     *
     * @param \context_module $context Module context.
     * @return array List of track entries sorted by filename.
     */
    public static function get_tracks(\context_module $context): array {
        $fs = get_file_storage();
        $files = $fs->get_area_files($context->id, 'mod_hndvideo', 'captions', 0, 'filename ASC, id ASC', false);
        if (empty($files)) {
            return [];
        }

        $files = array_values($files);
        usort($files, static fn(\stored_file $a, \stored_file $b): int => strcmp($a->get_filename(), $b->get_filename()));

        $languages = get_string_manager()->get_list_of_languages();
        $tracks = [];
        foreach ($files as $file) {
            $filename = $file->get_filename();
            $lang = self::language_from_filename($filename);
            $srclang = ($lang !== null) ? str_replace('_', '-', $lang) : null;
            if ($lang !== null) {
                $base = explode('_', $lang, 2)[0];
                $label = $languages[$lang] ?? $languages[$base] ?? pathinfo($filename, PATHINFO_FILENAME);
            } else {
                $label = pathinfo($filename, PATHINFO_FILENAME);
            }

            $url = \moodle_url::make_pluginfile_url(
                $context->id,
                'mod_hndvideo',
                'captions',
                0,
                $file->get_filepath(),
                $filename
            )->out(false);

            $tracks[] = [
                'file' => $file,
                'filename' => $filename,
                'lang' => $lang,
                'srclang' => $srclang,
                'label' => $label,
                'url' => $url,
            ];
        }

        $counts = array_count_values(array_column($tracks, 'label'));
        foreach ($tracks as $index => $track) {
            if (($counts[$track['label']] ?? 0) > 1) {
                $tracks[$index]['label'] .= ' (' . $track['filename'] . ')';
            }
        }

        return $tracks;
    }

    /**
     * Pick the index of the best matching track for a user's language, or 0, or -1 if empty.
     *
     * @param array $tracks List of track arrays from get_tracks().
     * @param string $userlang Current user language code.
     * @return int
     */
    public static function preferred_index(array $tracks, string $userlang): int {
        $tracks = array_values($tracks);
        if (empty($tracks)) {
            return -1;
        }

        $normuser = str_replace('-', '_', strtolower(trim($userlang)));
        if ($normuser === '') {
            return 0;
        }

        foreach ($tracks as $index => $track) {
            if (($track['lang'] ?? null) === $normuser) {
                return $index;
            }
        }

        $userbase = explode('_', $normuser, 2)[0];
        foreach ($tracks as $index => $track) {
            $tracklang = $track['lang'] ?? null;
            if ($tracklang !== null && explode('_', $tracklang, 2)[0] === $userbase) {
                return $index;
            }
        }

        return 0;
    }

    /**
     * Split normalised text into non-empty blocks separated by blank lines.
     *
     * @param string $content Normalised text content.
     * @return array List of string[] line arrays.
     */
    private static function split_blocks(string $content): array {
        $blocks = [];
        $current = [];
        foreach (explode("\n", $content) as $line) {
            if (trim($line) === '') {
                if (!empty($current)) {
                    $blocks[] = $current;
                    $current = [];
                }
            } else {
                $current[] = $line;
            }
        }
        if (!empty($current)) {
            $blocks[] = $current;
        }
        return $blocks;
    }

    /**
     * Parse WebVTT blocks after the header block.
     *
     * @param array $blocks Non-empty line blocks.
     * @return array List of parsed cues.
     */
    private static function parse_vtt_blocks(array $blocks): array {
        $cues = [];
        foreach ($blocks as $block) {
            if (preg_match('/^(?:NOTE|STYLE|REGION)(?:$|[ \t])/', trim($block[0]))) {
                continue;
            }

            $timing = self::match_timing(trim($block[0]), self::VTT_TIMING_PATTERN);
            if ($timing !== null) {
                $textlines = array_slice($block, 1);
            } else if (count($block) >= 2) {
                $timing = self::match_timing(trim($block[1]), self::VTT_TIMING_PATTERN);
                if ($timing === null) {
                    continue;
                }
                $textlines = array_slice($block, 2);
            } else {
                continue;
            }

            $cue = self::build_cue($timing[0], $timing[1], $textlines);
            if ($cue !== null) {
                $cues[] = $cue;
            }
        }
        return $cues;
    }

    /**
     * Parse SubRip blocks.
     *
     * @param array $blocks Non-empty line blocks.
     * @return array List of parsed cues.
     */
    private static function parse_srt_blocks(array $blocks): array {
        $cues = [];
        foreach ($blocks as $block) {
            $timing = self::match_timing(trim($block[0]), self::SRT_TIMING_PATTERN);
            if ($timing !== null) {
                $textlines = array_slice($block, 1);
            } else if (count($block) >= 2 && preg_match('/^\d+$/', trim($block[0]))) {
                $timing = self::match_timing(trim($block[1]), self::SRT_TIMING_PATTERN);
                if ($timing === null) {
                    continue;
                }
                $textlines = array_slice($block, 2);
            } else {
                continue;
            }

            $cue = self::build_cue($timing[0], $timing[1], $textlines);
            if ($cue !== null) {
                $cues[] = $cue;
            }
        }
        return $cues;
    }

    /**
     * Match a timing line against a WebVTT or SubRip regex into [startms, endms].
     *
     * @param string $line Trimmed timing line.
     * @param string $pattern Regex with 8 capture groups (hours, min, sec, ms for start and end).
     * @return array|null Two-element array [int $startms, int $endms] or null.
     */
    private static function match_timing(string $line, string $pattern): ?array {
        if (!preg_match($pattern, $line, $matches)) {
            return null;
        }
        $startms = self::parts_to_ms($matches[1], $matches[2], $matches[3], $matches[4]);
        $endms = self::parts_to_ms($matches[5], $matches[6], $matches[7], $matches[8]);
        return [$startms, $endms];
    }

    /**
     * Convert parsed timestamp parts to milliseconds.
     *
     * @param string $hours Hours string or empty.
     * @param string $minutes Two-digit minutes string.
     * @param string $seconds Two-digit seconds string.
     * @param string $millis Three-digit milliseconds string.
     * @return int
     */
    private static function parts_to_ms(string $hours, string $minutes, string $seconds, string $millis): int {
        $h = ($hours !== '') ? (int)$hours : 0;
        $m = (int)$minutes;
        $s = (int)$seconds;
        $ms = (int)$millis;
        return ((($h * 3600) + ($m * 60) + $s) * 1000) + $ms;
    }

    /**
     * Clean cue text lines and construct a cue array when timing and text are valid.
     *
     * @param int $startms Start time in milliseconds.
     * @param int $endms End time in milliseconds.
     * @param array $textlines Raw text lines for the cue.
     * @return array|null
     */
    private static function build_cue(int $startms, int $endms, array $textlines): ?array {
        if ($endms <= $startms || empty($textlines)) {
            return null;
        }

        $joined = implode(' ', $textlines);
        // Strip WebVTT timestamp tags (<00:01.000>) before HTML/cue tags, since strip_tags ignores digit-led tags.
        $notimestamps = preg_replace('/<\d+(?::\d{2})+\.\d{3}>/', '', $joined);
        $stripped = preg_replace('/<\/?[a-zA-Z][^>]*>/', '', $notimestamps);
        $decoded = html_entity_decode($stripped, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $collapsed = preg_replace('/\s+/u', ' ', $decoded);
        $text = trim($collapsed);
        if ($text === '') {
            return null;
        }

        return [
            'startms' => $startms,
            'endms' => $endms,
            'text' => $text,
        ];
    }

    /**
     * Format milliseconds as HH:MM:SS.mmm for WebVTT output.
     *
     * @param int $ms Time in milliseconds.
     * @return string
     */
    private static function format_vtt_time(int $ms): string {
        $ms = max(0, $ms);
        $totalseconds = intdiv($ms, 1000);
        $millis = $ms % 1000;
        $hours = intdiv($totalseconds, 3600);
        $minutes = intdiv($totalseconds % 3600, 60);
        $seconds = $totalseconds % 60;
        return sprintf('%02d:%02d:%02d.%03d', $hours, $minutes, $seconds, $millis);
    }
}
