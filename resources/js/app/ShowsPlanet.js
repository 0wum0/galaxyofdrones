import { EventBus } from '../event-bus';

/**
 * Close the window and show a place on the starmap.
 */
export default {
    methods: {
        visitPlanet({ id }) {
            this.close();
            EventBus.$emit('visit-planet', id);
        },

        showPlanet({ x, y }) {
            this.close();

            if (this.$route.name === 'starmap') {
                EventBus.$emit('starmap-move', x, y);
            } else {
                this.$router.push({ name: 'starmap', params: { x, y } });
            }
        }
    }
};
