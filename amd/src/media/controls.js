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
 * The player's own controls for a video service whose controls are switched off: a cover picture
 * until the video starts, a layer over the video that plays and pauses it, and a control bar.
 *
 * Works with any media adapter. Volume, speed and captions buttons appear only when the adapter
 * offers them.
 *
 * @module     mod_hndvideo/media/controls
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';

const HIDE_AFTER_MS = 3000;
const NARROW_PX = 480;
// Below this width the mute button goes (phones have their own volume buttons) and normal speed reads "1x".
const TINY_PX = 340;
const TAP_THROUGH_AFTER_MS = 1500;
// The video service's frame is this many times as tall as the picture, so its own title, links and
// logo, drawn at the frame's top and bottom edges, fall outside the region.
const FRAME_HEIGHT_RATIO = 2;
const ASPECT_SNAP = 0.02;
// The big play button grows with the player, as the service's own button under it does.
const CENTRE_MIN_PX = 72;
const CENTRE_MIN_SHORT_PX = 56;
const SHORT_PLAYER_PX = 200;
const CENTRE_SHARE = 0.09;
const SVG_NS = 'http://www.w3.org/2000/svg';

/** Icon paths on a 24 by 24 grid. */
const ICONS = {
    play: 'M8 5v14l11-7z',
    pause: 'M6 5h4v14H6zm8 0h4v14h-4z',
    replay: 'M12 5V1L7 6l5 5V7a5 5 0 1 1-5 5H5a7 7 0 1 0 7-7z',
    volume: 'M3 9v6h4l5 5V4L7 9H3zm13.5 3A4.5 4.5 0 0 0 14 8v8a4.5 4.5 0 0 0 2.5-4zM14 3.2v2.1a7 7 0 0 1 0 13.4v2.1a9 9 0 0 '
        + '0 0-17.6z',
    muted: 'M3 9v6h4l5 5V4L7 9H3zm13.6 3 2.7-2.7-1.4-1.4-2.7 2.7-2.7-2.7-1.4 1.4 2.7 2.7-2.7 2.7 1.4 1.4 2.7-2.7 2.7 2.7 '
        + '1.4-1.4z',
    captions: 'M19 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2zm-8 7H9.5v-.5h-2v3h2V13H11v1a1 1 0 '
        + '0 1-1 1H7a1 1 0 0 1-1-1v-4a1 1 0 0 1 1-1h3a1 1 0 0 1 1 1v1zm7 0h-1.5v-.5h-2v3h2V13H18v1a1 1 0 0 1-1 1h-3a1 1 0 0 '
        + '1-1-1v-4a1 1 0 0 1 1-1h3a1 1 0 0 1 1 1v1z',
    fullscreen: 'M7 14H5v5h5v-2H7v-3zm-2-4h2V7h3V5H5v5zm12 7h-3v2h5v-5h-2v3zM14 5v2h3v3h2V5h-5z',
    exitfullscreen: 'M5 16h3v3h2v-5H5v2zm3-8H5v2h5V5H8v3zm6 11h2v-3h3v-2h-5v5zm2-11V5h-2v5h5V8h-3z',
};

/**
 * Format milliseconds as M:SS or H:MM:SS.
 *
 * @param {number} ms Time in milliseconds.
 * @returns {string}
 */
