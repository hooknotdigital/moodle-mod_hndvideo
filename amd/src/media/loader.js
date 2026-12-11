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
 * Shared external script loader for YouTube and Vimeo player APIs.
 *
 * @module     mod_hndvideo/media/loader
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const YOUTUBE_API_URL = 'https://www.youtube.com/iframe_api';
const VIMEO_API_URL = 'https://player.vimeo.com/api/player.js';
const LOAD_TIMEOUT_MS = 15000;

let youtubePromise = null;
let vimeoPromise = null;

/**
 * Extract the Vimeo Player constructor from a loaded module or global.
 *
 * @param {*} loaded Module value returned by RequireJS, if any.
 * @returns {Function|null}
 */
const extractVimeoCtor = (loaded) => {
    if (typeof loaded === 'function') {
        return loaded;
    }
    if (loaded && typeof loaded.default === 'function') {
        return loaded.default;
    }
    if (loaded && typeof loaded.Player === 'function') {
        return loaded.Player;
    }
    if (window.Vimeo && typeof window.Vimeo.Player === 'function') {
        return window.Vimeo.Player;
    }
    return null;
};

/**
 * Load a script element with a 15-second timeout and custom readiness resolver.
 *
 * @param {string} url Script URL.
 * @param {Function} getReadyValue Returns truthy value when API is ready, or null.
 * @returns {Promise<*>}
 */
const loadScript = (url, getReadyValue) => new Promise((resolve, reject) => {
    let settled = false;
    const finish = (ok, value) => {
        if (settled) {
            return;
        }
        settled = true;
        window.clearTimeout(timer);
        if (ok) {
            resolve(value);
        } else {
            reject(value);
        }
    };

    const timer = window.setTimeout(() => {
        finish(false, new Error(`Timed out loading ${url}`));
    }, LOAD_TIMEOUT_MS);

    const script = document.createElement('script');
    script.async = true;
    script.src = url;
    script.onload = () => {
        const ready = getReadyValue();
        if (ready) {
            finish(true, ready);
        }
    };
    script.onerror = () => {
        finish(false, new Error(`Failed to load ${url}`));
    };
    document.head.appendChild(script);
});

/**
 * Load the YouTube IFrame Player API once.
 *
 * @returns {Promise<Object>} Resolves with window.YT.
 */
export const loadYouTube = () => {
    if (window.YT && typeof window.YT.Player === 'function') {
        if (!youtubePromise) {
            youtubePromise = Promise.resolve(window.YT);
        }
        return youtubePromise;
    }
    if (youtubePromise) {
        return youtubePromise;
    }

    youtubePromise = new Promise((resolve, reject) => {
        let settled = false;
        const finish = (ok, value) => {
            if (settled) {
                return;
            }
            settled = true;
            window.clearTimeout(timer);
            if (ok) {
                resolve(value);
            } else {
                reject(value);
            }
        };

        const timer = window.setTimeout(() => {
            finish(false, new Error('Timed out loading YouTube IFrame API'));
        }, LOAD_TIMEOUT_MS);

        const prevReady = window.onYouTubeIframeAPIReady;
        window.onYouTubeIframeAPIReady = () => {
            if (typeof prevReady === 'function') {
                prevReady();
            }
            if (window.YT && typeof window.YT.Player === 'function') {
                finish(true, window.YT);
            }
        };

        (async() => {
            try {
                const yt = await loadScript(YOUTUBE_API_URL, () => (
                    window.YT && typeof window.YT.Player === 'function' ? window.YT : null
                ));
                finish(true, yt);
            } catch (err) {
                finish(false, err);
            }
        })();
    });

    return youtubePromise;
};

/**
 * Load the Vimeo Player API once.
 *
 * Uses RequireJS when present because Vimeo's UMD bundle registers an anonymous AMD module.
 *
 * @returns {Promise<Function>} Resolves with the Vimeo Player constructor.
 */
export const loadVimeo = () => {
    if (window.Vimeo && typeof window.Vimeo.Player === 'function') {
        if (!vimeoPromise) {
            vimeoPromise = Promise.resolve(window.Vimeo.Player);
        }
        return vimeoPromise;
    }
    if (vimeoPromise) {
        return vimeoPromise;
    }

    if (typeof window.require === 'function') {
        vimeoPromise = new Promise((resolve, reject) => {
            let settled = false;
            const finish = (ok, value) => {
                if (settled) {
                    return;
                }
                settled = true;
                window.clearTimeout(timer);
                if (ok) {
                    resolve(value);
                } else {
                    reject(value);
                }
            };

            const timer = window.setTimeout(() => {
                finish(false, new Error('Timed out loading Vimeo Player API'));
            }, LOAD_TIMEOUT_MS);

            window.require([VIMEO_API_URL], (loaded) => {
                const ctor = extractVimeoCtor(loaded);
                if (ctor) {
                    finish(true, ctor);
                } else {
                    finish(false, new Error('Vimeo Player constructor unavailable'));
                }
            }, () => {
                finish(false, new Error('Failed to load Vimeo Player API'));
            });
        });
        return vimeoPromise;
    }

    vimeoPromise = loadScript(VIMEO_API_URL, () => extractVimeoCtor(null));
    return vimeoPromise;
};
