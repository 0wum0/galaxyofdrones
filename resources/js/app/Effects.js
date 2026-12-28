import { EventBus } from '../event-bus';

/**
 * How much moves on this device. The styles use the attribute of the page.
 */
const KEY = 'effects';
const LEVELS = ['high', 'low', 'off'];

export default {
    levels: LEVELS,
    level: 'high',

    start() {
        let stored;

        try {
            stored = window.localStorage.getItem(KEY);
        } catch (e) {
            // The browser does not allow to store anything.
        }

        this.apply(_.includes(LEVELS, stored) ? stored : this.suggestion());
    },

    /**
     * Old devices and people who do not like movements start with less.
     */
    suggestion() {
        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return 'off';
        }

        const { deviceMemory, hardwareConcurrency } = window.navigator;

        return deviceMemory <= 2 || hardwareConcurrency <= 2 ? 'low' : 'high';
    },

    save(level) {
        this.apply(level);

        try {
            window.localStorage.setItem(KEY, level);
        } catch (e) {
            // The browser does not allow to store anything.
        }

        EventBus.$emit('effects-changed', level);
    },

    apply(level) {
        this.level = level;
        document.documentElement.setAttribute('data-effects', level);
    },

    isHigh() {
        return this.level === 'high';
    },

    isOff() {
        return this.level === 'off';
    }
};
