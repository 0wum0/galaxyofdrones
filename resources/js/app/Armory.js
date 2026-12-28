import { EventBus } from '../event-bus';
import Completion from './Completion';
import Fairness from './Fairness';

export default {
    props: [
        'isEnabled',
        'url',
        'storeUrl'
    ],

    components: {
        Completion,
        Fairness
    },

    data() {
        return {
            data: {
                units: [],
                expeditions: []
            }
        };
    },

    created() {
        EventBus.$on('planet-update', () => this.fetchData());
    },

    computed: {
        isEmpty() {
            return !this.data.expeditions.length;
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
            const stored = _.find(this.data.units, { id: item.id });

            // The mothership orbits the capital, both storages count.
            return _.get(stored, 'quantity', 0) + _.get(stored, 'planet_quantity', 0);
        },

        isCompletable(expedition) {
            return _.every(expedition.units, item => item.quantity <= this.available(item));
        },

        store(expedition) {
            axios.post(
                this.storeUrl.replace('__expedition__', expedition.id)
            );
        }
    }
};
