/**
 * Asks for the probable result of the attack while the player chooses the
 * drones.
 */
export default {
    props: ['forecastUrl'],

    data() {
        return {
            forecast: undefined
        };
    },

    watch: {
        commanderId() {
            this.updateForecast();
        },

        quantity: {
            deep: true,
            handler() {
                this.updateForecast();
            }
        }
    },

    created() {
        this.updateForecast = _.debounce(this.fetchForecast, 400);
    },

    methods: {
        fetchForecast() {
            if (!this.forecastUrl || !this.isAttackType || !this.isEnabled || this.selected.enemy) {
                return;
            }

            const { id } = this.selected;
            const numbers = _.mapValues(this.quantity, value => Math.floor(Number(value) || 0));
            const quantity = _.pickBy(numbers, value => value > 0);
            const key = JSON.stringify([id, quantity, this.commanderId]);

            this.forecastKey = key;

            axios.get(this.forecastUrl.replace('__planet__', id), {
                params: {
                    ..._.mapKeys(quantity, (value, unitId) => `quantity[${unitId}]`),
                    commander_id: this.commanderId
                }
            })
                .then(({ data }) => {
                    // A slow answer must not replace a newer one.
                    if (this.forecastKey === key) {
                        this.forecast = data;
                    }
                })
                .catch(() => { this.forecast = undefined; });
        },

        range([low, high]) {
            const { number } = this.$options.filters;

            return low === high ? number(low) : `${number(low)} – ${number(high)}`;
        },

        scoutFirst() {
            this.open(this.types.scout, this.selected);
        }
    }
};
