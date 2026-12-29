import { EventBus } from '../event-bus';
import CompletionLog from './CompletionLog';

/**
 * The last message of every conversation.
 */
export default CompletionLog.extend({
    props: ['openAfterHidden'],

    methods: {
        write(username) {
            this.openAfterHidden(() => EventBus.$emit('message-click', username || ''));
        }
    }
});