const formatTime = (ms) => {
    const totalSec = Math.max(0, Math.floor(ms / 1000));
    const hours = Math.floor(totalSec / 3600);
    const minutes = Math.floor((totalSec % 3600) / 60);
    const seconds = totalSec % 60;
    if (hours > 0) {
        return `${hours}:${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
    }
    return `${minutes}:${String(seconds).padStart(2, '0')}`;
};

/**
 * Create an icon that screen readers skip.
 *
 * @param {string} name Icon name from ICONS.
 * @returns {SVGElement}
 */
const createIcon = (name) => {
    const svg = document.createElementNS(SVG_NS, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    const path = document.createElementNS(SVG_NS, 'path');
    path.setAttribute('d', ICONS[name]);
    path.setAttribute('fill', 'currentColor');
    svg.appendChild(path);
    return svg;
};

/**
 * Show another icon in a button.
 *
 * @param {HTMLButtonElement} button The button.
 * @param {string} name Icon name from ICONS.
 */
const setIcon = (button, name) => {
    button.textContent = '';
    button.appendChild(createIcon(name));
};

/**
 * Create an icon button whose name is read by screen readers and shown on hover.
 *
 * @param {string} action Data action attribute value.
 * @param {string} icon Icon name from ICONS.
 * @param {string} label Accessible name.
 * @returns {HTMLButtonElement}
 */
const createIconButton = (action, icon, label) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'mod-hndvideo-control';
    button.dataset.action = action;
    button.setAttribute('aria-label', label);
    button.title = label;
    setIcon(button, icon);
    return button;
};

/**
 * Whether an element inside a container has focus from the keyboard, rather than from a click or tap.
 *
 * @param {HTMLElement} container Container to look in.
 * @returns {boolean}
 */
const hasKeyboardFocus = (container) => {
    try {
        return Boolean(container.querySelector(':focus-visible'));
    } catch {
        // Browsers without :focus-visible count any focus.
        return container.contains(document.activeElement);
    }
};

/**
 * Add the cover picture, the play layer and the control bar to an embed region.
 *
 * @param {HTMLElement} embed The embed region; the video service's frame is already inside it.
 * @param {Object} media Media adapter.
 * @param {Object} options Options: poster (picture address or empty), maxRate (highest speed offered, as a
 *     percentage, or 0 for every speed), frame (the element holding the service's frame, or null) and aspect
 *     (the video's width divided by its height).
 * @returns {Promise<Object>} Controls: refresh() redraws them, hasStarted() tells whether the video has played.
 */
export const create = async(embed, media, options) => {
    const [
        strPlay, strPause, strReplay, strMute, strUnmute, strVolume, strPosition, strSpeed, strNormal,
        strCaptionsOn, strCaptionsOff, strFullscreen, strExitFullscreen, strTimeOf,
    ] = await getStrings([
        {key: 'controls_play', component: 'mod_hndvideo'},
        {key: 'controls_pause', component: 'mod_hndvideo'},
        {key: 'controls_replay', component: 'mod_hndvideo'},
        {key: 'controls_mute', component: 'mod_hndvideo'},
        {key: 'controls_unmute', component: 'mod_hndvideo'},
        {key: 'controls_volume', component: 'mod_hndvideo'},
        {key: 'controls_position', component: 'mod_hndvideo'},
        {key: 'controls_speed', component: 'mod_hndvideo'},
        {key: 'controls_speed_normal', component: 'mod_hndvideo'},
        {key: 'controls_captions_on', component: 'mod_hndvideo'},
        {key: 'controls_captions_off', component: 'mod_hndvideo'},
        {key: 'fullscreen', component: 'mod_hndvideo'},
        {key: 'exit_fullscreen', component: 'mod_hndvideo'},
        {key: 'controls_time_of', component: 'mod_hndvideo', param: {current: '{current}', duration: '{duration}'}},
    ]);
    const timeOf = (currentMs, durationMs) => strTimeOf
        .replace('{current}', formatTime(currentMs))
        .replace('{duration}', formatTime(durationMs));

    const wrapper = embed.closest('.mod-hndvideo-video-wrapper');
    const root = embed.closest('.mod-hndvideo-player-container');
    const coarse = Boolean(window.matchMedia && window.matchMedia('(pointer: coarse)').matches);
    const state = {
        started: false,
        dragging: false,
        hideTimer: null,
        captionsOn: false,
        tiny: false,
        removed: false,
    };

    embed.classList.add('mod-hndvideo-own-controls');

    // The cover picture hides the video service's own title and links until the video starts,
    // and again at the end, where the service would suggest other videos.
    const cover = document.createElement('div');
    cover.className = 'mod-hndvideo-cover';
    if (options.poster) {
        const img = document.createElement('img');
        img.src = options.poster;
        img.alt = '';
        img.className = 'mod-hndvideo-cover-img';
        cover.appendChild(img);
    }
    // The big play button stays over the picture whenever the video is not playing, where the
    // service would show its own.
    const centre = document.createElement('div');
    centre.className = 'mod-hndvideo-centre';
    const bigPlay = createIconButton('cover-play', 'play', strPlay);
    bigPlay.classList.add('mod-hndvideo-cover-play');
    centre.appendChild(bigPlay);

    // A layer over the video: a click plays or pauses, and nothing reaches the video service's links.
    const shield = document.createElement('div');
    shield.className = 'mod-hndvideo-shield';
    shield.setAttribute('aria-hidden', 'true');

    // Some phones start a video service's player only from a tap inside it. Then, until the video
    // starts, taps in the middle reach the service's play button and these strips keep its links out of reach.
    const blockTop = document.createElement('div');
    blockTop.className = 'mod-hndvideo-blocker mod-hndvideo-blocker-top';
    const blockBottom = document.createElement('div');
    blockBottom.className = 'mod-hndvideo-blocker mod-hndvideo-blocker-bottom';

    const bar = document.createElement('div');
    bar.className = 'mod-hndvideo-controls';
    bar.dataset.region = 'controls';

    const playBtn = createIconButton('play', 'play', strPlay);
    const time = document.createElement('span');
    time.className = 'mod-hndvideo-time';
    time.setAttribute('aria-hidden', 'true');

    const seek = document.createElement('input');
    seek.type = 'range';
    seek.className = 'mod-hndvideo-seek';
    // Left to right in every language, like the progress bar under the video.
    seek.dir = 'ltr';
    seek.min = '0';
    seek.max = '0';
    seek.step = '1';
    seek.value = '0';
    seek.setAttribute('aria-label', strPosition);

    bar.append(playBtn, time, seek);

    let muteBtn = null;
    let volume = null;
    if (typeof media.isMuted === 'function') {
        muteBtn = createIconButton('mute', 'volume', strMute);
        bar.appendChild(muteBtn);
        if (!coarse && typeof media.setVolume === 'function') {
            volume = document.createElement('input');
            volume.type = 'range';
            volume.className = 'mod-hndvideo-volume';
            volume.min = '0';
            volume.max = '100';
            volume.step = '5';
            volume.value = '100';
            volume.setAttribute('aria-label', strVolume);
            bar.appendChild(volume);
        }
    }

    let speed = null;
    if (typeof media.setRate === 'function') {
        speed = document.createElement('select');
        speed.className = 'mod-hndvideo-speed';
        speed.setAttribute('aria-label', strSpeed);
        speed.title = strSpeed;
        bar.appendChild(speed);
    }

    const captionsBtn = typeof media.setCaptions === 'function'
        ? createIconButton('captions', 'captions', strCaptionsOn) : null;
    if (captionsBtn) {
        captionsBtn.setAttribute('aria-pressed', 'false');
        captionsBtn.hidden = true;
        bar.appendChild(captionsBtn);
    }

    const fullscreenBtn = createIconButton('fullscreen', 'fullscreen', strFullscreen);
    fullscreenBtn.hidden = true;
    bar.appendChild(fullscreenBtn);

    embed.append(shield, cover, centre, blockTop, blockBottom, bar);

    const isPlaying = () => !media.isPaused() && !media.isEnded();

    const showControls = () => {
        embed.classList.remove('mod-hndvideo-controls-hidden');
        window.clearTimeout(state.hideTimer);
        state.hideTimer = window.setTimeout(() => {
            if (isPlaying() && !state.dragging && !hasKeyboardFocus(bar)) {
                embed.classList.add('mod-hndvideo-controls-hidden');
            }
        }, HIDE_AFTER_MS);
    };

    const renderTime = (currentMs) => {
        const durationMs = media.getDurationMs();
        time.textContent = `${formatTime(currentMs)} / ${formatTime(durationMs)}`;
        if (!state.dragging) {
            seek.max = String(Math.max(0, Math.round(durationMs / 1000)));
            seek.value = String(Math.round(currentMs / 1000));
        }
        seek.setAttribute('aria-valuetext', timeOf(currentMs, durationMs));
    };

    const renderPlayState = () => {
        const ended = media.isEnded();
        const playing = isPlaying();
        let icon = 'play';
        let label = strPlay;
        if (playing) {
            icon = 'pause';
            label = strPause;
        } else if (ended) {
            icon = 'replay';
            label = strReplay;
        }
        setIcon(playBtn, icon);
        playBtn.setAttribute('aria-label', label);
        playBtn.title = label;
        setIcon(bigPlay, ended ? 'replay' : 'play');
        bigPlay.setAttribute('aria-label', ended ? strReplay : strPlay);
        bigPlay.title = ended ? strReplay : strPlay;
        if (playing && !centre.hidden && hasKeyboardFocus(centre)) {
            // A keyboard user who started the video keeps their place, on the bar's play button.
            playBtn.focus();
        }
        centre.hidden = playing;
        cover.hidden = state.started && !ended;
        embed.classList.toggle('mod-hndvideo-started', state.started);
        if (playing) {
            showControls();
        } else {
            window.clearTimeout(state.hideTimer);
            embed.classList.remove('mod-hndvideo-controls-hidden');
        }
    };

    const togglePlay = () => {
        if (isPlaying()) {
            media.pause();
            return;
        }
        if (media.isEnded()) {
            media.seekMs(0);
        }
        media.play();
    };

    const renderVolume = () => {
        if (!muteBtn) {
            return;
        }
        const muted = media.isMuted();
        setIcon(muteBtn, muted ? 'muted' : 'volume');
        muteBtn.setAttribute('aria-label', muted ? strUnmute : strMute);
        muteBtn.title = muted ? strUnmute : strMute;
        if (volume) {
            volume.value = String(muted ? 0 : media.getVolume());
        }
    };

    const renderSpeed = () => {
        if (!speed) {
            return;
        }
        // Only speeds that still count towards progress are offered.
        const offered = typeof media.getAvailableRates === 'function' ? media.getAvailableRates() : [100];
        const rates = options.maxRate ? offered.filter((rate) => rate <= options.maxRate) : offered;
        const current = media.getRate();
        const wanted = rates.includes(current) ? rates : [...rates, current].sort((a, b) => a - b);
        const label = (rate) => (rate === 100 && !state.tiny ? strNormal : `${rate / 100}x`);
        const shown = [...speed.options].map((option) => `${option.value}:${option.textContent}`).join();
        if (shown !== wanted.map((rate) => `${rate}:${label(rate)}`).join()) {
            speed.textContent = '';
            for (const rate of wanted) {
                const option = document.createElement('option');
                option.value = String(rate);
                option.textContent = label(rate);
                speed.appendChild(option);
            }
        }
        speed.value = String(current);
    };

    const renderCaptions = () => {
        if (!captionsBtn) {
            return;
        }
        captionsBtn.hidden = !media.hasCaptions();
        captionsBtn.setAttribute('aria-pressed', state.captionsOn ? 'true' : 'false');
        captionsBtn.setAttribute('aria-label', state.captionsOn ? strCaptionsOff : strCaptionsOn);
        captionsBtn.title = state.captionsOn ? strCaptionsOff : strCaptionsOn;
    };

    // The Full screen button below the video belongs to the full screen controller; this one presses it.
    const findFullscreenToggle = () => (root ? root.querySelector('[data-action="toggle-fullscreen"]') : null);
    const renderFullscreen = () => {
        const toggle = findFullscreenToggle();
        fullscreenBtn.hidden = !toggle;
        const active = Boolean(wrapper && wrapper.classList.contains('mod-hndvideo-fullscreen-active'));
        setIcon(fullscreenBtn, active ? 'exitfullscreen' : 'fullscreen');
        fullscreenBtn.setAttribute('aria-label', active ? strExitFullscreen : strFullscreen);
        fullscreenBtn.title = active ? strExitFullscreen : strFullscreen;
    };

    bigPlay.addEventListener('click', () => {
        togglePlay();
        if (coarse && !state.started) {
            window.setTimeout(() => {
                if (!state.started && media.isPaused()) {
                    embed.classList.add('mod-hndvideo-tapthrough');
                }
            }, TAP_THROUGH_AFTER_MS);
        }
    });
    playBtn.addEventListener('click', togglePlay);

    shield.addEventListener('click', (e) => {
        // A tap on a phone first brings the controls back, as video players do.
        if (coarse && embed.classList.contains('mod-hndvideo-controls-hidden')) {
            e.preventDefault();
            showControls();
            return;
        }
        togglePlay();
    });
    shield.addEventListener('dblclick', () => {
        const toggle = findFullscreenToggle();
        if (toggle) {
            toggle.click();
        }
    });

    seek.addEventListener('input', () => {
        state.dragging = true;
        const ms = Number(seek.value) * 1000;
        time.textContent = `${formatTime(ms)} / ${formatTime(media.getDurationMs())}`;
        seek.setAttribute('aria-valuetext', timeOf(ms, media.getDurationMs()));
    });
    seek.addEventListener('change', () => {
        state.dragging = false;
        media.seekMs(Number(seek.value) * 1000);
        renderTime(media.getCurrentMs());
    });

    if (muteBtn) {
        muteBtn.addEventListener('click', () => {
            if (media.isMuted()) {
                media.unMute();
                if (media.getVolume() === 0) {
                    media.setVolume(50);
                }
            } else {
                media.mute();
            }
            renderVolume();
        });
    }
    if (volume) {
        volume.addEventListener('input', () => {
            const value = Number(volume.value);
            media.setVolume(value);
            if (value > 0 && media.isMuted()) {
                media.unMute();
            } else if (value === 0 && !media.isMuted()) {
                media.mute();
            }
            renderVolume();
        });
    }
    if (speed) {
        speed.addEventListener('change', () => media.setRate(Number(speed.value)));
    }
    if (captionsBtn) {
        captionsBtn.addEventListener('click', () => {
            state.captionsOn = !state.captionsOn;
            media.setCaptions(state.captionsOn);
            renderCaptions();
        });
    }
    fullscreenBtn.addEventListener('click', () => {
        const toggle = findFullscreenToggle();
        if (toggle) {
            toggle.click();
        }
    });

    embed.addEventListener('pointermove', (e) => {
        if (e.pointerType !== 'touch') {
            showControls();
        }
    });
    embed.addEventListener('focusin', showControls);
    embed.addEventListener('pointerleave', () => {
        if (isPlaying() && !state.dragging && !hasKeyboardFocus(bar)) {
            window.clearTimeout(state.hideTimer);
            embed.classList.add('mod-hndvideo-controls-hidden');
        }
    });

    media.on('playing', () => {
        if (!state.started) {
            state.started = true;
            embed.classList.remove('mod-hndvideo-tapthrough');
            if (captionsBtn && typeof media.captionsOn === 'function') {
                state.captionsOn = media.captionsOn();
            }
        }
        renderPlayState();
        renderSpeed();
        renderCaptions();
    });
    media.on('pause', renderPlayState);
    media.on('ended', () => {
        renderPlayState();
        renderTime(media.getCurrentMs());
    });
    media.on('timeupdate', () => renderTime(media.getCurrentMs()));
    media.on('seeked', () => renderTime(media.getCurrentMs()));
    media.on('ratechange', renderSpeed);

    if (wrapper && typeof window.MutationObserver === 'function') {
        new window.MutationObserver(renderFullscreen).observe(wrapper, {attributes: true, attributeFilter: ['class']});
    }
    if (root && typeof window.MutationObserver === 'function') {
        // The Full screen button below the video can be added after the controls.
        const watcher = new window.MutationObserver(() => {
            if (findFullscreenToggle()) {
                renderFullscreen();
                watcher.disconnect();
            }
        });
        watcher.observe(root, {childList: true, subtree: true});
    }

    // A video that cannot play here keeps the video service's own message on screen.
    const removeControls = () => {
        state.removed = true;
        window.clearTimeout(state.hideTimer);
        shield.remove();
        cover.remove();
        centre.remove();
        if (options.frame) {
            options.frame.classList.remove('mod-hndvideo-frame-fitted');
            options.frame.removeAttribute('style');
        }
        blockTop.remove();
        blockBottom.remove();
        bar.remove();
        embed.style.removeProperty('--mod-hndvideo-centre-size');
        embed.classList.remove('mod-hndvideo-own-controls', 'mod-hndvideo-controls-hidden', 'mod-hndvideo-started',
            'mod-hndvideo-tapthrough', 'mod-hndvideo-narrow', 'mod-hndvideo-tiny');
    };
    if (typeof media.isUnavailable === 'function' && media.isUnavailable()) {
        removeControls();
        return {refresh: () => null, hasStarted: () => false};
    }
    media.on('unavailable', removeControls);

    // The frame is as wide as the picture and centred, and taller than the region by FRAME_HEIGHT_RATIO.
    const fitFrame = () => {
        const frame = options.frame;
        // Exact sizes, not whole pixels, so no hairline of the region shows beside the picture.
        const {width, height} = embed.getBoundingClientRect();
        const centreMin = height < SHORT_PLAYER_PX ? CENTRE_MIN_SHORT_PX : CENTRE_MIN_PX;
        embed.style.setProperty('--mod-hndvideo-centre-size', `${Math.max(centreMin, Math.round(height * CENTRE_SHARE))}px`);
        if (!frame || !width || !height || !(options.aspect > 0)) {
            return;
        }
        // YouTube gives its sizes in whole pixels (200 by 113 for 16:9), so a near match is taken as the region's own shape.
        const regionAspect = width / height;
        const aspect = Math.abs(options.aspect - regionAspect) / regionAspect < ASPECT_SNAP ? regionAspect : options.aspect;
        const pictureWidth = Math.min(width, height * aspect);
        const pictureHeight = pictureWidth / aspect;
        const frameHeight = pictureHeight * FRAME_HEIGHT_RATIO;
        frame.classList.add('mod-hndvideo-frame-fitted');
        frame.style.width = `${pictureWidth}px`;
        frame.style.height = `${frameHeight}px`;
        frame.style.left = `${(width - pictureWidth) / 2}px`;
        frame.style.top = `${(height - frameHeight) / 2}px`;
    };
    const checkWidth = () => {
        if (state.removed) {
            return;
        }
        embed.classList.toggle('mod-hndvideo-narrow', embed.clientWidth < NARROW_PX);
        const tiny = embed.clientWidth < TINY_PX;
        embed.classList.toggle('mod-hndvideo-tiny', tiny);
        if (tiny !== state.tiny) {
            state.tiny = tiny;
            renderSpeed();
        }
        fitFrame();
    };
    if (typeof window.ResizeObserver === 'function') {
        new window.ResizeObserver(checkWidth).observe(embed);
    } else {
        window.addEventListener('resize', checkWidth);
    }
    checkWidth();

    const refresh = () => {
        renderTime(media.getCurrentMs());
        renderPlayState();
        renderVolume();
        renderSpeed();
        renderCaptions();
        renderFullscreen();
    };
    refresh();

    return {
        refresh,
        hasStarted: () => state.started,
    };
};
