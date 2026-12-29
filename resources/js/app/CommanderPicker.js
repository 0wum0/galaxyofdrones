import { EventBus } from '../event-bus';
import CommanderStore from './CommanderStore';

/**
 * Chooses the commander who leads a fleet.
 */
export default {
    props: ['value'],

    computed: {
        state() {
            return CommanderStore.state;
        },

        commanders() {
            return _.sortBy(CommanderStore.own, commander => !CommanderStore.isFree(commander));
        }
    },

    watch: {
        // Somebody else could have sent the commander in the meantime.
        commanders() {
            const commander = _.find(this.commanders, { id: this.value });

            if (this.value && !(commander && this.isFree(commander))) {
                this.$emit('input', undefined);
            }
        }
    },

    created() {
        CommanderStore.load();
    },

    methods: {
        isFree: CommanderStore.isFree,

        choose({ id }) {
            this.$emit('input', this.value === id ? undefined : id);
        },

        find() {
            const $modal = $(this.$el).closest('.modal');

            $modal.one('hidden.bs.modal', () => EventBus.$emit('commanders-click'));
            $modal.modal('hide');
        }
    }
};
