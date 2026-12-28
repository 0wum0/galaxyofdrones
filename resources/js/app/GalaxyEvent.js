import { EventBus } from '../event-bus';

export default {
    data() {
        return {
            events: []
        };
    },

    created() {
        EventBus.$on('task-updated', data => { this.events = data.events; });
    },

    computed: {
        running() {
            return _.filter(this.events, event => event.is_running);
        }
    },

    methods: {
        open(event) {
            if (_.startsWith(event.id, 'invasion-')) {
                EventBus.$emit('enemy-click', 'swarm');
            } else {
                EventBus.$emit('task-click', 'event');
            }
        }
    }
};
