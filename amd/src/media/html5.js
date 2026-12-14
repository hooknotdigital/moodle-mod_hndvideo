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
 * HTML5 video element adapter implementing the shared media interface.
 *
 * @module     mod_hndvideo/media/html5
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const ALLOWED_EVENTS = new Set([
    'playing',
    'pause',
    'ended',
    'ratechange',
    'seeking',
    'seeked',
    'timeupdate',
    'leavepictureinpicture',
]);

/**
 * Build a readiness promise for an HTMLMediaElement and its child source elements.
 *
 * @param {HTMLVideoElement} video Video element.
 * @returns {Promise<void>}
 */
const waitForReady = (video) => {
    if (video.readyState >= 1) {
        return Promise.resolve();
    }
    if (video.error) {
        return Promise.reject(new Error('Video failed to load'));
    }

    return new Promise((resolve, reject) => {
        const sources = Array.from(video.querySelectorAll('source'));
        const cleanup = () => {
            video.removeEventListener('loadedmetadata', onReady);
            video.removeEventListener('error', onError);
            for (const src of sources) {
                src.removeEventListener('error', onSourceError);
            }
        };
        const onReady = () => {
            cleanup();
            resolve();
        };
        const onError = () => {
            cleanup();
            reject(new Error('Video failed to load'));
        };
        const onSourceError = () => {
            if (video.readyState === 0) {
                onError();
            }
        };

        video.addEventListener('loadedmetadata', onReady);
        video.addEventListener('error', onError);
        for (const src of sources) {
            src.addEventListener('error', onSourceError);
        }
    });
};

/**
 * Create an HTML5 media adapter around the container's video element.
 *
 * @param {HTMLElement} root Player root element.
 * @param {Object} [config] Player configuration object.
 * @returns {Object|null} Media adapter or null when no video element exists.
 */
export const create = (root, config = {}) => {
    const video = root.querySelector('[data-region="video"]');
    if (!video) {
        return null;
    }

    if (config && config.watermark) {
        if (video.controlsList && typeof video.controlsList.add === 'function') {
            video.controlsList.add('nofullscreen');
        } else {
            const existing = video.getAttribute('controlslist') || '';
            const tokens = existing.split(/\s+/).filter(Boolean);
            if (!tokens.includes('nofullscreen')) {
                tokens.push('nofullscreen');
                video.setAttribute('controlslist', tokens.join(' '));
            }
        }
        video.disablePictureInPicture = true;
    }

    return {
        ready: waitForReady(video),
        getCurrentMs: () => Math.max(0, Math.round((video.currentTime || 0) * 1000)),
        getDurationMs: () => (
            Number.isFinite(video.duration) && video.duration > 0 ? Math.round(video.duration * 1000) : 0
        ),
        getRate: () => Math.round((video.playbackRate || 1) * 100),
        isPaused: () => Boolean(video.paused),
        isEnded: () => Boolean(video.ended),
        play: () => {
            const result = video.play();
            if (result && typeof result.catch === 'function') {
                result.catch(() => {
                    // Ignore autoplay promise rejections.
                });
            }
        },
        pause: () => video.pause(),
        seekMs: (ms) => {
            video.currentTime = Math.max(0, ms) / 1000;
        },
        isPictureInPicture: () => document.pictureInPictureElement === video,
        on: (name, handler) => {
            if (ALLOWED_EVENTS.has(name)) {
                video.addEventListener(name, handler);
            }
        },
    };
};
