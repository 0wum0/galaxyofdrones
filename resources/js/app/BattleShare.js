import { EventBus } from '../event-bus';

/**
 * The page of a shared battle, it also works without an account.
 */
export default {
    props: ['battle'],

    methods: {
        watch() {
            EventBus.$emit('battle-view', this.battle);
        }
    }
};
