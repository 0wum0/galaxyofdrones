import { EventBus } from '../event-bus';
import PlanetList from './PlanetList';
import Filters from './Filters';
import Modal from './Modal';
import Routing from './Routing';

export default Modal.extend({
    props: [
        'url',
        'blockUrl',
        'inviteUrl',
        'resetUrl',
        'resetLogoUrl',
        'canMove',
        'translations'
    ],

    components: {
        PlanetList
    },

    mixins: [
        Routing
    ],

    data() {
        return {
            isBlocked: false,
            isInvited: false,
            username: '',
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
        }
    },

    methods: {
        open(username) {
            this.username = username;
            this.fetchData();
        },

        fetchData() {
            axios.get(
                this.url.replace('__user__', this.username)
            ).then(response => {
                this.data = response.data;
                this.isBlocked = this.data.is_blocked;
                this.isInvited = false;

                this.$nextTick(
                    () => this.$modal.modal()
                );
            });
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

            axios.put(
                this.blockUrl.replace('__user__', this.username)
            );
        }
    }
});
