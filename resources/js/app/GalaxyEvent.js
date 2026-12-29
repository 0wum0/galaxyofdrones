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
            return _.filter(this.events, event => event.is_running || event.is_note);
        }
    },

    methods: {
        open(event) {
            if (_.startsWith(event.id, 'invasion-')) {
                EventBus.$emit('enemy-click', 'swarm');
            } else if (_.startsWith(event.id, 'titan-')) {
                EventBus.$emit('enemy-click', 'titan');
            } else {
                EventBus.$emit('task-click', 'event');
            }
        }
    }
};
