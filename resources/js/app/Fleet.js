import Moment from 'moment';
import { EventBus } from '../event-bus';
import CommanderStore from './CommanderStore';
import Modal from './Modal';

const REFRESH_INTERVAL = 10000;

export default Modal.extend({
    props: [
        'url',
        'storeUrl',
        'contractUrl',
        'translations'
    ],

    data() {
        return {
            id: undefined,
            data: undefined,
            isGone: false,
            isSubmitted: false,
            isMercenary: false,
            hireForm: { quantity: '', reward: '' },
            planetId: undefined,
            quantity: {},
            commanderId: undefined,
            notice: '',
            error: '',
            request: 0,
            refreshInterval: undefined
        };
    },

    created() {
        EventBus.$on('fleet-click', this.open);
        EventBus.$on('modal-hidden', this.stop);
    },

    beforeDestroy() {
        this.stop();
    },

    computed: {
        // A mercenary protects the convoy of a stranger.
        action() {
            return this.isMercenary && this.data.contract ? 'escort' : this.data.action;
        },

        elapsed() {
            return this.data.remaining - this.remaining;
        },

        arrivesAt() {
            return Moment.utc(this.data.arrives_at, 'YYYY-MM-DD HH:mm:ss').local().format('L LT');
        },

        planet() {
            return _.find(this.data.planets, { id: this.planetId });
        },

        canReach() {
            return _.some(this.data.planets, planet => this.planetSeconds(planet) !== null);
        },

        selectedUnits() {
            return _.filter(_.get(this.planet, 'units', []), unit => this.quantity[unit.id] > 0);
        },

        hasQuantity() {
            return this.selectedUnits.length > 0
                && _.every(this.selectedUnits, unit => this.quantity[unit.id] <= unit.quantity);
        },

        // The slowest ship decides when the fleet arrives.
        ownSeconds() {
            const seconds = _.map(this.selectedUnits, unit => this.unitSeconds(unit));

            return _.includes(seconds, null) ? null : _.max(seconds);
        },

        // The allies wait for each other.
        groupSeconds() {
            if (this.action === 'join') {
                return Math.max(this.ownSeconds, this.remaining);
            }

            const others = this.action === 'escort'
                ? []
                : _.map(this.data.interceptors, fleet => this.fleetSeconds(fleet));

            return _.max([this.ownSeconds, ...others]);
        },

        canSend() {
            return this.hasQuantity && this.ownSeconds !== null && !this.isSubmitted;
        },

        attack() {
            return _.sumBy(this.selectedUnits, unit => unit.attack * this.quantity[unit.id]) || 0;
        },

        capacity() {
            return _.sumBy(this.selectedUnits, unit => unit.capacity * this.quantity[unit.id]) || 0;
        }
    },

    methods: {
        format(value) {
            return Number(value || 0).toLocaleString(document.documentElement.lang);
        },

        open(id, isMercenary = false) {
            this.id = id;
            this.isMercenary = isMercenary === true;
            this.hireForm = { quantity: '', reward: '' };
            this.data = undefined;
            this.isGone = false;
            this.planetId = undefined;
            this.quantity = {};
            this.commanderId = undefined;
            this.notice = '';
            this.error = '';

            this.fetchData().then(() => {
                this.$modal.modal();
                this.stop();

                if (this.isGone) {
                    return;
                }

                this.refreshInterval = setInterval(() => this.fetchData(), REFRESH_INTERVAL);
            });
        },

        stop() {
            this.refreshInterval = clearInterval(this.refreshInterval);
        },

        fetchData() {
            this.request += 1;
            const { request } = this;

            return axios.get(this.url.replace('__fleet__', this.id), { isSilent: true }).then(response => {
                if (request !== this.request) {
                    return;
                }

                this.data = response.data;
                this.initRemaining(this.data.remaining);

                if (!this.planet) {
                    this.selectPlanet(_.get(this.data.planets, '0.id'));
                }
            }).catch(error => {
                if (request === this.request && _.get(error.response, 'status') === 404) {
                    this.isGone = true;
                    this.stop();
                }
            });
        },

        selectPlanet(id) {
            this.planetId = id;
            this.quantity = {};
        },

        setTotal(unit) {
            this.$set(this.quantity, unit.id, unit.quantity);
        },

        unitSeconds(unit) {
            // Who joins an attack always needs the same time.
            if (unit.seconds === null || this.action === 'join') {
                return unit.seconds;
            }

            return Math.max(1, unit.seconds - this.elapsed);
        },

        fleetSeconds(fleet) {
            return Math.max(0, fleet.remaining - this.elapsed);
        },

        planetSeconds(planet) {
            const units = _.reject(planet.units, { seconds: null });

            return units.length ? _.min(_.map(units, this.unitSeconds)) : null;
        },

        send() {
            if (!this.canSend) {
                return;
            }

            this.isSubmitted = true;
            this.notice = '';
            this.error = '';

            axios.post(this.storeUrl.replace('__fleet__', this.id), {
                planet_id: this.planetId,
                is_mercenary: this.isMercenary,
                commander_id: this.commanderId,
                quantity: _.pickBy(this.quantity)
            }).then(() => {
                this.notice = this.translations.sent;
                this.quantity = {};
                CommanderStore.sent(this.commanderId);
                this.commanderId = undefined;
            }).catch(error => {
                this.error = _.first(_.flatten(_.values(_.get(error.response, 'data.errors'))))
                    || this.translations.failed;
            }).then(() => {
                this.isSubmitted = false;
                this.fetchData();
            });
        },

        hire() {
            this.isSubmitted = true;
            this.notice = '';
            this.error = '';

            axios.post(this.contractUrl, {
                type: 'escort',
                movement_id: this.id,
                ...this.hireForm
            }).then(() => {
                this.notice = this.translations.hired;
            }).catch(error => {
                this.error = _.first(_.flatten(_.values(_.get(error.response, 'data.errors'))))
                    || this.translations.failed;
            }).then(() => {
                this.isSubmitted = false;
                this.fetchData();
            });
        },

        openUser(username) {
            this.openAfterHidden(() => EventBus.$emit('profile-click', username));
        },

        openFleet(id) {
            this.openAfterHidden(() => EventBus.$emit('fleet-click', id));
        }
    }
});
