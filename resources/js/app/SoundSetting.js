import Sound from './Sound';
import Voice from './Voice';

export default {
    data() {
        return {
            form: { ...Sound.settings },
            hasSession: Sound.hasSession(),
            hasVoice: Voice.isSupported()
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
            Voice.unlock();
            Voice.speak(text);
        },

        test() {
            // The first sound needs a moment until the browser is ready.
            Sound.unlock().then(() => Sound.ping());
        }
    }
};
