import Vue from 'vue';

const LIMIT = 8;
const LENGTH = 220;
const errors = [];

/**
 * The last errors of this page. They only leave the browser with a bug report.
 */
const ErrorLog = {
    start() {
        window.addEventListener('error', ({ message, filename, lineno }) => {
            ErrorLog.add(`${message} (${(filename || '').split('/').pop()}:${lineno})`);
        });
        window.addEventListener('unhandledrejection', ({ reason }) => {
            // The requests are already there.
            if (!reason || !reason.config) {
                ErrorLog.add((reason && reason.message) || reason);
            }
        });

        Vue.config.errorHandler = error => {
            ErrorLog.add(error.message);
            console.error(error);
        };
    },

    add(text) {
        errors.push(`${new Date().toLocaleTimeString()} ${text}`.slice(0, LENGTH));
        errors.splice(0, errors.length - LIMIT);
    },

    addRequest(status, { method, url }) {
        const path = (url || '').replace(/^https?:\/\/[^/]+/, '').split('?')[0];

        ErrorLog.add(`${status || '–'} ${(method || '').toUpperCase()} ${path}`);
    },

    text() {
        return errors.join('\n');
    }
};

export default ErrorLog;
