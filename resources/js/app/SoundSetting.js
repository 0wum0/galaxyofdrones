import Sound from './Sound';
import Voice from './Voice';

export default {
    data() {
        return {
            form: { ...Sound.settings },
            hasSession: Sound.hasSession(),
            hasVoice: Voice.isSupported(),
            voiceResult: ''
        };
    },

    watch: {
        form: {
            deep: true,

            handler() {
                Sound.save(this.form);
            }
        }
    },

    methods: {
        testVoice(text) {
            // The sentence itself belongs to the click and unlocks the voice.
            Voice.stop();
            this.voiceResult = 'waiting';
            Voice.speak(text, { onResult: result => { this.voiceResult = result; } });
        },

        test() {
            // The first sound needs a moment until the browser is ready.
            Sound.unlock().then(() => Sound.ping());
        }
    }
};
