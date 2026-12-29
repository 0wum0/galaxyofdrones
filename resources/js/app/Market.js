import { EventBus } from '../event-bus';
import Modal from './Modal';
import HasTab from './HasTab';

export default Modal.extend({
    props: [
        'url',
        'buyUrl',
        'destroyUrl',
        'translations'
    ],

    mixins: [
        HasTab
    ],

    data() {
        return {
            selectedTab: 'buy',
            isLoaded: false,
            isSubmitted: false,
            isPriceEdited: false,
            item: '',
            sort: 'new',
            page: 1,
            request: 0,
            // Only this one, somebody has shown it in the chat.
            offerId: undefined,
            notice: '',
            errors: {},
            form: {
                key: '',
                quantity: '',
                price: ''
            },
            data: {
                offers: { data: [], current_page: 1, last_page: 1 },
                items: []
            }
        };
    },

    created() {
        EventBus.$on('market-click', this.open);
        EventBus.$on('user-updated', this.refresh);
        EventBus.$on('planet-updated', this.refresh);
    },

    computed: {
        offers() {
            return this.data.offers.data;
        },

        hasPrev() {
            return this.data.offers.current_page > 1;
        },

        hasNext() {
            return this.data.offers.current_page < this.data.offers.last_page;
        },

        sellable() {
            return _.filter(this.data.items, item => item.available > 0);
        },

        selected() {
            return _.find(this.sellable, { key: this.form.key });
        },

        value() {
            return this.selected ? this.selected.value * (Number(this.form.quantity) || 0) : 0;
        },

        minPrice() {
            return Math.max(1, Math.ceil(this.value * this.data.min_factor));
        },

        maxPrice() {
            return Math.max(this.minPrice, Math.floor(this.value * this.data.max_factor));
        },

        income() {
            return Math.floor((Number(this.form.price) || 0) * (1 - this.data.fee));
        },

        feeLabel() {
            return `${this.format(this.data.fee * 100)} %`;
        }
    },

    watch: {
        selectedTab() {
            this.reset();
            this.reload();
        },

        item: 'showAll',
        sort: 'reload'
    },

    methods: {
        // The filter for numbers shortens them, a price has to be exact.
        format(value) {
            return Number(value || 0).toLocaleString(document.documentElement.lang);
        },

        open(options) {
            this.offerId = _.get(options, 'offer');
            this.selectedTab = this.offerId ? 'buy' : this.selectedTab;
            this.reset();
            this.isLoaded = false;
            this.reload();

            this.$nextTick(() => this.$modal.modal());
        },

        reset() {
            this.notice = '';
            this.errors = {};
        },

        showAll() {
            this.offerId = undefined;
            this.reload();
        },

        share({ id, item, quantity }) {
            EventBus.$emit('chat-attach', {
                type: 'offer', id, title: `${this.format(quantity)} ${item.name}`
            });
        },

        reload() {
            this.page = 1;

            return this.fetchData();
        },

        refresh() {
            if (this.isEnabled) {
                this.fetchData();
            }
        },

        fetchData() {
            const isOwn = this.isSelectedTab('own');

            this.request += 1;
            const { request } = this;

            return axios.get(this.url, {
                params: {
                    page: this.page,
                    offer: isOwn ? undefined : this.offerId,
                    item: isOwn ? undefined : this.item || undefined,
                    sort: isOwn ? undefined : this.sort,
                    own: isOwn ? 1 : undefined
                }
            }).then(response => {
                // A slow answer must not replace a newer one.
                if (request !== this.request) {
                    return;
                }

                this.data = response.data;
                this.isLoaded = true;

                if (this.page > this.data.offers.last_page) {
                    this.page = this.data.offers.last_page;
                    this.fetchData();
                }
            });
        },

        prevPage() {
            this.page -= 1;
            this.fetchData();
        },

        nextPage() {
            this.page += 1;
            this.fetchData();
        },

        error(name) {
            return _.first(this.errors[name]);
        },

        send(method, url, data, notice) {
            if (this.isSubmitted) {
                return Promise.reject();
            }

            this.reset();
            this.isSubmitted = true;

            return axios({ method, url, data }).then(() => {
                this.notice = notice;
            }).catch(error => {
                this.errors = _.get(error, 'response.data.errors')
                    || { offer: [this.translations.failed] };

                throw error;
            }).finally(() => {
                this.isSubmitted = false;
                this.fetchData();
            });
        },

        buy(offer) {
            Swal.fire({
                icon: 'question',
                title: this.translations.confirm,
                text: `${this.format(offer.quantity)} ${offer.item.name} – `
                    + `${this.format(offer.price)} ${this.translations.energy}`,
                showCancelButton: true,
                confirmButtonText: this.translations.buy,
                cancelButtonText: this.translations.cancel
            }).then(result => {
                if (result.value) {
                    this.send('post', this.buyUrl.replace('__offer__', offer.id), {}, this.translations.bought)
                        .catch(() => {});
                }
            });
        },

        withdraw(offer) {
            this.send('delete', this.destroyUrl.replace('__offer__', offer.id), {}, this.translations.withdrawn)
                .catch(() => {});
        },

        selectItem() {
            this.form.quantity = this.selected ? this.selected.available : '';
            this.isPriceEdited = false;
            this.suggest();
        },

        selectAll() {
            this.form.quantity = _.get(this.selected, 'available', '');
            this.suggest();
        },

        suggest() {
            if (!this.isPriceEdited) {
                this.form.price = this.value
                    ? _.clamp(Math.round(this.value * 1.5), this.minPrice, this.maxPrice)
                    : '';
            }
        },

        offer() {
            const { kind, id } = this.selected;

            this.send('post', this.url, {
                kind,
                id,
                quantity: this.form.quantity,
                price: this.form.price
            }, this.translations.offered).then(() => {
                this.form = { key: '', quantity: '', price: '' };
                this.isPriceEdited = false;
            }).catch(() => {});
        }
    }
});
