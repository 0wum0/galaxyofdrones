import { EventBus } from '../event-bus';
import Effects from './Effects';
import Modal from './Modal';
import Sound from './Sound';

const START_PAUSE = 2500;
const CHECK_INTERVAL = 1000;
const CLAIM_TIME = 8000;
const REFRESH_PAUSE = 60 * 1000;
const WEEK_DAYS = 7;
const SPARKS = { high: 28, low: 12, off: 0 };

// The season has its own rewards.
const storageKey = () => `daily-reward${window.STORAGE_SUFFIX || ''}`;

/**
 * The reward of the day opens by itself once a day.
 */
export default Modal.extend({
    data() {
        return {
            login: undefined,
            step: undefined,
            resetAt: undefined,
            opened: undefined,
            selectedWeek: 0,
            sparks: [],
            isStill: false,
            isSubmitted: false,
            isFailed: false
        };
    },

    created() {
        EventBus.$on('task-updated', this.update);
        EventBus.$on('task-failed', () => {
            this.isFailed = this.isSubmitted;
            this.isSubmitted = false;
        });
        EventBus.$on('daily-reward-click', this.open);
        setTimeout(() => {
            this.interval = setInterval(this.check, CHECK_INTERVAL);
        }, START_PAUSE);
    },

    mounted() {
        this.$modal.on('hidden.bs.modal', () => { this.opened = undefined; });
    },

    beforeDestroy() {
        clearInterval(this.interval);
    },

    computed: {
        /**
         * The day in the middle of the window.
         */
        current() {
            return this.opened || this.login.days[this.login.day - 1];
        },

        week() {
            const start = this.selectedWeek * WEEK_DAYS;

            return this.login.days.slice(start, start + WEEK_DAYS);
        },

        chests() {
            return _.filter(this.login.days, 'chest');
        }
    },

    methods: {
        update({ login, tutorial, reset_at: resetAt }) {
            const { login: old } = this;

            this.login = login || undefined;
            this.resetAt = resetAt;
            this.step = _.find(tutorial, step => !step.is_claimed);

            if (!login) {
                this.close();

                return;
            }

            if (!old || old.day !== login.day) {
                this.selectWeek(Math.floor((login.day - 1) / WEEK_DAYS));
            }

            if (this.isSubmitted && !login.is_claimable) {
                this.celebrate();
            }
        },

        /**
         * Beginners first learn the game.
         */
        check() {
            if (this.isOver()) {
                this.refreshedAt = Date.now();
                EventBus.$emit('task-refresh');
            } else if (_.get(this.login, 'is_claimable') && _.get(this.step, 'is_long', true)
                && !this.isEnabled && this.last() !== this.resetAt && this.isQuiet()) {
                this.open();
            }
        },

        /**
         * A new day has started while playing.
         */
        isOver() {
            return !!this.login && !document.hidden && moment.utc(this.resetAt).isBefore()
                && Date.now() - (this.refreshedAt || 0) > REFRESH_PAUSE;
        },

        /**
         * Nobody should be disturbed while reading, watching or typing.
         */
        isQuiet() {
            return !document.hidden
                && !document.body.classList.contains('modal-open')
                && !document.querySelector('.celebration, .battle-view, .swal2-container')
                && !/^(INPUT|TEXTAREA|SELECT)$/.test(_.get(document.activeElement, 'tagName'));
        },

        open() {
            if (!this.login) {
                return;
            }

            this.isFailed = false;
            this.isStill = Effects.level === 'off';
            this.selectWeek(Math.floor((this.login.day - 1) / WEEK_DAYS));
            this.remember();
            this.$nextTick(() => this.$modal.modal());
        },

        selectWeek(week) {
            this.selectedWeek = week;
        },

        claim() {
            this.isSubmitted = true;
            this.isFailed = false;
            EventBus.$emit('daily-reward-claim');
            setTimeout(() => { this.isSubmitted = false; }, CLAIM_TIME);
        },

        celebrate() {
            this.isSubmitted = false;
            this.opened = this.login.days[this.login.day - 1];
            this.sparks = _.times(SPARKS[Effects.level], index => ({
                id: index,
                style: {
                    animationDelay: `${_.random(0, 0.35, true)}s`,
                    '--x': `${_.random(-170, 170)}px`,
                    '--y': `${_.random(-120, 90)}px`,
                    '--size': `${_.random(3, 8)}px`
                }
            }));

            if (this.opened.chest) {
                Sound.fanfare();
            } else {
                Sound.ping();
            }
        },

        last() {
            try {
                return window.localStorage.getItem(storageKey()) || this.lastDay;
            } catch (e) {
                return this.lastDay;
            }
        },

        remember() {
            this.lastDay = this.resetAt;

            try {
                window.localStorage.setItem(storageKey(), this.resetAt);
            } catch (e) {
                // The browser does not allow to store anything.
            }
        }
    }
});
