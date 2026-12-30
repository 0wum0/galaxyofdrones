import { EventBus } from '../event-bus';
import Modal from './Modal';

const CHECK_INTERVAL = 1000;

/**
 * There are other windows after a finished step, too. This one waits until the
 * player has really played on for a moment.
 */
const PAUSE = 20 * 1000;

/**
 * Explains the windows which have just appeared in the menu of a new player.
 */
export default Modal.extend({
    props: ['seeUrl', 'openUrl', 'items'],

    data() {
        return {
            fresh: [],
            shown: [],
            calmSince: Date.now()
        };
    },

    created() {
        EventBus.$on('task-updated', this.update);
        EventBus.$on('modal-hidden', this.wait);
        EventBus.$on('menu-unlock', () => this.submit(this.openUrl));
        this.interval = setInterval(this.check, CHECK_INTERVAL);
    },

    mounted() {
        this.$modal.on('hidden.bs.modal', () => {
            this.submit(this.seeUrl, { keys: _.map(this.shown, 'key') });
            this.wait();
        });
    },

    beforeDestroy() {
        clearInterval(this.interval);
    },

    methods: {
        wait() {
            this.calmSince = Date.now();
        },

        update({ menu }) {
            this.fresh = _.get(menu, 'fresh', []);
            this.isCalm = _.get(menu, 'is_calm', false);
            document.body.classList.toggle('is-calm', this.isCalm);
        },

        check() {
            if (!this.isQuiet()) {
                this.wait();
            } else if (this.fresh.length && !this.isCalm && Date.now() - this.calmSince > PAUSE) {
                this.open();
            }
        },

        isQuiet() {
            return !document.hidden
                && !document.body.classList.contains('modal-open')
                && !document.querySelector('.celebration, .battle-view, .swal2-container, .menu-backdrop')
                && !/^(INPUT|TEXTAREA|SELECT)$/.test(_.get(document.activeElement, 'tagName'));
        },

        open() {
            const keys = this.fresh;

            // A window can be turned off in this galaxy.
            this.shown = _.filter(this.items, ({ key }) => _.includes(keys, key));
            this.fresh = [];

            if (this.shown.length) {
                this.$nextTick(() => this.$modal.modal());
            } else {
                this.submit(this.seeUrl, { keys });
            }
        },

        visit({ event }) {
            this.openAfterHidden(() => EventBus.$emit(event));
        },

        submit(url, parameters) {
            axios.post(url, parameters, { isSilent: true })
                .then(({ data }) => EventBus.$emit('task-updated', data))
                .catch(() => {});
        }
    }
});
