import { EventBus } from '../event-bus';
import Animated from './Animated';
import Effects from './Effects';
import HasTab from './HasTab';
import Modal from './Modal';
import Sound from './Sound';

/**
 * The tournament of the week with its stages, prizes and winners.
 */
export default Modal.extend({
    mixins: [
        Animated,
        HasTab
    ],

    props: ['url', 'claimUrl'],

    data() {
        return {
            selectedTab: 'now',
            isStill: false,
            isSubmitted: false,
            isFailed: false,
            data: undefined
        };
    },

    created() {
        EventBus.$on('tournament-click', this.open);
        EventBus.$on('user-updated', () => this.isEnabled && this.fetchData());
    },

    computed: {
        // The places 2, 1 and 3 from the left to the right.
        podium() {
            const users = _.filter(this.data.players, user => user.place <= 3);

            return users.length === 3 ? [users[1], users[0], users[2]] : users;
        },

        rows() {
            return _.filter(this.data.players, user => user.place > 3);
        },

        isOwnShown() {
            return !this.data.me || _.some(this.data.players, { user_id: this.data.me.user_id });
        },

        points() {
            return _.get(this.data, 'me.points', 0);
        }
    },

    methods: {
        open() {
            this.selectedTab = 'now';
            this.isStill = Effects.level === 'off';
            this.isFailed = false;
            this.$nextTick(() => this.$modal.modal());
            this.fetchData().then(() => this.animate());
        },

        fetchData() {
            return axios.get(this.url)
                .then(({ data }) => {
                    this.data = data;
                    this.isFailed = false;
                })
                .catch(() => { this.isFailed = true; });
        },

        claim() {
            this.isSubmitted = true;

            axios.post(this.claimUrl)
                .then(({ data }) => {
                    this.data = data;
                    this.isFailed = false;
                    Sound.fanfare();
                })
                .catch(() => {
                    this.isFailed = true;
                })
                .finally(() => { this.isSubmitted = false; });
        },

        openUser(username) {
            this.openAfterHidden(() => EventBus.$emit('profile-click', username));
        },

        width({ points }) {
            const best = _.get(this.data.players, '0.points');

            return `${best ? Math.max(2, (points / best) * 100 * this.t) : 0}%`;
        },

        stageWidth({ target }) {
            return `${Math.min(100, (this.points / target) * 100 * this.t)}%`;
        }
    }
});
