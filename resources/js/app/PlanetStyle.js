import { EventBus } from '../event-bus';
import Filters from './Filters';
import Modal from './Modal';

/**
 * The focus and the decoration of an own planet.
 */
export default Modal.extend({
    props: ['url', 'translations', 'tabs'],

    data() {
        return {
            state: undefined,
            planetId: undefined,
            id: undefined,
            tab: this.tabs[0],
            slot: 'monument',
            // Nothing is a choice as well, so it is null.
            selected: undefined,
            endsAt: 0,
            now: Date.now(),
            error: '',
            isFailed: false,
            isSubmitted: false
        };
    },

    created() {
        EventBus.$on('style-click', this.show);
        EventBus.$on('planet-updated', ({ id }) => { this.planetId = id; });
        this.clock = setInterval(() => {
            if (this.isEnabled) {
                this.now = Date.now();
            }
        }, 1000);
    },

    beforeDestroy() {
        clearInterval(this.clock);
    },

    computed: {
        path() {
            return this.url.replace('__planet__', this.id);
        },

        items() {
            return _.get(this.state, ['decor', 'slots', this.slot], []);
        },

        active() {
            return _.find(this.items, 'is_active');
        },

        shown() {
            return this.selected === undefined
                ? this.active
                : _.find(this.items, { type: this.selected });
        },

        // The planet with the thing which is only looked at.
        preview() {
            return {
                ...this.state.decor.chosen,
                [this.slot]: this.shown && this.shown.type
            };
        },

        waiting() {
            return Math.max(0, Math.round((this.endsAt - this.now) / 1000));
        },

        canPay() {
            return this.state.decor[this.shown.currency] >= this.shown.price;
        }
    },

    methods: {
        show(target) {
            this.id = Number.isInteger(target) ? target : this.planetId;
            this.tab = this.tabs.includes(target) ? target : this.tabs[0];
            this.state = undefined;
            this.isFailed = false;
            this.select(undefined);

            if (this.id) {
                this.$modal.modal();
                this.fetchData();
            }
        },

        fetchData() {
            return axios.get(`${this.path}/style`).then(this.update)
                .catch(() => { this.isFailed = true; });
        },

        update({ data }) {
            this.state = data;
            this.now = Date.now();
            this.endsAt = this.now + _.get(data, 'focus.remaining', 0) * 1000;
        },

        selectSlot(slot) {
            this.slot = slot;
            this.select(undefined);
        },

        select(type) {
            this.selected = type;
            this.error = '';
        },

        submit(method, path, data) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.error = '';

            axios({
                method, url: `${this.path}/${path}`, data, isSilent: true
            }).then(response => {
                this.update(response);
                this.select(undefined);
            }).catch(() => {
                this.error = this.translations.failed;
                // The price can be another one in the meantime.
                this.fetchData();
            }).finally(() => { this.isSubmitted = false; });
        },

        ask(title, button, callback) {
            Swal.fire({
                title,
                showCancelButton: true,
                confirmButtonText: this.translations[button],
                cancelButtonText: this.translations.cancel
            }).then(({ isConfirmed }) => isConfirmed && callback());
        },

        chooseFocus({ type, name }) {
            const { cost: price } = this.state.focus;

            this.ask(
                this.translations.focus.replace('__name__', name)
                    .replace('__count__', Filters.number(price, 0)),
                'choose',
                () => this.submit('put', `focus/${type}`, { price })
            );
        },

        place() {
            this.submit('put', this.shown
                ? `decor/${this.slot}/${this.shown.type}`
                : `decor/${this.slot}`);
        },

        buy({
            type, name, price, currency
        }) {
            const cost = `${Filters.number(price, 0)} ${this.translations[currency]}`;

            this.ask(
                this.translations.decor.replace('__name__', name).replace('__price__', cost),
                'buy',
                () => this.submit('post', `decor/${this.slot}/${type}`, { price })
            );
        },

        openShop() {
            this.openAfterHidden(() => EventBus.$emit('shop-click'));
        }
    }
});
