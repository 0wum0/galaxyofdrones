/**
 * Connect a smartwatch: it shows a code, the player types it in here.
 */
export default {
    props: {
        url: {
            type: String,
            required: true
        },
        codeUrl: {
            type: String,
            required: true
        }
    },

    data() {
        return {
            devices: null,
            code: '',
            // The watch which shows the code, it still has to be confirmed.
            name: '',
            isConnected: false,
            isSubmitted: false,
            failure: ''
        };
    },

    created() {
        this.fetch();
    },

    beforeDestroy() {
        clearTimeout(this.timer);
    },

    methods: {
        fetch() {
            return axios.get(this.url).then(({ data }) => {
                this.devices = data.devices;
            }).catch(() => {});
        },

        submit() {
            this.request(() => (this.name
                ? axios.post(this.url, { code: this.code }).then(() => {
                    Object.assign(this, { name: '', code: '', isConnected: true });
                    // The watch asks every few seconds.
                    this.timer = setTimeout(this.fetch, 6000);
                })
                : axios.get(this.codeUrl, { params: { code: this.code } }).then(({ data }) => {
                    this.isConnected = false;
                    this.name = data.name;
                })));
        },

        disconnect({ id }) {
            this.request(() => axios.delete(`${this.url}/${id}`).then(({ data }) => {
                this.isConnected = false;
                this.devices = data.devices;
            }));
        },

        cancel() {
            Object.assign(this, { name: '', code: '', failure: '' });
        },

        request(send) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.failure = '';

            send().catch(error => {
                this.name = '';
                this.failure = _.get(error, 'response.data.errors.code.0', true);
            }).then(() => { this.isSubmitted = false; });
        }
    }
};
