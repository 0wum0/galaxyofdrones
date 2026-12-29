import { EventBus } from '../event-bus';
import Modal from './Modal';

/**
 * Another look for the drones, the planets and the card of the player.
 */
export default Modal.extend({
    props: ['url', 'translations'],

    data() {
        return {
            state: undefined,
            slot: 'drone',
            selected: undefined,
            error: '',
            isFailed: false,
            isSubmitted: false
        };
    },

    created() {
        EventBus.$on('skins-click', this.show);
        EventBus.$on('user-updated', () => this.isEnabled && this.fetchData());
    },

    computed: {
        skins() {
            return _.get(this.state, ['slots', this.slot], []);
        },

        // Without a choice the player sees what is worn now.
        current() {
            return _.find(this.skins, { type: this.selected }) || _.find(this.skins, 'is_active');
        },

        active() {
            return _.find(this.skins, 'is_active');
        },

        shown() {
            return this.selected === null ? undefined : this.current;
        }
    },

    methods: {
        show(slot) {
            this.slot = typeof slot === 'string' ? slot : this.slot;
            this.selected = undefined;
            this.error = '';
            this.$modal.modal();
            this.fetchData();
        },

        fetchData() {
            return axios.get(this.url).then(({ data }) => {
                this.state = data;
                this.isFailed = false;
            }).catch(() => { this.isFailed = true; });
        },

        selectSlot(slot) {
            this.slot = slot;
            this.select(undefined);
        },

        // Nothing means the normal look.
        select(type) {
            this.selected = type;
            this.error = '';
        },

        submit(method, path, data) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.error = '';

            axios({ method, url: `${this.url}/${path}`, data }).then(response => {
                this.state = response.data;
                this.selected = undefined;
                // The map shows the new look at once.
                EventBus.$emit('skins-changed');
            }).catch(({ response }) => {
                this.error = this.translations.failed;

                // The price was changed in the meantime.
                if (_.get(response, 'status') === 409) {
                    this.fetchData();
                }
            }).finally(() => { this.isSubmitted = false; });
        },

        wear() {
            this.submit('put', this.shown ? `${this.slot}/${this.shown.type}` : this.slot);
        },

        buy({ type, name, price }) {
            Swal.fire({
                title: this.translations.confirm.replace('__name__', name).replace('__count__', price),
                showCancelButton: true,
                confirmButtonText: this.translations.yes,
                cancelButtonText: this.translations.cancel
            }).then(({ isConfirmed }) => {
                if (isConfirmed) {
                    this.submit('post', `${this.slot}/${type}`, { price });
                }
            });
        },

        openPass() {
            this.openAfterHidden(() => EventBus.$emit('pass-click'));
        },

        openShop() {
            this.openAfterHidden(() => EventBus.$emit('shop-click'));
        }
    }
});
