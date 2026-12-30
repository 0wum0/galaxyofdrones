import { EventBus } from '../event-bus';
import Modal from './Modal';

const RETRY = 4000;

/**
 * Tells once in short words what is new. The explanations are in the mailbox.
 */
export default Modal.extend({
    props: ['url'],

    data() {
        return {
            data: undefined,
            loadedId: undefined,
            isLoading: false
        };
    },

    created() {
        EventBus.$on('sync', ({ announcement: id }) => {
            if (id && id !== this.loadedId) {
                this.loadedId = id;
                this.fetchData(id, this.show);
            }
        });
        EventBus.$on('updates-click', this.open);
    },

    mounted() {
        this.$modal.on('hidden.bs.modal', () => {
            if (this.data) {
                axios.put(`${this.url}/${this.data.id}`).catch(() => {});
            }
        });

        // The administrator looks at a draft.
        const id = parseInt(new URLSearchParams(window.location.search).get('neuigkeit'), 10);

        if (id) {
            this.fetchData(id, this.show);
        }
    },

    methods: {
        open() {
            this.fetchData('', () => this.$modal.modal());
        },

        fetchData(id, callback) {
            axios.get(id ? `${this.url}/${id}` : this.url).then(({ data }) => {
                this.data = data.announcement;

                if (this.data) {
                    this.$nextTick(callback);
                }
            }).catch(() => { this.loadedId = undefined; });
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
         * Open the message with all explanations.
         */
        read() {
            if (this.isLoading) {
                return;
            }

            this.isLoading = true;

            axios.post(`${this.url}/${this.data.id}/message`).then(({ data }) => {
                this.openAfterHidden(() => EventBus.$emit('mailbox-click', 'system', data));
            }).catch(() => {}).then(() => { this.isLoading = false; });
        }
    }
});
