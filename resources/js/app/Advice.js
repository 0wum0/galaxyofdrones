import { EventBus } from '../event-bus';
import OpensGrid from './OpensGrid';

const FETCH_PAUSE = 1500;
const REFRESH_INTERVAL = 90000;
const HIDE_TIME = 3 * 3600000;

const storageKey = () => `hidden-advices${window.STORAGE_SUFFIX || ''}`;

/**
 * The small note with the best next step. The introduction is more important.
 */
export default {
    props: ['url', 'claim'],

    mixins: [
        OpensGrid
    ],

    data() {
        return {
            advices: [],
            hidden: this.load(),
            tasks: {
                tutorial: [],
                claimable_count: 0
            }
        };
    },

    created() {
        this.refresh = _.debounce(this.fetchData, FETCH_PAUSE);

        EventBus.$on('progress-updated', this.refresh);
        EventBus.$on('task-updated', data => { this.tasks = data; });
        this.interval = setInterval(() => !document.hidden && this.refresh(), REFRESH_INTERVAL);
    },

    beforeDestroy() {
        clearInterval(this.interval);
    },

    computed: {
        isGuided() {
            const step = this.tasks.is_tutorial_hidden
                ? undefined
                : _.find(this.tasks.tutorial, ({ is_claimed: isClaimed }) => !isClaimed);

            return !!step && !step.is_long;
        },

        advice() {
            if (this.isGuided) {
                return undefined;
            }

            const advices = this.tasks.claimable_count
                ? _.sortBy([this.claim, ...this.advices], ({ id }) => !_.startsWith(id, 'threat'))
                : this.advices;

            return _.find(advices, ({ id }) => !this.hidden[id]);
        }
    },

    methods: {
        fetchData() {
            axios.get(this.url, { isSilent: true })
                .then(({ data }) => { this.advices = data; })
                .catch(() => {});
        },

        open() {
            const { target } = this.advice;

            if (target.grid) {
                this.openBuild({ id: target.grid, planet_id: target.planet_id });
            } else {
                EventBus.$emit(target.event, target.value || undefined);
            }
        },

        /**
         * Show another advice for the next hours.
         */
        hide() {
            const now = Date.now();

            this.hidden = {
                ..._.pickBy(this.hidden, time => time > now),
                [this.advice.id]: now + HIDE_TIME
            };

            try {
                window.localStorage.setItem(storageKey(), JSON.stringify(this.hidden));
            } catch (e) {
                // The browser does not allow to store anything.
            }
        },

        load() {
            const now = Date.now();

            try {
                const hidden = JSON.parse(window.localStorage.getItem(storageKey()));

                return _.pickBy(hidden, time => time > now);
            } catch (e) {
                return {};
            }
        }
    }
};
