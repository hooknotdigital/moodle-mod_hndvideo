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
 * Vimeo Player API adapter implementing the shared media interface.
 *
 * @module     mod_hndvideo/media/vimeo
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {loadVimeo} from 'mod_hndvideo/media/loader';

const POLL_MS = 250;
const READY_TIMEOUT_MS = 15000;

const ALLOWED_EVENTS = new Set([
    'playing',
    'pause',
    'ended',
    'ratechange',
    'seeking',
    'seeked',
    'timeupdate',
]);

/**
 * Wrap a promise in a fixed timeout so unreachable embeds reject cleanly.
 *
 * @param {Promise<*>} promise Pending promise.
 * @param {number} timeoutMs Timeout in milliseconds.
 * @returns {Promise<*>}
 */
const withTimeout = (promise, timeoutMs) => new Promise((resolve, reject) => {
    let settled = false;
    const timer = window.setTimeout(() => {
        if (!settled) {
            settled = true;
            reject(new Error('Timed out waiting for Vimeo player'));
        }
    }, timeoutMs);

    (async() => {
        try {
            const val = await promise;
            if (!settled) {
                settled = true;
                window.clearTimeout(timer);
                resolve(val);
            }
        } catch (err) {
            if (!settled) {
                settled = true;
                window.clearTimeout(timer);
                reject(err);
            }
        }
    })();
});

/**
 * Create a Vimeo media adapter inside the embed region.
 *
 * @param {HTMLElement} root Player root element.
 * @param {Object} config Player JSON config.
 * @returns {Object|null} Media adapter or null if embed region is missing.
 */
export const create = (root, config) => {
    const embed = root.querySelector('[data-region="embed"]');
    if (!embed || !config.embedurl) {
        return null;
    }

    const listeners = new Map();
    const state = {
        player: null,
        cachedCurrentMs: 0,
        cachedDurationMs: 0,
        cachedRate: 100,
        paused: true,
        ended: false,
        playingEmitted: false,
    };

    const emit = (name) => {
        const handlers = listeners.get(name);
        if (!handlers) {
            return;
        }
        for (const handler of handlers) {
            handler();
        }
    };

    const updateTimeFromEvent = (data) => {
        if (data && typeof data.seconds === 'number' && Number.isFinite(data.seconds)) {
            state.cachedCurrentMs = Math.max(0, Math.round(data.seconds * 1000));
        }
        if (data && typeof data.duration === 'number' && Number.isFinite(data.duration) && data.duration > 0) {
            state.cachedDurationMs = Math.round(data.duration * 1000);
        }
    };

    const bindPlayerEvents = (player) => {
        const onStart = (data) => {
            updateTimeFromEvent(data);
            state.paused = false;
            state.ended = false;
            if (!state.playingEmitted) {
                state.playingEmitted = true;
                emit('playing');
            }
        };
        player.on('play', onStart);
        player.on('playing', onStart);

        player.on('pause', (data) => {
            updateTimeFromEvent(data);
            state.paused = true;
            state.playingEmitted = false;
            emit('pause');
        });
        player.on('ended', (data) => {
            updateTimeFromEvent(data);
            state.paused = true;
            state.ended = true;
            state.playingEmitted = false;
            emit('ended');
        });
        player.on('playbackratechange', (data) => {
            state.cachedRate = Math.round(((data && data.playbackRate) || 1) * 100);
            emit('ratechange');
        });
        player.on('seeking', (data) => {
            updateTimeFromEvent(data);
            emit('seeking');
        });
        player.on('seeked', (data) => {
            updateTimeFromEvent(data);
            emit('seeked');
        });
        player.on('timeupdate', (data) => {
            updateTimeFromEvent(data);
            emit('timeupdate');
        });
    };

    const startPolling = (player) => {
        window.setInterval(async() => {
            if (state.paused || state.ended) {
                return;
            }
            try {
                const seconds = await player.getCurrentTime();
                if (typeof seconds === 'number' && Number.isFinite(seconds)) {
                    state.cachedCurrentMs = Math.max(0, Math.round(seconds * 1000));
                }
            } catch {
                // Ignore transient errors while polling Vimeo time.
            }
        }, POLL_MS);
    };

    const ready = (async() => {
        const Player = await loadVimeo();
        const iframe = document.createElement('iframe');
        iframe.src = config.embedurl;
        iframe.title = config.title || '';
        if (config.watermark) {
            iframe.allow = 'autoplay; picture-in-picture';
        } else {
            iframe.allow = 'autoplay; fullscreen; picture-in-picture';
            iframe.allowFullscreen = true;
        }
        embed.textContent = '';
        embed.appendChild(iframe);
        const player = new Player(iframe);
        state.player = player;

        await withTimeout(player.ready(), READY_TIMEOUT_MS);

        try {
            const duration = await player.getDuration();
            if (typeof duration === 'number' && Number.isFinite(duration) && duration > 0) {
                state.cachedDurationMs = Math.round(duration * 1000);
            }
        } catch {
            // Duration may become available later.
        }
        try {
            const rate = await player.getPlaybackRate();
            if (typeof rate === 'number' && Number.isFinite(rate) && rate > 0) {
                state.cachedRate = Math.round(rate * 100);
            }
        } catch {
            state.cachedRate = 100;
        }
        try {
            state.paused = Boolean(await player.getPaused());
            state.ended = Boolean(await player.getEnded());
            const pos = await player.getCurrentTime();
            if (typeof pos === 'number' && Number.isFinite(pos)) {
                state.cachedCurrentMs = Math.max(0, Math.round(pos * 1000));
            }
        } catch {
            // Keep default initial playback state.
        }

        bindPlayerEvents(player);
        startPolling(player);
    })();

    return {
        ready,
        getCurrentMs: () => state.cachedCurrentMs,
        getDurationMs: () => state.cachedDurationMs,
        getRate: () => state.cachedRate,
        isPaused: () => state.paused,
        isEnded: () => state.ended,
        play: () => {
            if (state.player) {
                state.player.play().catch(() => {
                    // Ignore autoplay restrictions.
                });
            }
        },
        pause: () => {
            if (state.player) {
                state.player.pause().catch(() => {
                    // Ignore pause failures.
                });
            }
        },
        seekMs: (ms) => {
            const targetMs = Math.max(0, Math.round(ms));
            state.cachedCurrentMs = targetMs;
            if (state.player) {
                state.player.setCurrentTime(targetMs / 1000).catch(() => {
                    // Ignore seek errors.
                });
            }
        },
        isPictureInPicture: () => false,
        on: (name, handler) => {
            if (!ALLOWED_EVENTS.has(name)) {
                return;
            }
            if (!listeners.has(name)) {
                listeners.set(name, []);
            }
            listeners.get(name).push(handler);
        },
    };
};
