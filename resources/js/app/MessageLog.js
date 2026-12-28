import { EventBus } from '../event-bus';
import CompletionLog from './CompletionLog';

export default CompletionLog.extend({
    props: ['openAfterHidden'],

    data() {
        return {
            type: ''
        };
    },

    computed: {
        dataUrl() {
            return this.type
                ? `${this.url}?type=${this.type}`
                : this.url;
        }
    },

    methods: {
        selectType(type) {
            this.type = type;
            this.page = 1;
            this.fetchData();
        },

        openUser(username) {
            this.openAfterHidden(
                () => EventBus.$emit('profile-click', username)
            );
        },

        openMission() {
            this.openAfterHidden(
                () => EventBus.$emit('mothership-click', 'cargo')
            );
        },

        sendMessage(recipient) {
            this.openAfterHidden(
                () => EventBus.$emit('message-click', recipient)
            );
        }
    }
});
