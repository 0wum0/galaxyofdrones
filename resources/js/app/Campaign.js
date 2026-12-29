import { EventBus } from '../event-bus';
import Modal from './Modal';
import Sound from './Sound';
import Voice from './Voice';

/**
 * The browser has only a few voices, so the figures speak higher or lower.
 */
const PITCHES = {
    voss: 0.95, funke: 1.2, echo: 0.6, rix: 1.4, architect: 0.2
};

export default Modal.extend({
    props: ['url', 'claimUrl', 'summonUrl', 'attackType'],

    data() {
        return {
            data: undefined,
            number: 1,
            isSubmitted: false,
            isSpeaking: false,
            failure: ''
        };
    },

    created() {
        EventBus.$on('campaign-click', this.open);
        EventBus.$on('user-updated', this.refresh);
        EventBus.$on('planet-updated', this.refresh);
        EventBus.$on('modal-hidden', this.silence);
    },

    computed: {
        chapter() {
            return _.find(this.data.chapters, { number: this.number });
        },

        // The newest part of the story is on top.
        steps() {
            return _.reverse([...this.chapter.steps]);
        }
    },

    methods: {
        open() {
            this.failure = '';

            this.fetchData().then(() => {
                this.number = this.data.chapter;
                this.$modal.modal();
            });
        },

        refresh() {
            if (this.isEnabled) {
                this.fetchData();
            }
        },

        fetchData() {
            return axios.get(this.url).then(({ data }) => { this.data = data; });
        },

        select(chapter) {
            if (chapter.is_open) {
                this.silence();
                this.number = chapter.number;
            }
        },

        submit(url) {
            if (this.isSubmitted) {
                return Promise.resolve();
            }

            this.failure = '';
            this.isSubmitted = true;

            return axios.post(url)
                .then(({ data }) => {
                    this.data = data;

                    return true;
                })
                .catch(error => {
                    this.failure = _.first(_.get(error, 'response.data.errors.boss')) || true;
                })
                .finally(() => { this.isSubmitted = false; });
        },

        begin() {
            this.submit(this.url).then(this.tell);
        },

        claim() {
            const { chapter } = this.data;

            this.submit(this.claimUrl).then(isDone => {
                if (!isDone) {
                    return;
                }

                // The end of the chapter has its own scene over the whole screen.
                if (chapter !== this.data.chapter || this.data.is_finished) {
                    this.hide();
                } else {
                    this.tell(isDone);
                }

                this.number = this.data.chapter;
            });
        },

        summon() {
            this.submit(this.summonUrl);
        },

        /**
         * Read the new part aloud if the player likes the voice.
         */
        tell(isDone) {
            const step = _.last(this.chapter.steps);

            if (isDone && step && Sound.settings.voice && Sound.settings.voice_moment) {
                this.speak(step);
            }
        },

        speak(step) {
            this.silence();
            this.isSpeaking = true;

            step.lines.forEach(({ figure, text }, index) => Voice.speak(text, {
                pitch: PITCHES[figure],
                onEnd: () => {
                    if (index === step.lines.length - 1) {
                        this.isSpeaking = false;
                    }
                }
            }));
        },

        silence() {
            if (this.isSpeaking) {
                this.isSpeaking = false;
                Voice.stop();
            }
        },

        canSpeak() {
            return Voice.isSupported();
        },

        hide() {
            this.$modal.modal('hide');
        },

        show({ place }) {
            this.openAfterHidden(() => {
                if (place === 'mothership') {
                    EventBus.$emit('mothership-click', 'cargo');
                } else if (place === 'enemy') {
                    EventBus.$emit('enemy-click', 'pirates');
                } else if (this.$route.name !== place) {
                    this.$router.push({ name: place });
                }
            });
        },

        attack() {
            const enemy = this.data.boss;

            this.openAfterHidden(() => EventBus.$emit(
                'move-click', this.attackType, _.assignIn({}, enemy.planet, { name: enemy.name, enemy })
            ));
        },

        showBoss() {
            const { x, y } = this.data.boss.planet;

            this.openAfterHidden(() => {
                if (this.$route.name === 'starmap') {
                    EventBus.$emit('starmap-move', x, y);
                } else {
                    this.$router.push({ name: 'starmap', params: { x, y } });
                }
            });
        }
    }
});
