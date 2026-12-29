import { EventBus } from '../event-bus';
import CommanderStore from './CommanderStore';

/**
 * The members help each other: energy, the bank, wishes and guard fleets.
 */
export default {
    data() {
        return {
            aid: null,
            defense: null,
            station: null,
            noticeText: null,
            gift: { username: '', energy: '' },
            wish: { energy: '', text: '' },
            depositEnergy: '',
            payoutTarget: '',
            payoutEnergy: '',
            circular: ''
        };
    },

    created() {
        this.helpTimer = setInterval(this.tick, 1000);
    },

    beforeDestroy() {
        clearInterval(this.helpTimer);
    },

    computed: {
        receivers() {
            return _.reject(this.aid.members, 'is_own');
        },

        maxGift() {
            const member = _.find(this.aid.members, { username: this.gift.username });

            return Math.max(0, Math.min(this.aid.energy, member ? member.left : this.aid.energy));
        },

        hasWish() {
            return _.some(this.aid.wishes, 'is_own');
        },

        hangar() {
            return _.find(this.station.planets, { id: this.station.planetId }) || { units: [] };
        },

        stationUnits() {
            return _.filter(this.hangar.units, ({ id }) => this.station.quantity[id] > 0);
        },

        // The slowest ship decides.
        stationSeconds() {
            return _.max(_.map(this.stationUnits, 'seconds'));
        },

        canStation() {
            return this.stationUnits.length > 0
                && _.every(this.stationUnits, unit => (
                    this.station.quantity[unit.id] <= unit.quantity
                ));
        }
    },

    methods: {
        fetchAid() {
            return axios.get(this.urls.aid).then(({ data }) => { this.aid = data; });
        },

        fetchDefense() {
            return axios.get(this.urls.defense).then(({ data }) => { this.defense = data; });
        },

        // The answer has the time of the server, the page only counts down.
        tick() {
            if (!this.isEnabled || !this.alliance) {
                return;
            }

            const count = item => {
                item.remaining = Math.max(0, item.remaining - 1);
            };

            if (this.isSelectedTab('aid') && this.aid) {
                count(this.aid.alert);
                this.aid.wait = Math.max(0, this.aid.wait - 1);
            } else if (this.isSelectedTab('defense') && this.defense) {
                _.forEach(this.defense.threats, count);
                _.forEach(this.defense.own_fleets, count);
                _.forEach(_.flatMap(_.flatMap(this.defense.members, 'planets'), 'fleets'), count);
            }
        },

        // Every answer is the new state of the page.
        help(method, path, data, success) {
            return this.send(method, `${this.urls.aid}/${path}`, data).then(response => {
                this.aid = response.data;
                this.success = success || '';

                return true;
            }).catch(() => false);
        },

        guard(method, path, data, success) {
            return this.send(method, `${this.urls.defense}/${path}`, data).then(response => {
                this.defense = response.data;
                this.success = success || '';

                return true;
            }).catch(() => false);
        },

        sendEnergy() {
            this.help('post', 'energy', this.gift, this.translations.aidSent).then(isSent => {
                if (isSent) {
                    this.gift = { username: '', energy: '' };
                }
            });
        },

        answerWish({ username, energy, received }) {
            this.gift = { username, energy: '' };
            this.gift.energy = Math.min(this.maxGift, energy - received);
            this.$nextTick(() => this.$el.querySelector('.alliance-cards').scrollIntoView({ block: 'center' }));
        },

        deposit() {
            this.help('post', 'bank', { energy: this.depositEnergy }).then(isSent => {
                this.depositEnergy = isSent ? '' : this.depositEnergy;
            });
        },

        payout() {
            const [kind, ...rest] = this.payoutTarget.split(':');
            const target = kind === 'works' ? { type: rest[0] } : { username: rest.join(':') };

            this.help('post', 'payout', { energy: this.payoutEnergy, ...target }).then(isSent => {
                this.payoutEnergy = isSent ? '' : this.payoutEnergy;
            });
        },

        makeWish() {
            this.help('post', 'wish', this.wish).then(isSent => {
                if (isSent) {
                    this.wish = { energy: '', text: '' };
                }
            });
        },

        saveNotice() {
            this.help('put', 'notice', { text: this.noticeText }).then(isSent => {
                this.noticeText = isSent ? null : this.noticeText;
            });
        },

        sendCircular() {
            this.help('post', 'circular', { text: this.circular }, this.translations.circularSent)
                .then(isSent => {
                    this.circular = isSent ? '' : this.circular;
                });
        },

        startStation({ id, name }, username) {
            this.reset();

            axios.get(`${this.urls.defense}/${id}`).then(({ data: { planets } }) => {
                this.station = {
                    id,
                    name,
                    username,
                    planets,
                    planetId: _.get(planets, '0.id'),
                    quantity: {},
                    commanderId: undefined
                };
                this.$el.scrollTop = 0;
            }).catch(() => { this.failure = this.translations.failed; });
        },

        selectHangar(id) {
            this.station.planetId = id;
            this.station.quantity = {};
        },

        fastest(planet) {
            return _.min(_.map(planet.units, 'seconds'));
        },

        sendStation() {
            const {
                id, planetId, quantity, commanderId
            } = this.station;

            this.guard('post', id, {
                planet_id: planetId, quantity: _.pickBy(quantity), commander_id: commanderId
            }, this.translations.stationSent)
                .then(isSent => {
                    if (isSent) {
                        CommanderStore.sent(commanderId);
                    }

                    this.station = isSent ? null : this.station;
                });
        },

        recall({ id }) {
            this.guard('delete', id);
        },

        callHelp({ id }) {
            this.guard('post', `${id}/call`, {}, this.translations.called);
        },

        giveShield({ id }) {
            this.confirm(
                this.translations.shield,
                () => this.guard('post', `${id}/shield`, {}, this.translations.shieldSent)
            );
        },

        logoChanged() {
            this.fetchData();
            EventBus.$emit('alliance-changed');
        }
    }
};
