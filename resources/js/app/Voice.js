import Sound from './Sound';

/**
 * The browser reads the news of the game aloud. There is nothing to load and
 * nobody else hears it.
 */
const KEY = 'voice';
const MAX_COUNT = 3;
const PRIORITY = ['attack', 'message', 'building', 'drones'];

export default {
    isUnlocked: false,

    isSupported() {
        return 'speechSynthesis' in window && 'SpeechSynthesisUtterance' in window;
    },

    /**
     * Some browsers only speak if the first sentence belongs to a click.
     */
    unlock() {
        if (this.isUnlocked || !this.isSupported()) {
            return;
        }

        const utterance = new window.SpeechSynthesisUtterance(' ');

        utterance.volume = 0;
        window.speechSynthesis.speak(utterance);
        this.isUnlocked = true;
    },

    /**
     * Say what is new. Other tabs of the game must not say it again.
     */
    sync(items) {
        const last = this.last();
        const fresh = _.filter(items, item => item.id > last);

        if (!fresh.length) {
            return;
        }

        this.remember(_.maxBy(fresh, 'id').id);

        if (!Sound.settings.voice) {
            return;
        }

        const wanted = _.filter(fresh, item => Sound.settings[`voice_${item.type}`]);

        _.sortBy(wanted, item => PRIORITY.indexOf(item.type))
            .slice(0, MAX_COUNT)
            .forEach(item => this.speak(item.text));
    },

    speak(text, { pitch = 0.9, onEnd } = {}) {
        if (!this.isSupported()) {
            return;
        }

        const { speechSynthesis } = window;
        const lang = document.documentElement.lang || 'en';
        const utterance = new window.SpeechSynthesisUtterance(text);
        const voices = _.filter(
            speechSynthesis.getVoices(),
            voice => _.startsWith(voice.lang.toLowerCase(), lang.slice(0, 2))
        );

        // The voices on the device also work with a bad connection.
        utterance.voice = _.find(voices, 'localService') || voices[0] || null;
        utterance.lang = utterance.voice ? utterance.voice.lang : lang;
        utterance.volume = Math.sqrt(Sound.settings.volume / 100);
        utterance.pitch = pitch;

        if (onEnd) {
            utterance.onend = onEnd;
            utterance.onerror = onEnd;
        }

        // A paused queue would stay silent forever.
        speechSynthesis.resume();
        speechSynthesis.speak(utterance);
    },

    stop() {
        if (this.isSupported()) {
            window.speechSynthesis.cancel();
        }
    },

    last() {
        try {
            return Number(window.localStorage.getItem(KEY)) || this.lastId || 0;
        } catch (e) {
            return this.lastId || 0;
        }
    },

    remember(id) {
        this.lastId = id;

        try {
            window.localStorage.setItem(KEY, id);
        } catch (e) {
            // The browser does not allow to store anything.
        }
    }
};
