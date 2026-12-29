/**
 * The server sends the remaining seconds. They become a time of this device,
 * so they stay right even if the browser was in the background.
 */
export default {
    data() {
        return {
            now: Date.now()
        };
    },

    created() {
        this.clockInterval = setInterval(() => { this.now = Date.now(); }, 1000);
    },

    beforeDestroy() {
        clearInterval(this.clockInterval);
    },

    methods: {
        secondsUntil(endsAt) {
            return Math.max(0, Math.round((endsAt - this.now) / 1000));
        }
    }
};
