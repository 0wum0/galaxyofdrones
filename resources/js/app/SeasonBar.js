import { EventBus } from '../event-bus';

export default {
    methods: {
        open() {
            EventBus.$emit('season-click');
        },

        leave() {
            EventBus.$emit('season-leave');
        }
    }
};
