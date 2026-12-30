import { EventBus } from '../event-bus';
import BattleLog from './BattleLog';
import CompletionLog from './CompletionLog';
import ConversationLog from './ConversationLog';
import MessageLog from './MessageLog';
import Modal from './Modal';
import HasTab from './HasTab';
import Sync from './Sync';

export default Modal.extend({
    components: {
        BattleLog,
        CompletionLog,
        ConversationLog,
        MessageLog
    },

    props: ['readUrl'],

    mixins: [
        HasTab
    ],

    data() {
        return {
            selectedTab: 'players',
            // The missions have two lists: new or done.
            missions: 'new',
            // The reports of the scouts or the news of the listening posts.
            espionage: 'scouts',
            // The message which should be opened.
            target: undefined,
            counts: {}
        };
    },

    watch: {
        selectedTab() {
            this.target = undefined;
        }
    },

    created() {
        EventBus.$on('mailbox-click', this.open);
        EventBus.$on('user-updated', ({ mailbox }) => { this.counts = mailbox || {}; });
    },

    computed: {
        total() {
            return _.sum(_.values(this.counts));
        }
    },

    methods: {
        /**
         * Without a category it starts with the first one with something new.
         */
        open(category, target) {
            const unread = _.findKey(this.counts, count => count > 0);

            this.selectTab(category || unread || this.selectedTab);
            this.missions = 'new';
            this.espionage = 'scouts';

            this.$nextTick(() => {
                this.target = target;
                this.$modal.modal();
            });
        },

        readAll() {
            // The answer changes the user, so the numbers are loaded again.
            axios.post(this.readUrl).then(() => {
                this.counts = {};
                Sync.poll();
            });
        },

        openEspionage() {
            this.openAfterHidden(() => EventBus.$emit('espionage-click'));
        }
    }
});
