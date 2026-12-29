import { EventBus } from '../event-bus';
import Modal from './Modal';
import Sound from './Sound';
import Voice from './Voice';

const START_PAUSE = 1500;
const CHECK_INTERVAL = 1000;
const CLAIM_TIME = 5000;

/**
 * If nothing happens for so long, the player probably needs the explanation
 * again.
 */
const REMIND_AFTER = 90 * 1000;

/**
 * Explains every step of the introduction. The guided steps have to be done,
 * only the long ones can wait.
 */
export default Modal.extend({
    data() {
        return {
            data: {
                tutorial: [],
                is_tutorial_hidden: false
            },
            isDue: false,
            isSubmitted: false,
            isFailed: false,
            isSpeaking: false,
            state: undefined,
            activeAt: Date.now()
        };
    },

    created() {
        EventBus.$on('task-updated', this.update);
        EventBus.$on('task-failed', () => {
            this.isFailed = true;
            this.isSubmitted = false;
        });
        EventBus.$on('tutorial-open', this.open);
        EventBus.$on('modal-hidden', this.touch);
        document.addEventListener('click', this.touch, true);
        document.addEventListener('touchstart', this.touch, true);
        this.interval = setInterval(this.check, CHECK_INTERVAL);
    },

    mounted() {
        this.$modal.on('hide.bs.modal', this.silence);
    },

    beforeDestroy() {
        clearInterval(this.interval);
        document.removeEventListener('click', this.touch, true);
        document.removeEventListener('touchstart', this.touch, true);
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

        canClose() {
            return this.step.is_long || this.isFailed;
        },

        progress() {
            return `${(this.step.count / this.step.target) * 100}%`;
        }
    },

    methods: {
        touch() {
            this.activeAt = Date.now();
        },

        update(data) {
            const isFirst = !this.state;
            const oldKey = _.get(this.step, 'key');

            this.data = data;
            this.isSubmitted = false;

            const state = this.step ? `${this.step.key}-${this.step.is_claimable}` : 'done';

            if (state === this.state) {
                return;
            }

            this.state = state;
            this.isFailed = false;
            // Every new step and every finished step is worth a window.
            this.isDue = !!this.step;

            if (!this.step) {
                this.close();
            } else if (this.isEnabled) {
                this.isDue = false;

                if (this.step.key !== oldKey) {
                    this.tell();
                }
            } else if (isFirst) {
                setTimeout(this.check, START_PAUSE);
            }
        },

        check() {
            if (!this.step || this.isEnabled || !this.isQuiet()) {
                return;
            }

            const isReminder = !this.step.is_long && !this.step.is_running
                && Date.now() - this.activeAt > REMIND_AFTER;

            if (this.isDue || isReminder) {
                this.open();
            }
        },

        open() {
            if (!this.step) {
                return;
            }

            this.isDue = false;
            this.$modal.modal({ backdrop: 'static', keyboard: false }).modal('show');
            this.tell();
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

        tell() {
            if (!this.step.is_claimable && Sound.settings.voice && Sound.settings.voice_moment) {
                this.speak();
            }
        },

        speak() {
            this.silence();
            this.isSpeaking = true;
            Voice.speak(this.step.voice, { pitch: 1.1, onEnd: () => { this.isSpeaking = false; } });
        },

        silence() {
            if (this.isSpeaking) {
                this.isSpeaking = false;
                Voice.stop();
            }
        },

        canSpeak() {
            return Voice.isSupported();
        },

        claim() {
            this.isSubmitted = true;
            this.isFailed = false;
            // The next step appears in the same window.
            EventBus.$emit('task-claim');
            setTimeout(() => { this.isSubmitted = false; }, CLAIM_TIME);
        },

        /**
         * The guide shows the way of the short steps.
         */
        show() {
            const { step } = this;

            this.openAfterHidden(() => {
                if (step.is_long) {
                    EventBus.$emit('task-show', step);
                }
            });
        }
    }
});
