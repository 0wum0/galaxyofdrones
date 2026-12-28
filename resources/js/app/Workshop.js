import { EventBus } from '../event-bus';
import Remaining from './Remaining';

export default Remaining.extend({
    props: [
        'isEnabled',
        'url',
        'storeUrl',
        'translations'
    ],

    data() {
        return {
            energy: 0,
            data: undefined,
            unitId: undefined,
            slot: undefined,
            modules: [],
            isSubmitted: false,
            notice: '',
            error: ''
        };
    },

    created() {
        EventBus.$on('energy-updated', energy => { this.energy = energy; });
        EventBus.$on('user-updated', () => this.fetchData());
    },

    watch: {
        isEnabled() {
            this.notice = '';
            this.error = '';
            this.fetchData();
        }
    },

    computed: {
        unit() {
            return _.find(_.get(this.data, 'units'), { id: this.unitId });
        },

        isChanged() {
            return !_.isEqual(this.modules, this.unit.modules);
        },

        cost() {
            const isNew = index => this.modules[index]
                && this.modules[index] !== this.unit.modules[index];

            return _.sumBy(
                _.range(this.modules.length), index => (isNew(index) ? index + 1 : 0)
            ) * this.data.cost;
        },

        canSave() {
            return this.data.is_enabled
                && this.isChanged
                && !this.isSubmitted
                && !this.remaining
                && this.energy >= this.cost;
        },

        // The values with the modules, the training time gets better if it shrinks.
        stats() {
            return _.map(this.unit.stats, (value, name) => {
                const change = this.change(name);

                return {
                    name,
                    value: _.round(value * (1 + (change / 100)), 2),
                    change,
                    isGood: name === 'time' ? change < 0 : change > 0
                };
            });
        }
    },

    methods: {
        fetchData() {
            if (!this.isEnabled) {
                return;
            }

            axios.get(this.url).then(response => {
                const isChanged = this.unit && this.isChanged;

                this.data = response.data;

                if (!this.unit) {
                    this.select(_.first(this.data.units));
                } else if (!isChanged) {
                    this.reset();
                } else {
                    this.initRemaining(this.unit.remaining);
                }
            });
        },

        select(unit) {
            this.unitId = _.get(unit, 'id');
            this.notice = '';
            this.error = '';

            if (unit) {
                this.reset();
            }
        },

        reset() {
            this.slot = undefined;
            this.modules = _.clone(this.unit.modules);
            this.initRemaining(this.unit.remaining);
        },

        module(type) {
            return _.find(this.data.modules, { type });
        },

        available() {
            return _.filter(this.data.modules, ({ type }) => _.includes(this.unit.available, type));
        },

        change(name) {
            return _.sumBy(this.modules, type => _.get(this.module(type), ['values', name], 0));
        },

        isGood(name, value) {
            return name === 'time' ? value < 0 : value > 0;
        },

        signed(value) {
            return `${value > 0 ? '+' : '−'}${Math.abs(value)} %`;
        },

        openSlot(index) {
            this.notice = '';
            this.slot = this.slot === index ? undefined : index;
        },

        choose(type) {
            this.$set(this.modules, this.slot, type);
            this.slot = undefined;
        },

        save() {
            if (!this.canSave) {
                return;
            }

            this.isSubmitted = true;
            this.notice = '';
            this.error = '';

            axios.put(this.storeUrl.replace('__unit__', this.unitId), { modules: this.modules })
                .then(response => {
                    this.data = response.data;
                    this.reset();
                    this.notice = this.translations.saved;
                })
                .catch(error => {
                    this.error = _.get(error.response, 'data.errors.design.0', this.translations.failed);
                })
                .finally(() => { this.isSubmitted = false; });
        }
    }
});
