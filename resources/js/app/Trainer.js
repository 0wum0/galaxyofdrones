import { EventBus } from '../event-bus';
import Building from './Building';
import HasQueue from './HasQueue';

export default Building.extend({
    props: [
        'grid',
        'url',
        'storeUrl',
        'destroyUrl'
    ],

    mixins: [
        HasQueue
    ],

    data() {
        return {
            isResearch: false,
            energy: 0,
            supply: 0,
            totalSupply: 0,
            quantity: '',
            selected: {
                id: undefined,
                supply: 0,
                train_cost: 0,
                train_time: 0
            },
            data: {
                remaining: 0,
                units: [],
                queue: []
            }
        };
    },

    created() {
        EventBus.$on('energy-updated', energy => { this.energy = energy; });
        EventBus.$on('planet-update', () => this.fetchData());
        EventBus.$on('planet-updated', planet => {
            this.totalSupply = planet.supply;
            this.supply = planet.supply - planet.used_supply - planet.used_training_supply;
        });
    },

    computed: {
        /**
         * It only starts later if the building is busy or if something is
         * still missing.
         */
        isQueue() {
            return this.remaining > 0 || this.data.queue.length > 0
                || (this.quantity > this.trainableQuantity);
        },

        isTrainable() {
            return this.quantity > 0 && (this.isQueue
                ? this.quantity <= this.queueableQuantity && !this.data.is_queue_full
                : this.quantity <= this.trainableQuantity);
        },

        queueableQuantity() {
            return Math.floor(this.totalSupply / this.selected.supply);
        },

        maxQuantity() {
            return this.remaining > 0 || this.data.queue.length
                ? this.queueableQuantity
                : this.trainableQuantity;
        },

        trainableQuantity() {
            return Math.floor(
                Math.min(this.energy / this.selected.train_cost, this.supply / this.selected.supply)
            );
        },

        trainTime() {
            return this.isTrainable
                ? this.quantity * this.selected.train_time
                : 0;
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

            axios.get(
                this.url.replace('__grid__', this.grid.id)
            ).then(response => {
                this.data = response.data;
                this.initRemaining(this.data.remaining);

                if (!_.find(this.data.units, this.selected)) {
                    this.select(
                        _.first(this.data.units)
                    );
                } else {
                    this.quantity = '';
                }
            });
        },

        store() {
            if (this.isQueue) {
                this.enqueue(this.selected.id, { quantity: this.quantity });

                return;
            }

            axios.post(
                this.storeUrl.replace('__grid__', this.grid.id).replace('__unit__', this.selected.id), {
                    quantity: this.quantity
                }
            );
        },

        destroy() {
            axios.delete(
                this.destroyUrl.replace('__grid__', this.grid.id)
            );
        },

        isSelected(unit) {
            return this.selected.id === unit.id;
        },

        select(unit) {
            this.selected = unit;
            this.quantity = '';
        }
    }
});
