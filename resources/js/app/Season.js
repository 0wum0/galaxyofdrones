import { EventBus } from '../event-bus';
import HasTab from './HasTab';
import Modal from './Modal';

export default Modal.extend({
    props: [
        'url',
        'joinUrl',
        'leaveUrl',
        'homeUrl',
        'failed'
    ],

    mixins: [
        HasTab
    ],

    data() {
        return {
            selectedTab: 'overview',
            data: undefined,
            isSubmitted: false,
            error: ''
        };
    },

    created() {
        EventBus.$on('season-click', this.open);
        EventBus.$on('season-leave', this.leave);
        EventBus.$on('user-updated', () => this.isEnabled && this.fetchData());
    },

    methods: {
        open() {
            this.error = '';
            this.selectTab('overview');
            this.fetchData().then(() => this.$modal.modal());
        },

        fetchData() {
            return axios.get(this.url).then(({ data }) => { this.data = data; });
        },

        join() {
            this.change(this.joinUrl);
        },

        leave() {
            this.change(this.leaveUrl);
        },

        change(url) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.error = '';

            // The other galaxy is a new page.
            axios.post(url)
                .then(() => window.location.assign(this.homeUrl))
                .catch(error => {
                    this.error = _.get(error.response, 'data.errors.season.0', this.failed);
                    this.isSubmitted = false;
                    this.fetchData();
                });
        },

        show(planet) {
            this.openAfterHidden(() => {
                if (this.$route.name === 'starmap') {
                    EventBus.$emit('starmap-move', planet.x, planet.y);
                } else {
                    this.$router.push({ name: 'starmap', params: { x: planet.x, y: planet.y } });
                }
            });
        }
    }
});
