import { EventBus } from '../event-bus';
import HasTab from './HasTab';
import Modal from './Modal';
import ShowsPlanet from './ShowsPlanet';

/**
 * The most beautiful planets of the week.
 */
export default Modal.extend({
    mixins: [
        HasTab,
        ShowsPlanet
    ],

    props: ['url'],

    data() {
        return {
            selectedTab: 'now',
            isFailed: false,
            data: undefined
        };
    },

    created() {
        EventBus.$on('beauty-click', this.open);
    },

    methods: {
        open() {
            this.selectedTab = 'now';
            this.$nextTick(() => this.$modal.modal());
            this.fetchData();
        },

        fetchData() {
            axios.get(this.url)
                .then(({ data }) => {
                    this.data = data;
                    this.isFailed = false;
                })
                .catch(() => { this.isFailed = true; });
        },

        openUser(username) {
            this.openAfterHidden(() => EventBus.$emit('profile-click', username));
        }
    }
});
