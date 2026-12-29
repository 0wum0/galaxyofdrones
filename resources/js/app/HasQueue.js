/**
 * The queue of a building. The window loads the new state by itself.
 */
export default {
    props: [
        'queueUrl'
    ],

    data() {
        return {
            isQueueSubmitted: false,
            queueError: ''
        };
    },

    watch: {
        // eslint-disable-next-line func-names
        'grid.id'() {
            this.queueError = '';
        }
    },

    methods: {
        enqueue(unitId, parameters) {
            this.submitQueue('post', `${this.grid.id}${unitId ? `/${unitId}` : ''}`, parameters);
        },

        dequeue(item) {
            this.submitQueue('delete', item.id);
        },

        submitQueue(method, path, parameters) {
            if (this.isQueueSubmitted) {
                return;
            }

            this.isQueueSubmitted = true;
            this.queueError = '';

            axios[method](this.queueUrl.replace('__path__', path), parameters)
                .catch(({ response }) => {
                    this.queueError = _.get(response, 'data.errors.queue[0]', 'failed');
                })
                .then(() => this.fetchData())
                .finally(() => { this.isQueueSubmitted = false; });
        }
    }
};
