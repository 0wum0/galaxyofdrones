import { EventBus } from '../event-bus';

export default {
    methods: {
        prev() {
            EventBus.$emit('prev-planet');
        },

        next() {
            EventBus.$emit('next-planet');
        },

        zoomIn() {
            EventBus.$emit('surface-zoom', 1.25);
        },

        zoomOut() {
            EventBus.$emit('surface-zoom', 0.8);
        },

        upgradeAll() {
            EventBus.$emit('upgrade-all-open');
        }
    }
};
