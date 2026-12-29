import { EventBus } from '../event-bus';
import Forecast from './Forecast';
import Modal from './Modal';
import Support from './Support';
import Transport from './Transport';

export default Modal.extend({
    props: [
        'settlerCount',
        'types',
        'unitTypes',
        'urls'
    ],

    mixins: [
        Forecast,
        Support,
        Transport
    ],

    data() {
        return {
            isMove: true,
            type: undefined,
            mined: 0,
            scoutId: undefined,
            hasPost: false,
            error: '',
            selected: {
                id: undefined,
                travel_time: 0
            },
            planet: {
                id: undefined,
                resource_id: undefined,
                resources: [],
                units: []
            }
        };
    },

    created() {
        EventBus.$on('move-click', this.open);
        EventBus.$on('planet-updated', planet => { this.planet = planet; });
        EventBus.$on('resource-updated', resource => { this.mined = resource; });
    },

    computed: {
        isScoutType() {
            return this.type === this.types.scout;
        },

        isAttackType() {
            return this.type === this.types.attack;
        },

        isOccupyType() {
            return this.type === this.types.occupy;
        },

        isSupportType() {
            return this.type === this.types.support;
        },

        isTransportType() {
            return this.type === this.types.transport;
        },

        canScout() {
            return _.has(this.quantity, this.scoutUnit.id)
                && this.quantity[this.scoutUnit.id] > 0
                && this.quantity[this.scoutUnit.id] <= this.unitQuantity(this.scoutUnit);
        },

        canOccupy() {
            return this.unitQuantity(this.settlerUnit) >= this.settlerCount;
        },

        hasFighterUnits() {
            const quantity = _.pickBy(this.quantity);
            let hasFighterUnits = false;

            _.forEach(this.fighterUnits, unit => {
                if (_.has(quantity, unit.id)) {
                    hasFighterUnits = quantity[unit.id] > 0;

                    return hasFighterUnits && quantity[unit.id] <= this.unitQuantity(unit);
                }

                return true;
            });

            return hasFighterUnits;
        },

        scoutUnits() {
            return _.filter(
                this.planet.units, unit => unit.type === this.unitTypes.scout
            );
        },

        scoutUnit() {
            return this.chosenUnit(this.scoutUnits, this.scoutId);
        },

        settlerUnit() {
            return _.find(
                this.planet.units, unit => unit.type === this.unitTypes.settler
            );
        },

        fighterUnits() {
            return _.filter(this.planet.units, unit => unit.type === this.unitTypes.fighter
                || unit.type === this.unitTypes.heavyFighter);
        },

        attackPower() {
            return _.sumBy(
                this.fighterUnits, unit => unit.attack * (Number(this.quantity[unit.id]) || 0)
            );
        },

        travelTime() {
            return Math.round(
                this.selected.travel_time / this.slowestUnitSpeed
            );
        },

        slowestUnitSpeed() {
            if (this.isScoutType) {
                return this.scoutUnit.speed;
            }

            if (this.isOccupyType) {
                return this.settlerUnit.speed;
            }

            if (this.isTransportType) {
                return this.convoySpeed;
            }

            if (this.isSupportType) {
                return this.slowestSupportUnitSpeed;
            }

            if (this.isAttackType && this.hasFighterUnits) {
                const quantity = _.pickBy(this.quantity);

                return _.get(_.minBy(
                    _.filter(this.fighterUnits, unit => _.has(quantity, unit.id)), 'speed'
                ), 'speed', 1);
            }

            return 1;
        }
    },

    methods: {
        open(type, selected) {
            this.type = type;
            this.selected = selected;
            this.quantity = {};
            this.escort = {};
            this.hasPost = false;
            this.error = '';
            this.forecast = undefined;
            this.$nextTick(() => this.$modal.modal());
        },

        scout() {
            axios.post(this.urls.scout.replace('__planet__', this.selected.id), {
                quantity: this.quantity[this.scoutUnit.id],
                unit_id: this.scoutUnit.id,
                has_post: this.hasPost ? 1 : 0
            }).then(this.close).catch(error => {
                this.error = _.get(error.response, 'data.errors.espionage.0', '');
            });
        },

        attack() {
            axios.post(this.urls.attack.replace('__planet__', this.selected.id), {
                quantity: this.quantity
            }).then(this.close);
        },

        occupy() {
            axios.post(
                this.urls.occupy.replace('__planet__', this.selected.id)
            ).then(this.close);
        },

        support() {
            axios.post(this.urls.support.replace('__planet__', this.selected.id), {
                quantity: this.quantity
            }).then(this.close);
        },

        transport() {
            axios.post(this.urls.transport.replace('__planet__', this.selected.id), {
                quantity: this.quantity,
                unit_id: this.transporterUnit.id,
                escort: _.pickBy(this.escort)
            }).then(this.close);
        }
    }
});
