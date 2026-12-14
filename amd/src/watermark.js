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
 * Video watermark overlay and full-screen wrapper controller.
 *
 * @module     mod_hndvideo/watermark
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const MARGIN_RATIO = 0.04;
const MOVE_INTERVAL_MS = 20000;
const FADE_DURATION_MS = 400;
const MIN_TEXT_PX = 11;

const TEXT_SCALE = {
    small: 0.025,
    medium: 0.035,
    large: 0.05,
};

const IMAGE_SCALE = {
    small: 0.12,
    medium: 0.18,
    large: 0.25,
};

const FIXED_POSITIONS = {
    topleft: {x: 0, y: 0},
    topright: {x: 1, y: 0},
    bottomleft: {x: 0, y: 1},
    bottomright: {x: 1, y: 1},
    centre: {x: 0.5, y: 0.5},
};

const MOVING_SPOTS = [
    {x: 0, y: 0},
    {x: 0.5, y: 0.08},
    {x: 1, y: 0},
    {x: 0.12, y: 0.48},
    {x: 0.5, y: 0.5},
    {x: 0.88, y: 0.52},
    {x: 0, y: 1},
    {x: 0.5, y: 0.92},
    {x: 1, y: 1},
];

/**
 * Fit a rectangle with the given aspect ratio inside container bounds.
 *
 * @param {number} containerW Container width in pixels.
 * @param {number} containerH Container height in pixels.
 * @param {number} ratio Width-to-height ratio.
 * @returns {Object} Fitted bounds.
 */
const fitAspect = (containerW, containerH, ratio) => {
    if (containerW / containerH > ratio) {
        const picW = containerH * ratio;
        return {
            left: (containerW - picW) / 2,
            top: 0,
            width: picW,
            height: containerH,
        };
    }
    const picH = containerW / ratio;
    return {
        left: 0,
        top: (containerH - picH) / 2,
        width: containerW,
        height: picH,
    };
};

/**
 * Measure the visible video picture area inside the wrapper, excluding letterbox bars.
 *
 * @param {HTMLElement} wrapper Video wrapper element.
 * @returns {Object} Picture bounds.
 */
const measurePictureRect = (wrapper) => {
    const width = wrapper.clientWidth || 0;
    const height = wrapper.clientHeight || 0;
    if (width <= 0 || height <= 0) {
        return {left: 0, top: 0, width: 0, height: 0};
    }

    const video = wrapper.querySelector('[data-region="video"]');
    if (video && video.videoWidth > 0 && video.videoHeight > 0) {
        return fitAspect(width, height, video.videoWidth / video.videoHeight);
    }

    const embed = wrapper.querySelector('.mod-hndvideo-embed');
    if (embed) {
        const eRect = embed.getBoundingClientRect();
        const wRect = wrapper.getBoundingClientRect();
        if (eRect.width > 0 && eRect.height > 0) {
            return {
                left: Math.max(0, eRect.left - wRect.left),
                top: Math.max(0, eRect.top - wRect.top),
                width: eRect.width,
                height: eRect.height,
            };
        }
        return fitAspect(width, height, 16 / 9);
    }

    return {left: 0, top: 0, width, height};
};

/**
 * Pick a random moving spot index different from the current one.
 *
 * @param {number} currentIndex Currently selected spot index.
 * @returns {number} New spot index.
 */
const pickNextSpot = (currentIndex) => {
    const count = MOVING_SPOTS.length;
    if (count <= 1) {
        return 0;
    }
    let next = Math.floor(Math.random() * (count - 1));
    if (next >= currentIndex) {
        next += 1;
    }
    return next;
};

/**
 * Resolve normalized anchor coordinates for the current watermark position state.
 *
 * @param {Object} state Controller state.
 * @returns {Object} Normalized coordinates between 0 and 1.
 */
const getTargetSpot = (state) => {
    if (state.config.position === 'moving') {
        return MOVING_SPOTS[state.spotIndex] || MOVING_SPOTS[0];
    }
    return FIXED_POSITIONS[state.config.position] || MOVING_SPOTS[0];
};

/**
 * Populate the overlay element with either text or an image node.
 *
 * @param {HTMLElement} overlay Watermark overlay element.
 * @param {Object} config Watermark configuration object.
 * @param {Function} onImageLoad Callback invoked when a watermark image loads.
 */
const populateOverlay = (overlay, config, onImageLoad) => {
    overlay.textContent = '';
    if (config.image) {
        const img = document.createElement('img');
        img.src = config.image;
        img.alt = '';
        img.className = 'mod-hndvideo-watermark-img';
        img.addEventListener('load', onImageLoad);
        overlay.appendChild(img);
        return;
    }
    overlay.textContent = config.text || '';
};

/**
 * Create the watermark overlay element inside the video wrapper.
 *
 * @param {Object} config Watermark configuration object.
 * @param {Function} onImageLoad Callback invoked when a watermark image loads.
 * @returns {HTMLElement} Created overlay element.
 */
