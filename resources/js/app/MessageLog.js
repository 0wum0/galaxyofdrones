import { EventBus } from '../event-bus';
import CompletionLog from './CompletionLog';

const LONG_TEXT = 220;

/**
 * The messages of the game, without the ones of the players.
 */
export default CompletionLog.extend({
    props: ['openAfterHidden'],

    data() {
        return {
            openIds: []
        };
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
