import Vue from 'vue';
import { EventBus } from '../event-bus';

export default Vue.extend({
    data() {
        return {
            remaining: 0,
            isSkipping: false,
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
            this.isSkipping = true;

            EventBus.$emit('speedup-click', {
                type,
                id,
                done: remaining => {
                    // The next one of the queue may run already, so the button
                    // waits for the new state.
                    const request = remaining < 1
                        && _.isFunction(this.fetchData)
                        && this.fetchData();

                    if (request) {
                        return request.catch(() => this.initRemaining(remaining));
                    }

                    this.initRemaining(remaining);

                    return undefined;
                },
                finish: () => { this.isSkipping = false; }
            });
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
