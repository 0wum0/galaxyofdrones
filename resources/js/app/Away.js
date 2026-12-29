import { EventBus } from '../event-bus';
import Modal from './Modal';

const RETRY = 4000;

/**
 * Shows what has happened while the player was away.
 */
export default Modal.extend({
    props: ['url', 'returnUrl'],

    data() {
        return {
            data: undefined,
            isDone: false,
            isThanked: false
        };
    },

    created() {
        EventBus.$on('sync', ({ is_away: isAway }) => {
            if (!isAway) {
                this.isDone = false;
            } else if (!this.isDone) {
                this.isDone = true;
                this.fetchData();
            }
        });
    },

    mounted() {
        this.$modal.on('hidden.bs.modal', () => axios.delete(this.url));
    },

    methods: {
        fetchData() {
            axios.get(this.url).then(({ data }) => {
                this.data = data.away;

                if (this.data) {
                    this.$nextTick(this.show);
                }
            });
        },

        /**
         * Nobody should be disturbed by it.
         */
        show() {
            if (document.hidden || document.body.classList.contains('modal-open')
                || document.querySelector('.celebration, .swal2-container')) {
                setTimeout(this.show, RETRY);

                return;
            }

            this.$modal.modal();
        },

        /**
         * May the game write an email after some days?
         */
        answer(isAccepted) {
            axios.put(this.returnUrl, { is_accepted: isAccepted }).then(() => {
                this.data.can_ask = false;
                this.isThanked = isAccepted;
            }).catch(() => {});
        },

        duration(seconds) {
            return moment.duration(seconds, 'seconds').humanize();
        },

        openMailbox(category) {
            this.openAfterHidden(() => EventBus.$emit('mailbox-click', category));
        }
    }
});
