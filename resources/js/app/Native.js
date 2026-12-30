/**
 * The bridge to the apps for Android and iPhone. The app only opens it for our own address, and
 * a browser does not have it.
 */
const TIMEOUT = 30000;
// The bridge only knows text, so a film has to be sent in parts.
const PART = 384 * 1024;
const calls = {};

let count = 0;

const toBase64 = blob => new Promise((resolve, reject) => {
    const reader = new FileReader();

    reader.onload = () => resolve(reader.result.slice(reader.result.indexOf(',') + 1));
    reader.onerror = () => reject(reader.error);
    reader.readAsDataURL(blob);
});

export default {
    // The app can only ask the system later, so the last answer is kept.
    permission: 'default',

    isApp() {
        return !!window.GalaxyBridge;
    },

    /**
     * The app on an iPhone brings its files with an own address.
     */
    isApple() {
        return this.isApp() && !!window.GALAXY_FILES;
    },

    start() {
        if (!this.isApp()) {
            return;
        }

        window.GalaxyBridge.onmessage = ({ data }) => this.receive(JSON.parse(data));
        // The app closes what is open first if the player goes back.
        window.closeTopLayer = () => this.closeTopLayer();
        this.addSharing();
    },

    receive({ id, error, result }) {
        const call = calls[id];

        if (!call) {
            return;
        }

        delete calls[id];
        clearTimeout(call.timer);

        if (error) {
            call.reject(new DOMException(error, error));
        } else {
            call.resolve(result);
        }
    },

    call(action, data = {}, timeout = TIMEOUT) {
        return new Promise((resolve, reject) => {
            count += 1;

            const id = count;
            const timer = timeout && setTimeout(() => {
                this.receive({ id, error: 'TimeoutError' });
            }, timeout);

            calls[id] = { resolve, reject, timer };
            window.GalaxyBridge.postMessage(JSON.stringify({ id, action, ...data }));
        });
    },

    /**
     * The view of the app does not know these functions of the browser.
     */
    addSharing() {
        navigator.canShare = ({ files } = {}) => !files || files.length === 1;
        navigator.share = async ({
            title, text, url, files
        }) => {
            const file = files && files[0];

            if (file) {
                await this.send(file);
            }

            return this.call(file ? 'share-file' : 'share', {
                title, text: [text, url].filter(Boolean).join(' ')
            });
        };
    },

    async send(file) {
        await this.call('file-start', { name: file.name, type: file.type });

        for (let start = 0; start < file.size; start += PART) {
            // The parts have to arrive in this order.
            // eslint-disable-next-line no-await-in-loop
            const data = await toBase64(file.slice(start, start + PART));

            // eslint-disable-next-line no-await-in-loop
            await this.call('file-part', { data });
        }
    },

    async save(file) {
        await this.send(file);

        return this.call('file-save');
    },

    /**
     * @return {boolean} was there anything to close?
     */
    closeTopLayer() {
        if (Swal.isVisible()) {
            Swal.close();

            return true;
        }

        const modal = $('.modal.show').last();

        if (modal.length) {
            modal.modal('hide');

            return true;
        }

        return false;
    },

    async updatePermission() {
        this.permission = await this.call('push-permission');
    },

    async requestPermission() {
        // The player needs time to answer.
        this.permission = await this.call('push-request', {}, 0);

        return this.permission;
    },

    subscription() {
        return this.call('push-subscription');
    },

    subscribe(key) {
        return this.call('push-subscribe', { key });
    },

    unsubscribe() {
        return this.call('push-unsubscribe');
    }
};
