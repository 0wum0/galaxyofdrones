import { EventBus } from '../event-bus';
import Form from './Form';

export default Form.extend({
    data() {
        return {
            isDone: false,
            isFailed: false,
            name: '',
            target: {}
        };
    },

    created() {
        EventBus.$on('report-click', this.open);
    },

    computed: {
        parameters() {
            return { ...this.form, ...this.target };
        }
    },

    methods: {
        open(type, target, name) {
            this.target = { type, target };
            this.name = name;
            this.form = this.values();
            this.errors = {};
            this.isDone = false;
            this.isFailed = false;

            this.$nextTick(() => this.$modal.modal());
        },

        values() {
            return {
                reason: '',
                text: ''
            };
        },

        handleSuccess() {
            this.isSubmitted = false;
            this.isFailed = false;
            this.errors = {};
            this.isDone = true;
        },

        handleError(error) {
            this.isSubmitted = false;
            this.errors = _.get(error, 'response.data.errors', {});
            this.isFailed = _.isEmpty(this.errors);
        }
    }
});
