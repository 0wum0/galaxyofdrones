export default {
    props: ['url'],

    data() {
        return {
            isOpen: false,
            isSubmitted: false,
            failure: '',
            password: '',
            isConfirmed: false
        };
    },

    methods: {
        submit() {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.failure = '';

            axios.post(this.url, {
                password: this.password,
                is_confirmed: this.isConfirmed
            }).then(response => {
                window.location.href = response.data.url;
            }).catch(error => {
                const errors = _.get(error, 'response.data.errors', {});

                this.isSubmitted = false;
                this.failure = _.first(errors.password || errors.is_confirmed) || true;
            });
        }
    }
};
