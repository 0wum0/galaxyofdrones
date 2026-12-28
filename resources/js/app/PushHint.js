import { EventBus } from '../event-bus';
import Push from './Push';

// The app asks once more, because it shares the storage with the browser.
const STORAGE_KEY = Push.isApp() ? 'push-hint-app' : 'push-hint';

/**
 * Tells the player once about the push messages. Beginners have enough to read.
 */
export default {
    data() {
        return {
            isVisible: false
        };
    },

    created() {
        EventBus.$on('user-updated', this.update);
    },

    methods: {
        update({ level }) {
            this.isVisible = (level >= 2 || Push.isApp()) && !this.isHidden()
                && (Push.needsApp() || Push.permission() === 'default');
        },

        isHidden() {
            try {
                return !!window.localStorage.getItem(STORAGE_KEY);
            } catch (e) {
                return true;
            }
        },

        hide() {
            this.isVisible = false;

            try {
                window.localStorage.setItem(STORAGE_KEY, '1');
            } catch (e) {
                // The browser does not allow to store anything.
            }
        },

        open() {
            this.hide();
            EventBus.$emit('setting-click', 'push');
        }
    }
};
