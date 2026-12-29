import { EventBus } from '../event-bus';
import Modal from './Modal';

const START_PAUSE = 1500;
const CHECK_INTERVAL = 5000;

/**
 * The short steps come back until they are done. The long ones only appear at
 * the start of the game and if there is something new.
 */
const REMIND_AFTER = 3 * 60 * 1000;

export default Modal.extend({
    data() {
        return {
            data: {
                tutorial: [],
                is_tutorial_hidden: false
            },
            isDue: false,
            isSubmitted: false,
            state: undefined,
            closedAt: 0
        };
    },

    created() {
        EventBus.$on('task-updated', this.update);
        EventBus.$on('modal-hidden', () => { this.closedAt = Date.now(); });
        this.interval = setInterval(this.check, CHECK_INTERVAL);
    },

    beforeDestroy() {
        clearInterval(this.interval);
    },

    computed: {
        index() {
            return this.data.is_tutorial_hidden
                ? -1
                : _.findIndex(this.data.tutorial, step => !step.is_claimed);
        },

        step() {
            return this.data.tutorial[this.index];
        },

        progress() {
            return `${(this.step.count / this.step.target) * 100}%`;
        }
    },

    methods: {
        update(data) {
            const isFirst = !this.state;

            this.data = data;
            this.isSubmitted = false;

            const state = this.step ? `${this.step.key}-${this.step.is_claimable}` : 'done';

            if (state === this.state) {
                return;
            }

            this.state = state;
            // Every new step and every finished step is worth a window.
            this.isDue = !!this.step;

            if (!this.step) {
                this.close();
            } else if (isFirst) {
                setTimeout(this.check, START_PAUSE);
            }
        },

        check() {
            if (!this.step || this.isEnabled || !this.isQuiet()) {
                return;
            }

            const isReminder = !this.step.is_long && Date.now() - this.closedAt > REMIND_AFTER;

            if (this.isDue || isReminder) {
                this.isDue = false;
                this.$modal.modal();
            }
        },

        /**
         * Nobody should be disturbed while reading, watching or typing.
         */
        isQuiet() {
            return !document.hidden
                && !document.body.classList.contains('modal-open')
                && !document.querySelector('.celebration, .swal2-container')
                && !/^(INPUT|TEXTAREA|SELECT)$/.test(_.get(document.activeElement, 'tagName'));
        },

        claim() {
            this.isSubmitted = true;
            // The next step appears in the same window.
            EventBus.$emit('task-claim');
            setTimeout(() => { this.isSubmitted = false; }, CHECK_INTERVAL);
        },

        show() {
            const { step } = this;

            this.openAfterHidden(() => EventBus.$emit('task-show', step));
        }
    }
});
