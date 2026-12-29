import { EventBus } from '../event-bus';

const KEY = 'watch-seen';

/**
 * Tells the team at once that somebody could cheat.
 */
export default {
    data() {
        return {
            items: []
        };
    },

    created() {
        EventBus.$on('sync', ({ forum }) => {
            this.items = _.reject(_.get(forum, 'watch', []), ({ key }) => this.seen().includes(key));
        });
    },

    methods: {
        seen() {
            try {
                return JSON.parse(localStorage.getItem(KEY)) || [];
            } catch (e) {
                return [];
            }
        },

        close(item) {
            this.items = _.without(this.items, item);

            try {
                localStorage.setItem(KEY, JSON.stringify([...this.seen(), item.key].slice(-50)));
            } catch (e) {
                // The notice comes again, nothing else.
            }
        },

        open(item) {
            this.close(item);
            EventBus.$emit('helpdesk-click', 'watch');
        }
    }
};
