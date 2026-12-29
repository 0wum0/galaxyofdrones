import { EventBus } from '../event-bus';
import HasTab from './HasTab';
import Modal from './Modal';

export default Modal.extend({
    props: ['url'],

    mixins: [HasTab],

    data() {
        return {
            selectedTab: 'units',
            data: undefined,
            // The chosen entry of each tab.
            ids: {}
        };
    },

    created() {
        EventBus.$on('lexicon-click', this.open);
    },

    computed: {
        type() {
            return this.selectedTab.slice(0, -1);
        },

        items() {
            return _.get(this.data, this.selectedTab, []);
        },

        item() {
            return _.find(this.items, { id: this.ids[this.selectedTab] }) || _.first(this.items);
        }
    },

    methods: {
        open() {
            axios.get(this.url).then(({ data }) => {
                this.data = data;
                this.$modal.modal();
            });
        },

        openFaq() {
            this.openAfterHidden(() => EventBus.$emit('faq-click'));
        },

        show(id) {
            this.$set(this.ids, this.selectedTab, id);

            this.$nextTick(() => {
                this.$refs.detail.scrollIntoView({ block: 'nearest' });
            });
        }
    }
});
