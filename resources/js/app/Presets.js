/**
 * The saved fleets: one tap chooses the ships again.
 */
export default {
    props: ['presetUrl'],

    data() {
        return {
            presets: [],
            presetName: undefined,
            presetHint: '',
            isPresetSubmitted: false
        };
    },

    computed: {
        chosenShips() {
            return _.pickBy(this.quantity, quantity => quantity > 0);
        },

        // Only the ships which this order can use.
        usablePresets() {
            return _.filter(this.presets, preset => _.size(this.presetShips(preset)) > 0);
        }
    },

    methods: {
        presetShips(preset) {
            const units = this.isAttackType ? this.fighterUnits : this.planet.units;

            return _.pick(preset.quantity, _.map(units, 'id'));
        },

        missing(planet, ships) {
            return _.sum(_.map(ships, (quantity, id) => {
                const unit = _.find(planet.units, { id: Number(id) });

                return Math.max(0, quantity - this.unitQuantity(unit));
            }));
        },

        /**
         * The fleet starts from the chosen planet, or from the nearest one
         * which has all of the ships.
         */
        usePreset(preset) {
            const ships = this.presetShips(preset);

            if (this.missing(this.planet, ships)) {
                const origin = _.find(this.origins, planet => !this.missing(planet, ships));

                if (origin) {
                    this.selectOrigin(origin);
                }
            }

            this.quantity = _.pickBy(_.mapValues(
                ships,
                (quantity, id) => Math.min(
                    quantity, this.unitQuantity(_.find(this.planet.units, { id: Number(id) }))
                )
            ));

            const count = this.missing(this.planet, ships);

            this.presetHint = count ? this.translations.missing.replace('__count__', count) : '';
        },

        savePreset() {
            this.sendPreset(axios.post(this.presetUrl, {
                name: this.presetName,
                quantity: this.chosenShips
            }));
        },

        deletePreset({ id }) {
            this.sendPreset(axios.delete(`${this.presetUrl}/${id}`));
        },

        sendPreset(request) {
            this.isPresetSubmitted = true;
            this.presetHint = '';

            request.then(({ data }) => {
                this.presets = data;
                this.presetName = undefined;
            }).catch(error => {
                this.presetHint = this.errorText(error);
            }).finally(() => { this.isPresetSubmitted = false; });
        }
    }
};
