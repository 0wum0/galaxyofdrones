import Native from './Native';
import Push from './Push';

const STORAGE_KEY = 'install-app';
const PAUSE = 14 * 24 * 60 * 60 * 1000;

/**
 * Offers the app on phones and tablets. It is on every page, also before the
 * login, so it does not use Vue.
 */
export default {
    element: undefined,

    start() {
        this.element = document.getElementById('install-app');

        // The Android app only gets the hint for an update.
        if (!this.element || (Push.isApp() && !Native.isApp()) || this.isPaused()
            || !window.matchMedia('(pointer: coarse)').matches) {
            return;
        }

        this.element.querySelector('[data-install-close]').addEventListener('click', () => this.close());
        this.element.querySelector('[data-install-start]').addEventListener('click', () => this.install());
        window.addEventListener('appinstalled', () => this.close());

        const store = this.store();

        if (store) {
            this.element.querySelector('[data-install-start] span').textContent = store.text;
        }

        this.element.hidden = false;
    },

    /**
     * Our own app is much better on Android and on an iPhone.
     */
    store() {
        const {
            android, androidText, apple, appleText
        } = this.element.dataset;

        if (/Android/.test(navigator.userAgent)) {
            return android && { url: android, text: androidText };
        }

        return Push.needsApp() && apple ? { url: apple, text: appleText } : undefined;
    },

    isPaused() {
        try {
            return Date.now() - Number(window.localStorage.getItem(STORAGE_KEY)) < PAUSE;
        } catch (e) {
            return false;
        }
    },

    close() {
        this.element.hidden = true;

        try {
            window.localStorage.setItem(STORAGE_KEY, Date.now());
        } catch (e) {
            // The browser does not allow to store anything.
        }
    },

    /**
     * Not every browser can ask the player, so the others show the way.
     */
    install() {
        const store = this.store();

        if (store) {
            window.location.href = store.url;

            return;
        }

        if (Push.installEvent) {
            Push.install();

            return;
        }

        const name = Push.needsApp() ? 'apple' : 'menu';

        this.element.querySelector(`[data-install-help="${name}"]`).hidden = false;
        this.element.querySelector('[data-install-start]').hidden = true;
    }
};
