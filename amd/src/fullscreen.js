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
 * Full screen for the whole video wrapper, so anything drawn over the video (the watermark, the
 * player's own controls) stays on screen. Where the browser cannot make an element full screen
 * (an iPhone), the wrapper fills the page instead.
 *
 * @module     mod_hndvideo/fullscreen
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @var {number} How long to wait for the browser to show the wrapper full screen before filling the page. */
const NATIVE_WAIT_MS = 1000;

/**
 * Create a styled secondary button for entering or leaving full screen.
 *
 * @param {string} label Visible button label.
 * @param {string} action Data action attribute value.
 * @param {string} extraClass Optional extra CSS class.
 * @returns {HTMLButtonElement} Created button element.
 */
const createButton = (label, action, extraClass) => {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = extraClass ? `btn btn-secondary btn-sm ${extraClass}` : 'btn btn-secondary btn-sm';
    btn.dataset.action = action;
    btn.textContent = label;
    return btn;
};

/**
 * Place the Full screen button in the progress summary controls or beneath the wrapper.
 *
 * @param {HTMLElement} wrapper Video wrapper element.
 * @param {HTMLButtonElement} toggleBtn Full screen toggle button.
 */
const placeToggleButton = (wrapper, toggleBtn) => {
    const container = wrapper.closest('.mod-hndvideo-player-container') || wrapper.parentElement;
    const summary = container
        ? container.querySelector('[data-region="progress-panel"] .mod-hndvideo-progress-summary')
        : null;

    if (summary) {
        let actions = summary.querySelector('.mod-hndvideo-summary-actions');
        if (!actions) {
            actions = document.createElement('div');
            actions.className = 'mod-hndvideo-summary-actions';
            const nextBtn = summary.querySelector('[data-action="next-unwatched"]');
            if (nextBtn) {
                actions.appendChild(nextBtn);
            }
            summary.appendChild(actions);
        }
        actions.appendChild(toggleBtn);
        return;
    }

    const bar = document.createElement('div');
    bar.className = 'mod-hndvideo-fullscreen-bar mb-2';
    bar.appendChild(toggleBtn);
    wrapper.insertAdjacentElement('afterend', bar);
};

/**
 * Exit whichever native fullscreen mode is currently active.
 *
 * @param {HTMLVideoElement|null} video Optional video element for WebKit fallback.
 */
const exitNativeFullscreen = (video) => {
    if (document.fullscreenElement && typeof document.exitFullscreen === 'function') {
        document.exitFullscreen().catch(() => null);
        return;
    }
    if (document.webkitFullscreenElement && typeof document.webkitExitFullscreen === 'function') {
        document.webkitExitFullscreen();
        return;
    }
    if (video && typeof video.webkitExitFullscreen === 'function') {
        video.webkitExitFullscreen();
    }
};

/**
 * Add the Full screen button below the video and the exit button inside it, and bind them.
 *
 * @param {HTMLElement} wrapper Video wrapper element (.mod-hndvideo-video-wrapper).
 * @param {Object} labels Button labels: enter and exit.
 * @param {Function|null} onChange Called after the wrapper enters or leaves full screen.
 * @returns {Object} Controller: toggle(), isActive() and onChange(handler).
 */
export const init = (wrapper, labels, onChange) => {
    const enterLabel = (labels && labels.enter) || 'Full screen';
    const exitLabel = (labels && labels.exit) || 'Exit full screen';
    const video = wrapper.querySelector('[data-region="video"]');
    const handlers = onChange ? [onChange] : [];
    const state = {
        nativeFullscreen: false,
        pageFill: false,
    };

    const exitBtn = createButton(exitLabel, 'exit-fullscreen', 'mod-hndvideo-fullscreen-exit');
    exitBtn.hidden = true;
    wrapper.appendChild(exitBtn);

    const toggleBtn = createButton(enterLabel, 'toggle-fullscreen', '');
    toggleBtn.setAttribute('aria-pressed', 'false');
    placeToggleButton(wrapper, toggleBtn);

    const isActive = () => state.nativeFullscreen || state.pageFill;

    const syncUi = () => {
        const active = isActive();
        wrapper.classList.toggle('mod-hndvideo-fullscreen-active', active);
        wrapper.classList.toggle('mod-hndvideo-pagefill', state.pageFill);
        document.documentElement.classList.toggle('mod-hndvideo-scroll-lock', state.pageFill);
        document.body.classList.toggle('mod-hndvideo-scroll-lock', state.pageFill);
        toggleBtn.textContent = active ? exitLabel : enterLabel;
        toggleBtn.setAttribute('aria-pressed', active ? 'true' : 'false');
        exitBtn.hidden = !active;
        for (const handler of handlers) {
            handler(active);
        }
    };

    const enterPageFill = () => {
        state.pageFill = true;
        syncUi();
    };

    const exitFullscreen = () => {
        state.pageFill = false;
        if (document.fullscreenElement === wrapper || document.webkitFullscreenElement === wrapper) {
            exitNativeFullscreen(null);
        }
        state.nativeFullscreen = false;
        syncUi();
    };

    const enterFullscreen = () => {
        const requestFn = wrapper.requestFullscreen || wrapper.webkitRequestFullscreen;
        const canNative = typeof requestFn === 'function'
            && document.fullscreenEnabled !== false
            && document.webkitFullscreenEnabled !== false;
        if (!canNative) {
            enterPageFill();
            return;
        }
        const fallBack = () => {
            if (!isActive()) {
                enterPageFill();
            }
        };
        try {
            const result = requestFn.call(wrapper);
            if (result && typeof result.then === 'function') {
                // Some embedded browsers never answer the request, so the page is filled if nothing happens.
                const timer = window.setTimeout(fallBack, NATIVE_WAIT_MS);
                result.then(() => {
                    window.clearTimeout(timer);
                    return null;
                }).catch(() => {
                    window.clearTimeout(timer);
                    fallBack();
                    return null;
                });
            }
        } catch {
            enterPageFill();
        }
    };

    const toggle = () => {
        if (isActive()) {
            exitFullscreen();
            return;
        }
        enterFullscreen();
    };

    toggleBtn.addEventListener('click', toggle);

    exitBtn.addEventListener('click', () => {
        exitFullscreen();
        toggleBtn.focus();
    });

    const onFullscreenChange = () => {
        const fsEl = document.fullscreenElement || document.webkitFullscreenElement || null;
        if (video && fsEl === video) {
            exitNativeFullscreen(video);
            enterPageFill();
            return;
        }
        state.nativeFullscreen = fsEl === wrapper;
        if (state.nativeFullscreen) {
            // The browser answered after the page was filled: real full screen replaces it.
            state.pageFill = false;
        }
        syncUi();
    };

    document.addEventListener('fullscreenchange', onFullscreenChange);
    document.addEventListener('webkitfullscreenchange', onFullscreenChange);
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && state.pageFill) {
            exitFullscreen();
            toggleBtn.focus();
        }
    });

    if (video) {
        video.addEventListener('webkitbeginfullscreen', () => {
            exitNativeFullscreen(video);
            enterPageFill();
        });
    }

    return {
        toggle,
        isActive,
        onChange: (handler) => {
            handlers.push(handler);
        },
    };
};