const createOverlay = (config, onImageLoad) => {
    const overlay = document.createElement('div');
    overlay.className = 'mod-hndvideo-watermark';
    overlay.setAttribute('aria-hidden', 'true');
    overlay.dataset.region = 'watermark';
    populateOverlay(overlay, config, onImageLoad);
    return overlay;
};

/**
 * Run a DOM or style update while suppressing the tamper MutationObserver.
 *
 * @param {Object} state Controller state.
 * @param {Function} fn Callback performing internal updates.
 */
const withInternalUpdate = (state, fn) => {
    state.isInternalUpdate = true;
    try {
        fn();
    } finally {
        if (state.wrapperObserver) {
            state.wrapperObserver.takeRecords();
        }
        if (state.overlayObserver) {
            state.overlayObserver.takeRecords();
        }
        state.isInternalUpdate = false;
    }
};

/**
 * Reset inline style attributes and lay out size and position on the overlay.
 *
 * @param {Object} state Controller state.
 */
const applyLayout = (state) => {
    const {overlay, wrapper, config} = state;
    const pic = measurePictureRect(wrapper);
    const sizeKey = Object.prototype.hasOwnProperty.call(TEXT_SCALE, config.size) ? config.size : 'medium';

    withInternalUpdate(state, () => {
        overlay.removeAttribute('style');
        overlay.className = 'mod-hndvideo-watermark';
        overlay.hidden = false;
        overlay.setAttribute('aria-hidden', 'true');

        overlay.style.opacity = state.fadingOut ? '0' : String(config.opacity);
        overlay.style.pointerEvents = 'none';
        overlay.style.display = 'block';
        overlay.style.visibility = 'visible';

        if (pic.width <= 0 || pic.height <= 0) {
            return;
        }

        const img = overlay.querySelector('img');
        if (img) {
            const imgW = Math.max(24, Math.round(pic.width * IMAGE_SCALE[sizeKey]));
            img.style.width = `${imgW}px`;
            img.style.height = 'auto';
            img.style.maxWidth = `${Math.round(pic.width * (1 - MARGIN_RATIO * 2))}px`;
            img.style.maxHeight = `${Math.round(pic.height * 0.45)}px`;
        } else {
            const fontPx = Math.max(MIN_TEXT_PX, Math.round(pic.width * TEXT_SCALE[sizeKey] * 10) / 10);
            overlay.style.fontSize = `${fontPx}px`;
            overlay.style.maxWidth = `${Math.round(pic.width * (1 - MARGIN_RATIO * 2))}px`;
        }

        const marginX = pic.width * MARGIN_RATIO;
        const marginY = pic.height * MARGIN_RATIO;
        const availW = Math.max(0, pic.width - marginX * 2 - overlay.offsetWidth);
        const availH = Math.max(0, pic.height - marginY * 2 - overlay.offsetHeight);
        const spot = getTargetSpot(state);

        const left = pic.left + marginX + availW * spot.x;
        const top = pic.top + marginY + availH * spot.y;
        overlay.style.left = `${Math.round(left)}px`;
        overlay.style.top = `${Math.round(top)}px`;
    });
};

/**
 * Determine whether the user agent requests reduced motion.
 *
 * @returns {boolean} True when reduced motion is enabled.
 */
const prefersReducedMotion = () => Boolean(
    window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches
);

/**
 * Advance the moving watermark to a new position every 20 seconds.
 *
 * @param {Object} state Controller state.
 */
const scheduleMoves = (state) => {
    if (state.config.position !== 'moving') {
        return;
    }

    window.setInterval(() => {
        const nextSpot = pickNextSpot(state.spotIndex);
        if (prefersReducedMotion()) {
            state.spotIndex = nextSpot;
            applyLayout(state);
            return;
        }

        state.fadingOut = true;
        withInternalUpdate(state, () => {
            state.overlay.style.opacity = '0';
        });

        window.setTimeout(() => {
            state.fadingOut = false;
            state.spotIndex = nextSpot;
            applyLayout(state);
        }, FADE_DURATION_MS);
    }, MOVE_INTERVAL_MS);
};

/**
 * Ensure the overlay element remains attached inside the wrapper with expected content.
 *
 * @param {Object} state Controller state.
 */
const repairOverlay = (state) => {
    const {wrapper, overlay, config} = state;
    withInternalUpdate(state, () => {
        if (!wrapper.contains(overlay)) {
            wrapper.appendChild(overlay);
        }
        if (config.image) {
            const img = overlay.querySelector('img');
            if (!img || img.getAttribute('src') !== config.image) {
                populateOverlay(overlay, config, () => applyLayout(state));
            }
        } else if (overlay.textContent !== (config.text || '') || overlay.children.length > 0) {
            populateOverlay(overlay, config, () => applyLayout(state));
        }
    });
    applyLayout(state);
};

/**
 * Watch the wrapper and overlay to restore the mark if it is removed, restyled or rewritten.
 *
 * @param {Object} state Controller state.
 */
