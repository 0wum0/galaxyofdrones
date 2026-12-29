import { EventBus } from '../event-bus';
import Effects from './Effects';
import Sound from './Sound';
import Voice from './Voice';

/**
 * The big moments with a scene over the whole screen, one after the other.
 */
// The season has its own moments.
const storageKey = () => `celebration${window.STORAGE_SUFFIX || ''}`;
const DURATION = 9000;
const PAUSE = 600;
const SPARKS = { high: 36, low: 12, off: 0 };

export default {
    data() {
        return {
            queue: [],
            current: undefined,
            sparks: []
        };
    },

    created() {
        EventBus.$on('sync', ({ celebrations }) => this.sync(celebrations));
        // Nobody should be disturbed while reading or typing.
        EventBus.$on('modal-hidden', () => setTimeout(this.next, PAUSE));
        document.addEventListener('visibilitychange', this.next);
        document.addEventListener('keydown', ({ key }) => key === 'Escape' && this.close());
    },

    methods: {
        sync(items) {
            const last = this.last();

            _.filter(items, item => item.id > last && !_.some(this.queue, { id: item.id }))
                .forEach(item => this.queue.push(item));

            this.next();
        },

        next() {
            if (this.current || !this.queue.length || document.hidden
                || document.body.classList.contains('modal-open')) {
                return;
            }

            const item = this.queue.shift();

            // Another tab was faster.
            if (item.id <= this.last()) {
                this.next();

                return;
            }

            this.remember(item.id);
            this.show(item);
        },

        show(item) {
            this.sparks = _.times(SPARKS[Effects.level], index => ({
                id: index,
                style: {
                    animationDelay: `${_.random(0, 1.6, true)}s`,
                    animationDuration: `${_.random(1.6, 3.4, true)}s`,
                    '--x': `${_.random(-46, 46, true)}vw`,
                    '--y': `${_.random(-44, 30, true)}vh`,
                    '--size': `${_.random(3, 9)}px`
                }
            }));

            this.current = item;
            this.timeout = setTimeout(this.close, DURATION);
            Sound.fanfare();

            if (Sound.settings.voice && Sound.settings.voice_moment) {
                setTimeout(() => Voice.speak(item.voice, { clips: item.clips }), 900);
            }
        },

        close() {
            if (!this.current) {
                return;
            }

            clearTimeout(this.timeout);
            this.current = undefined;
            setTimeout(this.next, PAUSE);
        },

        last() {
            try {
                return Number(window.localStorage.getItem(storageKey())) || this.lastId || 0;
            } catch (e) {
                return this.lastId || 0;
            }
        },

        remember(id) {
            this.lastId = id;

            try {
                window.localStorage.setItem(storageKey(), id);
            } catch (e) {
                // The browser does not allow to store anything.
            }
        }
    }
};
