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
            data: {
                pirates: [],
                boss: null,
                invasion: null,
                alliance: null
            }
        };
    },

    created() {
        EventBus.$on('enemy-click', this.open);
        EventBus.$on('user-updated', this.refresh);
        EventBus.$on('planet-updated', this.refresh);
    },

    computed: {
        enemies() {
            if (this.isSelectedTab('swarm')) {
                return _.get(this.data.invasion, 'nests', []);
            }

            if (this.isSelectedTab('pirates')) {
                return this.data.pirates;
            }

            return this.data.boss ? [this.data.boss] : [];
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

                EventBus.$emit('enemy-seen');
            });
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
