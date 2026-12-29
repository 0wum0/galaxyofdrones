import Vue from 'vue';
import { EventBus } from '../event-bus';

export default Vue.extend({
    data() {
        return {
            remaining: 0,
            remainingInterval: undefined
        };
    },

    created() {
        EventBus.$on('modal-hidden', this.pauseRemaining);
        EventBus.$on('modal-show', this.resumeRemaining);
    },

    beforeDestroy() {
        EventBus.$off('modal-hidden', this.pauseRemaining);
        EventBus.$off('modal-show', this.resumeRemaining);
        this.clearRemaining();
    },

    methods: {
        initRemaining(remaining) {
            this.clearRemaining();
            this.remaining = remaining;

            if (this.remaining < 1) {
                return;
            }

            this.remainingInterval = setInterval(() => {
                this.remaining -= 1;

                if (!this.remaining) {
                    this.clearRemaining();
                }
            }, 1000);
        },

        speedup(type, id) {
            EventBus.$emit('speedup-click', { type, id, done: this.initRemaining });
        },

        pauseRemaining() {
            // Another window may be open already.
            if (!document.querySelector('.modal.show')) {
                this.clearRemaining();
            }
        },

        resumeRemaining() {
            if (this.remaining > 0 && !this.remainingInterval) {
                this.initRemaining(this.remaining);
            }
        },

        clearRemaining() {
            if (!this.remainingInterval) {
                return;
            }

            this.remainingInterval = clearInterval(this.remainingInterval);
        }
    }
});
