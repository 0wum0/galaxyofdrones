import PerfectScrollbar from 'perfect-scrollbar';
import { EventBus } from '../event-bus';
import Routing from './Routing';

const pinKey = () => `menu-pins${window.STORAGE_SUFFIX || ''}`;

export default {
    props: [
        'planetUrl',
        'planetNameUrl',
        'userCurrentUrl',
        'groups',
        'startLocked',
        'defaultPins',
        'maxPins'
    ],

    mixins: [
        Routing
    ],

    data() {
        return {
            perfectScrollbar: undefined,
            isActive: false,
            isPinFull: false,
            openKey: undefined,
            locked: this.startLocked,
            wasOpen: {},
            pins: [],
            isEditActive: false,
            isSubscribed: false,
            allianceCount: 0,
            enemyIds: [],
            seenEnemyId: 0,
            referralCount: 0,
            hasCampaign: false,
            taskCount: 0,
            passCount: 0,
            newsCount: 0,
            supportCount: 0,
            teamCount: 0,
            friendRequestCount: 0,
            friendOnlineCount: 0,
            friendGiftCount: 0,
            fleetCount: 0,
            threatCount: 0,
            trainings: [],
            selected: undefined,
            name: '',
            usedCapacity: 0,
            resource: 0,
            resourceInterval: undefined,
            data: {
                id: undefined,
                sync_version: undefined,
                resource_id: undefined,
                user_id: undefined,
                capacity: 0,
                supply: 0,
                solarion: 0,
                mining_rate: 0,
                used_capacity: 0,
                used_supply: 0,
                used_training_supply: 0,
                display_name: '',
                planets: [],
                resources: [],
                units: []
            }
        };
    },

    created() {
        this.fetchData();
        this.loadSeenEnemy();
        this.loadPins();

        EventBus.$on('guide-menu', this.openByGuide);
        EventBus.$on('modal-show', this.closeGroup);
        EventBus.$on('sync', this.sync);
        EventBus.$on('sync', ({ forum, fleets }) => {
            this.friendGiftCount = _.get(forum, 'friends.gifts', 0);
            this.fleetCount = _.get(fleets, 'own', 0);
            this.threatCount = _.get(fleets, 'threats', 0);
            this.supportCount = _.get(forum, 'support', 0);
            this.teamCount = _.get(forum, 'team', 0);
            this.friendRequestCount = _.get(forum, 'friends.requests', 0);
            this.friendOnlineCount = _.get(forum, 'friends.online', 0);
        });
        EventBus.$on('prev-planet', this.prevPlanet);
        EventBus.$on('next-planet', this.nextPlanet);
        EventBus.$on('planet-refresh', this.fetchData);
        EventBus.$on('progress-updated', ({ trainings }) => { this.trainings = trainings; });
        EventBus.$on('user-updated', user => {
            this.allianceCount = user.alliance_notification_count;
            this.referralCount = user.referral_count;
            this.enemyIds = user.enemy_ids;
        });
        EventBus.$on('enemy-seen', this.seeEnemies);
        EventBus.$on('alliance-read', count => { this.allianceCount = count; });
        EventBus.$on('task-updated', ({
            claimable_count: count, campaign, pass, menu
        }) => {
            this.locked = _.get(menu, 'locked', []);
            this.passCount = pass ? pass.claimable_count : 0;
            this.taskCount = count;
            this.hasCampaign = !!campaign && (campaign.is_claimable || !campaign.is_started);
        });
        EventBus.$on('news-unread', count => { this.newsCount = count; });
        EventBus.$on('change-planet', planet => { this.selected = planet; });
    },

    mounted() {
        this.initPerfectScrollbar();
        document.addEventListener('keydown', this.closeByKey);
    },

    beforeDestroy() {
        document.removeEventListener('keydown', this.closeByKey);
    },

    watch: {
        $route() {
            this.fetchData();
        },

        selected() {
            this.changePlanet();
        },

        resource() {
            EventBus.$emit('resource-updated', this.resource);
        }
    },

    computed: {
        enemyCount() {
            return _.filter(this.enemyIds, id => id > this.seenEnemyId).length;
        },

        /**
         * New players see more and more of them.
         */
        visibleGroups() {
            return _.filter(_.map(this.groups, group => ({
                ...group,
                items: _.reject(group.items, ({ key }) => this.isLocked(key))
            })), ({ items }) => items.length);
        },

        items() {
            return _.flatMap(this.visibleGroups, ({ key, items }) => _.map(items, item => ({
                ...item,
                group: key
            })));
        },

        /**
         * The pinned windows which exist in this galaxy.
         */
        pinnedItems() {
            return _.filter(_.map(this.pins, key => _.find(this.items, { key })));
        },

        badges() {
            const news = {
                alliance: this.allianceCount,
                campaign: this.hasCampaign ? 1 : 0,
                enemy: this.enemyCount,
                fleets: this.threatCount,
                friends: this.friendRequestCount || this.friendGiftCount,
                news: this.newsCount,
                pass: this.passCount,
                referral: this.referralCount,
                support: this.supportCount + this.teamCount,
                task: this.taskCount
            };
            const online = {
                fleets: this.fleetCount,
                friends: this.friendOnlineCount
            };

            return _.mapValues(_.keyBy(this.items, 'key'), ({ key }) => {
                if (news[key]) {
                    return { count: Number(news[key]), isOnline: false };
                }

                return online[key] ? { count: Number(online[key]), isOnline: true } : undefined;
            });
        },

        isResourceFull() {
            return this.data.capacity === this.usedCapacity;
        },

        isUnitFull() {
            return this.data.supply === this.data.used_supply;
        },

        selectedIndex() {
            return _.findIndex(this.data.planets, {
                id: this.selected
            });
        },

        resourceLabel() {
            return `${Math.round(this.usedCapacity)} / ${this.data.capacity}`;
        },

        resourceProgress() {
            return `${Math.min(100, (this.usedCapacity / this.data.capacity) * 100)}%`;
        },

        unitLabel() {
            return `${this.data.used_supply + this.data.used_training_supply} / ${this.data.supply}`;
        },

        unitProgress() {
            return `${(this.data.used_supply / this.data.supply) * 100}%`;
        },

        unitTrainingProgress() {
            return `${(this.data.used_training_supply / this.data.supply) * 100}%`;
        }
    },

    methods: {
        fetchData() {
            EventBus.$emit('planet-update');

            this.unsubscribe();

            axios.get(this.planetUrl).then(response => {
                this.data = response.data;
                this.selected = this.data.id;

                this.initName();
                this.initResource();

                EventBus.$emit('planet-updated', this.data);
            }).finally(() => this.subscribe());
        },

        renamePlanet() {
            if (this.name === this.data.display_name) {
                this.isEditActive = false;
            } else if (!this.name && this.data.name === this.data.display_name) {
                this.initName();
            } else {
                axios.put(this.planetNameUrl, {
                    name: this.name
                });
            }
        },

        prevPlanet() {
            let index = this.selectedIndex - 1;

            if (index < 0) {
                index = this.data.planets.length - 1;
            }

            this.changePlanetByIndex(index);
        },

        nextPlanet() {
            let index = this.selectedIndex + 1;

            if (index === this.data.planets.length) {
                index = 0;
            }

            this.changePlanetByIndex(index);
        },

        changePlanet() {
            if (this.selected === this.data.id) {
                return;
            }

            axios.put(
                this.userCurrentUrl.replace('__planet__', this.selected)
            );
        },

        changePlanetByIndex(index) {
            if (_.isUndefined(this.data.planets[index])) {
                return;
            }

            this.selected = _.get(
                this.data.planets[index], 'id'
            );
        },

        initName() {
            this.isEditActive = false;
            this.name = this.data.display_name;
        },

        initResource() {
            this.clearResource();
            this.usedCapacity = this.data.used_capacity;

            this.resource = _.get(_.find(this.data.resources, {
                id: this.data.resource_id
            }), 'quantity', 0);

            if (this.data.mining_rate && this.data.capacity !== this.usedCapacity) {
                this.resourceInterval = setInterval(() => {
                    const quantity = Math.min(
                        this.data.capacity - this.usedCapacity, this.data.mining_rate / 3600
                    );

                    this.resource += quantity;
                    this.usedCapacity += quantity;

                    if (this.data.capacity === this.usedCapacity) {
                        this.clearResource();
                    }
                }, 1000);
            }
        },

        clearResource() {
            if (!this.resourceInterval) {
                return;
            }

            this.resourceInterval = clearInterval(this.resourceInterval);
        },

        initPerfectScrollbar() {
            this.perfectScrollbar = new PerfectScrollbar(this.$refs.scrollbar);
        },

        updatePerfectScrollbar() {
            this.perfectScrollbar.update();
        },

        sync({ planet }) {
            if (!this.isSubscribed) {
                return;
            }

            if (planet.id !== this.data.id || planet.version !== this.data.sync_version) {
                this.fetchData();
            }
        },

        subscribe() {
            if (this.isSubscribed) {
                return;
            }

            EventBus.$on('user-update', this.fetchData);

            this.isSubscribed = true;
        },

        unsubscribe() {
            if (!this.isSubscribed) {
                return;
            }

            EventBus.$off('user-update', this.fetchData);

            this.isSubscribed = false;
        },

        toggle() {
            this.isActive = !this.isActive;

            if (this.isActive) {
                this.closeGroup();
                this.updatePerfectScrollbar();
            }
        },

        toggleGroup({ key }) {
            if (this.openKey === key) {
                this.closeGroup();
            } else {
                this.openGroup(key);
            }
        },

        isLocked(key) {
            return _.includes(this.locked, key);
        },

        unlockAll() {
            this.closeGroup();
            EventBus.$emit('menu-unlock');
        },

        openGroup(key) {
            this.isActive = false;
            this.isPinFull = false;
            this.openKey = key;
            this.$set(this.wasOpen, key, true);
        },

        closeGroup() {
            this.openKey = undefined;
        },

        closeByKey({ key }) {
            if (key === 'Escape') {
                this.closeGroup();
            }
        },

        /**
         * The introduction shows the items, so their group has to be open.
         */
        openByGuide(name) {
            const item = _.find(this.items, { key: name });
            const key = item && item.group;

            if (key === this.openKey) {
                return;
            }

            if (key) {
                this.openGroup(key);
            } else {
                this.closeGroup();
            }
        },

        /**
         * The number of news of the whole group, or who is online or flying.
         */
        groupBadge({ items }) {
            const badges = _.filter(_.map(items, ({ key }) => this.badges[key]));
            const news = _.reject(badges, 'isOnline');
            const count = _.sumBy(news.length ? news : badges, 'count');

            return count ? { count, isOnline: !news.length } : undefined;
        },

        openItem({ key, event }) {
            const values = {
                friends: this.friendRequestCount ? 'requests' : undefined,
                support: !this.supportCount && this.teamCount > 0
            };

            this.closeGroup();
            EventBus.$emit(event, values[key]);
        },

        isPinned({ key }) {
            return _.includes(this.pins, key);
        },

        togglePin(item) {
            const isPinned = this.isPinned(item);

            this.isPinFull = !isPinned && this.pinnedItems.length >= this.maxPins;

            if (this.isPinFull) {
                return;
            }

            // Items which do not exist here would take the place of the others.
            const pins = _.map(this.pinnedItems, 'key');

            this.pins = isPinned ? _.without(pins, item.key) : [...pins, item.key];

            try {
                window.localStorage.setItem(pinKey(), JSON.stringify(this.pins));
            } catch (e) {
                // The browser does not allow to store anything.
            }
        },

        loadPins() {
            this.pins = this.defaultPins;

            try {
                const pins = JSON.parse(window.localStorage.getItem(pinKey()));

                if (_.isArray(pins)) {
                    this.pins = _.take(_.uniq(pins), this.maxPins);
                }
            } catch (e) {
                // The browser does not allow to read anything.
            }
        },

        toggleEdit() {
            this.isEditActive = !this.isEditActive;

            if (this.isEditActive) {
                this.$nextTick(() => this.$refs.name.focus());
            }
        },

        resourceQuantity(resource) {
            if (resource.id === this.data.resource_id) {
                return this.resource;
            }

            return resource.quantity;
        },

        resourceValue(resource) {
            return Math.round(
                this.resourceQuantity(resource)
            );
        },

        isTraining(unit) {
            return _.some(this.trainings, { unit_id: unit.id });
        },

        openUnitProgress(unit) {
            EventBus.$emit('unit-progress-click', unit.id);
        },

        loadSeenEnemy() {
            try {
                this.seenEnemyId = Number(window.localStorage.getItem(`seen-enemy${window.STORAGE_SUFFIX || ''}`)) || 0;
            } catch (e) {
                // The browser does not allow to store anything.
            }
        },

        seeEnemies() {
            this.seenEnemyId = Math.max(this.seenEnemyId, _.max(this.enemyIds) || 0);

            try {
                window.localStorage.setItem(`seen-enemy${window.STORAGE_SUFFIX || ''}`, this.seenEnemyId);
            } catch (e) {
                // The browser does not allow to store anything.
            }
        }
    }
};
