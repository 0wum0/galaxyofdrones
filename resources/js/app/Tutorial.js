import { EventBus } from '../event-bus';

export default {
    data() {
        return {
            data: {
                tutorial: [],
                is_tutorial_hidden: false
            }
        };
    },

    created() {
        EventBus.$on('task-updated', data => { this.data = data; });
    },

    computed: {
        step() {
            return this.data.is_tutorial_hidden
                ? undefined
                : _.find(this.data.tutorial, step => !step.is_claimed);
        },

        progress() {
            return `${(this.step.count / this.step.target) * 100}%`;
        }
    },

    methods: {
        open() {
            EventBus.$emit('task-click', 'tutorial');
        },

        claim() {
            EventBus.$emit('task-claim');
        }
    }
};
