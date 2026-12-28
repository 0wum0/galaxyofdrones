import { EventBus } from '../event-bus';
import Modal from './Modal';

export default Modal.extend({
    props: [
        'listUrl',
        'url',
        'storeUrl',
        'worksUrl',
        'translations'
    ],

    data() {
        return {
            list: undefined,
            data: undefined,
            isGone: false,
            isSubmitted: false,
            planetId: undefined,
            quantity: {},
            notice: '',
            error: ''
        };
    },

    created() {
        EventBus.$on('discovery-click', this.open);
    },

    computed: {
        isEmpty() {
            return _.every(['works', 'wrecks', 'wormholes', 'sectors'], key => !this.list[key].length);
        },

        planet() {
            return _.find(_.get(this.data, 'hangars'), { id: this.planetId });
        },

        selectedUnits() {
            return _.filter(_.get(this.planet, 'units', []), unit => this.quantity[unit.id] > 0);
        },

        seconds() {
            return _.max(_.map(this.selectedUnits, 'seconds')) || 0;
        },

        capacity() {
            return _.sumBy(this.selectedUnits, unit => unit.capacity * this.quantity[unit.id]) || 0;
        },

        isWorks() {
            return _.get(this.data, 'kind') === 'works';
        },

        // The strength of the selected ships at the megastructure.
        strength() {
            const key = this.data.action === 'siege' ? 'attack' : 'defense';

            return _.sumBy(this.selectedUnits, unit => unit[key] * this.quantity[unit.id]) || 0;
        },

        ownGuards() {
            return _.filter(this.data.guards, { is_own: true, is_joined: true });
        },

        isLate() {
            return !this.isWorks && this.seconds >= this.remaining;
        },

        canSend() {
            return this.selectedUnits.length > 0
                && _.every(this.selectedUnits, unit => this.quantity[unit.id] <= unit.quantity)
                && !this.isLate
                && !this.isSubmitted;
        }
    },

    methods: {
        // Without a place the list of all discoveries is shown.
        open(place) {
            this.reset();

            (place ? this.fetchData(place) : this.fetchList()).then(() => this.$modal.modal());
        },

        reset() {
            this.list = undefined;
            this.data = undefined;
            this.isGone = false;
            this.planetId = undefined;
            this.quantity = {};
            this.notice = '';
            this.error = '';
        },

        fetchList() {
            return axios.get(this.listUrl).then(response => {
                this.data = undefined;
                this.list = response.data;
            });
        },

        fetchData({ kind, id }) {
            return axios.get(
                this.url.replace('__kind__', kind).replace('__discovery__', id), { isSilent: true }
            ).then(response => {
                this.list = undefined;
                this.data = response.data;
                this.initRemaining(this.data.remaining || 0);

                if (!this.planet) {
                    this.selectPlanet(_.get(this.data, 'hangars.0.id'));
                }
            }).catch(error => {
                this.isGone = _.get(error.response, 'status') === 404;
            });
        },

        select(item) {
            this.reset();
            this.fetchData(item);
        },

        back() {
            this.reset();
            this.fetchList();
        },

        selectPlanet(id) {
            this.planetId = id;
            this.quantity = {};
        },

        fastest(planet) {
            return _.min(_.map(planet.units, 'seconds'));
        },

        // Take as many ships as the cargo needs.
        setNeeded(unit) {
            const other = this.capacity - (unit.capacity * (this.quantity[unit.id] || 0));
            const rest = Math.max(0, this.data.total - other);
            const needed = Math.ceil(rest / Math.max(1, unit.capacity));

            this.$set(this.quantity, unit.id, Math.min(unit.quantity, Math.max(1, needed)));
        },

        send() {
            if (!this.canSend) {
                return;
            }

            this.isSubmitted = true;
            this.notice = '';
            this.error = '';

            const url = this.isWorks
                ? this.worksUrl.replace('__structure__', this.data.id)
                : this.storeUrl.replace('__wreck__', this.data.id);

            axios.post(url, {
                planet_id: this.planetId,
                quantity: _.pickBy(this.quantity)
            }).then(() => {
                this.notice = this.isWorks
                    ? this.translations[this.data.action]
                    : this.translations.sent;
                this.quantity = {};
            }).catch(error => {
                this.error = _.get(error.response, 'data.errors.discovery.0', this.translations.failed);
            }).then(() => {
                this.isSubmitted = false;
                this.fetchData(this.data);
            });
        },

        recall() {
            this.isSubmitted = true;
            this.error = '';

            axios.delete(this.worksUrl.replace('__structure__', this.data.id)).then(() => {
                this.notice = this.translations.recalled;
            }).catch(() => {
                this.error = this.translations.failed;
            }).then(() => {
                this.isSubmitted = false;
                this.fetchData(this.data);
            });
        },

        openFleet(id) {
            this.openAfterHidden(() => EventBus.$emit('fleet-click', id));
        },

        move(place) {
            EventBus.$emit('starmap-move', place.x, place.y);
            this.close();
        }
    }
});
