import { EventBus } from '../event-bus';
import Modal from './Modal';

export default Modal.extend({
    props: [
        'url',
        'claimUrl'
    ],

    data() {
        return {
            data: undefined,
            isSubmitted: false,
            isFailed: false,
            isCopied: false,
            canShare: !!navigator.share
        };
    },

    created() {
        EventBus.$on('referral-click', this.open);
        EventBus.$on('user-updated', () => this.isEnabled && this.fetchData());
    },

    methods: {
        open() {
            this.isFailed = false;
            this.isCopied = false;

            this.fetchData().then(() => this.$modal.modal());
        },

        fetchData() {
            return axios.get(this.url).then(({ data }) => { this.data = data; });
        },

        share() {
            // The promise is also rejected if the player closes the dialog.
            navigator.share({
                title: this.data.title,
                text: this.data.text,
                url: this.data.link
            }).catch(() => {});
        },

        copy() {
            const { link } = this.$refs;

            link.focus();
            link.select();
            link.setSelectionRange(0, link.value.length);

            const done = () => {
                this.isCopied = true;
                setTimeout(() => { this.isCopied = false; }, 3000);
            };

            const fallback = () => {
                if (document.execCommand('copy')) {
                    done();
                }
            };

            if (navigator.clipboard) {
                navigator.clipboard.writeText(link.value).then(done, fallback);
            } else {
                fallback();
            }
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
