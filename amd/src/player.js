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
 * Video Progress activity player controller.
 *
 * @module     mod_hndvideo/player
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import Config from 'core/config';
import {prefetchStrings} from 'core/prefetch';
import {getString} from 'core/str';
import {create as createHtml5Media} from 'mod_hndvideo/media/html5';
import {create as createVimeoMedia} from 'mod_hndvideo/media/vimeo';
import {create as createYouTubeMedia} from 'mod_hndvideo/media/youtube';
import {init as initFullscreen} from 'mod_hndvideo/fullscreen';
import {init as initWatermark} from 'mod_hndvideo/watermark';

const REPORT_INTERVAL_MS = 10000;
const MAX_BATCH_SIZE = 20;
const SKIP_TOLERANCE_MS = 1000;
// The server accepts a part that starts this close after the furthest counted point (SKIP_TOLERANCE_MS there).
const SERVER_SKIP_TOLERANCE_MS = 2000;
// The server keeps the time for this many parts (MAX_UNUSED_SEC in classes/local/progress_manager.php).
const MAX_PENDING = 200;
// Matches the server's join rule: parts of half a second or less between watched parts do not count as gaps.
const JOIN_GAP_MS = 500;
const MIN_DURATION_MS = 1000;
const MAX_DURATION_MS = 86400000;
const CHAPTER_ALLOWANCE_MS = 1000;
const TRANSCRIPT_SEARCH_THROTTLE_MS = 150;
const FAILED_SENDS_BEFORE_NOTICE = 3;

const REFUSAL_STRINGS = {
    invalid: 'refused_invalid',
    skip: 'refused_skip',
    clock: 'refused_clock',
    untracked: 'refused_untracked',
};

/**
 * Create the appropriate media adapter for the configured source type.
 *
 * @param {HTMLElement} root Player root container.
 * @param {Object} config Parsed config object.
 * @returns {Object|null}
 */
const createMedia = (root, config) => {
    const sourcetype = config.sourcetype || 'upload';
    if (sourcetype === 'youtube') {
        return createYouTubeMedia(root, config);
    }
    if (sourcetype === 'vimeo') {
        return createVimeoMedia(root, config);
    }
    return createHtml5Media(root, config);
};

/**
 * Format milliseconds as M:SS or H:MM:SS for teacher duration messages.
 *
 * @param {number} ms Duration in milliseconds.
 * @returns {string}
 */
