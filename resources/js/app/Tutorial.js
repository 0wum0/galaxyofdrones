import { EventBus } from '../event-bus';

export default {
    data() {
        return {
            data: {
                tutorial: [],
                is_tutorial_hidden: false
            }
        };
    },

    created() {
        EventBus.$on('task-updated', data => { this.data = data; });
    },

    computed: {
        step() {
            return this.data.is_tutorial_hidden
                ? undefined
                : _.find(this.data.tutorial, step => !step.is_claimed);
        },

        /**
         * The story goes on where the introduction ends.
         */
        campaign() {
            const { campaign } = this.data;

            return this.step || !campaign || campaign.is_finished ? undefined : campaign;
        },

        campaignProgress() {
            return `${(this.campaign.count / this.campaign.target) * 100}%`;
        },

        progress() {
            return `${(this.step.count / this.step.target) * 100}%`;
        }
    },

    methods: {
        open() {
            EventBus.$emit('task-click', 'tutorial');
        },

        openCampaign() {
            EventBus.$emit('campaign-click');
        },

        claim() {
            EventBus.$emit('task-claim');
        }
    }
};
