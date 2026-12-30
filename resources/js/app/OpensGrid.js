import { EventBus } from '../event-bus';

const OPEN_TIMEOUT = 15000;

/**
 * Opens a building, even on another planet of the player.
 */
export default {
    created() {
        EventBus.$on('planet-updated', planet => { this.planet = planet; });
    },

    methods: {
        openBuild(build) {
            if (_.get(this.planet, 'id') === build.planet_id) {
                this.openGrid(build.id);

                return;
            }

            const handler = planet => {
                if (planet.id === build.planet_id) {
                    EventBus.$off('planet-updated', handler);
                    this.openGrid(build.id);
                }
            };

            EventBus.$on('planet-updated', handler);
            setTimeout(() => EventBus.$off('planet-updated', handler), OPEN_TIMEOUT);
            EventBus.$emit('change-planet', build.planet_id);
        },

        openGrid(id) {
            const grid = _.find(this.planet.grids, { id });

            if (grid) {
                EventBus.$emit(grid.building_id ? 'building-click' : 'grid-click', grid);
            }
        }
    }
};
