import { EventBus } from '../event-bus';
import CompletionLog from './CompletionLog';

const LONG_TEXT = 220;

/**
 * The messages of the game, without the ones of the players.
 */
export default CompletionLog.extend({
    // The target is the message which should be opened: its id and its page.
    props: ['openAfterHidden', 'target'],

    data() {
        return {
            openIds: [],
            shownTarget: undefined
        };
    },

    computed: {
        startPage() {
            return this.target ? this.target.page : 1;
        }
    },

    watch: {
        data() {
            if (!this.target || this.target === this.shownTarget) {
                return;
            }

            this.shownTarget = this.target;
            this.openIds = _.union(this.openIds, [this.target.id]);
            this.$nextTick(() => {
                const [element] = this.$refs[`message-${this.target.id}`] || [];

                if (element) {
                    element.scrollIntoView();
                }
            });
        }
    },

    methods: {
        isLong({ message }) {
            return message.length > LONG_TEXT || (message.match(/<br/g) || []).length > 3;
        },

        isOpen({ id }) {
            return _.includes(this.openIds, id);
        },

        toggle({ id }) {
            this.openIds = _.xor(this.openIds, [id]);
        },

        openMission() {
            this.go('mothership', 'cargo');
        },

        openWindow(name) {
            this.openAfterHidden(() => EventBus.$emit(name));
        },

        go(name, tab) {
            this.openAfterHidden(() => {
                if (name !== 'starmap') {
                    EventBus.$emit(`${name}-click`, tab);
                } else if (this.$route.name !== name) {
                    this.$router.push({ name });
                }
            });
        }
    }
});
