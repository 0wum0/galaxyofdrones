import { EventBus } from '../event-bus';

/**
 * The small note at the edge of the screen.
 */
export default {
    data() {
        return {
            tournament: null
        };
    },

    created() {
        EventBus.$on('task-updated', data => { this.tournament = data.tournament; });
    },

    methods: {
        open() {
            EventBus.$emit('tournament-click');
        }
    }
};
