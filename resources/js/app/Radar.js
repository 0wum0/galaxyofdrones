import { EventBus } from '../event-bus';
import Movement from './Movement';
import Routing from './Routing';

export default {
    props: [
        'isEnabled',
        'url',
        'canMove',
        'close'
    ],

    components: {
        Movement
    },

    mixins: [
        Routing
    ],

    data() {
        return {
            data: {
                incoming_movements: [],
                fleets: []
            }
        };
    },

    created() {
        EventBus.$on('user-update', () => this.fetchData());
        EventBus.$on('planet-update', () => this.fetchData());
    },

    watch: {
        isEnabled() {
            this.fetchData();
        }
    },

    methods: {
        fetchData() {
            if (!this.isEnabled) {
                return;
            }

            axios.get(this.url).then(
                response => { this.data = response.data; }
            );
        },

        open(movement) {
            const handler = () => {
                EventBus.$off('modal-hidden', handler);
                EventBus.$emit('fleet-click', movement.id);
            };

            EventBus.$on('modal-hidden', handler);

            this.close();
        },

        move(movement) {
            EventBus.$emit(
                'starmap-move', movement.end.x, movement.end.y
            );

            this.close();
        }
    }
};
