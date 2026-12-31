import { EventBus } from '../event-bus';
import Modal from './Modal';

/**
 * The officers who turn the resources into energy or send them to the mothership.
 */
export default Modal.extend({
    props: ['url', 'translations'],

    data() {
        return {
            state: undefined,
            // The slider which is moving right now.
            sliding: {},
            error: '',
            isFailed: false,
            isSubmitted: false
        };
    },

    created() {
        EventBus.$on('officers-click', this.show);
        EventBus.$on('user-updated', () => this.isEnabled && !this.isSubmitted && this.fetchData());
    },

    methods: {
        show() {
            this.error = '';
            this.sliding = {};
            this.$modal.modal();
            this.fetchData();
        },

        fetchData() {
            return axios.get(this.url, { isSilent: true }).then(({ data }) => {
                this.state = data;
                this.isFailed = false;
            }).catch(() => { this.isFailed = true; });
        },

        /**
         * Together they never take more than everything, so the other slider goes along.
         */
        percent({ type, percent }) {
            const own = this.sliding[type];

            if (own !== undefined) {
                return own;
            }

            const other = _.find(_.keys(this.sliding), key => key !== type);

            return other ? Math.min(percent, 100 - this.sliding[other]) : percent;
        },

        slide({ type }, { target }) {
            this.sliding = { [type]: Number(target.value) };
        },

        update(officer, event) {
            this.slide(officer, event);
            this.submit('put', officer.type, { percent: this.sliding[officer.type] });
        },

        submit(method, type, data) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.error = '';

            axios({ method, url: `${this.url}/${type}`, data }).then(response => {
                this.state = response.data;
            }).catch(() => {
                this.error = this.translations.failed;

                return this.fetchData();
            }).finally(() => {
                this.sliding = {};
                this.isSubmitted = false;
            });
        },

        hire(officer, { days, price }) {
            if (this.state.solarion < price) {
                this.openShop();
                return;
            }

            Swal.fire({
                title: this.translations.confirm.replace('__count__', price),
                showCancelButton: true,
                confirmButtonText: this.translations.yes,
                cancelButtonText: this.translations.cancel
            }).then(({ isConfirmed }) => {
                if (isConfirmed) {
                    this.submit('post', officer.type, { days, price, expires_at: officer.expires_at });
                }
            });
        },

        openShop() {
            this.openAfterHidden(() => EventBus.$emit('shop-click'));
        }
    }
});
