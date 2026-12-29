import qrcode from 'qrcode-generator';
import { EventBus } from '../event-bus';

/**
 * The second code for the login: set it up, get new emergency codes or turn it off.
 */
export default {
    props: {
        url: {
            type: String,
            required: true
        },
        isActive: {
            type: Boolean,
            default: false
        }
    },

    data() {
        return {
            // The step: "password", "scan", "codes", "renew" or "disable".
            step: '',
            isSubmitted: false,
            isCopied: false,
            isDone: this.isActive,
            failure: '',
            password: '',
            code: '',
            secret: '',
            address: '',
            codes: []
        };
    },

    computed: {
        needsPassword() {
            return this.step === 'password' || this.step === 'disable';
        },

        /**
         * The picture is drawn here, nobody else gets the secret.
         */
        image() {
            if (!this.address) {
                return '';
            }

            const code = qrcode(0, 'M');
            code.addData(this.address);
            code.make();

            return code.createSvgTag({ cellSize: 4, margin: 12, scalable: true });
        },

        groups() {
            return (this.secret.match(/.{1,4}/g) || []).join(' ');
        }
    },

    watch: {
        isActive(isActive) {
            this.isDone = isActive;
        }
    },

    methods: {
        open(step) {
            Object.assign(this, {
                step, failure: '', password: '', code: '', isCopied: false
            });
        },

        close() {
            this.open('');
            Object.assign(this, { secret: '', address: '', codes: [] });
        },

        submit() {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.failure = '';

            this.request().catch(error => {
                const errors = _.get(error, 'response.data.errors', {});

                this.code = '';
                this.failure = _.first(errors.password || errors.code) || true;
            }).then(() => { this.isSubmitted = false; });
        },

        request() {
            const { password, code } = this;

            if (this.step === 'password') {
                return axios.post(this.url, { password }).then(({ data }) => {
                    this.open('scan');
                    this.secret = data.secret;
                    this.address = data.url;
                });
            }

            if (this.step === 'disable') {
                return axios.delete(this.url, { data: { password, code } }).then(() => {
                    this.close();
                    this.change(false);
                });
            }

            return axios.put(this.url, { code }).then(({ data }) => {
                this.close();
                this.open('codes');
                this.codes = data.codes;
                this.change(true);
            });
        },

        change(isActive) {
            this.isDone = isActive;
            EventBus.$emit('two-factor-changed', isActive);
        },

        copy(text) {
            navigator.clipboard.writeText(text)
                .then(() => { this.isCopied = true; })
                .catch(() => {});
        }
    }
};
