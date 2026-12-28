export default {
    props: ['url'],

    data() {
        return {
            isSubmitted: false,
            isSaved: false,
            failure: '',
            webhook: '',
            data: undefined
        };
    },

    created() {
        this.submit('get');
    },

    methods: {
        submit(method, parameters) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.isSaved = false;
            this.failure = '';

            axios[method](this.url, parameters)
                .then(response => {
                    this.data = response.data;
                    this.webhook = '';
                    this.isSaved = method === 'put';
                })
                .catch(error => {
                    this.failure = _.first(_.get(error, 'response.data.errors.webhook')) || true;
                })
                .finally(() => { this.isSubmitted = false; });
        },

        save() {
            this.submit('put', {
                webhook: this.webhook.trim(),
                types: this.data.types
            });
        },

        disconnect() {
            this.submit('delete');
        }
    }
};
