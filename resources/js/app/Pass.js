import { EventBus } from '../event-bus';
import Modal from './Modal';
import Sound from './Sound';

/**
 * The galaxy pass with its free and its golden row.
 */
export default Modal.extend({
    props: ['url', 'translations'],

    data() {
        return {
            data: undefined,
            selected: undefined,
            error: '',
            isFailed: false,
            isSubmitted: false
        };
    },

    created() {
        EventBus.$on('pass-click', this.open);
        EventBus.$on('user-updated', () => this.isEnabled && this.fetchData());
    },

    computed: {
        // Without a tap the player sees the best look of the pass.
        shown() {
            const last = { stage: this.data.stages.length, row: 'premium' };
            const { stage, row } = this.selected || last;

            return _.find(this.data.stages, { stage })[row];
        },

        // The way to the next stage.
        progress() {
            const { stage, stages, points } = this.data;
            const { stage_points: target } = this.data.pass;

            return stage >= stages.length ? 100 : ((points % target) / target) * 100;
        }
    },

    methods: {
        open() {
            this.selected = undefined;
            this.error = '';
            this.$nextTick(() => this.$modal.modal());
            this.fetchData().then(() => this.$nextTick(this.scroll));
        },

        // The current stage is in the middle.
        scroll() {
            const { track } = this.$refs;
            const element = track && track.querySelector('.is-next');

            if (element) {
                const space = track.clientWidth - element.clientWidth;

                track.scrollLeft = element.offsetLeft - space / 2;
            }
        },

        fetchData() {
            return axios.get(this.url).then(({ data }) => {
                this.data = data;
                this.isFailed = false;
            }).catch(() => { this.isFailed = true; });
        },

        select(stage, row) {
            this.selected = { stage, row };
        },

        isSelected(stage, row) {
            return !!this.selected && this.selected.stage === stage && this.selected.row === row;
        },

        submit(request) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.error = '';

            request().then(({ data }) => {
                this.data = data;
                Sound.fanfare();
            }).catch(({ response }) => {
                this.error = this.translations.failed;

                // The pass has changed in the meantime.
                if (_.get(response, 'status') !== 402) {
                    this.fetchData();
                }
            }).finally(() => { this.isSubmitted = false; });
        },

        claim() {
            this.submit(() => axios.post(`${this.url}/claim`));
        },

        buy() {
            const { price } = this.data.pass;

            Swal.fire({
                title: this.translations.confirm.replace('__count__', price),
                showCancelButton: true,
                confirmButtonText: this.translations.yes,
                cancelButtonText: this.translations.cancel
            }).then(({ isConfirmed }) => {
                if (isConfirmed) {
                    this.submit(() => axios.post(this.url, { price }));
                }
            });
        },

        openSkins() {
            this.openAfterHidden(() => EventBus.$emit('skins-click', this.shown && this.shown.slot));
        },

        openShop() {
            this.openAfterHidden(() => EventBus.$emit('shop-click'));
        },

        openTasks() {
            this.openAfterHidden(() => EventBus.$emit('task-click'));
        }
    }
});
