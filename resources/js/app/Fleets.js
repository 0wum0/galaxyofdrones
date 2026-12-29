import { EventBus } from '../event-bus';
import CommanderStore from './CommanderStore';
import Modal from './Modal';
import ShowsPlanet from './ShowsPlanet';

const REFRESH_INTERVAL = 15000;

/**
 * Everything which is flying: the own fleets, the ones of the friends and the
 * attacks on them. Ships can be sent to protect a planet from here.
 */
export default Modal.extend({
    mixins: [
        ShowsPlanet
    ],

    props: ['url', 'callUrl', 'guardUrl', 'translations'],

    data() {
        return {
            data: undefined,
            elapsed: 0,
            guard: undefined,
            isSubmitted: false,
            success: '',
            failure: ''
        };
    },

    created() {
        EventBus.$on('fleets-click', this.open);
        EventBus.$on('user-updated', () => this.isEnabled && this.fetchData());
        EventBus.$on('modal-hidden', this.stop);
    },

    beforeDestroy() {
        this.stop();
    },

    computed: {
        hangar() {
            return _.find(this.guard.planets, { id: this.guard.planetId });
        },

        guardUnits() {
            return _.filter(this.hangar.units, ({ id }) => this.guard.quantity[id] > 0);
        },

        guardSeconds() {
            return _.max(_.map(this.guardUnits, 'seconds'));
        },

        canGuard() {
            return !this.isSubmitted && this.guardUnits.length > 0
                && _.every(this.guardUnits, unit => this.guard.quantity[unit.id] <= unit.quantity);
        }
    },

    methods: {
        open(planet) {
            this.success = '';
            this.failure = '';
            this.guard = undefined;
            this.$modal.modal();
            this.stop();
            this.fetchData();

            if (planet && planet.id) {
                this.startGuard(planet);
            }

            this.ticker = setInterval(() => { this.elapsed += 1; }, 1000);
            this.refresher = setInterval(() => this.fetchData(), REFRESH_INTERVAL);
        },

        stop() {
            clearInterval(this.ticker);
            clearInterval(this.refresher);
        },

        fetchData() {
            return axios.get(this.url, { isSilent: true })
                .then(({ data }) => this.show(data))
                .catch(() => { this.failure = this.translations.failed; });
        },

        show(data) {
            this.data = data;
            this.elapsed = 0;
        },

        left({ remaining }) {
            return Math.max(0, remaining - this.elapsed);
        },

        progress(fleet) {
            return _.clamp(100 - (this.left(fleet) / fleet.duration) * 100, 0, 100);
        },

        name(fleet) {
            return fleet.is_return ? this.translations.return : this.translations.types[fleet.type];
        },

        send(request, success) {
            this.isSubmitted = true;
            this.success = '';
            this.failure = '';

            return request.then(({ data }) => {
                this.success = success;

                return data;
            }).catch(error => {
                this.failure = _.first(_.flatten(_.values(_.get(error, 'response.data.errors'))))
                    || this.translations.failed;
            }).finally(() => { this.isSubmitted = false; });
        },

        call({ id }) {
            this.send(axios.post(this.callUrl.replace('__id__', id)), this.translations.called);
        },

        recall({ id }) {
            this.send(axios.delete(this.guardUrl.replace('__id__', id)), this.translations.recalled)
                .then(data => data && this.show(data));
        },

        startGuard({ id, name, username }) {
            this.success = '';
            this.failure = '';

            axios.get(this.guardUrl.replace('__id__', id)).then(({ data }) => {
                const { planets } = data;

                this.guard = {
                    id,
                    name,
                    username,
                    planets,
                    planetId: _.get(planets, '0.id'),
                    quantity: {},
                    commanderId: undefined
                };
            }).catch(() => { this.failure = this.translations.failed; });
        },

        selectHangar(id) {
            this.guard.planetId = id;
            this.guard.quantity = {};
        },

        sendGuard() {
            if (!this.canGuard) {
                return;
            }

            this.send(axios.post(this.guardUrl.replace('__id__', this.guard.id), {
                planet_id: this.guard.planetId,
                quantity: _.pickBy(this.guard.quantity),
                commander_id: this.guard.commanderId
            }), this.translations.sent).then(data => {
                if (data) {
                    CommanderStore.sent(this.guard.commanderId);
                    this.guard = undefined;
                    this.fetchData();
                }
            });
        },

        openFleet({ id }) {
            this.openAfterHidden(() => EventBus.$emit('fleet-click', id));
        }
    }
});
