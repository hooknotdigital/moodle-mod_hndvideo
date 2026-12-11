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
 * Pure-PHP reader for MP4 and WebM video durations in milliseconds.
 *
 * Reads metadata directly from file handles using seeks to skip media payloads
 * and avoids loading entire video files into memory.
 *
 * @package    mod_hndvideo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class duration_reader {
    /** @var int Maximum number of container elements inspected to guard against malformed inputs. */
    private const MAX_ELEMENTS = 4096;

    /** @var int Maximum metadata bytes to read from a single file. */
    private const MAX_BYTES_READ = 8388608;

    /** @var string EBML magic bytes identifying WebM/Matroska containers. */
    private const EBML_MAGIC = "\x1A\x45\xDF\xA3";

    /**
     * Read duration in milliseconds from a Moodle stored_file.
     *
     * @param \stored_file $file Stored video file.
     * @return int Duration in milliseconds, or 0 if it cannot be read.
     */
    public static function from_stored_file(\stored_file $file): int {
        $filesize = (int)$file->get_filesize();
        if ($filesize <= 0) {
            return 0;
        }
        $handle = $file->get_content_file_handle();
        if (!is_resource($handle)) {
            return 0;
        }
        try {
            return self::from_stream($handle, $filesize, $file->get_filename());
        } finally {
            fclose($handle);
        }
    }

    /**
     * Read duration in milliseconds from a local filesystem path.
     *
     * @param string $path Path to video file.
     * @return int Duration in milliseconds, or 0 if it cannot be read.
     */
    public static function from_path(string $path): int {
        if (!is_readable($path) || !is_file($path)) {
            return 0;
        }
        $filesize = filesize($path);
        if ($filesize === false || $filesize <= 0) {
            return 0;
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return 0;
        }
        try {
            return self::from_stream($handle, (int)$filesize, basename($path));
        } finally {
            fclose($handle);
        }
    }

    /**
     * Detect container type from header bytes and parse video duration in milliseconds.
     *
     * @param resource $handle Seekable binary stream handle.
     * @param int $filesize Total size of stream in bytes.
     * @param string $filename Optional filename hint.
     * @return int Duration in milliseconds, or 0 if unreadable.
     */
    public static function from_stream($handle, int $filesize, string $filename = ''): int {
        if ($filesize < 12) {
            return 0;
        }
        if (fseek($handle, 0, SEEK_SET) !== 0) {
            return 0;
        }
        $head = fread($handle, 12);
        if ($head === false || strlen($head) < 12) {
            return 0;
        }
        if (substr($head, 0, 4) === self::EBML_MAGIC) {
            return self::read_webm_duration_ms($handle, $filesize);
        }
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $boxtype = substr($head, 4, 4);
        if ($boxtype === 'ftyp' || $ext === 'mp4' || in_array($boxtype, ['moov', 'mdat', 'free', 'wide', 'skip'], true)) {
            return self::read_mp4_duration_ms($handle, $filesize);
        }
        if ($ext === 'webm') {
            return self::read_webm_duration_ms($handle, $filesize);
        }
        return 0;
    }

    /**
     * Parse duration in milliseconds from an MP4/ISOBMFF stream.
     *
     * Walks top-level boxes, seeking past payloads such as mdat, until it locates
     * the moov box (whether near the start or the end of the file) and reads mvhd.
     *
     * @param resource $handle Seekable stream handle.
     * @param int $filesize Total file size in bytes.
     * @return int Duration in milliseconds, or 0 if unavailable or corrupt.
     */
    private static function read_mp4_duration_ms($handle, int $filesize): int {
        $pos = 0;
        $elements = 0;
        $bytesread = 0;

        while ($pos + 8 <= $filesize && $elements < self::MAX_ELEMENTS && $bytesread < self::MAX_BYTES_READ) {
            $elements++;
            $box = self::read_mp4_box_header($handle, $pos, $filesize, $bytesread);
            if ($box === null) {
                return 0;
            }
            [$type, $boxsize, $headersize] = $box;
            if (!self::is_ascii_box_type($type)) {
                return 0;
            }
            if ($type === 'moov') {
                return self::read_mvhd_from_moov($handle, $pos + $headersize, $pos + $boxsize, $bytesread);
            }
            $pos += $boxsize;
        }

        return 0;
    }

    /**
     * Inspect child boxes inside moov to find and parse mvhd.
     *
     * @param resource $handle Seekable stream handle.
     * @param int $start Start offset of moov children.
     * @param int $end End offset of moov box.
     * @param int $bytesread Running count of bytes read.
     * @return int Duration in milliseconds, or 0 if not found or invalid.
     */
    private static function read_mvhd_from_moov($handle, int $start, int $end, int &$bytesread): int {
        $pos = $start;
        $elements = 0;

        while ($pos + 8 <= $end && $elements < self::MAX_ELEMENTS && $bytesread < self::MAX_BYTES_READ) {
            $elements++;
            $box = self::read_mp4_box_header($handle, $pos, $end, $bytesread);
            if ($box === null) {
                return 0;
            }
            [$type, $boxsize, $headersize] = $box;
            if ($type === 'mvhd') {
                return self::parse_mvhd_payload($handle, $pos + $headersize, $boxsize - $headersize, $bytesread);
            }
            $pos += $boxsize;
        }

        return 0;
    }

    /**
     * Read an MP4 box header at the given byte offset.
     *
     * @param resource $handle Seekable stream handle.
     * @param int $pos Box start offset.
     * @param int $limit Upper bound offset for the enclosing container or file.
     * @param int $bytesread Running count of bytes read.
     * @return array|null [type, totalboxsize, headersize] or null on invalid header.
     */
    private static function read_mp4_box_header($handle, int $pos, int $limit, int &$bytesread): ?array {
        if (fseek($handle, $pos, SEEK_SET) !== 0) {
            return null;
        }
        $header = fread($handle, 8);
        if ($header === false || strlen($header) < 8) {
            return null;
        }
        $bytesread += 8;
        $unpacked = unpack('Nsize/a4type', $header);
        if ($unpacked === false) {
            return null;
        }
        $size = (int)$unpacked['size'];
        $type = $unpacked['type'];
        $headersize = 8;

        if ($size === 1) {
            if ($pos + 16 > $limit) {
                return null;
            }
            $ext = fread($handle, 8);
            if ($ext === false || strlen($ext) < 8) {
                return null;
            }
            $bytesread += 8;
            $extunpacked = unpack('Jsize', $ext);
            if ($extunpacked === false) {
                return null;
            }
            $size = (int)$extunpacked['size'];
            $headersize = 16;
        } else if ($size === 0) {
            $size = $limit - $pos;
        }

        if ($size < $headersize || $size > ($limit - $pos)) {
            return null;
        }
        return [$type, $size, $headersize];
    }

    /**
     * Parse timescale and duration from an MP4 mvhd payload.
     *
     * @param resource $handle Seekable stream handle.
     * @param int $payloadpos Byte offset where mvhd version/flags start.
     * @param int $payloadlen Byte length of mvhd payload.
     * @param int $bytesread Running count of bytes read.
     * @return int Duration in milliseconds, or 0 if invalid.
     */
    private static function parse_mvhd_payload($handle, int $payloadpos, int $payloadlen, int &$bytesread): int {
        if ($payloadlen < 20 || fseek($handle, $payloadpos, SEEK_SET) !== 0) {
            return 0;
        }
        $toread = min($payloadlen, 64);
        $data = fread($handle, $toread);
        if ($data === false) {
            return 0;
        }
        $bytesread += strlen($data);
        if (strlen($data) < 20) {
            return 0;
        }

        $version = ord($data[0]);
        if ($version === 0) {
            $fields = unpack('Ntimescale/Nduration', substr($data, 12, 8));
        } else if ($version === 1 && strlen($data) >= 32) {
            $fields = unpack('Ntimescale/Jduration', substr($data, 20, 12));
        } else {
            return 0;
        }

        if ($fields === false || (int)$fields['timescale'] <= 0 || (int)$fields['duration'] <= 0) {
            return 0;
        }

        $ms = ((float)$fields['duration'] * 1000.0) / (float)$fields['timescale'];
        if (!is_finite($ms) || $ms <= 0) {
            return 0;
        }
        return (int)round($ms);
    }

    /**
     * Validate that a 4-byte MP4 box type consists of printable ASCII characters.
     *
     * @param string $type 4-byte box type.
     * @return bool
     */
    private static function is_ascii_box_type(string $type): bool {
        if (strlen($type) !== 4) {
            return false;
        }
        for ($i = 0; $i < 4; $i++) {
            $ord = ord($type[$i]);
            if ($ord < 0x20 || $ord > 0x7E) {
                return false;
            }
        }
        return true;
    }

    /**
     * Parse duration in milliseconds from a WebM/EBML stream.
     *
     * Walks top-level EBML elements to locate Segment (0x18538067) and Segment
     * Info (0x1549A966), reading TimecodeScale (0x2AD7B1) and Duration (0x4489).
     *
     * @param resource $handle Seekable stream handle.
     * @param int $filesize Total file size in bytes.
     * @return int Duration in milliseconds, or 0 if unavailable or corrupt.
     */
    private static function read_webm_duration_ms($handle, int $filesize): int {
        if (fseek($handle, 0, SEEK_SET) !== 0) {
            return 0;
        }
        $bytesread = 0;
        $elements = 0;

        while ($elements < self::MAX_ELEMENTS && $bytesread < self::MAX_BYTES_READ) {
            $pos = ftell($handle);
            if ($pos === false || $pos >= $filesize) {
                return 0;
            }
            $elements++;
            $id = self::read_ebml_id($handle, $bytesread);
            $size = self::read_ebml_size($handle, $bytesread);
            if ($id === null) {
                return 0;
            }
            $datastart = ftell($handle);
            if ($datastart === false) {
                return 0;
            }
            if ($id === 0x18538067) {
                $segmentend = ($size === null) ? $filesize : min($filesize, $datastart + $size);
                return self::read_webm_segment_duration($handle, $datastart, $segmentend, $bytesread);
            }
            if ($size === null || $datastart + $size > $filesize) {
                return 0;
            }
            if (fseek($handle, $datastart + $size, SEEK_SET) !== 0) {
                return 0;
            }
        }

        return 0;
    }

    /**
     * Walk direct children of an EBML Segment until Info (0x1549A966) is parsed.
     *
     * @param resource $handle Seekable stream handle.
     * @param int $start Start offset of Segment contents.
     * @param int $end End offset of Segment contents.
     * @param int $bytesread Running count of bytes read.
     * @return int Duration in milliseconds, or 0 if not found.
     */
    private static function read_webm_segment_duration($handle, int $start, int $end, int &$bytesread): int {
        if (fseek($handle, $start, SEEK_SET) !== 0) {
            return 0;
        }
        $elements = 0;

        while ($elements < self::MAX_ELEMENTS && $bytesread < self::MAX_BYTES_READ) {
            $pos = ftell($handle);
            if ($pos === false || $pos >= $end) {
                return 0;
            }
            $elements++;
            $id = self::read_ebml_id($handle, $bytesread);
            $size = self::read_ebml_size($handle, $bytesread);
            if ($id === null) {
                return 0;
            }
            $datastart = ftell($handle);
            if ($datastart === false) {
                return 0;
            }
            if ($id === 0x1549A966) {
                $infoend = ($size === null) ? $end : min($end, $datastart + $size);
                return self::parse_webm_info($handle, $datastart, $infoend, $bytesread);
            }
            if ($size === null || $datastart + $size > $end) {
                return 0;
            }
            if (fseek($handle, $datastart + $size, SEEK_SET) !== 0) {
                return 0;
            }
        }

        return 0;
    }

    /**
     * Parse TimecodeScale and Duration from an EBML Segment Info element.
     *
     * @param resource $handle Seekable stream handle.
     * @param int $start Start offset of Info contents.
     * @param int $end End offset of Info contents.
     * @param int $bytesread Running count of bytes read.
     * @return int Duration in milliseconds, or 0 if missing or invalid.
     */
    private static function parse_webm_info($handle, int $start, int $end, int &$bytesread): int {
        if (fseek($handle, $start, SEEK_SET) !== 0) {
            return 0;
        }
        $timecodescale = 1000000;
        $duration = null;
        $elements = 0;

        while ($elements < self::MAX_ELEMENTS && $bytesread < self::MAX_BYTES_READ) {
            $pos = ftell($handle);
            if ($pos === false || $pos >= $end) {
                break;
            }
            $elements++;
            $id = self::read_ebml_id($handle, $bytesread);
            $size = self::read_ebml_size($handle, $bytesread);
            if ($id === null || $size === null) {
                return 0;
            }
            $datastart = ftell($handle);
            if ($datastart === false || $datastart + $size > $end) {
                return 0;
            }
            if ($id === 0x2AD7B1 && $size >= 1 && $size <= 8) {
                $val = self::read_big_endian_uint($handle, $size, $bytesread);
                if ($val !== null && $val > 0) {
                    $timecodescale = $val;
                }
            } else if ($id === 0x4489 && ($size === 4 || $size === 8)) {
                $duration = self::read_big_endian_float($handle, $size, $bytesread);
            } else {
                if (fseek($handle, $datastart + $size, SEEK_SET) !== 0) {
                    return 0;
                }
            }
        }

        if ($duration === null || !is_finite($duration) || $duration <= 0.0) {
            return 0;
        }
        $ms = ($duration * (float)$timecodescale) / 1000000.0;
        if (!is_finite($ms) || $ms <= 0.0) {
            return 0;
        }
        return (int)round($ms);
    }

    /**
     * Read a 1-to-4-byte EBML Element ID (keeping the VINT marker bit).
     *
     * @param resource $handle Stream handle positioned at the start of an ID.
     * @param int $bytesread Running count of bytes read.
     * @return int|null Element ID or null on EOF/invalid VINT.
     */
    private static function read_ebml_id($handle, int &$bytesread): ?int {
        $first = fread($handle, 1);
        if ($first === false || strlen($first) !== 1) {
            return null;
        }
        $bytesread++;
        $b0 = ord($first);
        $len = 0;
        for ($i = 0; $i < 4; $i++) {
            if (($b0 & (0x80 >> $i)) !== 0) {
                $len = $i + 1;
                break;
            }
        }
        if ($len === 0) {
            return null;
        }
        $id = $b0;
        if ($len > 1) {
            $rest = fread($handle, $len - 1);
            if ($rest === false || strlen($rest) !== ($len - 1)) {
                return null;
            }
            $bytesread += ($len - 1);
            for ($i = 0; $i < $len - 1; $i++) {
                $id = ($id << 8) | ord($rest[$i]);
            }
        }
        return $id;
    }

    /**
     * Read a 1-to-8-byte EBML data size VINT (stripping the marker bit).
     *
     * Returns null when the VINT encodes an unknown/infinite size (all value
     * bits set to 1) or when the stream cannot be read.
     *
     * @param resource $handle Stream handle positioned at the start of a size VINT.
     * @param int $bytesread Running count of bytes read.
     * @return int|null Non-negative byte size, or null for unknown size or EOF.
     */
    private static function read_ebml_size($handle, int &$bytesread): ?int {
        $first = fread($handle, 1);
        if ($first === false || strlen($first) !== 1) {
            return null;
        }
        $bytesread++;
        $b0 = ord($first);
        $len = 0;
        $mask = 0;
        for ($i = 0; $i < 8; $i++) {
            $bit = 0x80 >> $i;
            if (($b0 & $bit) !== 0) {
                $len = $i + 1;
                $mask = $bit;
                break;
            }
        }
        if ($len === 0) {
            return null;
        }
        $value = $b0 & ~$mask;
        $allones = 0xFF & ~$mask;
        if ($len > 1) {
            $rest = fread($handle, $len - 1);
            if ($rest === false || strlen($rest) !== ($len - 1)) {
                return null;
            }
            $bytesread += ($len - 1);
            for ($i = 0; $i < $len - 1; $i++) {
                $value = ($value << 8) | ord($rest[$i]);
                $allones = ($allones << 8) | 0xFF;
            }
        }
        if ($value === $allones) {
            return null;
        }
        return $value;
    }

    /**
     * Read an unsigned big-endian integer of 1..8 bytes.
     *
     * @param resource $handle Stream handle.
     * @param int $size Byte length (1..8).
     * @param int $bytesread Running count of bytes read.
     * @return int|null
     */
    private static function read_big_endian_uint($handle, int $size, int &$bytesread): ?int {
        $raw = fread($handle, $size);
        if ($raw === false || strlen($raw) !== $size) {
            return null;
        }
        $bytesread += $size;
        $val = 0;
        for ($i = 0; $i < $size; $i++) {
            $val = ($val << 8) | ord($raw[$i]);
        }
        return $val;
    }

    /**
     * Read an IEEE 754 big-endian float (4 bytes) or double (8 bytes).
     *
     * @param resource $handle Stream handle.
     * @param int $size Byte length (4 or 8).
     * @param int $bytesread Running count of bytes read.
     * @return float|null
     */
    private static function read_big_endian_float($handle, int $size, int &$bytesread): ?float {
        $raw = fread($handle, $size);
        if ($raw === false || strlen($raw) !== $size) {
            return null;
        }
        $bytesread += $size;
        $format = ($size === 4) ? 'Gval' : 'Eval';
        $unpacked = unpack($format, $raw);
        if ($unpacked === false) {
            return null;
        }
        return (float)$unpacked['val'];
    }
}
