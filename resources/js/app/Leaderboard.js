import { EventBus } from '../event-bus';
import Animated from './Animated';
import CompletionLog from './CompletionLog';

export default CompletionLog.extend({
    mixins: [Animated],

    props: ['openAfterHidden', 'board', 'onlyFriends'],

    computed: {
        dataUrl() {
            return this.onlyFriends ? `${this.url}?friends=1` : this.url;
        },

        // The places 2, 1 and 3 from the left to the right.
        podium() {
            const users = _.filter(this.data.data, user => user.place <= 3);

            return users.length === 3 ? [users[1], users[0], users[2]] : users;
        },

        rows() {
            return _.filter(this.data.data, user => user.place > 3);
        },

        isOwnShown() {
            return !this.data.me || _.some(this.data.data, { user_id: this.data.me.user_id });
        }
    },

    watch: {
        onlyFriends() {
            this.page = 1;
            this.fetchData();
        },

        data(data, before) {
            const ids = ({ data: users }) => _.map(users, 'user_id').join();

            if (ids(data) !== ids(before)) {
                this.animate();
            }

            this.$emit('online', data.online_count);
        }
    },

    created() {
        // The points of the players who are online.
        this.timer = setInterval(() => this.fetchData(), 60000);
    },

    beforeDestroy() {
        clearInterval(this.timer);
    },

    methods: {
        openUser(username) {
            this.openAfterHidden(
                () => EventBus.$emit('profile-click', username)
            );
        },

        // How many places the player has won since the last day.
        moved({ before, place }) {
            return before ? before - place : 0;
        },

        width({ value }) {
            return `${this.data.best ? Math.max(2, (value / this.data.best) * 100 * this.t) : 0}%`;
        }
    }
});
