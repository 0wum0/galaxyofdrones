import Moment from 'moment';
import { EventBus } from '../event-bus';
import HasClock from './HasClock';
import Modal from './Modal';

/**
 * Shows how many units of one type are there, and when the next ones are ready.
 */
export default Modal.extend({
    mixins: [
        HasClock
    ],

    data() {
        return {
            unitId: undefined,
            trainings: [],
            planet: {
                grids: [],
                units: []
            }
        };
    },

    created() {
        EventBus.$on('unit-progress-click', this.open);
        EventBus.$on('planet-updated', planet => { this.planet = planet; });
        EventBus.$on('progress-updated', ({ trainings }) => { this.trainings = trainings; });
    },

    computed: {
        unit() {
            return _.find(this.planet.units, { id: this.unitId });
        },

        items() {
            return _.filter(this.trainings, { unit_id: this.unitId });
        },

        running() {
            return _.filter(this.items, 'endsAt');
        },

        waiting() {
            return _.reject(this.items, 'endsAt');
        },

        runningCount() {
            return _.sumBy(this.running, 'quantity');
        },

        waitingCount() {
            return _.sumBy(this.waiting, 'quantity');
        }
    },

    methods: {
        open(unitId) {
            this.unitId = unitId;
            this.$nextTick(() => this.$modal.modal());
        },

        endTime(endsAt) {
            return Moment(endsAt).calendar();
        },

        openBuilding({ grid_id: id }) {
            const grid = _.find(this.planet.grids, { id });

            if (grid) {
                this.openAfterHidden(() => EventBus.$emit('building-click', grid));
            }
        }
    }
});
