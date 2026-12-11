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
 * Pure parser, validator, and formatter for external and linked video sources.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class source {
    /** @var int Minimum valid video length in milliseconds (1 second). */
    public const MIN_LENGTH_MS = 1000;

    /** @var int Maximum valid video length in milliseconds (24 hours). */
    public const MAX_LENGTH_MS = 86400000;

    /** @var int Maximum length in characters for a direct URL source. */
    public const MAX_URL_LENGTH = 255;

    /**
     * Parse and normalise a video link for the given source type.
     *
     * @param string $type Source type ('youtube', 'vimeo', or 'url').
     * @param string $link Raw link entered by the user.
     * @return array|null Associative array ['type' => string, 'ref' => string] or null if invalid.
     */
    public static function parse(string $type, string $link): ?array {
        $link = trim($link);
        if ($link === '') {
            return null;
        }

        switch ($type) {
            case 'youtube':
                return self::parse_youtube($link);
            case 'vimeo':
                return self::parse_vimeo($link);
            case 'url':
                return self::parse_url_source($link);
            default:
                return null;
        }
    }

    /**
     * Build the embed or playback URL for a stored source array.
     *
     * @param array $source Associative array with 'type' and 'ref' keys.
     * @return string Embed or playback URL, or empty string when unavailable.
     */
    public static function embed_url(array $source): string {
        global $CFG;

        $type = (string)($source['type'] ?? '');
        $ref = (string)($source['ref'] ?? '');
        if ($ref === '') {
            return '';
        }

        if ($type === 'youtube') {
            return 'https://www.youtube-nocookie.com/embed/' . $ref
                . '?enablejsapi=1&rel=0&playsinline=1&origin=' . urlencode($CFG->wwwroot);
        }

        if ($type === 'vimeo') {
            $parts = explode('/', $ref, 2);
            $id = $parts[0];
            $hash = $parts[1] ?? '';
            if ($hash !== '') {
                return 'https://player.vimeo.com/video/' . $id . '?h=' . $hash . '&dnt=1';
            }
            return 'https://player.vimeo.com/video/' . $id . '?dnt=1';
        }

        if ($type === 'url') {
            return $ref;
        }

        return '';
    }

    /**
     * Return the canonical link shown back in the edit form for a stored source.
     *
     * @param string $type Stored sourcetype.
     * @param string $ref Stored sourceref.
     * @return string
     */
    public static function canonical_url(string $type, string $ref): string {
        if ($ref === '') {
            return '';
        }

        if ($type === 'youtube') {
            return 'https://www.youtube.com/watch?v=' . $ref;
        }

        if ($type === 'vimeo') {
            return 'https://vimeo.com/' . $ref;
        }

        if ($type === 'url') {
            return $ref;
        }

        return '';
    }

    /**
     * Parse a duration string (SS, M:SS, MM:SS, or H:MM:SS with optional .d/.dd/.ddd) into milliseconds.
     *
     * @param string $raw Raw duration text.
     * @return int|null Duration in milliseconds between 1000 and 86400000, or null if invalid.
     */
    public static function parse_length(string $raw): ?int {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        $hours = 0;
        $minutes = 0;
        $seconds = 0;
        $decimal = '';

        if (preg_match('/^(\d{1,2}):([0-5]\d):([0-5]\d)(?:\.(\d{1,3}))?$/', $raw, $m)) {
            $hours = (int)$m[1];
            $minutes = (int)$m[2];
            $seconds = (int)$m[3];
            $decimal = $m[4] ?? '';
        } else if (preg_match('/^(\d{1,2}):([0-5]\d)(?:\.(\d{1,3}))?$/', $raw, $m)) {
            $minutes = (int)$m[1];
            $seconds = (int)$m[2];
            $decimal = $m[3] ?? '';
        } else if (preg_match('/^(\d{1,2})(?:\.(\d{1,3}))?$/', $raw, $m)) {
            $seconds = (int)$m[1];
            if ($seconds >= 60) {
                return null;
            }
            $decimal = $m[2] ?? '';
        } else {
            return null;
        }

        $subms = $decimal !== '' ? (int)str_pad($decimal, 3, '0', STR_PAD_RIGHT) : 0;
        $ms = (($hours * 3600 + $minutes * 60 + $seconds) * 1000) + $subms;
        if ($ms < self::MIN_LENGTH_MS || $ms > self::MAX_LENGTH_MS) {
            return null;
        }

        return $ms;
    }

    /**
     * Format milliseconds as M:SS or H:MM:SS, appending non-zero fractional seconds.
     *
     * @param int $durationms Duration in milliseconds.
     * @return string
     */
    public static function format_length(int $durationms): string {
        if ($durationms <= 0) {
            return '';
        }

        $ms = $durationms % 1000;
        $totalsec = intdiv($durationms, 1000);
        $hours = intdiv($totalsec, 3600);
        $minutes = intdiv($totalsec % 3600, 60);
        $seconds = $totalsec % 60;

        if ($hours > 0) {
            $base = sprintf('%d:%02d:%02d', $hours, $minutes, $seconds);
        } else {
            $base = sprintf('%d:%02d', $minutes, $seconds);
        }

        if ($ms > 0) {
            $base .= '.' . rtrim(sprintf('%03d', $ms), '0');
        }

        return $base;
    }

    /**
     * Parse a YouTube URL into an 11-character video ID reference.
     *
     * @param string $link Trimmed link.
     * @return array|null
     */
    private static function parse_youtube(string $link): ?array {
        $parts = self::parse_http_url($link);
        if ($parts === null) {
            return null;
        }

        $host = strtolower($parts['host']);
        $path = $parts['path'] ?? '';

        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            if ($path === '/watch' || $path === '/watch/') {
                parse_str($parts['query'] ?? '', $query);
                if (isset($query['v']) && is_string($query['v']) && preg_match('/^[A-Za-z0-9_-]{11}$/', $query['v'])) {
                    return ['type' => 'youtube', 'ref' => $query['v']];
                }
                return null;
            }
            if (preg_match('/^\/(?:embed|shorts|live)\/([A-Za-z0-9_-]{11})\/?$/', $path, $m)) {
                return ['type' => 'youtube', 'ref' => $m[1]];
            }
            return null;
        }

        if (in_array($host, ['youtu.be', 'www.youtu.be', 'm.youtu.be'], true)) {
            if (preg_match('/^\/([A-Za-z0-9_-]{11})\/?$/', $path, $m)) {
                return ['type' => 'youtube', 'ref' => $m[1]];
            }
            return null;
        }

        if (in_array($host, ['youtube-nocookie.com', 'www.youtube-nocookie.com', 'm.youtube-nocookie.com'], true)) {
            if (preg_match('/^\/embed\/([A-Za-z0-9_-]{11})\/?$/', $path, $m)) {
                return ['type' => 'youtube', 'ref' => $m[1]];
            }
            return null;
        }

        return null;
    }

    /**
     * Parse a Vimeo URL into a numeric ID or ID/HASH reference.
     *
     * @param string $link Trimmed link.
     * @return array|null
     */
    private static function parse_vimeo(string $link): ?array {
        $parts = self::parse_http_url($link);
        if ($parts === null) {
            return null;
        }

        $host = strtolower($parts['host']);
        $path = $parts['path'] ?? '';

        parse_str($parts['query'] ?? '', $query);
        $queryhash = null;
        if (isset($query['h'])) {
            if (!is_string($query['h']) || !preg_match('/^[a-f0-9]{6,20}$/', $query['h'])) {
                return null;
            }
            $queryhash = $query['h'];
        }

        if ($host === 'player.vimeo.com') {
            if (preg_match('/^\/video\/([0-9]+)\/?$/', $path, $m)) {
                $ref = $queryhash !== null ? $m[1] . '/' . $queryhash : $m[1];
                return ['type' => 'vimeo', 'ref' => $ref];
            }
            return null;
        }

        if (!in_array($host, ['vimeo.com', 'www.vimeo.com', 'm.vimeo.com'], true)) {
            return null;
        }

        if (preg_match('/^\/([0-9]+)\/([a-f0-9]{6,20})\/?$/', $path, $m)) {
            return ['type' => 'vimeo', 'ref' => $m[1] . '/' . $m[2]];
        }

        $id = null;
        if (preg_match('/^\/([0-9]+)\/?$/', $path, $m)) {
            $id = $m[1];
        } else if (preg_match('/^\/channels\/[A-Za-z0-9_.-]+\/([0-9]+)\/?$/', $path, $m)) {
            $id = $m[1];
        } else if (preg_match('/^\/groups\/[A-Za-z0-9_.-]+\/videos\/([0-9]+)\/?$/', $path, $m)) {
            $id = $m[1];
        }

        if ($id === null) {
            return null;
        }

        $ref = $queryhash !== null ? $id . '/' . $queryhash : $id;
        return ['type' => 'vimeo', 'ref' => $ref];
    }

    /**
     * Validate a direct HTTPS MP4 or WebM link.
     *
     * @param string $link Trimmed link.
     * @return array|null
     */
    private static function parse_url_source(string $link): ?array {
        if (strlen($link) > self::MAX_URL_LENGTH) {
            return null;
        }

        if (clean_param($link, PARAM_URL) !== $link) {
            return null;
        }

        $parts = parse_url($link);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }
        if (strtolower($parts['scheme']) !== 'https') {
            return null;
        }

        $path = $parts['path'] ?? '';
        if (!preg_match('/\.(?:mp4|webm)$/i', $path)) {
            return null;
        }

        return ['type' => 'url', 'ref' => $link];
    }

    /**
     * Parse an HTTP/HTTPS URL and check basic host/scheme validity.
     *
     * @param string $link Trimmed link.
     * @return array|null
     */
    private static function parse_http_url(string $link): ?array {
        $parts = parse_url($link);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }
        if (!empty($parts['user']) || !empty($parts['pass']) || isset($parts['port'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }
        return $parts;
    }
}