const attachTamperGuard = (state) => {
    if (typeof window.MutationObserver !== 'function') {
        return;
    }

    const onMutated = () => {
        if (state.isInternalUpdate) {
            return;
        }
        repairOverlay(state);
    };

    const wrapperObserver = new window.MutationObserver(onMutated);
    wrapperObserver.observe(state.wrapper, {childList: true});

    const overlayObserver = new window.MutationObserver(onMutated);
    overlayObserver.observe(state.overlay, {
        attributes: true,
        attributeFilter: ['style', 'class', 'hidden', 'aria-hidden', 'src'],
        childList: true,
        characterData: true,
        subtree: true,
    });

    state.wrapperObserver = wrapperObserver;
    state.overlayObserver = overlayObserver;
};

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
 * Bind resize, fullscreen, iOS video fallback and Escape handlers.
 *
 * @param {Object} state Controller state.
 * @param {HTMLButtonElement} toggleBtn Button below the video.
 * @param {HTMLButtonElement} exitBtn Exit button inside the wrapper.
 */
const attachFullscreenControls = (state, toggleBtn, exitBtn) => {
    const {wrapper, config} = state;
    const labels = config.labels || {};
    const enterLabel = labels.enter || 'Full screen';
    const exitLabel = labels.exit || 'Exit full screen';
    const video = wrapper.querySelector('[data-region="video"]');

    const syncUi = () => {
        const active = state.nativeFullscreen || state.pageFill;
        wrapper.classList.toggle('mod-hndvideo-fullscreen-active', active);
        wrapper.classList.toggle('mod-hndvideo-pagefill', state.pageFill);
        document.documentElement.classList.toggle('mod-hndvideo-scroll-lock', state.pageFill);
        document.body.classList.toggle('mod-hndvideo-scroll-lock', state.pageFill);
        toggleBtn.textContent = active ? exitLabel : enterLabel;
        toggleBtn.setAttribute('aria-pressed', active ? 'true' : 'false');
        exitBtn.hidden = !active;
        applyLayout(state);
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
        try {
            const result = requestFn.call(wrapper);
            if (result && typeof result.catch === 'function') {
                result.catch(() => {
                    enterPageFill();
                    return null;
                });
            }
        } catch {
            enterPageFill();
        }
    };

    toggleBtn.addEventListener('click', () => {
        if (state.nativeFullscreen || state.pageFill) {
            exitFullscreen();
            return;
        }
        enterFullscreen();
    });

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
        video.addEventListener('loadedmetadata', () => applyLayout(state));
    }
};

/**
 * Observe wrapper resizes using ResizeObserver or window resize fallback.
 *
 * @param {Object} state Controller state.
 */
const attachResizeListener = (state) => {
    if (typeof window.ResizeObserver === 'function') {
        const ro = new window.ResizeObserver(() => applyLayout(state));
        ro.observe(state.wrapper);
        const embed = state.wrapper.querySelector('.mod-hndvideo-embed');
        if (embed) {
            ro.observe(embed);
        }
        return;
    }
    window.addEventListener('resize', () => applyLayout(state));
};

/**
 * Initialise the watermark overlay and wrapper full-screen controls.
 *
 * @param {HTMLElement} wrapper Video wrapper element (.mod-hndvideo-video-wrapper).
 * @param {Object} config Watermark configuration from the server.
 * @param {Object} media Active media adapter instance.
 */
export const init = (wrapper, config, media) => {
    if (!wrapper || !config) {
        return;
    }

    const state = {
        wrapper,
        config,
        overlay: null,
        spotIndex: config.position === 'moving' ? Math.floor(Math.random() * MOVING_SPOTS.length) : 0,
        fadingOut: false,
        nativeFullscreen: false,
        pageFill: false,
        isInternalUpdate: false,
        wrapperObserver: null,
        overlayObserver: null,
    };

    const labels = config.labels || {};
    const enterLabel = labels.enter || 'Full screen';
    const exitLabel = labels.exit || 'Exit full screen';

    const overlay = createOverlay(config, () => applyLayout(state));
    state.overlay = overlay;
    wrapper.appendChild(overlay);

    const exitBtn = createButton(exitLabel, 'exit-fullscreen', 'mod-hndvideo-fullscreen-exit');
    exitBtn.hidden = true;
    wrapper.appendChild(exitBtn);

    const toggleBtn = createButton(enterLabel, 'toggle-fullscreen', '');
    toggleBtn.setAttribute('aria-pressed', 'false');
    placeToggleButton(wrapper, toggleBtn);

    applyLayout(state);
    attachTamperGuard(state);
    attachResizeListener(state);
    attachFullscreenControls(state, toggleBtn, exitBtn);
    scheduleMoves(state);

    if (media && media.ready && typeof media.ready.then === 'function') {
        media.ready.then(() => {
            applyLayout(state);
            return null;
        }).catch(() => null);
    }
};
