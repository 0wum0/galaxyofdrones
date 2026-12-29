import { EventBus } from '../event-bus';
import Animated from './Animated';
import HasTab from './HasTab';
import PlanetList from './PlanetList';
import Filters from './Filters';
import Modal from './Modal';

export default Modal.extend({
    props: [
        'url',
        'blockUrl',
        'inviteUrl',
        'friendUrl',
        'resetUrl',
        'resetLogoUrl',
        'translations'
    ],

    components: {
        PlanetList
    },

    mixins: [
        Animated,
        HasTab
    ],

    data() {
        return {
            isBlocked: false,
            isInvited: false,
            isBefriending: false,
            friendFailure: '',
            username: '',
            selectedTab: 'overview',
            // The day which is touched in a chart.
            day: null,
            battleDay: null,
            data: {
                is_blocked: false,
                created_at: ''
            }
        };
    },

    created() {
        EventBus.$on('profile-click', this.open);
    },

    computed: {
        joined() {
            return this.translations.joined.replace('__datetime__', Filters.fromNow(this.data.created_at));
        },

        canBefriend() {
            const { state } = this.data.friend;

            return !this.isBlocked && !this.data.is_blocked_by && !this.isBefriending
                && (!state || state === 'received');
        },

        level() {
            const { experience, level_experience: from, next_level_experience: to } = this.data;

            return to > from ? Math.min(1, Math.max(0, (experience - from) / (to - from))) : 0;
        },

        // One picture for every kind of cup.
        cups() {
            return _.map(_.groupBy(this.data.cups, 'place'), (cups, place) => ({
                place,
                image: cups[0].image,
                count: cups.length,
                title: this.translations.cups[place]
            }));
        },

        winRate() {
            const { winning_battle_count: won, losing_battle_count: lost } = this.data;

            return won + lost ? won / (won + lost) : 0;
        },

        // The corners of the net with the names of the strengths.
        axes() {
            const names = Object.keys(this.data.strengths || {});

            return names.map((name, i) => {
                const [x, y] = this.corner(i, names.length, 100);
                const [labelX, labelY] = this.corner(i, names.length, 122);

                return {
                    name, x, y, labelX, labelY, value: this.data.strengths[name]
                };
            });
        },

        history() {
            const days = this.data.history || [];
            const values = _.map(days, 'experience');
            const min = Math.min(...values);
            const span = Math.max(...values) - min;

            return days.map((day, i) => ({
                ...day,
                x: days.length > 1 ? 8 + (i / (days.length - 1)) * 284 : 150,
                y: 92 - (span ? (day.experience - min) / span : 0.5) * 78
            }));
        },

        historyLine() {
            return this.history.map(({ x, y }) => `${x},${92 - (92 - y) * this.t}`).join(' ');
        },

        battleTop() {
            return Math.max(1, ..._.flatMap(this.data.battles, ({ won, lost }) => [won, lost]));
        },

        hasBattles() {
            return _.some(this.data.battles, ({ won, lost }) => won || lost);
        }
    },

    methods: {
        openSkins() {
            this.openAfterHidden(() => EventBus.$emit('skins-click'));
        },

        open(username) {
            this.username = username;
            this.selectedTab = 'overview';
            this.fetchData();
        },

        fetchData() {
            axios.get(
                this.url.replace('__user__', this.username)
            ).then(response => {
                this.data = response.data;
                this.day = null;
                this.battleDay = null;
                this.isBlocked = this.data.is_blocked;
                this.isInvited = false;
                this.friendFailure = '';

                this.$nextTick(
                    () => {
                        this.$modal.modal();
                        this.animate(1200);
                    }
                );
            });
        },

        corner(i, count, radius) {
            const angle = (i / count) * 2 * Math.PI - Math.PI / 2;

            return [150 + Math.cos(angle) * radius, 130 + Math.sin(angle) * radius];
        },

        // The shape of a player in the net.
        shape(strengths) {
            const values = Object.values(strengths || {});

            return values.map((value, i) => this.corner(i, values.length, value * this.t).join()).join(' ');
        },

        count(value) {
            return Filters.number(Math.round((value || 0) * this.t));
        },

        // Choose the nearest day in a chart.
        point(event, name, count) {
            const { left, width } = event.currentTarget.getBoundingClientRect();
            const part = (event.clientX - left) / width;

            this[name] = _.clamp(name === 'day' ? Math.round(part * (count - 1)) : Math.floor(part * count), 0, count - 1);
        },

        visit() {
            this.selectTab('planets');
        },

        sendMessage() {
            this.openAfterHidden(
                () => EventBus.$emit('message-click', this.username)
            );
        },

        report() {
            this.openAfterHidden(
                () => EventBus.$emit('report-click', 'profile', this.username, this.username)
            );
        },

        openAlliance() {
            this.openAfterHidden(
                () => EventBus.$emit('alliance-click', this.data.alliance.tag)
            );
        },

        invite() {
            this.isInvited = true;

            axios.post(this.inviteUrl, {
                username: this.username
            }).catch(() => { this.isInvited = false; });
        },

        // An answer to a request of the other player makes them friends at once.
        befriend() {
            const { friend } = this.data;

            this.isBefriending = true;
            this.friendFailure = '';

            axios.post(this.friendUrl, { username: this.username })
                .then(() => {
                    friend.state = friend.state === 'received' ? 'friends' : 'sent';
                })
                .catch(error => {
                    this.friendFailure = _.get(error, 'response.data.errors.username.0', this.translations.friend_failed);
                })
                .finally(() => { this.isBefriending = false; });
        },

        // Only the team can do this.
        resetPicture(url) {
            Swal.fire({
                icon: 'warning',
                text: this.translations.confirm,
                showCancelButton: true,
                confirmButtonText: this.translations.yes,
                cancelButtonText: this.translations.cancel
            }).then(({ value }) => {
                if (value) {
                    axios.delete(url).then(() => this.fetchData());
                }
            });
        },

        toggleBlock() {
            this.isBlocked = !this.isBlocked;

            // Blocking ends the friendship.
            if (this.isBlocked && this.data.friend) {
                this.data.friend.state = null;
            }

            axios.put(
                this.blockUrl.replace('__user__', this.username)
            );
        }
    }
});
