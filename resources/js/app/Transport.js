export default {
    data() {
        return {
            isMove: false,
            quantity: {},
            escort: {},
            transporterId: undefined
        };
    },

    computed: {
        canTransport() {
            return this.hasResources
                && this.hasValidEscort
                && this.transporterQuantity <= this.unitQuantity(this.transporterUnit);
        },

        hasResources() {
            const quantity = _.pickBy(this.quantity);
            let hasResources = false;

            _.forEach(this.planet.resources, resource => {
                if (_.has(quantity, resource.id)) {
                    hasResources = quantity[resource.id] > 0;

                    return hasResources && quantity[resource.id] <= this.resourceQuantity(resource);
                }

                return true;
            });

            return hasResources;
        },

        escortUnits() {
            return _.filter(this.planet.units, unit => (unit.type === this.unitTypes.fighter
                || unit.type === this.unitTypes.heavyFighter) && this.unitQuantity(unit) > 0);
        },

        selectedEscort() {
            return _.filter(this.escortUnits, unit => this.escort[unit.id] > 0);
        },

        hasValidEscort() {
            return _.every(
                this.selectedEscort, unit => this.escort[unit.id] <= this.unitQuantity(unit)
            );
        },

        // The convoy is as fast as its slowest ship.
        convoySpeed() {
            return _.min(_.map([this.transporterUnit, ...this.selectedEscort], 'speed'));
        },

        transporterUnits() {
            return _.filter(
                this.planet.units, unit => unit.type === this.unitTypes.transporter
            );
        },

        transporterUnit() {
            return this.chosenUnit(this.transporterUnits, this.transporterId);
        },

        transporterQuantity() {
            if (!this.hasResources) {
                return 0;
            }

            const totalResource = _.reduce(
                _.pickBy(this.quantity), (sum, quantity) => sum + quantity, 0
            );

            return Math.ceil(
                totalResource / this.transporterUnit.capacity
            );
        }
    },

    methods: {
        /**
         * The drone which the player has chosen or the first one which is there.
         */
        chosenUnit(units, id) {
            return _.find(units, { id })
                || _.find(units, unit => this.unitQuantity(unit) > 0)
                || _.first(units);
        },

        /**
         * There is only a choice between the drones which are there.
         */
        choices(units, current) {
            const choices = _.filter(
                units, unit => unit === current || this.unitQuantity(unit) > 0
            );

            return choices.length > 1 ? choices : [];
        },

        setTotalEscort(unit) {
            this.$set(this.escort, unit.id, this.unitQuantity(unit));
        },

        setTotalResource(resource) {
            const total = this.resourceQuantity(resource);

            if (total > 0) {
                this.$set(this.quantity, resource.id, total);
            }
        },

        resourceQuantity(resource) {
            const storage = this.isMove
                ? _.get(resource, 'storage', 0)
                : 0;

            // Only the current planet counts live, the others are already counted.
            if (this.planet.resource_id === resource.id && !this.planet.is_origin) {
                return storage + Math.floor(this.mined);
            }

            return storage + _.get(
                resource, 'quantity', 0
            );
        }
    }
};
