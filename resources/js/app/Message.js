import { EventBus } from '../event-bus';
import Form from './Form';

export default Form.extend({
    props: [
        'recipientUrl',
        'conversationUrl'
    ],

    data() {
        return {
            isNew: false,
            isFailed: false,
            isLoaded: false,
            page: 1,
            lastPage: 1,
            messages: [],
            recipients: [],
            hasSearched: false
        };
    },

    created() {
        EventBus.$on('message-click', this.open);
        EventBus.$on('user-updated', this.refresh);

        this.search = _.debounce(this.search, 250);
    },

    methods: {
        open(recipient) {
            this.form = this.values();
            this.errors = {};
            this.isFailed = false;
            this.isNew = !recipient;
            this.recipients = [];
            this.hasSearched = false;

            this.select(recipient);

            this.$nextTick(() => this.$modal.modal());
        },

        select(recipient) {
            this.form.recipient = recipient;
            this.page = 1;
            this.lastPage = 1;
            this.messages = [];
            this.isLoaded = false;

            if (recipient) {
                this.fetchMessages(1);
            }
        },

        values() {
            return {
                recipient: '',
                message: ''
            };
        },

        search(value) {
            const query = value.trim();

            this.select('');

            if (!query) {
                this.recipients = [];
                this.hasSearched = false;
                return;
            }

            axios.get(this.recipientUrl, { params: { q: query } }).then(response => {
                this.recipients = response.data;
                this.hasSearched = true;
            });
        },

        choose(recipient) {
            this.isNew = false;
            this.recipients = [];
            this.errors = {};
            this.select(recipient);
        },

        refresh() {
            if (this.isEnabled && this.form.recipient) {
                this.fetchMessages(1);
            }
        },

        fetchMessages(page) {
            const { recipient } = this.form;

            axios.get(this.conversationUrl.replace('__user__', recipient), { params: { page } }).then(response => {
                if (recipient !== this.form.recipient) {
                    return;
                }

                // The first page is loaded again for the new messages.
                this.messages = _.sortBy(
                    _.unionBy(response.data.data, this.messages, 'id'), 'id'
                );
                this.page = Math.max(this.page, page);
                this.lastPage = response.data.last_page;
                this.isLoaded = true;

                if (page === 1) {
                    this.$nextTick(this.scrollDown);
                }
            });
        },

        scrollDown() {
            const { conversation } = this.$refs;

            if (conversation) {
                conversation.scrollTop = conversation.scrollHeight;
            }
        },

        openMailbox() {
            this.openAfterHidden(() => EventBus.$emit('mailbox-click', 'players'));
        },

        report(item) {
            const { recipient } = this.form;

            this.openAfterHidden(
                () => EventBus.$emit('report-click', 'message', item.id, recipient)
            );
        },

        handleSuccess() {
            this.isSubmitted = false;
            this.isFailed = false;
            this.errors = {};
            this.form.message = '';
            this.fetchMessages(1);
        },

        handleError(error) {
            this.isSubmitted = false;
            this.errors = _.get(error, 'response.data.errors', {});
            this.isFailed = _.isEmpty(this.errors);
        }
    }
});
