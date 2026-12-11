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
 * Bulk messaging trigger for the Video Progress report page.
 *
 * @module     mod_hndvideo/report
 * @copyright  2026 Rohin Grover
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {showModal} from 'core_message/message_send_bulk';
import Notification from 'core/notification';

/**
 * Parse comma-separated numeric user IDs from a button's data attribute.
 *
 * @param {string} raw Value of data-userids.
 * @returns {number[]}
 */
const parseUserIds = (raw) => {
    if (!raw) {
        return [];
    }
    return raw
        .split(',')
        .map((part) => parseInt(part.trim(), 10))
        .filter((id) => !Number.isNaN(id) && id > 0);
};

/**
 * Open the bulk message modal for a clicked report button.
 *
 * @param {HTMLElement} button Trigger button element.
 * @returns {Promise<void>}
 */
const handleMessageClick = async(button) => {
    const userIds = parseUserIds(button.dataset.userids || '');
    if (userIds.length === 0) {
        return;
    }
    try {
        await showModal(userIds);
    } catch (error) {
        Notification.exception(error);
    }
};

/**
 * Initialise report page actions.
 */
export const init = () => {
    const buttons = document.querySelectorAll('[data-action="hndvideo-bulk-message"]');
    buttons.forEach((button) => {
        if (button.dataset.hndvideoBound === '1') {
            return;
        }
        button.dataset.hndvideoBound = '1';
        button.addEventListener('click', (event) => {
            event.preventDefault();
            handleMessageClick(button);
        });
    });
};
