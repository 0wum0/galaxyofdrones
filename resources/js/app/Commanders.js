import { EventBus } from '../event-bus';
import CommanderStore from './CommanderStore';
import Modal from './Modal';
import Sound from './Sound';

/**
 * The collection of the commanders.
 */
export default Modal.extend({
    props: ['url', 'translations'],

    data() {
        return {
            type: undefined,
            error: '',
            isSubmitted: false
        };
    },

    created() {
        CommanderStore.url = this.url;
        EventBus.$on('commanders-click', this.open);
        EventBus.$on('user-updated', () => this.isEnabled && CommanderStore.load());
    },

    computed: {
        state() {
            return CommanderStore.state;
        },

        isFailed() {
            return CommanderStore.isFailed;
        },

        commanders() {
            return _.get(this.state, 'commanders', []);
        },

        selected() {
            return _.find(this.commanders, { type: this.type }) || this.commanders[0];
        },

        ownCount() {
            return CommanderStore.own.length;
        }
    },

    methods: {
        isFree: CommanderStore.isFree,

        open() {
            this.error = '';
            this.$modal.modal();
            CommanderStore.load().then(() => {
                this.type = this.type || _.get(CommanderStore.own, '0.type');
            });
        },

        select({ type }) {
            this.type = type;
            this.error = '';
        },

        speak({ voices }) {
            CommanderStore.speak(voices.hello);
        },

        submit(path) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.error = '';

            const { type, level } = this.selected;

            axios.post(`${this.url}/${path}`).then(({ data }) => {
                CommanderStore.state = data;

                const commander = _.find(data.commanders, { type });

                if (!Sound.settings.voice) {
                    return;
                }

                if (path === type) {
                    this.speak(commander);
                } else if (commander.level > level) {
                    CommanderStore.speak(commander.voices.up);
                }
            }).catch(error => {
                this.error = _.get(error, 'response.data.errors.commander.0', this.translations.failed);
            }).finally(() => { this.isSubmitted = false; });
        },

        recruit({ type }) {
            this.submit(type);
        },

        train({ type }) {
            this.submit(`${type}/train`);
        },

        showFleet({ fleet }) {
            this.openAfterHidden(() => EventBus.$emit('fleet-click', fleet.id));
        }
    }
});
