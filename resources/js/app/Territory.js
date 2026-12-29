import { EventBus } from '../event-bus';
import HasTab from './HasTab';
import Modal from './Modal';

/**
 * The territories of the alliances.
 */
export default Modal.extend({
    mixins: [HasTab],

    props: ['url'],

    data() {
        return {
            selectedTab: 'own',
            data: undefined,
            square: undefined,
            isFailed: false,
            isSubmitted: false
        };
    },

    created() {
        EventBus.$on('territory-click', this.open);
    },

    computed: {
        own() {
            return _.filter(this.data.territories, { alliance_id: this.data.alliance_id });
        },

        // The bars of the square are measured on the first place.
        best() {
            return Math.max(this.data.minimum, _.get(this.square, 'points.0.points', 0));
        }
    },

    methods: {
        open(position) {
            this.square = undefined;
            this.isFailed = false;
            this.$nextTick(() => this.$modal.modal());

            axios.get(this.url).then(({ data }) => {
                this.data = data;
                this.selectedTab = data.alliance_id ? 'own' : 'ranking';

                if (position && !_.isUndefined(position.x)) {
                    this.show(position);
                } else if (data.home) {
                    this.show(data.home);
                }
            }).catch(() => { this.isFailed = true; });
        },

        show({ x, y }) {
            axios.get(`${this.url}/${x}/${y}`).then(({ data }) => {
                this.square = data;
            }).catch(() => { this.isFailed = true; });
        },

        alliance(id) {
            return _.get(this.data.alliances, id, {});
        },

        moveTo() {
            const [x, y] = this.square.center;

            this.close();

            if (this.$route.name === 'starmap') {
                EventBus.$emit('starmap-move', x, y);
            } else {
                this.$router.push({ name: 'starmap', params: { x, y } });
            }
        },

        choose(color) {
            this.isSubmitted = true;

            axios.put(this.url, { color }).then(({ data }) => {
                this.data = data;
                EventBus.$emit('territories-changed');
            }).catch(() => {
                this.isFailed = true;
            }).finally(() => { this.isSubmitted = false; });
        }
    }
});
