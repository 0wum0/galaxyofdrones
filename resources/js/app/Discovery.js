import { EventBus } from '../event-bus';
import Modal from './Modal';

export default Modal.extend({
    props: [
        'listUrl',
        'url',
        'storeUrl',
        'worksUrl',
        'moonUrl',
        'buildUrl',
        'moonGuardsUrl',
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
            moonType: 'mine',
            notice: '',
            error: ''
        };
    },

    created() {
        EventBus.$on('discovery-click', this.open);
    },

    computed: {
        isEmpty() {
            return _.every(['own_moons', 'moons', 'works', 'wrecks', 'wormholes', 'sectors'], key => !this.list[key].length);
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

        isMoon() {
            return _.get(this.data, 'kind') === 'moon';
        },

        // The building which is selected on the surface of the moon.
        moonBuilding() {
            return _.find(this.data.buildings, { type: this.moonType });
        },

        // Only combat ships fly to these places.
        isBattle() {
            return this.isWorks || this.isMoon;
        },

        // The time until the shield is gone.
        protection() {
            return Math.max(0, this.data.protection - (this.data.remaining - this.remaining));
        },

        // The strength of the selected ships at the megastructure.
        strength() {
            const key = this.data.action === 'guard' ? 'defense' : 'attack';

            return _.sumBy(this.selectedUnits, unit => unit[key] * this.quantity[unit.id]) || 0;
        },

        ownGuards() {
            return _.filter(this.data.guards, { is_own: true, is_joined: true });
        },

        isLate() {
            return !this.isBattle && this.seconds >= this.remaining;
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

            const { action, id } = this.data;
            const texts = this.isMoon ? this.translations.moon : this.translations;

            const url = {
                works: this.worksUrl.replace('__structure__', id),
                moon: this.moonUrl.replace('__moon__', id)
            }[this.data.kind] || this.storeUrl.replace('__wreck__', id);

            axios.post(url, {
                planet_id: this.planetId,
                quantity: _.pickBy(this.quantity)
            }).then(() => {
                this.notice = this.isBattle ? texts[action] : this.translations.sent;
                this.quantity = {};
            }).catch(error => {
                this.error = _.get(error.response, 'data.errors.discovery.0', this.translations.failed);
            }).then(() => {
                this.isSubmitted = false;
                this.fetchData(this.data);
            });
        },

        recall() {
            const url = this.isMoon
                ? this.moonGuardsUrl.replace('__moon__', this.data.id)
                : this.worksUrl.replace('__structure__', this.data.id);

            this.change(axios.delete(url), this.translations.recalled);
        },

        change(request, notice = '') {
            this.isSubmitted = true;
            this.notice = '';
            this.error = '';

            request.then(() => {
                this.notice = notice;
            }).catch(error => {
                this.error = _.get(error.response, 'data.errors.discovery.0', this.translations.failed);
            }).then(() => {
                this.isSubmitted = false;
                this.fetchData(this.data);
            });
        },

        moonLevel(type) {
            return _.get(_.find(this.data.buildings, { type }), 'level', 0);
        },

        build(type) {
            const url = this.buildUrl.replace('__moon__', this.data.id).replace('__building__', type);

            this.change(axios.post(url));
        },

        leave() {
            const { moon } = this.translations;

            Swal.fire({
                icon: 'warning',
                text: moon.leave_ask,
                showCancelButton: true,
                confirmButtonText: moon.leave,
                cancelButtonText: moon.cancel
            }).then(result => {
                if (result.value) {
                    this.change(axios.delete(this.moonUrl.replace('__moon__', this.data.id)));
                }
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
