import Effects from './app/Effects';
import ErrorLog from './app/ErrorLog';
import InstallApp from './app/InstallApp';
import Native from './app/Native';
import patchModal from './app/ModalPatch';
import Push from './app/Push';
import StartScene from './app/StartScene';
import Sync from './app/Sync';

window._ = require('lodash');

/**
 * We'll load jQuery and the Bootstrap jQuery plugin which provides support
 * for JavaScript based Bootstrap features such as modals and tabs. This
 * code may be modified to fit the specific needs of your application.
 */

try {
    window.Popper = require('popper.js').default;
    window.$ = window.jQuery = require('jquery');

    require('bootstrap');
    patchModal(window.$);
} catch (e) {}

/**
 * We'll load the axios HTTP library which allows us to easily issue requests
 * to our Laravel back-end. This library automatically handles sending the
 * CSRF token as a header based on the value of the "XSRF" token cookie.
 */

window.axios = require('axios');

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

/**
 * Next we will register the CSRF Token as a common header with Axios so that
 * all outgoing HTTP requests automatically have it attached. This is just
 * a simple convenience so we don't have to attach every token manually.
 */

const token = document.head.querySelector('meta[name="csrf-token"]');

if (token) {
    window.axios.defaults.headers.common['X-CSRF-TOKEN'] = token.content;
} else {
    console.error('CSRF token not found: https://laravel.com/docs/csrf#csrf-x-csrf-token');
}

/**
 * The page belongs to one galaxy. Every call has to use the same one.
 */

const universe = document.head.querySelector('meta[name="universe"]');

if (universe) {
    window.axios.defaults.headers.common['X-Universe'] = universe.content;
    window.STORAGE_SUFFIX = `-${universe.content}`;
}

/**
 * We will import the required libs.
 */

window.Vue = require('vue');
window.Swal = require('sweetalert2');
window.moment = require('moment');

ErrorLog.start();

moment.locale(document.querySelector('html').getAttribute('lang'));

require('leaflet');
require('perfect-scrollbar');

/**
 * We will register the global error handling.
 */

const isFull = (response, { method }) => {
    const { status, headers = {} } = response || {};

    return (status === 503 && !!headers['x-repeat'])
        || (method === 'get' && [502, 503, 504, 508].includes(status));
};

window.axios.interceptors.response.use(response => {
    // Show the result of an action immediately.
    if (response.config.method !== 'get') {
        Sync.poll();
    }

    return response;
}, error => {
    const status = _.get(error.response, 'status');
    const config = error.config || {};
    const isBroken = [500, 502, 503, 504, 508].includes(status);

    ErrorLog.addRequest(status, config);

    // Too many or no connection for a moment: reading again changes nothing.
    if ((status === 429 || !error.response) && config.method === 'get' && !config.isRepeated) {
        return new Promise(resolve => setTimeout(resolve, 1500))
            .then(() => window.axios({ ...config, isRepeated: true }));
    }

    // The server has no room for a moment and nothing has happened yet.
    const repeats = config.repeats || 0;

    if (repeats < 4 && isFull(error.response, config)) {
        const delay = 700 * (repeats + 1) + Math.random() * 500;

        return new Promise(resolve => setTimeout(resolve, delay))
            .then(() => window.axios({ ...config, repeats: repeats + 1 }));
    }

    if (status === 401 || status === 403) {
        window.location.reload();
    } else if (isBroken && !config.isSilent) {
        Swal.fire({
            icon: 'error',
            title: Translations.error.whoops,
            text: Translations.error.wrong,
            showConfirmButton: false,
            timer: 1500
        });
    }

    return Promise.reject(error);
});

/**
 * We will choose how much moves on this device.
 */

Native.start();
Effects.start();
StartScene.start();

/**
 * We will prepare the app and its push messages.
 */

if (window.SERVICE_WORKER_URL) {
    Push.start(window.SERVICE_WORKER_URL);
}

InstallApp.start();

/**
 * We will start the background updates of the game page.
 */

if (window.SYNC_URL) {
    Sync.start(window.SYNC_URL, window.SYNC_INTERVAL);
}
