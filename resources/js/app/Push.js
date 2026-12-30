import Native from './Native';

/**
 * The app on the device and its push messages. The choice belongs to the
 * device, so it is stored in the browser together with the player.
 */

const STORAGE_KEY = 'push';

// The devices belong to the main game, even if the page shows the season.
const OPTIONS = { isSilent: true, headers: { 'X-Universe': 'main' } };

// Some browsers never answer if they do not reach their push service.
const SUBSCRIBE_TIMEOUT = 20000;

const withTimeout = promise => Promise.race([promise, new Promise((resolve, reject) => {
    setTimeout(() => reject(new DOMException('Timeout', 'TimeoutError')), SUBSCRIBE_TIMEOUT);
})]);

const toBytes = value => {
    const text = window.atob(value.replace(/-/g, '+').replace(/_/g, '/'));

    return Uint8Array.from(text, char => char.charCodeAt(0));
};

const toText = buffer => window.btoa(String.fromCharCode(...new Uint8Array(buffer)))
    .replace(/\+/g, '-')
    .replace(/\//g, '_')
    .replace(/=+$/, '');

export default {
    registration: undefined,
    installEvent: undefined,
    listeners: [],

    start(url) {
        // Nobody should get the messages of a player who has left.
        document.addEventListener('click', event => this.logout(event));

        if (Native.isApp()) {
            this.startNative();

            return;
        }

        if (!('serviceWorker' in navigator)) {
            return;
        }

        this.registration = navigator.serviceWorker.register(url, { scope: '/' });
        this.registration.then(() => this.restore()).catch(() => {});

        window.addEventListener('beforeinstallprompt', event => {
            event.preventDefault();
            this.setInstallEvent(event);
        });

        window.addEventListener('appinstalled', () => this.setInstallEvent(undefined));
    },

    /**
     * The Android app has the files and shows the messages without a worker.
     */
    startNative() {
        Native.updatePermission().then(() => this.restore()).catch(() => {});
    },

    setInstallEvent(event) {
        this.installEvent = event;
        this.listeners.forEach(listener => listener());
    },

    /**
     * The browser only asks after a click of the player.
     */
    install() {
        const event = this.installEvent;

        this.setInstallEvent(undefined);
        event.prompt();
    },

    isApp() {
        return Native.isApp()
            || window.navigator.standalone === true
            || window.matchMedia('(display-mode: standalone)').matches;
    },

    /**
     * An iPhone only has push messages in the app on the home screen.
     */
    needsApp() {
        const isApple = /iPhone|iPad|iPod/.test(navigator.userAgent)
            || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1);

        return isApple && !this.isApp();
    },

    isSupported() {
        return Native.isApp()
            || (!!this.registration && 'PushManager' in window && 'Notification' in window);
    },

    permission() {
        if (Native.isApp()) {
            return Native.permission;
        }

        return this.isSupported() ? Notification.permission : 'denied';
    },

    requestPermission() {
        return Native.isApp() ? Native.requestPermission() : Notification.requestPermission();
    },

    /**
     * Get the choice of the player on this device.
     */
    settings() {
        try {
            const settings = JSON.parse(window.localStorage.getItem(STORAGE_KEY));

            return settings.user === window.PUSH.user ? settings : undefined;
        } catch (e) {
            return undefined;
        }
    },

    save(settings) {
        try {
            if (settings) {
                window.localStorage.setItem(STORAGE_KEY, JSON.stringify(settings));
            } else {
                window.localStorage.removeItem(STORAGE_KEY);
            }
        } catch (e) {
            // The browser does not allow to store anything.
        }
    },

    async subscription() {
        if (Native.isApp()) {
            return Native.subscription();
        }

        const registration = await this.registration;

        return registration.pushManager.getSubscription();
    },

    /**
     * Send the address of this device to the game.
     */
    async enable(types) {
        const subscription = Native.isApp()
            ? await Native.subscribe(window.PUSH.key)
            : await this.subscribe();

        await axios.put(window.PUSH.url, { ...subscription, types }, OPTIONS);

        this.save({ user: window.PUSH.user, types });
    },

    /**
     * Get the address of this browser.
     */
    async subscribe() {
        await this.registration;
        const registration = await navigator.serviceWorker.ready;
        let subscription = await registration.pushManager.getSubscription();

        // The game has new keys, so the old address does not work anymore.
        if (subscription && toText(subscription.options.applicationServerKey) !== window.PUSH.key) {
            await subscription.unsubscribe();
            subscription = undefined;
        }

        subscription = subscription || await withTimeout(registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: toBytes(window.PUSH.key)
        }));

        return {
            endpoint: subscription.endpoint,
            public_key: toText(subscription.getKey('p256dh')),
            auth_token: toText(subscription.getKey('auth'))
        };
    },

    async test() {
        const { endpoint } = await this.subscription();
        const { data } = await axios.post(window.PUSH.testUrl, { endpoint }, OPTIONS);

        return data;
    },

    /**
     * The browser keeps an expired address, so it has to get a new one.
     */
    async renew(types) {
        const subscription = await this.subscription();

        if (subscription) {
            await this.unsubscribe(subscription);
        }

        return this.enable(types);
    },

    async disable() {
        const subscription = await this.subscription();

        if (subscription) {
            await axios.delete(window.PUSH.url, {
                ...OPTIONS,
                data: { endpoint: subscription.endpoint }
            });
            await this.unsubscribe(subscription);
        }

        this.save(undefined);
    },

    unsubscribe(subscription) {
        return Native.isApp() ? Native.unsubscribe() : subscription.unsubscribe();
    },

    /**
     * The browser can change the address at any time.
     */
    async restore() {
        const settings = this.settings();

        if (settings && this.permission() === 'granted') {
            await this.enable(settings.types);
        }
    },

    logout(event) {
        const link = event.target.closest && event.target.closest('a[data-logout]');

        if (!link || !this.settings() || !this.isSupported()) {
            return;
        }

        event.preventDefault();

        const leave = () => { window.location.href = link.href; };

        // The choice stays, so the messages are back with the next login.
        this.subscription()
            .then(subscription => subscription && axios.delete(window.PUSH.url, {
                ...OPTIONS,
                data: { endpoint: subscription.endpoint },
                timeout: 3000
            }))
            .then(leave, leave);
    }
};
