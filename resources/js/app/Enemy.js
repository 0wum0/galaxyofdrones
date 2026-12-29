import { EventBus } from '../event-bus';
import Modal from './Modal';
import HasTab from './HasTab';

export default Modal.extend({
    props: [
        'url',
        'summonUrl',
        'attackType'
    ],

    mixins: [
        HasTab
    ],

    data() {
        return {
            selectedTab: 'pirates',
            isLoaded: false,
            isSubmitted: false,
            failure: '',
            level: 1,
            seconds: 0,
            timer: undefined,
            data: {
                pirates: [],
                boss: null,
                invasion: null,
                titan: null,
                alliance: null
            }
        };
    },

    created() {
        EventBus.$on('enemy-click', this.open);
        EventBus.$on('user-updated', this.refresh);
        EventBus.$on('planet-updated', this.refresh);
        this.timer = setInterval(this.tick, 1000);
    },

    beforeDestroy() {
        clearInterval(this.timer);
    },

    computed: {
        enemies() {
            if (this.isSelectedTab('swarm')) {
                return _.get(this.data.invasion, 'nests', []);
            }

            if (this.isSelectedTab('titan')) {
                return _.compact([_.get(this.data.titan, 'rift')]);
            }

            if (this.isSelectedTab('pirates')) {
                return this.data.pirates;
            }

            return this.data.boss ? [this.data.boss] : [];
        },

        countdown() {
            if (!this.data.titan || this.data.titan.seconds === null) {
                return null;
            }

            const seconds = Math.max(0, this.seconds);
            const digits = value => _.padStart(Math.floor(value), 2, '0');

            return {
                days: Math.floor(seconds / 86400),
                hours: digits((seconds % 86400) / 3600),
                minutes: digits((seconds % 3600) / 60),
                seconds: digits(seconds % 60)
            };
        }
    },

    methods: {
        open(tab) {
            this.failure = '';
            this.isLoaded = false;

            if (tab) {
                this.selectTab(tab);
            }

            this.fetchData().then(() => {
                this.level = _.get(_.last(_.get(this.data.alliance, 'levels')), 'level', 1);
            });

            this.$nextTick(() => this.$modal.modal());
        },

        refresh() {
            if (this.isEnabled) {
                this.fetchData();
            }
        },

        fetchData() {
            return axios.get(this.url).then(response => {
                this.data = response.data;
                this.isLoaded = true;
                this.loadedAt = Date.now();
                this.seconds = _.get(this.data.titan, 'seconds') || 0;

                EventBus.$emit('enemy-seen');
            });
        },

        /**
         * Count down, and follow the fight of the others.
         */
        tick() {
            if (!this.isEnabled || !this.countdown || !this.isSelectedTab('titan')) {
                return;
            }

            const age = Math.floor((Date.now() - this.loadedAt) / 1000);

            this.seconds = Math.max(0, this.data.titan.seconds - age);

            const isSoon = this.data.titan.is_running || this.data.titan.seconds < 600;

            if (isSoon && !document.hidden && age && age % 10 === 0) {
                this.fetchData();
            }
        },

        summon() {
            if (this.isSubmitted) {
                return;
            }

            this.failure = '';
            this.isSubmitted = true;

            axios.post(this.summonUrl, { level: this.level })
                .catch(error => {
                    this.failure = _.first(_.get(error, 'response.data.errors.level')) || true;
                })
                .finally(() => {
                    this.isSubmitted = false;
                    this.fetchData();
                });
        },

        attack(enemy) {
            this.openAfterHidden(() => EventBus.$emit(
                'move-click', this.attackType, _.assignIn({}, enemy.planet, { name: enemy.name, enemy })
            ));
        },

        show(enemy) {
            this.openAfterHidden(() => {
                if (this.$route.name === 'starmap') {
                    EventBus.$emit('starmap-move', enemy.planet.x, enemy.planet.y);
                } else {
                    this.$router.push({
                        name: 'starmap',
                        params: { x: enemy.planet.x, y: enemy.planet.y }
                    });
                }
            });
        },

        openAlliance() {
            this.openAfterHidden(() => EventBus.$emit('alliance-click'));
        }
    }
});