const formatDuration = (ms) => {
    const totalSec = Math.max(0, Math.round(ms / 1000));
    const hours = Math.floor(totalSec / 3600);
    const minutes = Math.floor((totalSec % 3600) / 60);
    const seconds = totalSec % 60;
    if (hours > 0) {
        return `${hours}:${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
    }
    return `${minutes}:${String(seconds).padStart(2, '0')}`;
};

/**
 * Generate a 32-character hexadecimal token once per page load.
 *
 * @returns {string}
 */
const generatePageToken = () => {
    const bytes = new Uint8Array(16);
    window.crypto.getRandomValues(bytes);
    return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
};

/**
 * Send keepalive batches to Moodle's AJAX service when the page closes.
 *
 * @param {string} url Service URL with sesskey.
 * @param {Array<Object>} calls JSON-RPC request array.
 */
const postKeepalive = async(url, calls) => {
    try {
        await window.fetch(url, {
            method: 'POST',
            keepalive: true,
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(calls),
        });
    } catch {
        // Ignore network errors while unloading the page.
    }
};

/**
 * Compute unwatched gaps between 0 and durationms from merged ranges.
 *
 * @param {Array<Object>} ranges List of {startms, endms} objects.
 * @param {number} durationms Total video duration in milliseconds.
 * @returns {Array<Object>} List of {startms, endms} gaps.
 */
const computeGaps = (ranges, durationms) => {
    if (durationms <= 0) {
        return [];
    }
    let cursor = 0;
    const gaps = [];
    for (const range of ranges) {
        if (range.startms >= durationms) {
            break;
        }
        if (Math.min(range.startms, durationms) - cursor > JOIN_GAP_MS) {
            gaps.push({startms: cursor, endms: Math.min(range.startms, durationms)});
        }
        cursor = Math.max(cursor, Math.min(range.endms, durationms));
    }
    if (durationms - cursor > JOIN_GAP_MS) {
        gaps.push({startms: cursor, endms: durationms});
    }
    return gaps;
};

/**
 * Pick the first gap at or after currentms, wrapping to the first gap if none follows.
 *
 * @param {Array<Object>} gaps Unwatched gaps.
 * @param {number} currentms Current playback position in milliseconds.
 * @returns {Object|null} Gap object or null if none exist.
 */
const findNextGap = (gaps, currentms) => {
    if (gaps.length === 0) {
        return null;
    }
    for (const gap of gaps) {
        if (gap.endms > currentms) {
            return gap;
        }
    }
    return gaps[0];
};

/**
 * Compute watched milliseconds inside [startms, endms) from sorted ranges.
 *
 * @param {Array<Object>} ranges List of {startms, endms} objects.
 * @param {number} startms Span start in milliseconds.
 * @param {number} endms Span end in milliseconds.
 * @returns {number}
 */
const coveredMs = (ranges, startms, endms) => {
    if (endms <= startms) {
        return 0;
    }
    let covered = 0;
    for (const range of ranges) {
        if (range.endms <= startms) {
            continue;
        }
        if (range.startms >= endms) {
            break;
        }
        const overlapStart = Math.max(startms, range.startms);
        const overlapEnd = Math.min(endms, range.endms);
        if (overlapEnd > overlapStart) {
            covered += (overlapEnd - overlapStart);
        }
    }
    return covered;
};

/**
 * Determine whether a chapter span counts as watched in full (1000 ms allowance).
 *
 * @param {Array<Object>} ranges List of {startms, endms} objects.
 * @param {number} startms Chapter start in milliseconds.
 * @param {number} endms Chapter end in milliseconds.
 * @returns {boolean}
 */
const isChapterWatchedInFull = (ranges, startms, endms) => {
    if (endms <= startms) {
        return false;
    }
    const covered = coveredMs(ranges, startms, endms);
    return covered > 0 && covered >= ((endms - startms) - CHAPTER_ALLOWANCE_MS);
};

/**
 * Find the startms of the chapter currently playing at currentMs, or null if before the first.
 *
 * @param {Array<Object>} chapters Chapter objects with startms and endms.
 * @param {number} currentMs Current playback position in milliseconds.
 * @returns {number|null}
 */
const findCurrentChapterStartMs = (chapters, currentMs) => {
    let active = null;
    for (const chapter of chapters) {
        if (chapter.startms <= currentMs) {
            active = chapter.startms;
        } else {
            break;
        }
    }
    return active;
};

/**
 * Update aria-current and visual highlight on the chapter list for the current playback position.
 *
 * @param {Object} dom Cached DOM elements.
 * @param {Array<Object>|undefined} chapters Configured chapters.
 * @param {number} currentMs Current playback position in milliseconds.
 */
const updateCurrentChapter = (dom, chapters, currentMs) => {
    if (!dom.chapterButtons.length || !chapters || chapters.length === 0) {
        return;
    }
    const activeStartMs = findCurrentChapterStartMs(chapters, currentMs);
    for (const btn of dom.chapterButtons) {
        const isCurrent = activeStartMs !== null && Number(btn.dataset.startms) === activeStartMs;
        btn.classList.toggle('mod-hndvideo-chapter-current', isCurrent);
        if (isCurrent) {
            btn.setAttribute('aria-current', 'true');
        } else {
            btn.removeAttribute('aria-current');
        }
    }
};

/**
 * Update watched check indicators on chapter buttons from merged watched ranges.
 *
 * @param {Object} dom Cached DOM elements.
 * @param {Array<Object>} ranges List of {startms, endms} ranges.
 * @param {Array<Object>|undefined} chapters Configured chapters.
 */
const updateChaptersWatched = (dom, ranges, chapters) => {
    if (!dom.chapterButtons.length || !chapters || chapters.length === 0) {
        return;
    }
    for (const btn of dom.chapterButtons) {
        const startms = Number(btn.dataset.startms);
        const chapter = chapters.find((ch) => ch.startms === startms);
        if (!chapter) {
            continue;
        }
        const badge = btn.querySelector('[data-region="chapter-watched"]');
        if (badge) {
            const watched = isChapterWatchedInFull(ranges, chapter.startms, chapter.endms);
            badge.classList.toggle('d-none', !watched);
        }
    }
};

/**
 * Attach chapter button click handlers and playback listeners for current-chapter highlights.
 *
 * @param {Object} media Media adapter.
 * @param {Object} config Player config.
 * @param {Object} dom Cached DOM elements.
 * @param {Function} jumpHandler Function accepting target position in milliseconds.
 */
const bindChapterList = (media, config, dom, jumpHandler) => {
    if (!config.chapters || config.chapters.length === 0 || dom.chapterButtons.length === 0) {
        return;
    }
    for (const btn of dom.chapterButtons) {
        btn.addEventListener('click', () => {
            const startMs = Number(btn.dataset.startms);
            if (Number.isFinite(startMs)) {
                jumpHandler(startMs);
            }
        });
    }
    media.on('timeupdate', () => updateCurrentChapter(dom, config.chapters, media.getCurrentMs()));
    media.on('seeked', () => updateCurrentChapter(dom, config.chapters, media.getCurrentMs()));
};

/**
 * Binary-search cues sorted by startms for the cue active at currentMs, or -1 in a gap.
 *
 * @param {Array<Object>} cues Cue descriptors sorted by startms.
 * @param {number} currentMs Current playback position in milliseconds.
 * @returns {number} Matching cue index or -1.
 */
const findCurrentCueIndex = (cues, currentMs) => {
    let low = 0;
    let high = cues.length - 1;
    let candidate = -1;
    while (low <= high) {
        const mid = Math.floor((low + high) / 2);
        if (cues[mid].startms <= currentMs) {
            candidate = mid;
            low = mid + 1;
        } else {
            high = mid - 1;
        }
    }
    if (candidate !== -1 && currentMs < cues[candidate].endms) {
        return candidate;
    }
    return -1;
};

/**
 * Scroll the transcript list container so the active cue button stays visible without moving the page.
 *
 * @param {Object} dom Cached DOM elements.
 * @param {HTMLElement} btn Active cue button element.
 * @param {boolean} pointerOverList Whether the pointer is currently over the list.
 */
const scrollCueIntoList = (dom, btn, pointerOverList) => {
    const list = dom.transcriptList;
    const details = dom.transcript;
    if (!list || !details || !details.open) {
        return;
    }
    if (dom.transcriptSearch && dom.transcriptSearch.value.trim() !== '') {
        return;
    }
    if (pointerOverList || list.contains(document.activeElement)) {
        return;
    }
    const listRect = list.getBoundingClientRect();
    const itemRect = btn.getBoundingClientRect();
    if (itemRect.top < listRect.top) {
        list.scrollTop -= (listRect.top - itemRect.top);
    } else if (itemRect.bottom > listRect.bottom) {
        list.scrollTop += (itemRect.bottom - listRect.bottom);
    }
};

/**
 * Bind throttled case-insensitive transcript search and polite live-region announcements.
 *
 * @param {Object} dom Cached DOM elements.
 * @param {Array<Object>} cues Cue descriptors with item and textLower.
 */
const bindTranscriptSearch = (dom, cues) => {
    if (!dom.transcriptSearch) {
        return;
    }

    prefetchStrings('mod_hndvideo', [
        'transcript_found_many', 'transcript_found_none', 'transcript_found_one',
    ]);

    let lastRun = 0;
    let timerId = null;
    let searchToken = 0;

    const announceMatches = async(matches, token) => {
        if (!dom.transcriptStatus) {
            return;
        }
        let message = '';
        if (matches === 0) {
            message = await getString('transcript_found_none', 'mod_hndvideo');
        } else if (matches === 1) {
            message = await getString('transcript_found_one', 'mod_hndvideo');
        } else {
            message = await getString('transcript_found_many', 'mod_hndvideo', matches);
        }
        if (token === searchToken) {
            dom.transcriptStatus.textContent = message;
        }
    };

    const runSearch = () => {
        const query = dom.transcriptSearch.value.trim().toLocaleLowerCase();
        searchToken += 1;
        const token = searchToken;
        if (query === '') {
            for (const cue of cues) {
                cue.item.classList.remove('d-none');
            }
            if (dom.transcriptStatus) {
                dom.transcriptStatus.textContent = '';
            }
            return;
        }
        let matches = 0;
        for (const cue of cues) {
            const matched = cue.textLower.includes(query);
            cue.item.classList.toggle('d-none', !matched);
            if (matched) {
                matches += 1;
            }
        }
        announceMatches(matches, token);
    };

    const scheduleSearch = () => {
        const now = Date.now();
        const elapsed = now - lastRun;
        if (elapsed >= TRANSCRIPT_SEARCH_THROTTLE_MS) {
            if (timerId !== null) {
                window.clearTimeout(timerId);
                timerId = null;
            }
            lastRun = now;
            runSearch();
        } else if (timerId === null) {
            timerId = window.setTimeout(() => {
                timerId = null;
                lastRun = Date.now();
                runSearch();
            }, TRANSCRIPT_SEARCH_THROTTLE_MS - elapsed);
        }
    };

    dom.transcriptSearch.addEventListener('input', scheduleSearch);
    dom.transcriptSearch.addEventListener('search', scheduleSearch);
};

/**
 * Attach transcript cue jump handlers, search filtering, active-cue highlights, and list auto-scrolling.
 *
 * @param {Object} media Media adapter.
 * @param {Object} dom Cached DOM elements.
 * @param {Function} jumpHandler Function accepting target position in milliseconds.
 * @returns {Function} Updater accepting current position in milliseconds.
 */
const bindTranscript = (media, dom, jumpHandler) => {
    if (!dom.transcript || dom.cueButtons.length === 0) {
        return () => null;
    }

    const cues = dom.cueButtons.map((btn) => {
        const textEl = btn.querySelector('.mod-hndvideo-transcript-text');
        return {
            btn,
            item: btn.closest('[data-region="transcript-item"]') || btn.parentElement,
            startms: Number(btn.dataset.startms),
            endms: Number(btn.dataset.endms),
            textLower: (textEl ? textEl.textContent : btn.textContent).toLocaleLowerCase(),
        };
    });

    let activeIndex = -1;
    let pointerOverList = false;

    if (dom.transcriptList) {
        dom.transcriptList.addEventListener('mouseenter', () => {
            pointerOverList = true;
        });
        dom.transcriptList.addEventListener('mouseleave', () => {
            pointerOverList = false;
        });
    }

    const updateCurrentCue = (currentMs) => {
        const nextIndex = findCurrentCueIndex(cues, currentMs);
        if (nextIndex === activeIndex) {
            return;
        }
        if (activeIndex !== -1) {
            const prevBtn = cues[activeIndex].btn;
            prevBtn.classList.remove('mod-hndvideo-transcript-current');
            prevBtn.removeAttribute('aria-current');
        }
        activeIndex = nextIndex;
        if (activeIndex !== -1) {
            const nextBtn = cues[activeIndex].btn;
            nextBtn.classList.add('mod-hndvideo-transcript-current');
            nextBtn.setAttribute('aria-current', 'true');
            scrollCueIntoList(dom, nextBtn, pointerOverList);
        }
    };

    for (const cue of cues) {
        cue.btn.addEventListener('click', () => {
            if (Number.isFinite(cue.startms)) {
                jumpHandler(cue.startms);
            }
        });
    }

    dom.transcript.addEventListener('toggle', () => {
        if (dom.transcript.open && activeIndex !== -1) {
            scrollCueIntoList(dom, cues[activeIndex].btn, pointerOverList);
        }
    });

    bindTranscriptSearch(dom, cues);

    media.on('timeupdate', () => updateCurrentCue(media.getCurrentMs()));
    media.on('seeked', () => updateCurrentCue(media.getCurrentMs()));
    if (media.getCurrentMs() > 0) {
        updateCurrentCue(media.getCurrentMs());
    }

    return updateCurrentCue;
};

/**
 * Format a rate percentage (e.g. 150) into human-readable multiplier (e.g. "1.5").
 *
 * @param {number} rate Rate percentage (100 = 1x).
 * @returns {string}
 */
const formatRate = (rate) => String(Math.round(rate) / 100);

/**
 * Call mod_hndvideo_start_watching web service.
 *
 * @param {number} cmid Course module ID.
 * @returns {Promise}
 */
const callStartWatching = (cmid) => fetchMany([{
    methodname: 'mod_hndvideo_start_watching',
    args: {cmid},
}])[0];

/**
 * Call mod_hndvideo_report_watched web service.
 *
 * @param {number} cmid Course module ID.
 * @param {Array<Object>} segments Segments array.
 * @param {number} positionms Current playback position in milliseconds.
 * @param {string} pagetoken Per-page token for duplicate detection.
 * @param {number} batchno Sequential batch number within this page.
 * @returns {Promise}
 */
const callReportWatched = (cmid, segments, positionms, pagetoken, batchno) => fetchMany([{
    methodname: 'mod_hndvideo_report_watched',
    args: {cmid, segments, positionms, pagetoken, batchno},
}])[0];

/**
 * Call mod_hndvideo_set_duration web service.
 *
 * @param {number} cmid Course module ID.
 * @param {number} durationms Detected video duration in milliseconds.
 * @returns {Promise}
 */
const callSetDuration = (cmid, durationms) => fetchMany([{
    methodname: 'mod_hndvideo_set_duration',
    args: {cmid, durationms},
}])[0];

/**
 * Update the live-region message element with plain alert messages.
 *
 * @param {HTMLElement|null} container Message container.
 * @param {Array<string>} messages Messages to display.
 */
const renderMessages = (container, messages) => {
    if (!container) {
        return;
    }
    container.textContent = '';
    for (const text of messages) {
        const div = document.createElement('div');
        div.className = 'alert alert-info py-2 px-3 mb-2';
        div.textContent = text;
        container.appendChild(div);
    }
};

/**
 * Resolve human-readable refusal messages from server segment results.
 *
 * @param {Array<Object>} results Server results array.
 * @param {Array<Object>} sentSegments Segments sent in the batch.
 * @param {number} maxspeed Configured maximum speed percentage.
 * @param {boolean} cangoback Whether "Go to the next part you have not watched" leads to where counting stopped.
 * @returns {Promise<Array<string>>}
 */
const resolveRefusalMessages = async(results, sentSegments, maxspeed, cangoback) => {
    const seen = new Set();
    const messages = [];
    for (let i = 0; i < results.length; i++) {
        const result = results[i];
        if (result.accepted || !result.reason || seen.has(result.reason)) {
            continue;
        }
        seen.add(result.reason);
        if (result.reason === 'speed') {
            const sentRate = sentSegments[i] ? sentSegments[i].rate : maxspeed;
            messages.push(await getString('refused_speed', 'mod_hndvideo', {
                rate: formatRate(sentRate),
                maxspeed: formatRate(maxspeed),
            }));
        } else if (result.reason === 'clock' && cangoback) {
            messages.push(await getString('refused_clock_goback', 'mod_hndvideo'));
        } else if (Object.prototype.hasOwnProperty.call(REFUSAL_STRINGS, result.reason)) {
            messages.push(await getString(REFUSAL_STRINGS[result.reason], 'mod_hndvideo'));
        }
    }
    return messages;
};

/**
 * Render watched ranges, percentage text, ARIA label, next-unwatched button, and chapter ticks.
 *
 * @param {Object} dom Cached DOM elements.
 * @param {Object} state Mutable player state.
 * @param {number} durationms Total video duration in milliseconds.
 * @param {Array<Object>|undefined} chapters Configured chapters.
 * @returns {Promise<void>}
 */
const updateProgressUI = async(dom, state, durationms, chapters) => {
    if (dom.trackBar && durationms > 0) {
        for (const seg of dom.trackBar.querySelectorAll('.mod-hndvideo-track-segment')) {
            seg.remove();
        }
        for (const range of state.ranges) {
            const leftPct = Math.round(((range.startms * 100) / durationms) * 10000) / 10000;
            const widthPct = Math.round((((range.endms - range.startms) * 100) / durationms) * 10000) / 10000;
            if (widthPct > 0) {
                const seg = document.createElement('div');
                seg.className = 'progress-bar mod-hndvideo-track-segment';
                seg.style.left = `${leftPct}%`;
                seg.style.width = `${widthPct}%`;
                dom.trackBar.appendChild(seg);
            }
        }
    }

    updateChaptersWatched(dom, state.ranges, chapters);

    if (dom.watchedText) {
        dom.watchedText.textContent = await getString('watched_percent', 'mod_hndvideo', state.percent);
    }
    if (dom.activeMinutesText) {
        // Match the report: a few seconds of watching is "less than 1 min", not "0 min".
        if (state.activems > 0 && state.activems < 60000) {
            dom.activeMinutesText.textContent = await getString('active_minutes_lessthan1', 'mod_hndvideo');
        } else {
            const activeMinutes = Math.floor(state.activems / 60000);
            dom.activeMinutesText.textContent = await getString('active_minutes', 'mod_hndvideo', activeMinutes);
        }
    }

    const gaps = computeGaps(state.ranges, durationms);
    let aria = '';
    if (gaps.length === 0) {
        aria = await getString('progress_aria_all_watched', 'mod_hndvideo', state.percent);
    } else if (gaps.length === 1) {
        aria = await getString('progress_aria_part_remaining', 'mod_hndvideo', {percent: state.percent, gaps: 1});
    } else {
        aria = await getString('progress_aria_parts_remaining', 'mod_hndvideo', {
            percent: state.percent,
            gaps: gaps.length,
        });
    }

    if (dom.trackBar) {
        dom.trackBar.setAttribute('aria-label', aria);
    }
    if (dom.progressSr) {
        dom.progressSr.textContent = aria;
    }
    if (dom.nextBtn) {
        dom.nextBtn.classList.toggle('d-none', gaps.length === 0);
    }
};

/**
 * Collect player DOM references inside the root element.
 *
 * @param {HTMLElement} root Player root element.
 * @returns {Object}
 */
const queryDom = (root) => ({
    messages: root.querySelector('[data-region="messages"]'),
    savingNotice: root.querySelector('[data-region="saving-notice"]'),
    trackBar: root.querySelector('[data-region="track-bar"]'),
    progressSr: root.querySelector('[data-region="progress-sr"]'),
    watchedText: root.querySelector('[data-region="watched-text"]'),
    activeMinutesText: root.querySelector('[data-region="active-minutes-text"]'),
    nextBtn: root.querySelector('[data-action="next-unwatched"]'),
    restartBtn: root.querySelector('[data-action="restart"]'),
    resumeBanner: root.querySelector('[data-region="resume-banner"]'),
    durationNotice: root.querySelector('[data-region="duration-notice"]'),
    chapterButtons: Array.from(root.querySelectorAll('[data-action="jump-chapter"]')),
    transcript: root.querySelector('[data-region="transcript"]'),
    transcriptSearch: root.querySelector('[data-region="transcript-search"]'),
    transcriptStatus: root.querySelector('[data-region="transcript-status"]'),
    transcriptList: root.querySelector('[data-region="transcript-list"]'),
    cueButtons: Array.from(root.querySelectorAll('[data-action="jump-cue"]')),
});

/**
 * Create a single-shot duration reporter for teachers viewing non-upload activities.
 *
 * @param {Object} media Media adapter.
 * @param {Object} config Player config.
 * @param {Object} dom DOM element map.
 * @returns {Object}
 */
const createDurationReporter = (media, config, dom) => {
    let called = false;

    const check = async() => {
        if (called || !config.canmanage || config.sourcetype === 'upload' || config.isguest) {
            return;
        }
        const detectedMs = Math.round(media.getDurationMs());
        if (!Number.isFinite(detectedMs) || detectedMs < MIN_DURATION_MS || detectedMs > MAX_DURATION_MS) {
            return;
        }
        called = true;
        const previousMs = Number(config.durationms) || 0;
        try {
            const response = await callSetDuration(config.cmid, detectedMs);
            if (!response.changed) {
                return;
            }
            const formatted = formatDuration(response.durationms);
            const key = previousMs === 0 ? 'length_saved' : 'length_corrected';
            const msg = await getString(key, 'mod_hndvideo', formatted);
            renderMessages(dom.messages, [msg]);
            if (previousMs === 0 && dom.durationNotice) {
                dom.durationNotice.classList.add('d-none');
            }
            config.durationms = response.durationms;
        } catch {
            // Keep silent on transient duration update failure.
        }
    };

    return {check};
};

/**
 * Create mutable tracking state for a tracked learner session.
 *
 * @param {Object} media Media adapter.
 * @param {Object} config Player config.
 * @returns {Object}
 */
const createTrackingState = (media, config) => ({
    ranges: config.ranges || [],
    percent: config.percent || 0,
    activems: config.activems || 0,
    frontierms: config.frontierms || 0,
    complete: Boolean(config.complete),
    localFrontierMs: config.frontierms || 0,
    activeStartMs: null,
    lastPlayMs: 0,
    currentRate: media.getRate(),
    pending: [],
    inflightBatch: null,
    pageToken: generatePageToken(),
    nextBatchNo: 1,
    sessionStarted: false,
    startPromise: null,
    sending: false,
    failedSends: 0,
    savingNoticeShown: false,
    refusalMessage: null,
    programmaticSeek: false,
    resumedApplied: false,
    pausedByHidden: false,
    playedWhileHidden: false,
});

/**
 * Attach segment tracking, skip protection, visibility handling, and UI controls.
 *
 * @param {Object} media Media adapter.
 * @param {Object} config Player config.
 * @param {Object} dom DOM references.
 * @param {Object} durationReporter Duration reporter instance.
 */
const bindTracking = (media, config, dom, durationReporter) => {
    const state = createTrackingState(media, config);

    // Start the session as soon as the player is ready, so a slow server has answered before watching
    // begins and the server's clock already covers the first part watched.
    state.sessionStarted = true;
    // Watching is still sent when this call fails: opening the page has already started the learner's record.
    state.startPromise = callStartWatching(config.cmid).catch(() => null);
    prefetchStrings('mod_hndvideo', [
        'activity_completed', 'hidden_not_counted', 'not_saving', 'paused_hidden', 'refused_clock',
        'refused_clock_goback', 'refused_invalid', 'refused_skip', 'refused_speed', 'refused_untracked', 'skip_blocked',
        'speed_warning',
    ]);

    const closeActiveSegment = (endMs) => {
        if (state.activeStartMs === null) {
            return;
        }
        const start = state.activeStartMs;
        const end = Math.max(start, endMs);
        state.activeStartMs = null;
        if (end > start && state.pending.length < MAX_PENDING) {
            state.pending.push({startms: start, endms: end, rate: state.currentRate});
        }
    };

    const openActiveSegment = () => {
        if (state.activeStartMs !== null) {
            return;
        }
        if (!media.isPaused() && !media.isEnded() && (!document.hidden || media.isPictureInPicture())) {
            const nowMs = media.getCurrentMs();
            const aheadMs = nowMs - state.localFrontierMs;
            // A busy browser can say late that the video plays, and a move of up to a second ahead is allowed. Where
            // skipping is not allowed, such a small gap would keep the furthest point where it is and the rest would
            // be refused. So counting starts at that point. The server's clock still limits how much can count.
            const closegap = config.noskip && aheadMs > JOIN_GAP_MS && aheadMs <= SERVER_SKIP_TOLERANCE_MS;
            state.activeStartMs = closegap ? state.localFrontierMs : nowMs;
            state.lastPlayMs = nowMs;
        }
    };

    const seekProgrammatically = (targetMs) => {
        state.programmaticSeek = true;
        media.seekMs(targetMs);
        state.lastPlayMs = targetMs;
    };

    // This notice has its own place on the page, so it stays until a send works, whatever else the page has to say.
    const noteFailedSend = async() => {
        state.failedSends += 1;
        if (state.failedSends < FAILED_SENDS_BEFORE_NOTICE || state.savingNoticeShown) {
            return;
        }
        const text = await getString('not_saving', 'mod_hndvideo');
        // A send may have worked while the text was loading.
        if (state.failedSends >= FAILED_SENDS_BEFORE_NOTICE) {
            state.savingNoticeShown = true;
            renderMessages(dom.savingNotice, [text]);
        }
    };

    const noteSuccessfulSend = () => {
        state.failedSends = 0;
        if (state.savingNoticeShown) {
            state.savingNoticeShown = false;
            renderMessages(dom.savingNotice, []);
        }
    };

    const flushPending = async() => {
        if (state.sending || (!state.inflightBatch && state.pending.length === 0)) {
            return;
        }
        state.sending = true;
        try {
            if (state.startPromise) {
                await state.startPromise;
            }
            if (!state.inflightBatch) {
                const segments = state.pending.splice(0, MAX_BATCH_SIZE);
                const batchno = state.nextBatchNo;
                state.nextBatchNo += 1;
                state.inflightBatch = {segments, batchno, positionms: media.getCurrentMs()};
            }
            const batch = state.inflightBatch;
            const response = await callReportWatched(
                config.cmid,
                batch.segments,
                batch.positionms,
                state.pageToken,
                batch.batchno
            );
            state.inflightBatch = null;
            noteSuccessfulSend();
            state.ranges = response.ranges;
            state.percent = response.percent;
            state.activems = response.activems;
            state.frontierms = response.frontierms;
            // After a refusal only the server's furthest point counts, not how far the video has played on.
            const refused = response.results.some((result) => !result.accepted && result.reason !== 'duplicate');
            state.localFrontierMs = refused
                ? response.frontierms : Math.max(state.localFrontierMs, response.frontierms);

            const justCompleted = !state.complete && Boolean(response.complete);
            state.complete = Boolean(response.complete);

            await updateProgressUI(dom, state, config.durationms, config.chapters);
            const cangoback = Boolean(config.noskip) && computeGaps(state.ranges, config.durationms).length > 0;
            const messages = await resolveRefusalMessages(response.results, batch.segments, config.maxspeed, cangoback);
            if (justCompleted && messages.length === 0) {
                messages.push(await getString('activity_completed', 'mod_hndvideo'));
            }
            if (messages.length > 0) {
                renderMessages(dom.messages, messages);
                state.refusalMessage = refused && dom.messages ? dom.messages.firstElementChild : null;
            } else if (state.refusalMessage && response.results.some((result) => result.accepted)) {
                // Watching counts again. Another message may have taken the place of the refusal since; that one stays.
                if (state.refusalMessage.isConnected) {
                    renderMessages(dom.messages, []);
                }
                state.refusalMessage = null;
            }
            state.sending = false;
            if (state.pending.length > 0) {
                flushPending();
            }
        } catch {
            // Keep the unanswered batch with its batch number so the next send repeats it first.
            state.sending = false;
            await noteFailedSend();
        }
    };

    const handlePageHidden = () => {
        const wasPlaying = !media.isPaused() && !media.isEnded();
        closeActiveSegment(media.getCurrentMs());
        if (config.pausehidden) {
            if (wasPlaying) {
                state.pausedByHidden = true;
                media.pause();
            }
        } else if (wasPlaying) {
            state.playedWhileHidden = true;
        }
        flushPending();
    };

    const handlePageVisible = async() => {
        const pausedByHidden = state.pausedByHidden;
        state.pausedByHidden = false;
        // With the pause setting on, the learner may still have pressed play while the page was hidden.
        if (config.pausehidden && !state.playedWhileHidden) {
            if (pausedByHidden) {
                renderMessages(dom.messages, [await getString('paused_hidden', 'mod_hndvideo')]);
            }
            return;
        }
        if (state.playedWhileHidden) {
            state.playedWhileHidden = false;
            // What played while hidden did not count, so a learner who may not skip goes back to the
            // furthest point that did.
            if (config.noskip && media.getCurrentMs() > state.localFrontierMs + SKIP_TOLERANCE_MS) {
                seekProgrammatically(state.localFrontierMs);
            }
            renderMessages(dom.messages, [await getString('hidden_not_counted', 'mod_hndvideo')]);
        }
        // A part that kept counting in picture-in-picture is still open; starting a new one would lose it.
        openActiveSegment();
    };

    const sendOnPageHide = () => {
        closeActiveSegment(state.lastPlayMs);
        const posMs = media.getCurrentMs();
        const calls = [];
        if (state.inflightBatch) {
            calls.push({
                index: calls.length,
                methodname: 'mod_hndvideo_report_watched',
                args: {
                    cmid: config.cmid,
                    segments: state.inflightBatch.segments,
                    positionms: posMs,
                    pagetoken: state.pageToken,
                    batchno: state.inflightBatch.batchno,
                },
            });
        }
        if (state.pending.length > 0) {
            const nextSegments = state.pending.splice(0, MAX_BATCH_SIZE);
            const nextBatchNo = state.nextBatchNo;
            state.nextBatchNo += 1;
            calls.push({
                index: calls.length,
                methodname: 'mod_hndvideo_report_watched',
                args: {
                    cmid: config.cmid,
                    segments: nextSegments,
                    positionms: posMs,
                    pagetoken: state.pageToken,
                    batchno: nextBatchNo,
                },
            });
        }
        if (calls.length === 0) {
            return;
        }
        const url = `${Config.wwwroot}/lib/ajax/service.php?sesskey=${Config.sesskey}&info=mod_hndvideo_report_watched`;
        postKeepalive(url, calls);
    };

    const checkSpeedWarning = async() => {
        if (state.currentRate > config.maxspeed) {
            renderMessages(dom.messages, [await getString('speed_warning', 'mod_hndvideo', formatRate(config.maxspeed))]);
        }
    };

    const blockSkipIfNeeded = async(targetMs) => {
        if (config.noskip && targetMs > state.localFrontierMs + SKIP_TOLERANCE_MS) {
            seekProgrammatically(state.localFrontierMs);
            renderMessages(dom.messages, [await getString('skip_blocked', 'mod_hndvideo')]);
            return true;
        }
        return false;
    };

    let updateTranscriptCue = null;

    const jumpTo = async(targetMs) => {
        let seekMs = targetMs;
        let blocked = false;
        if (config.noskip && seekMs > state.localFrontierMs + SKIP_TOLERANCE_MS) {
            seekMs = state.localFrontierMs;
            blocked = true;
        }
        closeActiveSegment(state.lastPlayMs);
        seekProgrammatically(seekMs);
        updateCurrentChapter(dom, config.chapters, seekMs);
        if (updateTranscriptCue) {
            updateTranscriptCue(seekMs);
        }
        if (blocked) {
            renderMessages(dom.messages, [await getString('skip_blocked', 'mod_hndvideo')]);
        }
    };

    if (!state.resumedApplied && config.shouldresume && config.lastpositionms > 0) {
        state.resumedApplied = true;
        seekProgrammatically(config.lastpositionms);
    }

    if (dom.restartBtn) {
        dom.restartBtn.addEventListener('click', () => {
            state.activeStartMs = null;
            if (media.getCurrentMs() > 0) {
                seekProgrammatically(0);
            } else {
                state.lastPlayMs = 0;
            }
            updateCurrentChapter(dom, config.chapters, 0);
            if (updateTranscriptCue) {
                updateTranscriptCue(0);
            }
            if (dom.resumeBanner) {
                dom.resumeBanner.classList.add('d-none');
            }
        });
    }

    if (dom.nextBtn) {
        dom.nextBtn.addEventListener('click', () => {
            const gaps = computeGaps(state.ranges, config.durationms);
            const target = findNextGap(gaps, media.getCurrentMs());
            if (!target) {
                return;
            }
            jumpTo(target.startms);
        });
    }

    bindChapterList(media, config, dom, jumpTo);
    updateTranscriptCue = bindTranscript(media, dom, jumpTo);

    media.on('playing', () => {
        durationReporter.check();
        if (!state.sessionStarted) {
            state.sessionStarted = true;
            state.startPromise = callStartWatching(config.cmid);
        }
        if (document.hidden && !media.isPictureInPicture() && !media.isPaused()) {
            state.playedWhileHidden = true;
        }
        openActiveSegment();
        checkSpeedWarning();
    });

    media.on('timeupdate', () => {
        durationReporter.check();
        if (document.hidden && !media.isPictureInPicture() && !media.isPaused() && !config.pausehidden) {
            state.playedWhileHidden = true;
        }
        if (!media.isPaused() && !media.isEnded() && state.activeStartMs !== null) {
            state.lastPlayMs = media.getCurrentMs();
            // Playing on from a watched part moves the point the learner may skip to.
            if (state.activeStartMs <= state.localFrontierMs + SKIP_TOLERANCE_MS) {
                state.localFrontierMs = Math.max(state.localFrontierMs, state.lastPlayMs);
            }
        }
    });

    media.on('pause', () => {
        closeActiveSegment(media.getCurrentMs());
        flushPending();
    });

    media.on('ended', () => {
        const endMs = Math.min(config.durationms, media.getCurrentMs());
        closeActiveSegment(endMs);
        flushPending();
    });

    media.on('ratechange', () => {
        const newRate = media.getRate();
        if (newRate !== state.currentRate) {
            closeActiveSegment(media.getCurrentMs());
            state.currentRate = newRate;
            openActiveSegment();
            checkSpeedWarning();
        }
    });

    media.on('seeking', async() => {
        closeActiveSegment(state.lastPlayMs);
        if (state.programmaticSeek) {
            return;
        }
        await blockSkipIfNeeded(media.getCurrentMs());
    });

    media.on('seeked', async() => {
        if (state.programmaticSeek) {
            state.programmaticSeek = false;
            state.lastPlayMs = media.getCurrentMs();
            openActiveSegment();
            return;
        }
        const targetMs = media.getCurrentMs();
        if (await blockSkipIfNeeded(targetMs)) {
            return;
        }
        state.lastPlayMs = targetMs;
        openActiveSegment();
    });

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            if (!media.isPictureInPicture()) {
                handlePageHidden();
            }
        } else {
            handlePageVisible();
        }
    });

    media.on('leavepictureinpicture', () => {
        if (document.hidden) {
            handlePageHidden();
        }
    });

    window.addEventListener('pagehide', sendOnPageHide);

    // On a slow connection the learner can press play before this code runs. That play was not noticed, so counting
    // starts here. Where skipping is not allowed the video goes back to the furthest counted point, or the rest would
    // be refused.
    if (!state.programmaticSeek) {
        if (config.noskip && media.getCurrentMs() > state.localFrontierMs + SKIP_TOLERANCE_MS) {
            seekProgrammatically(state.localFrontierMs);
        } else {
            openActiveSegment();
        }
    }

    window.setInterval(() => {
        if (state.activeStartMs !== null && !media.isPaused() && (!document.hidden || media.isPictureInPicture())) {
            const posMs = state.lastPlayMs;
            closeActiveSegment(posMs);
            state.activeStartMs = posMs;
        }
        flushPending();
    }, REPORT_INTERVAL_MS);
};

/**
 * Initialise a Video Progress player container.
 *
 * @param {string} containerId Root element ID.
 */
export const init = async(containerId) => {
    const root = document.getElementById(containerId);
    if (!root) {
        return;
    }

    const config = JSON.parse(root.dataset.config || '{}');
    const media = createMedia(root, config);
    if (!media) {
        return;
    }

    const dom = queryDom(root);
    const wrapper = root.querySelector('.mod-hndvideo-video-wrapper');
    if (wrapper && config.watermark) {
        initWatermark(wrapper, config.watermark, media);
    } else if (wrapper && config.fullscreenlabels) {
        // YouTube's own full screen button is off, so the player offers its own.
        initFullscreen(wrapper, config.fullscreenlabels, null);
    }

    // Shown above the player, where people look when YouTube shows its own grey "Video
    // unavailable" box; the progress bar is hidden because nothing can be watched.
    const showUnavailable = async() => {
        if (root.querySelector('[data-region="unavailable"]')) {
            return;
        }
        const key = config.canmanage ? 'video_unavailable_manage' : 'video_unavailable';
        const alert = document.createElement('div');
        alert.className = 'alert alert-warning mb-3';
        alert.setAttribute('role', 'alert');
        alert.dataset.region = 'unavailable';
        alert.textContent = await getString(key, 'mod_hndvideo');
        if (wrapper) {
            wrapper.parentNode.insertBefore(alert, wrapper);
        } else {
            root.prepend(alert);
        }
        const panel = root.querySelector('[data-region="progress-panel"]');
        if (panel) {
            panel.hidden = true;
        }
    };
    const isUnavailable = () => typeof media.isUnavailable === 'function' && media.isUnavailable();
    media.on('unavailable', showUnavailable);

    try {
        await media.ready;
    } catch {
        if (isUnavailable()) {
            return;
        }
        const msg = await getString('video_load_error', 'mod_hndvideo');
        renderMessages(dom.messages, [msg]);
        return;
    }
    if (isUnavailable()) {
        await showUnavailable();
    }

    const durationReporter = createDurationReporter(media, config, dom);
    durationReporter.check();

    if (!config.istracked) {
        if (config.canmanage && config.sourcetype !== 'upload' && !config.isguest) {
            media.on('playing', () => durationReporter.check());
            media.on('timeupdate', () => durationReporter.check());
        }
        let updateTranscriptCue = null;
        const untrackedJump = (targetMs) => {
            media.seekMs(targetMs);
            updateCurrentChapter(dom, config.chapters, targetMs);
            if (updateTranscriptCue) {
                updateTranscriptCue(targetMs);
            }
        };
        bindChapterList(media, config, dom, untrackedJump);
        updateTranscriptCue = bindTranscript(media, dom, untrackedJump);
        return;
    }

    bindTracking(media, config, dom, durationReporter);
};
