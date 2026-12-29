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
 * Automatically read video length in the teacher's browser on the module settings form.
 *
 * @module     mod_hndvideo/form_length
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getString} from 'core/str';
import {loadVimeo, loadYouTube} from 'mod_hndvideo/media/loader';

const DEBOUNCE_MS = 700;
const PROBE_TIMEOUT_MS = 15000;
const YT_RETRY_COUNT = 10;
const YT_RETRY_MS = 300;
const MIN_DURATION_SEC = 1;
const MAX_DURATION_SEC = 86400;

/**
 * Delay execution by the given number of milliseconds.
 *
 * @param {number} ms Delay in milliseconds.
 * @returns {Promise<void>}
 */
const waitMs = (ms) => new Promise((resolve) => {
    window.setTimeout(resolve, ms);
});

/**
 * Format seconds into M:SS.d or H:MM:SS.d (one decimal place) for the length input.
 *
 * @param {number} durationSec Duration in seconds.
 * @returns {string}
 */
const formatInputLength = (durationSec) => {
    const totalTenths = Math.round(durationSec * 10);
    const hours = Math.floor(totalTenths / 36000);
    const remHours = totalTenths % 36000;
    const minutes = Math.floor(remHours / 600);
    const remMinutes = remHours % 600;
    const secs = Math.floor(remMinutes / 10);
    const dec = remMinutes % 10;
    const secStr = `${String(secs).padStart(2, '0')}.${dec}`;
    if (hours > 0) {
        return `${hours}:${String(minutes).padStart(2, '0')}:${secStr}`;
    }
    return `${minutes}:${secStr}`;
};

/**
 * Format seconds into M:SS or H:MM:SS for the human-readable notice.
 *
 * @param {number} durationSec Duration in seconds.
 * @returns {string}
 */
