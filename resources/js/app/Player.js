import { EventBus } from '../event-bus';

export default {
    props: ['url'],

    data() {
        return {
            isLoading: false,
            forumCount: 0,
            login: undefined,
            energy: 0,
            energyInterval: undefined,
            data: {
                id: undefined,
                sync_version: undefined,
                username: '',
                production_rate: 0,
                experience: 0,
                level: 1,
                level_experience: 0,
                next_level_experience: 0,
                notification_count: 0,
                solarion: 0
            }
        };
    },

    created() {
        this.fetchData();

        EventBus.$on('sync', this.sync);
        EventBus.$on('task-updated', ({ login }) => { this.login = login; });
    },

    computed: {
        hasUnread() {
            return this.data.notification_count > 0;
        },

        experienceLabel() {
            return `${this.data.experience} / ${this.data.next_level_experience}`;
        },

        experienceProgress() {
            return `${((this.data.experience - this.data.level_experience) / (this.data.next_level_experience - this.data.level_experience)) * 100}%`;
        },

        energyValue() {
            return Math.round(this.energy);
        }
    },

    watch: {
        energy() {
            EventBus.$emit('energy-updated', this.energy);
        }
    },

    methods: {
        fetchData() {
            EventBus.$emit('user-update');

            this.isLoading = true;

            axios.get(this.url).then(response => {
                this.data = response.data;
                this.initEnergy();

                EventBus.$emit('user-updated', this.data);
            }).finally(() => { this.isLoading = false; });
        },

        initEnergy() {
            this.clearEnergy();
            this.energy = this.data.energy;

            if (this.data.production_rate) {
                this.energyInterval = setInterval(
                    () => { this.energy += this.data.production_rate / 3600; }, 1000
                );
            }
        },

        clearEnergy() {
            if (!this.energyInterval) {
                return;
            }

            this.energyInterval = clearInterval(this.energyInterval);
        },

        sync({ user, forum }) {
            this.forumCount = _.get(forum, 'unread', 0);

            if (!this.isLoading && user.version !== this.data.sync_version) {
                this.fetchData();
            }
        },

        openUser() {
            EventBus.$emit('profile-click', this.data.username);
        },

        openMailbox() {
            EventBus.$emit('mailbox-click');
        },

        openForum() {
            EventBus.$emit('forum-click');
        },

        openReward() {
            EventBus.$emit('daily-reward-click');
        },

        openShop() {
            EventBus.$emit('shop-click');
        },

        openSetting() {
            EventBus.$emit('setting-click');
        }
    }
};
