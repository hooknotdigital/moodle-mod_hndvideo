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
 * YouTube IFrame API adapter implementing the shared media interface.
 *
 * @module     mod_hndvideo/media/youtube
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {loadYouTube} from 'mod_hndvideo/media/loader';

const POLL_MS = 250;
const SEEK_THRESHOLD_MS = 1000;
const READY_TIMEOUT_MS = 15000;
const SEEK_GRACE_MS = 1500;

const ALLOWED_EVENTS = new Set([
    'playing',
    'pause',
    'ended',
    'ratechange',
    'seeking',
    'seeked',
    'timeupdate',
    'unavailable',
]);

/**
 * YouTube player error codes for a video that cannot play on this site: 100 (not found or
 * private), 101 and 150 (the owner does not allow playing on other websites). YouTube also
 * reports 150 for some deleted videos, so the three are treated alike.
 */
const UNAVAILABLE_CODES = new Set([100, 101, 150]);

/**
 * Safely read current playback time in milliseconds from a YT.Player instance.
 *
 * @param {Object|null} player YT.Player instance.
 * @returns {number}
 */
const readPlayerCurrentMs = (player) => {
    if (!player || typeof player.getCurrentTime !== 'function') {
        return 0;
    }
    const seconds = player.getCurrentTime();
    return Number.isFinite(seconds) && seconds > 0 ? Math.round(seconds * 1000) : 0;
};

/**
 * Safely read duration in milliseconds from a YT.Player instance.
 *
 * @param {Object|null} player YT.Player instance.
 * @returns {number}
 */
const readPlayerDurationMs = (player) => {
    if (!player || typeof player.getDuration !== 'function') {
        return 0;
    }
    const seconds = player.getDuration();
    return Number.isFinite(seconds) && seconds > 0 ? Math.round(seconds * 1000) : 0;
};

/**
 * Create a YouTube media adapter inside the embed region.
 *
 * @param {HTMLElement} root Player root element.
 * @param {Object} config Player JSON config.
 * @returns {Object|null} Media adapter or null if embed region is missing.
 */
