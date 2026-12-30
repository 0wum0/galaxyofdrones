import { EventBus } from '../event-bus';
import Modal from './Modal';
import ShowsPlanet from './ShowsPlanet';

const FILTERS = {
    all: () => true,
    free: planet => planet.free > 0,
    full: planet => planet.is_full,
    idle: planet => !planet.builds,
    threats: planet => planet.threats > 0
};

/**
 * All planets of the player at once.
 */
export default Modal.extend({
    mixins: [
        ShowsPlanet
    ],

    props: ['url'],

    data() {
        return {
            filter: 'all',
            isFailed: false,
            planets: undefined
        };
    },

    created() {
        EventBus.$on('empire-click', this.open);
        EventBus.$on('user-updated', () => this.isEnabled && this.fetchData());
        EventBus.$on('planet-updated', () => this.isEnabled && this.fetchData());
    },

    computed: {
        counts() {
            return _.mapValues(FILTERS, filter => _.filter(this.planets, filter).length);
        },

        shown() {
            return _.filter(this.planets, FILTERS[this.filter]);
        },

        totals() {
            return _.fromPairs(_.map(
                ['mining_rate', 'production_rate', 'ships', 'free'],
                key => [key, _.sumBy(this.planets, key)]
            ));
        }
    },

    methods: {
        open() {
            this.filter = 'all';
            this.$modal.modal();
            this.fetchData();
        },

        fetchData() {
            return axios.get(this.url, { isSilent: true }).then(({ data }) => {
                this.planets = data.planets;
                this.isFailed = false;
            }).catch(() => { this.isFailed = true; });
        },

        style({ id }) {
            this.openAfterHidden(() => EventBus.$emit('style-click', id));
        },

        share(used, total) {
            return total > 0 ? Math.min(100, Math.round((used / total) * 100)) : 0;
        },

        /**
         * Go to the surface of the planet.
         */
        visit({ id }) {
            this.openAfterHidden(() => {
                EventBus.$emit('change-planet', id);

                if (this.$route.name !== 'home') {
                    this.$router.push({ name: 'home' });
                }
            });
        }
    }
});
