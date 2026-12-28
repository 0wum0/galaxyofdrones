import { EventBus } from '../event-bus';
import Modal from './Modal';
import HasTab from './HasTab';

const emptyForm = () => ({
    type: 'delivery',
    key: '',
    quantity: '',
    username: '',
    planet_id: '',
    reward: ''
});

export default Modal.extend({
    props: [
        'url',
        'deliverUrl',
        'destroyUrl',
        'userUrl',
        'translations'
    ],

    mixins: [
        HasTab
    ],

    data() {
        return {
            selectedTab: 'open',
            isLoaded: false,
            isSubmitted: false,
            isRewardEdited: false,
            type: '',
            page: 1,
            request: 0,
            notice: '',
            errors: {},
            quantities: {},
            planets: [],
            form: emptyForm(),
            data: {
                contracts: { data: [], current_page: 1, last_page: 1 },
                items: []
            }
        };
    },

    created() {
        EventBus.$on('contract-click', this.open);
        EventBus.$on('user-updated', this.refresh);
        EventBus.$on('planet-updated', this.refresh);
    },

    computed: {
        contracts() {
            return this.data.contracts.data;
        },

        hasPrev() {
            return this.data.contracts.current_page > 1;
        },

        hasNext() {
            return this.data.contracts.current_page < this.data.contracts.last_page;
        },

        selected() {
            return _.find(this.data.items, { key: this.form.key });
        },

        value() {
            return this.selected ? this.selected.value * (Number(this.form.quantity) || 0) : 0;
        },

        minReward() {
            if (this.form.type === 'delivery') {
                return Math.max(1, Math.ceil(this.value * this.data.min_factor));
            }

            return this.form.type === 'scout' ? this.data.scout_min : this.data.bounty_min;
        },

        maxReward() {
            if (this.form.type === 'delivery') {
                return Math.max(this.minReward, Math.floor(this.value * this.data.max_factor));
            }

            return this.form.type === 'scout' ? this.data.scout_max : undefined;
        }
    },

    watch: {
        selectedTab() {
            this.reset();
            this.reload();
        },

        type: 'reload'
    },

    methods: {
        // The filter for numbers shortens them, a reward has to be exact.
        format(value) {
            return Number(value || 0).toLocaleString(document.documentElement.lang);
        },

        open(planet) {
            this.reset();
            this.isLoaded = false;
            this.selectTab('open');

            if (planet) {
                this.selectType('scout');
                this.form.username = planet.username;
                this.planets = [planet];
                this.form.planet_id = planet.id;
                this.selectTab('create');
            }

            this.reload();

            this.$nextTick(() => this.$modal.modal());
        },

        reset() {
            this.notice = '';
            this.errors = {};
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
                    type: isOwn ? undefined : this.type || undefined,
                    own: isOwn ? 1 : undefined
                }
            }).then(response => {
                // A slow answer must not replace a newer one.
                if (request !== this.request) {
                    return;
                }

                this.data = response.data;
                this.isLoaded = true;

                if (this.page > this.data.contracts.last_page) {
                    this.page = this.data.contracts.last_page;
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
                    || { contract: [this.translations.failed] };

                throw error;
            }).finally(() => {
                this.isSubmitted = false;
                this.fetchData();
            });
        },

        available(contract) {
            const item = _.find(this.data.items, { key: contract.item.key });

            return Math.min(contract.remaining, _.get(item, 'available', 0));
        },

        quantityOf(contract) {
            return _.get(this.quantities, contract.id, this.available(contract));
        },

        deliver(contract) {
            this.send(
                'post',
                this.deliverUrl.replace('__contract__', contract.id),
                { quantity: this.quantityOf(contract) },
                this.translations.delivered
            ).then(() => this.$delete(this.quantities, contract.id)).catch(() => {});
        },

        withdraw(contract) {
            this.send(
                'delete',
                this.destroyUrl.replace('__contract__', contract.id),
                {},
                this.translations.withdrawn
            ).catch(() => {});
        },

        openPlanet({ planet }) {
            this.openAfterHidden(() => EventBus.$emit('planet-click', {
                properties: { id: planet.id, name: planet.name, status: 'hostile' },
                geometry: { coordinates: [planet.x, planet.y] }
            }));
        },

        openConvoy({ convoy }) {
            this.openAfterHidden(() => EventBus.$emit('fleet-click', convoy.id, true));
        },

        openUser(username) {
            this.openAfterHidden(() => EventBus.$emit('profile-click', username));
        },

        selectType(type) {
            this.reset();
            this.form = _.assign(emptyForm(), { type, username: this.form.username });
            this.planets = [];
            this.isRewardEdited = false;
        },

        findPlanets() {
            this.reset();
            this.planets = [];
            this.form.planet_id = '';

            if (!this.form.username) {
                return;
            }

            const url = this.userUrl.replace('__user__', encodeURIComponent(this.form.username));

            axios.get(url).then(response => {
                this.planets = response.data.planets;
                this.form.planet_id = _.get(this.planets, '[0].id', '');
            }).catch(() => {
                this.errors = { username: [this.translations.unknown_user] };
            });
        },

        suggest() {
            if (!this.isRewardEdited) {
                this.form.reward = this.value
                    ? _.clamp(Math.round(this.value * 1.5), this.minReward, this.maxReward)
                    : '';
            }
        },

        create() {
            const data = _.pick(this.form, {
                delivery: ['type', 'quantity', 'reward'],
                scout: ['type', 'planet_id', 'reward'],
                bounty: ['type', 'username', 'reward']
            }[this.form.type]);

            if (this.form.type === 'delivery') {
                _.assign(data, _.pick(this.selected, ['kind', 'id']));
            }

            this.send('post', this.url, data, this.translations.created).then(() => {
                this.form = _.assign(emptyForm(), { type: data.type });
                this.planets = [];
                this.isRewardEdited = false;
            }).catch(() => {});
        }
    }
});
