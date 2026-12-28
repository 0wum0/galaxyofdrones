import { EventBus } from '../event-bus';

/**
 * Polls the versions of the user and the current planet in the background. The
 * components reload their data only if the version is different, so there is no
 * need for a websocket server and nothing is visible for the player.
 */
export default {
    url: undefined,
    interval: 5000,
    maxInterval: 60000,
    timeout: undefined,
    isLoading: false,
    isPending: false,
    errorCount: 0,

    start(url, interval) {
        this.url = url;
        this.interval = interval || this.interval;

        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                this.stop();
            } else {
                this.poll();
            }
        });

        window.addEventListener('online', () => this.poll());

        this.schedule(this.interval);
    },

    stop() {
        this.timeout = clearTimeout(this.timeout);
    },

    schedule(delay) {
        this.stop();

        if (!document.hidden) {
            this.timeout = setTimeout(() => this.poll(), delay);
        }
    },

    poll() {
        if (!this.url) {
            return;
        }

        if (this.isLoading) {
            this.isPending = true;
            return;
        }

        this.stop();
        this.isLoading = true;

        axios.get(this.url, { isSilent: true }).then(response => {
            this.errorCount = 0;
            EventBus.$emit('sync', response.data);

            return this.nextDelay(response.data.next);
        }).catch(() => {
            this.errorCount += 1;

            return Math.min(this.maxInterval, this.interval * (2 ** this.errorCount));
        }).then(delay => {
            this.isLoading = false;

            if (this.isPending) {
                this.isPending = false;
                this.poll();
            } else {
                this.schedule(delay);
            }
        });
    },

    nextDelay(next) {
        if (next === null) {
            return this.interval;
        }

        // Ask right after the next countdown is expired.
        return Math.min(this.interval, (next + 1) * 1000);
    }
};
