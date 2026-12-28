import { EventBus } from '../event-bus';
import Completion from './Completion';

export default {
    props: [
        'isEnabled',
        'url',
        'storeUrl'
    ],

    components: {
        Completion
    },

    data() {
        return {
            data: {
                solarion: 0,
                resources: [],
                missions: []
            }
        };
    },

    created() {
        EventBus.$on('planet-update', () => this.fetchData());
    },

    computed: {
        isEmpty() {
            return !this.data.missions.length;
        }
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

        available(item) {
            const stored = _.find(this.data.resources, { id: item.id });

            // The mothership orbits the capital, both storages count.
            return _.get(stored, 'quantity', 0) + _.get(stored, 'planet_quantity', 0);
        },

        isCompletable(mission) {
            return _.every(mission.resources, item => item.quantity <= this.available(item));
        },

        store(mission) {
            axios.post(
                this.storeUrl.replace('__mission__', mission.id)
            );
        }
    }
};
