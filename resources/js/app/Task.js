import { EventBus } from '../event-bus';
import Modal from './Modal';
import HasTab from './HasTab';

export default Modal.extend({
    props: [
        'url',
        'tutorialUrl',
        'loginUrl',
        'dailyUrl',
        'achievementUrl',
        'titleUrl'
    ],

    mixins: [
        HasTab
    ],

    data() {
        return {
            selectedTab: 'daily',
            isSubmitted: false,
            isFailed: false,
            data: {
                tutorial: [],
                is_tutorial_hidden: false,
                login: undefined,
                daily: [],
                achievements: [],
                events: [],
                title: undefined,
                daily_bonus: {},
                claimable_count: 0
            }
        };
    },

    created() {
        EventBus.$on('task-click', this.open);
        EventBus.$on('task-claim', this.claimTutorial);
        EventBus.$on('task-show', this.visit);
        // Only one request for many changes in a row.
        EventBus.$on('user-updated', _.debounce(
            () => this.fetchData(), 1000, { leading: true, maxWait: 3000 }
        ));
        EventBus.$on('task-refresh', this.fetchData);
        EventBus.$on('daily-reward-claim', this.claimLogin);
    },

    computed: {
        currentStep() {
            return _.find(this.data.tutorial, step => !step.is_claimed);
        }
    },

    methods: {
        open(tab) {
            this.isFailed = false;

            if (tab) {
                this.selectTab(tab);
            }

            this.$nextTick(() => this.$modal.modal());
        },

        fetchData() {
            // The answer of the running request is newer.
            if (this.isSubmitted && !this.isFailed) {
                return;
            }

            this.load(axios.get(this.url, { isSilent: true }));
        },

        /**
         * An old answer can come later than a new one and must not win.
         */
        load(request) {
            this.requestCount = (this.requestCount || 0) + 1;

            const number = this.requestCount;

            return request.then(response => {
                if (number > (this.lastRequest || 0)) {
                    this.lastRequest = number;
                    this.update(response);
                }
            });
        },

        update({ data }) {
            this.data = data;
            this.isFailed = false;

            EventBus.$emit('task-updated', data);
        },

        submit(method, url, parameters) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.isFailed = false;

            this.load(axios[method](url, parameters))
                .catch(() => {
                    this.isFailed = true;
                    EventBus.$emit('task-failed');
                    this.fetchData();
                })
                .finally(() => { this.isSubmitted = false; });
        },

        claimTutorial() {
            this.submit('post', this.tutorialUrl);
        },

        claimLogin() {
            this.submit('post', this.loginUrl);
        },

        claimDaily(task) {
            this.submit('post', this.dailyUrl.replace('__task__', task.id));
        },

        claimAchievement(item) {
            this.submit('post', this.achievementUrl.replace('__type__', item.type));
        },

        chooseTitle(title) {
            this.submit('put', this.titleUrl, {
                title: this.data.title === title.key ? null : title.key
            });
        },

        openReward() {
            this.openAfterHidden(() => EventBus.$emit('daily-reward-click'));
        },

        progress(item) {
            return `${(item.count / item.target) * 100}%`;
        },

        show(step) {
            this.openAfterHidden(() => this.visit(step));
        },

        visit(step) {
            if (step.place === 'mothership') {
                EventBus.$emit('mothership-click', 'cargo');
            } else if (step.place === 'alliance') {
                EventBus.$emit('alliance-click');
            } else if (this.$route.name !== step.place) {
                this.$router.push({ name: step.place });
            }
        }
    }
});