export const create = (root, config) => {
    const embed = root.querySelector('[data-region="embed"]');
    if (!embed || !config.videoid) {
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
        buffering: false,
        lastPolledPosMs: 0,
        lastTickWallMs: Date.now(),
        pendingSeekTargetMs: null,
        pendingSeekDeadline: 0,
        pollTimer: null,
        unavailable: false,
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

    const refreshDuration = () => {
        const ms = readPlayerDurationMs(state.player);
        if (ms > 0) {
            state.cachedDurationMs = ms;
        }
    };

    const emitSeekJump = (actualMs, now) => {
        // Keep cachedCurrentMs at the previous position while 'seeking' handlers run.
        emit('seeking');
        state.cachedCurrentMs = actualMs;
        state.lastPolledPosMs = actualMs;
        state.lastTickWallMs = now;
        emit('seeked');
    };

    const handlePendingSeek = (actualMs, now) => {
        if (Math.abs(actualMs - state.pendingSeekTargetMs) <= SEEK_THRESHOLD_MS) {
            state.pendingSeekTargetMs = null;
            state.cachedCurrentMs = actualMs;
            state.lastPolledPosMs = actualMs;
            state.lastTickWallMs = now;
            if (!state.paused && !state.ended && !state.buffering) {
                emit('timeupdate');
            }
            return true;
        }
        if (now < state.pendingSeekDeadline) {
            state.cachedCurrentMs = state.pendingSeekTargetMs;
            state.lastTickWallMs = now;
            return true;
        }
        state.pendingSeekTargetMs = null;
        return false;
    };

    /**
     * Report a jump when the time is more than the threshold away from where it should be by now.
     *
     * Uses the state as it was before any change being handled, so a jump made while paused is seen as one.
     *
     * @param {number} actualMs Time the player reports.
     * @param {number} now Wall clock time.
     * @returns {boolean} Whether a jump was reported.
     */
    const detectJump = (actualMs, now) => {
        const dtMs = Math.max(0, now - state.lastTickWallMs);
        const expectedMs = (!state.paused && !state.ended && !state.buffering)
            ? state.lastPolledPosMs + ((dtMs * state.cachedRate) / 100)
            : state.lastPolledPosMs;
        if (Math.abs(actualMs - expectedMs) > SEEK_THRESHOLD_MS) {
            emitSeekJump(actualMs, now);
            return true;
        }
        return false;
    };

    const pollTick = () => {
        if (!state.player) {
            return;
        }
        refreshDuration();
        const now = Date.now();
        const actualMs = readPlayerCurrentMs(state.player);

        if (state.pendingSeekTargetMs !== null && handlePendingSeek(actualMs, now)) {
            return;
        }

        if (detectJump(actualMs, now)) {
            return;
        }

        state.cachedCurrentMs = actualMs;
        state.lastPolledPosMs = actualMs;
        state.lastTickWallMs = now;
        if (!state.paused && !state.ended && !state.buffering) {
            emit('timeupdate');
        }
    };

    const handleStateChange = (event) => {
        refreshDuration();
        const ytState = event.data;
        const now = Date.now();
        const actualMs = readPlayerCurrentMs(state.player);
        // A jump made just before this change is reported first, so the part watched ends where it really ended.
        const jumped = state.pendingSeekTargetMs === null && detectJump(actualMs, now);

        if (ytState === 1) {
            state.buffering = false;
            if (!jumped && state.pendingSeekTargetMs === null) {
                state.cachedCurrentMs = actualMs;
                state.lastPolledPosMs = actualMs;
            }
            state.lastTickWallMs = now;
            state.paused = false;
            state.ended = false;
            emit('playing');
        } else if (ytState === 2) {
            state.buffering = false;
            state.paused = true;
            state.ended = false;
            if (state.pendingSeekTargetMs === null) {
                state.cachedCurrentMs = actualMs;
                state.lastPolledPosMs = actualMs;
            }
            state.lastTickWallMs = now;
            emit('pause');
        } else if (ytState === 0) {
            state.buffering = false;
            state.paused = true;
            state.ended = true;
            state.cachedCurrentMs = jumped ? actualMs : Math.max(actualMs, state.cachedDurationMs);
            state.lastPolledPosMs = state.cachedCurrentMs;
            state.lastTickWallMs = now;
            emit('ended');
        } else if (ytState === 3) {
            if (!jumped && state.pendingSeekTargetMs === null) {
                state.cachedCurrentMs = actualMs;
                state.lastPolledPosMs = actualMs;
            }
            state.buffering = true;
            state.lastTickWallMs = now;
        }
    };

    const ready = (async() => {
        const YT = await loadYouTube();
        const target = document.createElement('div');
        embed.textContent = '';
        embed.appendChild(target);

        await new Promise((resolve, reject) => {
            let settled = false;
            const finish = (ok, err) => {
                if (settled) {
                    return;
                }
                settled = true;
                window.clearTimeout(timer);
                if (ok) {
                    resolve();
                } else {
                    reject(err);
                }
            };

            const timer = window.setTimeout(() => {
                finish(false, new Error('Timed out waiting for YouTube player'));
            }, READY_TIMEOUT_MS);

            const playerVars = {
                rel: 0,
                playsinline: 1,
                origin: window.location.origin,
            };
            if (config.watermark) {
                playerVars.fs = 0;
            }
            state.player = new YT.Player(target, {
                host: 'https://www.youtube-nocookie.com',
                videoId: config.videoid,
                playerVars,
                events: {
                    onReady: () => {
                        refreshDuration();
                        if (typeof state.player.getPlaybackRate === 'function') {
                            state.cachedRate = Math.round((state.player.getPlaybackRate() || 1) * 100);
                        }
                        state.lastTickWallMs = Date.now();
                        state.pollTimer = window.setInterval(pollTick, POLL_MS);
                        finish(true);
                    },
                    onStateChange: handleStateChange,
                    onPlaybackRateChange: (ev) => {
                        state.cachedRate = Math.round((ev.data || 1) * 100);
                        emit('ratechange');
                    },
                    onError: (ev) => {
                        // YouTube calls onReady first, then onError, for a video that cannot play
                        // here, so this is also reported after the player is ready.
                        if (UNAVAILABLE_CODES.has(ev?.data) && !state.unavailable) {
                            state.unavailable = true;
                            emit('unavailable');
                        }
                        finish(false, new Error('YouTube player error'));
                    },
                },
            });
        });
    })();

    return {
        ready,
        getCurrentMs: () => state.cachedCurrentMs,
        getDurationMs: () => state.cachedDurationMs,
        getRate: () => state.cachedRate,
        isPaused: () => state.paused,
        isEnded: () => state.ended,
        play: () => {
            if (state.player && typeof state.player.playVideo === 'function') {
                state.player.playVideo();
            }
        },
        pause: () => {
            if (state.player && typeof state.player.pauseVideo === 'function') {
                state.player.pauseVideo();
            }
        },
        seekMs: (ms) => {
            const targetMs = Math.max(0, Math.round(ms));
            emit('seeking');
            state.cachedCurrentMs = targetMs;
            state.lastPolledPosMs = targetMs;
            state.lastTickWallMs = Date.now();
            state.pendingSeekTargetMs = targetMs;
            state.pendingSeekDeadline = Date.now() + SEEK_GRACE_MS;
            if (state.player && typeof state.player.getPlayerState === 'function') {
                const playerState = state.player.getPlayerState();
                if ((playerState === -1 || playerState === 5) && typeof state.player.cueVideoById === 'function') {
                    state.player.cueVideoById({videoId: config.videoid, startSeconds: targetMs / 1000});
                } else if (typeof state.player.seekTo === 'function') {
                    state.player.seekTo(targetMs / 1000, true);
                }
            }
            emit('seeked');
        },
        isPictureInPicture: () => false,
        isUnavailable: () => state.unavailable,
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
