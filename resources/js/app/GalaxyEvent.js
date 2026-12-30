import { EventBus } from '../event-bus';

export default {
    data() {
        return {
            events: []
        };
    },

    created() {
        EventBus.$on('task-updated', data => { this.events = data.events; });
        EventBus.$on('task-updated', this.updateSky);
    },

    computed: {
        running() {
            return _.filter(this.events, event => event.is_running || event.is_note);
        }
    },

    methods: {
        updateSky() {
            document.body.classList.toggle('is-eclipse', _.some(this.events, { is_eclipse: true, is_running: true }));
        },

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
