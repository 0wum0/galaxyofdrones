import { EventBus } from '../event-bus';
import InviteVideo from './InviteVideo';
import Modal from './Modal';
import ShareLink from './ShareLink';

export default Modal.extend({
    components: { InviteVideo, ShareLink },

    props: [
        'url',
        'claimUrl'
    ],

    data() {
        return {
            data: undefined,
            isSubmitted: false,
            isFailed: false
        };
    },

    created() {
        EventBus.$on('referral-click', this.open);
        EventBus.$on('user-updated', () => this.isEnabled && this.fetchData());
    },

    methods: {
        open() {
            this.isFailed = false;

            this.fetchData().then(() => this.$modal.modal());
        },

        fetchData() {
            return axios.get(this.url).then(({ data }) => { this.data = data; });
        },

        claim(friend) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.isFailed = false;

            axios.post(this.claimUrl.replace('__friend__', friend.id))
                .then(({ data }) => { this.data = data; })
                .catch(() => {
                    this.isFailed = true;
                    this.fetchData();
                })
                .finally(() => { this.isSubmitted = false; });
        },

        openProfile(friend) {
            this.openAfterHidden(() => EventBus.$emit('profile-click', friend.username));
        },

        openMessage(friend) {
            this.openAfterHidden(() => EventBus.$emit('message-click', friend.username));
        }
    }
});
