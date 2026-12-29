import { EventBus } from '../event-bus';
import Modal from './Modal';

export default Modal.extend({
    props: [
        'url',
        'storeUrl',
        'destroyUrl'
    ],

    data() {
        return {
            isSubscribed: false,
            isSubmitted: false,
            canDemolish: false,
            energy: 0,
            selected: {
                id: undefined
            },
            grid: {
                id: undefined,
                building_id: undefined
            },
            data: {
                remaining: 0,
                buildings: []
            }
        };
    },

    created() {
        EventBus.$on('grid-click', this.open);
        EventBus.$on('energy-updated', energy => { this.energy = energy; });
        EventBus.$on('planet-update', () => this.fetchData());
    },

    computed: {
        canConstruct() {
            return this.energy >= this.selected.construction_cost;
        }
    },

    methods: {
        open(grid) {
            this.grid = grid;
            this.fetchData(true);
        },

        fetchData(showModal = false) {
            if (!showModal && !this.isEnabled) {
                return;
            }

            const { id } = this.grid;

            axios.get(
                this.url.replace('__grid__', id)
            ).then(response => {
                // The player has already chosen another field.
                if (id !== this.grid.id) {
                    return;
                }

                // The window stays open while the time is only getting shorter.
                const isRunning = this.data.remaining > 0 && response.data.remaining > 0;

                this.data = response.data;

                if (showModal && !this.data.buildings.length) {
                    this.openBuilding(this.grid.id);
                } else if (!(showModal || isRunning) || !this.data.buildings.length) {
                    this.close();
                } else {
                    this.initRemaining(this.data.remaining);

                    if (!_.find(this.data.buildings, this.selected)) {
                        this.select(
                            _.first(this.data.buildings)
                        );
                    }

                    if (showModal) {
                        this.$nextTick(() => this.$modal.modal());
                    }
                }
            });
        },

        /**
         * The construction is finished, but the surface still shows the site.
         */
        openBuilding(id) {
            EventBus.$once('planet-updated', ({ grids }) => {
                const grid = _.find(grids, { id });

                if (grid && grid.building_id) {
                    EventBus.$emit('building-click', grid);
                }
            });

            EventBus.$emit('planet-refresh');
        },

        store() {
            this.submit('post', this.storeUrl.replace('__building__', this.selected.id));
        },

        submit(method, url) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;

            axios[method](url.replace('__grid__', this.grid.id))
                .then(() => this.close())
                .catch(() => this.fetchData())
                .finally(() => { this.isSubmitted = false; });
        },

        destroy() {
            this.submit('delete', this.destroyUrl);
        },

        isSelected(building) {
            return this.selected.id === building.id;
        },

        select(building) {
            this.selected = building;
        }
    }
});
