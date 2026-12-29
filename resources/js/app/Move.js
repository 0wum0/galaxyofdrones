import { EventBus } from '../event-bus';
import CommanderStore from './CommanderStore';
import Forecast from './Forecast';
import Modal from './Modal';
import Presets from './Presets';
import Support from './Support';
import Transport from './Transport';

export default Modal.extend({
    props: [
        'originsUrl',
        'settlerCount',
        'translations',
        'types',
        'unitTypes',
        'urls'
    ],

    mixins: [
        Forecast,
        Presets,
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
            isSubmitted: false,
            commanderId: undefined,
            origins: [],
            originId: undefined,
            selected: {
                id: undefined,
                travel_time: 0
            },
            current: {
                id: undefined,
                resource_id: undefined,
                resources: [],
                units: []
            }
        };
    },

    created() {
        EventBus.$on('move-click', this.open);
        EventBus.$on('planet-updated', planet => { this.current = planet; });
        EventBus.$on('resource-updated', resource => { this.mined = resource; });
    },

    computed: {
        /**
         * The planet where the fleet starts.
         */
        planet() {
            const planet = (this.originId !== this.current.id && this.origin) || this.current;

            if (!this.commanderId) {
                return planet;
            }

            const factor = _.memoize(ability => CommanderStore.factor(this.commanderId, ability));

            // The commander makes all drones of the fleet better.
            return {
                ...planet,
                units: _.map(planet.units, unit => ({
                    ...unit,
                    ..._.mapValues(
                        _.pick(unit, ['speed', 'attack', 'defense', 'capacity', 'detection']),
                        (value, ability) => value && value * factor(ability)
                    )
                }))
            };
        },

        origin() {
            return _.find(this.origins, { id: this.originId });
        },

        // Every planet which has the ships for this order, the nearest one first.
        choosableOrigins() {
            return _.filter(
                this.origins, origin => origin === this.origin || this.shipCount(origin) > 0
            );
        },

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
            ) * CommanderStore.factor(this.selected.enemy && this.commanderId, 'hunt');
        },

        travelTime() {
            return Math.round(
                _.get(this.origin || this.selected, 'travel_time', 0) / this.slowestUnitSpeed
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
            this.origins = [];
            this.originId = this.current.id;
            this.presetName = undefined;
            this.presetHint = '';
            this.commanderId = undefined;
            CommanderStore.load();
            this.fetchOrigins();
            this.$nextTick(() => this.$modal.modal());
        },

        fetchOrigins() {
            const { id } = this.selected;

            axios.get(this.originsUrl.replace('__planet__', id)).then(({ data }) => {
                if (id !== this.selected.id) {
                    return;
                }

                this.origins = _.map(data.planets, planet => ({ ...planet, is_origin: true }));
                this.presets = data.presets;

                // The current planet has no ships for this order.
                if (!this.origin || !this.isReady(this.origin)) {
                    const origin = _.find(this.origins, this.isReady);

                    if (origin && _.isEmpty(this.quantity)) {
                        this.originId = origin.id;
                    }
                }
            }).catch(() => {});
        },

        selectOrigin({ id }) {
            this.originId = id;
            this.quantity = {};
            this.escort = {};
            this.presetHint = '';
        },

        /**
         * The ships of the planet which this order needs.
         */
        shipsFor({ units }) {
            const { unitTypes } = this;
            const types = {
                [this.types.scout]: [unitTypes.scout],
                [this.types.attack]: [unitTypes.fighter, unitTypes.heavyFighter],
                [this.types.occupy]: [unitTypes.settler],
                [this.types.transport]: [unitTypes.transporter]
            }[this.type];

            return _.filter(units, unit => this.unitQuantity(unit) > 0
                && (!types || _.includes(types, unit.type)));
        },

        shipCount(planet) {
            return _.sumBy(this.shipsFor(planet), this.unitQuantity);
        },

        isReady(planet) {
            return this.shipCount(planet) >= (this.isOccupyType ? this.settlerCount : 1);
        },

        // The time of the fastest ship there.
        shortestTime(planet) {
            return Math.round(
                planet.travel_time / _.get(_.maxBy(this.shipsFor(planet), 'speed'), 'speed', 1)
            );
        },

        errorText(error) {
            return _.first(_.flatten(_.values(_.get(error, 'response.data.errors'))))
                || this.translations.failed;
        },

        send(url, parameters) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.error = '';

            axios.post(url.replace('__planet__', this.selected.id), {
                ...parameters,
                planet_id: this.planet.id,
                commander_id: this.commanderId
            }).then(() => {
                CommanderStore.sent(this.commanderId);
                this.close();
            })
                .catch(error => { this.error = this.errorText(error); })
                .finally(() => { this.isSubmitted = false; });
        },

        scout() {
            this.send(this.urls.scout, {
                quantity: this.quantity[this.scoutUnit.id],
                unit_id: this.scoutUnit.id,
                has_post: this.hasPost ? 1 : 0
            });
        },

        attack() {
            this.send(this.urls.attack, { quantity: this.quantity });
        },

        occupy() {
            this.send(this.urls.occupy);
        },

        support() {
            this.send(this.urls.support, { quantity: this.quantity });
        },

        transport() {
            this.send(this.urls.transport, {
                quantity: this.quantity,
                unit_id: this.transporterUnit.id,
                escort: _.pickBy(this.escort)
            });
        }
    }
});
