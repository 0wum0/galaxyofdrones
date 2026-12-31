import { EventBus } from '../event-bus';
import Filters from './Filters';
import Modal from './Modal';

/**
 * The officers who do the daily work of the player for some days.
 */
export default Modal.extend({
    props: ['url', 'translations'],

    data() {
        return {
            state: undefined,
            selected: 'energy',
            // The new order for the market.
            draft: {
                side: 'sell',
                item: '',
                percent: 100,
                quantity: 0
            },
            // The slider which is moving right now.
            sliding: {},
            error: '',
            isFailed: false,
            isSubmitted: false
        };
    },

    computed: {
        officer() {
            return this.state && _.find(this.state.officers, { type: this.selected });
        },

        isSharing() {
            return this.selected === 'energy' || this.selected === 'cargo';
        },

        freeItems() {
            const { options, settings } = this.officer;

            return _.reject(options, ({ key }) => _.some(settings.rules, { item: key }));
        },

        draftItem() {
            return _.find(this.freeItems, { key: this.draft.item });
        },

        canAdd() {
            const { side, quantity } = this.draft;

            // Without a quantity there is nothing to buy.
            return this.draftItem && Number.isInteger(quantity) && quantity >= (side === 'buy' ? 1 : 0);
        }
    },

    created() {
        // Many fast taps are one request.
        this.save = _.debounce(this.saveNow, 600);
        EventBus.$on('officers-click', this.show);
        EventBus.$on('user-updated', () => this.isEnabled && !this.isBusy() && this.fetchData());
    },

    methods: {
        show(type) {
            if (_.isString(type)) {
                this.selected = type;
            }

            this.error = '';
            this.sliding = {};
            this.$modal.modal();
            this.fetchData();
        },

        isActive(type) {
            return _.find(this.state.officers, { type }).is_active;
        },

        choose(type) {
            this.save.flush();
            this.error = '';
            this.selected = type;
        },

        /**
         * Is there something the server does not know yet?
         */
        isBusy() {
            return this.isSubmitted || !!this.unsaved
                || (document.activeElement && document.activeElement.type === 'number' && this.$el.contains(document.activeElement));
        },

        fetchData() {
            return axios.get(this.url, { isSilent: true }).then(({ data }) => {
                if (!this.unsaved) {
                    this.state = data;
                }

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

        text(key, count) {
            return this.translations[key].replace('__count__', Filters.number(count, 0));
        },

        set(key, value) {
            this.$set(this.officer.settings, key, value);
            this.change();
        },

        setNumber(key, { target }) {
            const value = Math.max(Number(target.min), Math.floor(Number(target.value) || 0));

            target.value = target.max ? Math.min(Number(target.max), value) : value;
            this.set(key, Number(target.value));
        },

        target({ key }, { target }) {
            target.value = Math.max(0, Math.floor(Number(target.value) || 0));
            this.set('targets', { ...this.officer.settings.targets, [key]: Number(target.value) });
        },

        toggle(option) {
            option.is_on = !option.is_on;
            this.changeOrder();
        },

        move(from, to) {
            const { options } = this.officer;

            options.splice(to, 0, options.splice(from, 1)[0]);
            this.changeOrder();
        },

        changeOrder() {
            const { options, settings } = this.officer;

            settings.order = _.map(options, 'key');
            settings.off = _.map(_.reject(options, 'is_on'), 'key');
            this.change();
        },

        ruleKind({ item }) {
            return item.split('-')[0];
        },

        ruleId({ item }) {
            return Number(item.split('-')[1]);
        },

        ruleName({ item }) {
            return _.get(_.find(this.officer.options, { key: item }), 'name');
        },

        addRule() {
            if (this.canAdd) {
                this.officer.settings.rules.push({ ...this.draft });
                this.draft.item = '';
                this.change();
            }
        },

        removeRule(i) {
            this.officer.settings.rules.splice(i, 1);
            this.change();
        },

        change() {
            this.unsaved = this.officer;
            this.save();
        },

        saveNow() {
            const officer = this.unsaved;

            if (!officer) {
                return;
            }

            this.unsaved = undefined;
            this.error = '';

            axios.put(`${this.url}/${officer.type}`, { settings: officer.settings }, { isSilent: true }).then(({ data }) => {
                // Meanwhile the player could have changed something else.
                if (!this.isBusy()) {
                    this.state = data;
                }
            }).catch(() => {
                this.error = this.translations.failed;

                return this.fetchData();
            });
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

        hireFree(officer) {
            this.save.flush();
            this.submit('post', officer.type, { days: 1, price: 0, expires_at: officer.expires_at });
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
                    this.save.flush();
                    this.submit('post', officer.type, { days, price, expires_at: officer.expires_at });
                }
            });
        },

        openShop() {
            this.openAfterHidden(() => EventBus.$emit('shop-click'));
        }
    }
});
