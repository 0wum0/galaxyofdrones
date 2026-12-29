import { EventBus } from '../event-bus';
import Modal from './Modal';
import Voice from './Voice';

/**
 * The help explains the whole game and can read every area aloud.
 */
export default Modal.extend({
    props: ['areas'],

    data() {
        return {
            key: undefined,
            search: '',
            // The number of the part which is read aloud, 0 is the introduction.
            speaking: undefined
        };
    },

    created() {
        EventBus.$on('faq-click', this.open);
    },

    mounted() {
        this.$modal.on('hide.bs.modal', this.silence);
    },

    computed: {
        area() {
            return _.find(this.areas, { key: this.key });
        },

        next() {
            return this.areas[_.findIndex(this.areas, { key: this.key }) + 1];
        },

        /**
         * Every word has to be found in the question or the answer.
         */
        results() {
            const words = _.compact(this.search.toLowerCase().split(/\s+/));

            return words.length ? _.flatMap(this.areas, area => _.filter(area.items, item => {
                const text = `${area.title} ${item.question} ${item.answer}`.toLowerCase();

                return _.every(words, word => text.includes(word));
            }).map(item => ({ ...item, area }))) : [];
        }
    },

    methods: {
        open(key) {
            this.search = '';
            this.select(key);
            this.$nextTick(() => this.$modal.modal());
        },

        select(key) {
            this.silence();
            this.key = key;
            this.search = '';
            this.$nextTick(() => { this.$el.scrollTop = 0; });
        },

        canSpeak() {
            return Voice.isSupported();
        },

        toggleVoice() {
            if (this.speaking !== undefined) {
                this.silence();

                return;
            }

            const { area } = this;
            const texts = [
                `${area.title}. ${area.intro}`,
                ...area.items.map(({ question, answer }) => `${question} ${answer}`)
            ];

            // Nothing else should be said in between.
            Voice.stop();
            this.speaking = 0;

            texts.forEach((text, index) => Voice.speak(text, {
                pitch: 1.1,
                onEnd: () => {
                    this.speaking = index + 1 < texts.length ? index + 1 : undefined;
                    this.$nextTick(this.follow);
                }
            }));
        },

        follow() {
            const element = this.$el.querySelector('.faq-item.active');

            if (element) {
                element.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        },

        silence() {
            if (this.speaking !== undefined) {
                this.speaking = undefined;
                Voice.stop();
            }
        },

        go() {
            const [name, tab] = this.area.target;

            this.openAfterHidden(() => {
                if (name !== 'page') {
                    EventBus.$emit(`${name}-click`, tab || undefined);
                } else if (this.$route.name !== tab) {
                    this.$router.push({ name: tab });
                }
            });
        },

        openWindow(name) {
            this.openAfterHidden(() => EventBus.$emit(`${name}-click`));
        }
    }
});
