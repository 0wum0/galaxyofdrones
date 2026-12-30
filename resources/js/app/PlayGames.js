import { EventBus } from '../event-bus';
import Native from './Native';

/**
 * Shows the achievements in Google Play Games. Only the Android app can do it.
 */
export default {
    props: [
        'url'
    ],

    data() {
        return {
            isConfigured: false,
            isConnected: false,
            isFailed: false
        };
    },

    created() {
        EventBus.$on('task-updated', this.update);
    },

    mounted() {
        if (Native.isApp()) {
            Native.call('games-state').then(this.apply).catch(_.noop);
        }
    },

    beforeDestroy() {
        EventBus.$off('task-updated', this.update);
    },

    methods: {
        apply({ is_configured: isConfigured, is_connected: isConnected }) {
            this.isConfigured = isConfigured;
            this.isConnected = isConnected;

            if (isConnected) {
                this.sync();
            }
        },

        update({ achievements }) {
            const count = _.sumBy(achievements, 'tier');

            // The first time is already done after the connection.
            if (this.isConnected && this.count !== undefined && this.count !== count) {
                this.sync();
            }

            this.count = count;
        },

        sync() {
            return axios.get(this.url, { isSilent: true })
                .then(({ data }) => Native.call('games-sync', data))
                .catch(_.noop);
        },

        connect() {
            this.isFailed = false;

            Native.call('games-connect', {}, 0)
                .then(state => {
                    this.apply(state);
                    this.isFailed = !state.is_connected;
                })
                .catch(() => { this.isFailed = true; });
        },

        show(name) {
            this.isFailed = false;
            Native.call(`games-${name}`).catch(() => { this.isFailed = true; });
        }
    }
};
