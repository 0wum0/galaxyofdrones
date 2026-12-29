export default {
    props: ['url', 'min', 'max'],

    data() {
        return {
            days: Math.min(7, Number(this.max)),
            isOpen: false,
            isConfirmed: false,
            isSubmitted: false,
            failure: ''
        };
    },

    methods: {
        submit() {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.failure = '';

            axios.post(this.url, { days: this.days }).then(({ data }) => {
                window.location.href = data.url;
            }).catch(error => {
                this.isSubmitted = false;
                this.failure = _.get(error, 'response.data.errors.days.0', true);
            });
        }
    }
};
