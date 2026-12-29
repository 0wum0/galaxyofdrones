import { EventBus } from '../event-bus';

/**
 * An ad of our own. The time only runs while the player can see it.
 */
export default {
    data() {
        return {
            ad: undefined,
            remaining: 0
        };
    },

    created() {
        EventBus.$on('house-ad', this.open);
    },

    beforeDestroy() {
        clearInterval(this.interval);
    },

    methods: {
        open({ ad, done, click }) {
            this.ad = ad;
            this.done = done;
            this.click = click;
            this.remaining = ad.seconds;
            clearInterval(this.interval);
            this.interval = setInterval(this.tick, 1000);
            this.$nextTick(() => this.$refs.box.focus());
        },

        tick() {
            if (!document.hidden && this.remaining > 0) {
                this.remaining -= 1;
            }
        },

        close() {
            if (!this.ad) {
                return;
            }

            clearInterval(this.interval);
            this.ad = undefined;
            this.done(this.remaining > 0 ? 'dismissed' : 'viewed');
        }
    }
};
