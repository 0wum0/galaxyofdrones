import { EventBus } from '../event-bus';
import HasQueue from './HasQueue';
import Modal from './Modal';
import Producer from './Producer';
import Scout from './Scout';
import Trader from './Trader';
import { LEVELS, levelTier, MAX_STARS } from './Sprites';
import Trainer from './Trainer';

export default Modal.extend({
    props: [
        'centralType',
        'url',
        'storeUrl',
        'destroyUrl',
        'starUrl'
    ],

    mixins: [
        HasQueue
    ],

    components: {
        Producer,
        Scout,
        Trader,
        Trainer
    },

    data() {
        return {
            isCapitalPlanet: false,
            isSubmitted: false,
            energy: 0,
            grid: {
                id: undefined,
                building_id: undefined
            },
            data: {
                has_training: false,
                remaining: 0,
                building: {},
                upgrade: {},
                masterwork: undefined,
                queue: [],
                queue_next: undefined
            }
        };
    },

    created() {
        EventBus.$on('building-click', this.open);
        EventBus.$on('energy-updated', energy => { this.energy = energy; });
        EventBus.$on('planet-update', () => this.fetchData());
        EventBus.$on('planet-updated', planet => { this.isCapitalPlanet = planet.is_capital; });
    },

    computed: {
        canConstruct() {
            return this.energy >= this.data.upgrade.construction_cost;
        },

        // The next star of a building with the highest level.
        nextStar() {
            return _.get(this.data.masterwork, 'next');
        },

        canDemolish() {
            return !this.data.has_training
                && !this.remaining
                && (!this.isCapitalPlanet || this.data.building.type !== this.centralType);
        },

        canQueue() {
            return !!this.data.queue_next
                && (this.remaining > 0 || this.data.queue.length > 0 || !this.canConstruct);
        },

        // At some levels the building gets a new look.
        hasNewLook() {
            const { level, masterwork } = this.data.building;

            return !!this.data.upgrade
                && levelTier(level + 1, masterwork) > levelTier(level, masterwork);
        },

        hasGoldenLook() {
            const { level, masterwork } = this.data.building;

            return level + 1 === LEVELS[0] && masterwork >= MAX_STARS;
        },

        // The last star changes the building into gold.
        hasGoldenStar() {
            return !!this.nextStar && this.nextStar.star === MAX_STARS;
        },

        building() {
            return this.data.building;
        }
    },

    methods: {
        open(grid) {
            this.grid = grid;
            this.fetchData(true);
        },

        openOfficers(type) {
            this.openAfterHidden(() => EventBus.$emit('officers-click', type));
        },

        openDemolish() {
            this.openAfterHidden(
                () => EventBus.$emit('demolish-open', this.grid)
            );
        },

        fetchData(showModal = false) {
            if (!showModal && !this.isEnabled) {
                return undefined;
            }

            return this.load(axios.get(this.url.replace('__grid__', this.grid.id))).then(isLoaded => {
                if (showModal && isLoaded) {
                    this.$nextTick(() => this.$modal.modal());
                }
            });
        },

        /**
         * A late answer can belong to the building before, or be older than
         * the one which is already shown.
         */
        load(request) {
            this.requestCount = (this.requestCount || 0) + 1;

            const number = this.requestCount;
            const { id } = this.grid;

            return request.then(({ data }) => {
                if (id !== this.grid.id) {
                    return false;
                }

                if (number > (this.lastRequest || 0)) {
                    this.lastRequest = number;
                    this.data = data;
                    this.initRemaining(data.remaining);
                }

                return true;
            });
        },

        /**
         * The answer has the new state, so nobody has to wait for the update.
         */
        submit(method, url) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;

            this.load(axios[method](url.replace('__grid__', this.grid.id)))
                .catch(() => this.fetchData())
                .finally(() => { this.isSubmitted = false; });
        },

        store() {
            this.submit('post', this.storeUrl);
        },

        storeStar() {
            this.submit('post', this.starUrl);
        },

        destroy() {
            this.submit('delete', this.destroyUrl);
        }
    }
});
