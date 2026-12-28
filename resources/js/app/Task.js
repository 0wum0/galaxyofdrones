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
        EventBus.$on('user-updated', this.fetchData);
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
            axios.get(this.url, { isSilent: true }).then(this.update);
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

            axios[method](url, parameters)
                .then(this.update)
                .catch(() => {
                    this.isFailed = true;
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

        toggleTutorial() {
            this.submit('put', this.tutorialUrl, {
                is_hidden: !this.data.is_tutorial_hidden
            });
        },

        progress(item) {
            return `${(item.count / item.target) * 100}%`;
        },

        show(step) {
            this.openAfterHidden(() => {
                if (step.place === 'mothership') {
                    EventBus.$emit('mothership-click', 'cargo');
                } else if (step.place === 'alliance') {
                    EventBus.$emit('alliance-click');
                } else if (this.$route.name !== step.place) {
                    this.$router.push({ name: step.place });
                }
            });
        }
    }
});