const formatDisplayLength = (durationSec) => {
    const totalSec = Math.round(durationSec);
    const hours = Math.floor(totalSec / 3600);
    const minutes = Math.floor((totalSec % 3600) / 60);
    const secs = totalSec % 60;
    if (hours > 0) {
        return `${hours}:${String(minutes).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
    }
    return `${minutes}:${String(secs).padStart(2, '0')}`;
};

/**
 * Parse a YouTube URL client-side to extract its 11-character video ID.
 *
 * @param {string} rawLink Link value.
 * @returns {string|null}
 */
const parseYouTubeId = (rawLink) => {
    let url;
    try {
        url = new URL(rawLink);
    } catch {
        return null;
    }
    if (url.protocol !== 'http:' && url.protocol !== 'https:') {
        return null;
    }
    const host = url.hostname.toLowerCase();
    const idRegex = /^[A-Za-z0-9_-]{11}$/;
    if (['youtube.com', 'www.youtube.com', 'm.youtube.com'].includes(host)) {
        if (url.pathname === '/watch' || url.pathname === '/watch/') {
            const id = url.searchParams.get('v') || '';
            return idRegex.test(id) ? id : null;
        }
        const match = url.pathname.match(/^\/(?:embed|shorts|live)\/([A-Za-z0-9_-]{11})\/?$/);
        return match ? match[1] : null;
    }
    if (['youtu.be', 'www.youtu.be', 'm.youtu.be'].includes(host)) {
        const match = url.pathname.match(/^\/([A-Za-z0-9_-]{11})\/?$/);
        return match ? match[1] : null;
    }
    if (['youtube-nocookie.com', 'www.youtube-nocookie.com', 'm.youtube-nocookie.com'].includes(host)) {
        const match = url.pathname.match(/^\/embed\/([A-Za-z0-9_-]{11})\/?$/);
        return match ? match[1] : null;
    }
    return null;
};

/**
 * Parse a Vimeo URL client-side into an embed URL.
 *
 * @param {string} rawLink Link value.
 * @returns {string|null}
 */
const parseVimeoEmbedUrl = (rawLink) => {
    let url;
    try {
        url = new URL(rawLink);
    } catch {
        return null;
    }
    if (url.protocol !== 'http:' && url.protocol !== 'https:') {
        return null;
    }
    const host = url.hostname.toLowerCase();
    const qHash = url.searchParams.get('h');
    if (qHash !== null && !/^[a-f0-9]{6,20}$/.test(qHash)) {
        return null;
    }

    let id = null;
    let hash = qHash;
    if (host === 'player.vimeo.com') {
        const m = url.pathname.match(/^\/video\/([0-9]+)\/?$/);
        id = m ? m[1] : null;
    } else if (['vimeo.com', 'www.vimeo.com', 'm.vimeo.com'].includes(host)) {
        const mUnlisted = url.pathname.match(/^\/([0-9]+)\/([a-f0-9]{6,20})\/?$/);
        const mDirect = url.pathname.match(/^\/([0-9]+)\/?$/);
        const mChannel = url.pathname.match(/^\/channels\/[A-Za-z0-9_.-]+\/([0-9]+)\/?$/);
        const mGroup = url.pathname.match(/^\/groups\/[A-Za-z0-9_.-]+\/videos\/([0-9]+)\/?$/);
        if (mUnlisted) {
            id = mUnlisted[1];
            hash = mUnlisted[2];
        } else {
            const found = mDirect || mChannel || mGroup;
            id = found ? found[1] : null;
        }
    }
    if (!id) {
        return null;
    }
    return hash
        ? `https://player.vimeo.com/video/${id}?h=${hash}&dnt=1`
        : `https://player.vimeo.com/video/${id}?dnt=1`;
};

/**
 * Check whether a direct link is a valid https MP4/WebM URL.
 *
 * @param {string} rawLink Link value.
 * @returns {string|null}
 */
const parseDirectUrl = (rawLink) => {
    if (rawLink.length > 255) {
        return null;
    }
    let url;
    try {
        url = new URL(rawLink);
    } catch {
        return null;
    }
    if (url.protocol !== 'https:' || !/\.(?:mp4|webm)$/i.test(url.pathname)) {
        return null;
    }
    return rawLink;
};

/**
 * Create an off-screen 1x1 pixel host element for hidden embed probing.
 *
 * @returns {HTMLDivElement}
 */
const createHiddenHost = () => {
    const host = document.createElement('div');
    host.style.position = 'fixed';
    host.style.left = '-9999px';
    host.style.top = '-9999px';
    host.style.width = '1px';
    host.style.height = '1px';
    host.style.overflow = 'hidden';
    host.setAttribute('aria-hidden', 'true');
    document.body.appendChild(host);
    return host;
};

/**
 * Probe YouTube video duration using a temporary hidden 1x1 player.
 *
 * @param {string} videoId YouTube video ID.
 * @returns {Promise<number>} Duration in seconds.
 */
const probeYouTubeDuration = async(videoId) => {
    const YT = await loadYouTube();
    const host = createHiddenHost();
    const target = document.createElement('div');
    host.appendChild(target);
    let player = null;

    try {
        return await new Promise((resolve, reject) => {
            let settled = false;
            const finish = (ok, val) => {
                if (settled) {
                    return;
                }
                settled = true;
                window.clearTimeout(timer);
                if (ok) {
                    resolve(val);
                } else {
                    reject(val);
                }
            };
            const timer = window.setTimeout(() => finish(false, new Error('Timeout')), PROBE_TIMEOUT_MS);

            player = new YT.Player(target, {
                width: 1,
                height: 1,
                host: 'https://www.youtube-nocookie.com',
                videoId,
                playerVars: {rel: 0, playsinline: 1, origin: window.location.origin},
                events: {
                    onReady: async() => {
                        for (let attempt = 0; attempt <= YT_RETRY_COUNT; attempt++) {
                            const dur = player.getDuration();
                            if (Number.isFinite(dur) && dur > 0) {
                                finish(true, dur);
                                return;
                            }
                            if (attempt < YT_RETRY_COUNT) {
                                await waitMs(YT_RETRY_MS);
                            }
                        }
                        finish(false, new Error('Zero or infinite duration'));
                    },
                    onError: (ev) => {
                        const err = new Error('YouTube probe failed');
                        // 100: not found or private; 101 and 150: the owner does not allow playing
                        // on other websites (YouTube also gives 150 for some deleted videos).
                        err.unavailable = [100, 101, 150].includes(ev?.data);
                        finish(false, err);
                    },
                },
            });
        });
    } finally {
        if (player && typeof player.destroy === 'function') {
            try {
                player.destroy();
            } catch {
                // Ignore player teardown errors.
            }
        }
        host.remove();
    }
};

/**
 * Probe Vimeo video duration using a temporary hidden player.
 *
 * @param {string} embedUrl Vimeo embed URL.
 * @returns {Promise<number>} Duration in seconds.
 */
const probeVimeoDuration = async(embedUrl) => {
    const Player = await loadVimeo();
    const host = createHiddenHost();
    let player = null;

    try {
        const iframe = document.createElement('iframe');
        iframe.src = embedUrl;
        iframe.width = '1';
        iframe.height = '1';
        iframe.tabIndex = -1;
        host.appendChild(iframe);
        player = new Player(iframe);
        return await new Promise((resolve, reject) => {
            let settled = false;
            const finish = (ok, val) => {
                if (settled) {
                    return;
                }
                settled = true;
                window.clearTimeout(timer);
                if (ok) {
                    resolve(val);
                } else {
                    reject(val);
                }
            };
            const timer = window.setTimeout(() => finish(false, new Error('Timeout')), PROBE_TIMEOUT_MS);

            (async() => {
                try {
                    await player.ready();
                    const dur = await player.getDuration();
                    if (Number.isFinite(dur) && dur > 0) {
                        finish(true, dur);
                    } else {
                        finish(false, new Error('Zero or infinite duration'));
                    }
                } catch (err) {
                    finish(false, err);
                }
            })();
        });
    } finally {
        if (player && typeof player.destroy === 'function') {
            try {
                await player.destroy();
            } catch {
                // Ignore Vimeo teardown errors.
            }
        }
        host.remove();
    }
};

/**
 * Probe direct MP4 or WebM URL duration using an unattached video element.
 *
 * @param {string} url Direct video URL.
 * @returns {Promise<number>} Duration in seconds.
 */
const probeUrlDuration = (url) => new Promise((resolve, reject) => {
    const video = document.createElement('video');
    video.preload = 'metadata';
    let settled = false;

    const cleanup = () => {
        window.clearTimeout(timer);
        video.removeEventListener('loadedmetadata', onMeta);
        video.removeEventListener('error', onError);
        video.removeAttribute('src');
        video.load();
    };
    const finish = (ok, val) => {
        if (settled) {
            return;
        }
        settled = true;
        cleanup();
        if (ok) {
            resolve(val);
        } else {
            reject(val);
        }
    };
    const onMeta = () => {
        if (Number.isFinite(video.duration) && video.duration > 0) {
            finish(true, video.duration);
        } else {
            finish(false, new Error('Zero or infinite duration'));
        }
    };
    const onError = () => finish(false, new Error('Failed to load metadata'));
    const timer = window.setTimeout(() => finish(false, new Error('Timeout')), PROBE_TIMEOUT_MS);

    video.addEventListener('loadedmetadata', onMeta);
    video.addEventListener('error', onError);
    video.src = url;
});

/**
 * Probe duration for the selected source type and link.
 *
 * @param {string} sourcetype Source type.
 * @param {string} link Trimmed link value.
 * @returns {Promise<number|null>} Duration in seconds, null if link is not yet parseable.
 */
const probeDurationForSource = async(sourcetype, link) => {
    if (sourcetype === 'youtube') {
        const videoId = parseYouTubeId(link);
        return videoId ? await probeYouTubeDuration(videoId) : null;
    }
    if (sourcetype === 'vimeo') {
        const embedUrl = parseVimeoEmbedUrl(link);
        return embedUrl ? await probeVimeoDuration(embedUrl) : null;
    }
    if (sourcetype === 'url') {
        const validUrl = parseDirectUrl(link);
        return validUrl ? await probeUrlDuration(validUrl) : null;
    }
    return null;
};

/**
 * Return a text that is the same for every link to one video, or null if the link is not complete.
 *
 * @param {string} sourcetype Source type.
 * @param {string} link Trimmed link value.
 * @returns {string|null}
 */
const videoKey = (sourcetype, link) => {
    const parsers = {youtube: parseYouTubeId, vimeo: parseVimeoEmbedUrl, url: parseDirectUrl};
    const id = parsers[sourcetype] ? parsers[sourcetype](link) : null;
    return id ? `${sourcetype} ${id}` : null;
};

/**
 * Initialise automatic duration probing on the Video Progress module form.
 *
 * @param {string} savedType Saved source type, or an empty string for a new activity.
 * @param {string} savedLink Saved link, or an empty string.
 * @param {string} savedLength Saved length as the form shows it, or an empty string when it is not known.
 */
export const init = (savedType = '', savedLink = '', savedLength = '') => {
    const sourceSelect = document.querySelector('select[name="sourcetype"]');
    const linkInput = document.querySelector('input[name="sourcelink"]');
    const lengthInput = document.querySelector('input[name="length"]');
    if (!sourceSelect || !linkInput || !lengthInput) {
        return;
    }

    const statusArea = document.createElement('div');
    statusArea.className = 'form-text text-muted mt-1';
    statusArea.setAttribute('aria-live', 'polite');
    statusArea.dataset.region = 'length-status';
    lengthInput.parentNode.insertBefore(statusArea, lengthInput.nextSibling);

    // A video that cannot play on other websites is a problem the teacher must fix, so that
    // message is shown in the warning colour instead of the muted helper colour.
    const setWarning = (on) => {
        statusArea.classList.toggle('text-muted', !on);
        statusArea.classList.toggle('text-danger', on);
    };

    let debounceTimer = null;
    let activeRequestId = 0;

    const currentKey = () => videoKey(sourceSelect.value, linkInput.value.trim());
    const canAutoFill = () => lengthInput.value.trim() === '';

    // The video that the length in the field belongs to, or null when somebody typed the length. After an error
    // the form comes back with the link that was sent, so the saved length is matched with the saved link.
    const savedKey = savedLength === '' ? null : videoKey(savedType, savedLink);
    let lengthKey = null;
    if (!canAutoFill()) {
        lengthKey = savedKey !== null && lengthInput.value.trim() === savedLength ? savedKey : currentKey();
    }

    // Take the length out as soon as the link no longer names its video, so that it cannot be saved with another
    // one. The saved length comes back with the saved link.
    const matchLengthToLink = () => {
        const key = currentKey();
        if (lengthKey !== null && key !== lengthKey) {
            lengthKey = null;
            lengthInput.value = '';
            statusArea.textContent = '';
        }
        if (savedKey !== null && key === savedKey && canAutoFill()) {
            lengthKey = savedKey;
            lengthInput.value = savedLength;
            statusArea.textContent = '';
        }
    };

    const runProbe = async() => {
        const requestId = ++activeRequestId;
        const sourcetype = sourceSelect.value;
        const link = linkInput.value.trim();

        if (sourcetype === 'upload' || link === '' || !canAutoFill()) {
            if (sourcetype === 'upload' || link === '') {
                statusArea.textContent = '';
            }
            return;
        }

        try {
            const durationSec = await probeDurationForSource(sourcetype, link);
            if (requestId !== activeRequestId || !canAutoFill()) {
                return;
            }
            if (durationSec === null) {
                statusArea.textContent = '';
                return;
            }
            if (!Number.isFinite(durationSec) || durationSec < MIN_DURATION_SEC || durationSec > MAX_DURATION_SEC) {
                throw new Error('Duration out of range');
            }
            lengthKey = videoKey(sourcetype, link);
            setWarning(false);
            lengthInput.value = formatInputLength(durationSec);
            statusArea.textContent = await getString('length_found', 'mod_hndvideo', formatDisplayLength(durationSec));
        } catch (err) {
            if (requestId !== activeRequestId || !canAutoFill()) {
                return;
            }
            const unavailable = Boolean(err && err.unavailable);
            setWarning(unavailable);
            statusArea.textContent = await getString(unavailable ? 'length_unavailable' : 'length_not_found', 'mod_hndvideo');
        }
    };

    const scheduleProbe = () => {
        window.clearTimeout(debounceTimer);
        debounceTimer = window.setTimeout(runProbe, DEBOUNCE_MS);
    };

    lengthInput.addEventListener('input', () => {
        lengthKey = null;
        activeRequestId += 1;
        statusArea.textContent = '';
    });

    // A length that belongs to another link can read the same as the saved one. Write it another way (2:00.0 for 2:00),
    // or it would be taken for the saved length and taken out when the form comes back with an error.
    lengthInput.form.addEventListener('submit', () => {
        const length = lengthInput.value.trim();
        if (savedKey !== null && lengthKey !== savedKey && length === savedLength && !/\.\d{3}$/.test(length)) {
            lengthInput.value = length + (length.includes('.') ? '0' : '.0');
        }
    });

    linkInput.addEventListener('input', () => {
        // An answer about the link before this change must not fill the field.
        activeRequestId += 1;
        matchLengthToLink();
        scheduleProbe();
    });
    sourceSelect.addEventListener('change', () => {
        activeRequestId += 1;
        statusArea.textContent = '';
        matchLengthToLink();
        if (sourceSelect.value !== 'upload' && linkInput.value.trim() !== '' && canAutoFill()) {
            scheduleProbe();
        }
    });

    matchLengthToLink();
    // The form can open with a link and no length, for example after it was saved before the length was found.
    if (sourceSelect.value !== 'upload' && linkInput.value.trim() !== '' && canAutoFill()) {
        scheduleProbe();
    }
};
