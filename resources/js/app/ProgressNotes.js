import { EventBus } from '../event-bus';
import HasClock from './HasClock';

const FETCH_PAUSE = 300;
const RETRY_AFTER = 5000;
const OPEN_TIMEOUT = 15000;
const LIMIT = 4;

/**
 * Shows what is built and researched right now. The other components get the
 * same data.
 */
export default {
    props: ['url'],

    mixins: [
        HasClock
    ],

    data() {
        return {
            isExpanded: false,
            data: {
                builds: [],
                researches: [],
                trainings: []
            }
        };
    },

    created() {
        this.fetchData = _.debounce(this.load, FETCH_PAUSE);

        EventBus.$on('planet-updated', planet => {
            this.planet = planet;
            this.fetchData();
        });
        EventBus.$on('user-updated', this.fetchData);
    },

    computed: {
        hiddenCount() {
            return _.sumBy(
                [this.data.builds, this.data.researches], items => Math.max(0, items.length - LIMIT)
            );
        }
    },

    watch: {
        now() {
            const isDone = _.some(
                _.flatten(_.values(this.data)), ({ endsAt }) => endsAt && endsAt <= this.now
            );

            // The other planets do not tell that they are ready.
            if (isDone && !document.hidden && this.now - this.loadedAt > RETRY_AFTER) {
                this.fetchData();
            }
        }
    },

    methods: {
        load() {
            this.loadedAt = Date.now();

            axios.get(this.url, { isSilent: true }).then(({ data }) => {
                const now = Date.now();

                this.now = now;
                this.data = _.mapValues(data, items => _.map(items, item => ({
                    ...item,
                    endsAt: item.remaining === null ? undefined : now + item.remaining * 1000
                })));

                EventBus.$emit('progress-updated', this.data);
            }).catch(() => {});
        },

        shown(items) {
            return this.isExpanded ? items : _.take(items, LIMIT);
        },

        /**
         * The time for the small images.
         */
        shortTime({ endsAt }) {
            if (!endsAt) {
                return '…';
            }

            const seconds = this.secondsUntil(endsAt);

            if (seconds >= 86400) {
                return `${Math.floor(seconds / 86400)}d`;
            }

            if (seconds >= 3600) {
                return `${Math.floor(seconds / 3600)}h`;
            }

            return seconds >= 60 ? `${Math.floor(seconds / 60)}m` : `${seconds}s`;
        },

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
        },

        openResearch({ type }) {
            EventBus.$emit('mothership-click', type === 'technology' ? 'technology' : 'laboratory');
        }
    }
};
