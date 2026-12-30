import Sound from './Sound';
import VoiceClips from './VoiceClips';

/**
 * The game reads its news aloud: with a recording if there is one, otherwise
 * with the voice of the device.
 */
const KEY = 'voice';
const MAX_COUNT = 3;
const PRIORITY = ['attack', 'message', 'building', 'drones'];

/**
 * Some browsers swallow a sentence without an error.
 */
const START_TIME = 3000;
const RETRY_PAUSE = 250;
const LOAD_TIME = 8000;
const LOCALES = {
    de: 'de-DE', en: 'en-US', tr: 'tr-TR', es: 'es-ES', fr: 'fr-FR', pl: 'pl-PL'
};

export default {
    isUnlocked: false,
    queue: [],
    current: undefined,
    timeout: undefined,

    isSupported() {
        return this.hasDevice() || Sound.isSupported();
    },

    hasDevice() {
        return 'speechSynthesis' in window && 'SpeechSynthesisUtterance' in window;
    },

    /**
     * Some browsers only speak if the first sentence belongs to a click.
     */
    unlock() {
        VoiceClips.load();

        // The recordings are used there.
        if (this.isUnlocked || !this.hasDevice() || this.isApple()) {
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
            .forEach(({ text, clips }) => this.speak(text, { clips }));
    },

    speak(text, {
        clips, pitch = 0.9, onEnd, onResult
    } = {}) {
        if (!this.isSupported() || !text) {
            return;
        }

        this.queue.push({
            text, clips, pitch, onEnd, onResult
        });

        if (!this.current) {
            this.next();
        }
    },

    /**
     * Only one sentence at a time is given to the browser, so nothing can get
     * stuck behind another one.
     */
    next() {
        this.current = this.queue.shift();

        const item = this.current;

        if (!item) {
            return;
        }

        const start = () => {
            if (this.current === item) {
                this.play(item);
            }
        };

        if (VoiceClips.index) {
            start();
        } else {
            VoiceClips.load().then(start);
        }
    },

    /**
     * The names of planets and players are not recorded, so only devices which
     * stay silent otherwise get the simple sentence.
     */
    play(item) {
        const isReliable = this.hasDevice() && !this.isApple();
        const url = VoiceClips.find([item.text, ...(isReliable ? [] : item.clips || [])]);

        if (!url) {
            this.sayOrSkip(item);

            return;
        }

        const player = Sound.play(url);

        const finish = () => {
            if (this.player === player) {
                this.player = undefined;
                clearTimeout(this.timeout);
                this.finish(item);
            }
        };

        const fail = () => {
            if (this.player === player) {
                player.stop();
                this.player = undefined;
                clearTimeout(this.timeout);
                this.sayOrSkip(item);
            }
        };

        this.player = player;
        // The browser can wait forever for a click.
        this.timeout = setTimeout(fail, LOAD_TIME);

        player.start.then(() => {
            if (this.player !== player) {
                return;
            }

            clearTimeout(this.timeout);

            if (item.onResult) {
                item.onResult('started');
            }

            player.end.then(finish);
            // A call can stop the sound without an end.
            this.timeout = setTimeout(finish, player.length + 2000);
        }).catch(fail);
    },

    sayOrSkip(item) {
        if (this.hasDevice()) {
            this.say(item, true);
        } else {
            this.finish(item, 'silent');
        }
    },

    finish(item, result) {
        if (item.onResult && result) {
            item.onResult(result);
        }

        if (item.onEnd) {
            item.onEnd();
        }

        this.next();
    },

    isApple() {
        return _.startsWith(navigator.vendor, 'Apple');
    },

    say(item, isFirst) {
        const { speechSynthesis } = window;
        const utterance = new window.SpeechSynthesisUtterance(item.text);
        const voice = isFirst ? this.voice() : undefined;
        const isActive = () => this.current === item && item.utterance === utterance;

        const finish = result => {
            if (!isActive()) {
                return;
            }

            clearTimeout(this.timeout);
            this.finish(item, result);
        };

        const fail = reason => {
            if (!isActive()) {
                return;
            }

            clearTimeout(this.timeout);
            // The late events of this sentence do not count anymore.
            item.utterance = undefined;
            speechSynthesis.cancel();

            // A sentence directly after the end of another one can get lost.
            this.timeout = setTimeout(() => {
                if (this.current !== item) {
                    return;
                }

                if (isFirst) {
                    this.say(item, false);
                } else {
                    item.utterance = utterance;
                    finish(reason);
                }
            }, RETRY_PAUSE);
        };

        if (voice) {
            utterance.voice = voice;
        }

        utterance.lang = voice ? voice.lang : this.locale();
        utterance.volume = Math.sqrt(Sound.settings.volume / 100);
        utterance.pitch = item.pitch;

        utterance.onstart = () => {
            if (!isActive()) {
                return;
            }

            clearTimeout(this.timeout);
            // Not every browser tells the end.
            this.timeout = setTimeout(() => {
                speechSynthesis.cancel();
                finish();
            }, 5000 + item.text.length * 150);

            if (item.onResult) {
                item.onResult('started');
            }
        };

        utterance.onend = () => finish();
        utterance.onerror = ({ error }) => fail(error || 'error');

        // The browser forgets the events if nobody keeps the sentence.
        item.utterance = utterance;

        if (speechSynthesis.paused) {
            speechSynthesis.resume();
        }

        this.timeout = setTimeout(() => fail('timeout'), START_TIME);
        speechSynthesis.speak(utterance);
    },

    locale() {
        const lang = document.documentElement.lang || 'en';

        return LOCALES[lang.slice(0, 2)] || lang;
    },

    /**
     * The voices on the device also work with a bad connection. Apple also
     * lists voices which are not loaded, so there the device has to choose.
     */
    voice() {
        if (this.isApple()) {
            return undefined;
        }

        const voices = _.filter(
            window.speechSynthesis.getVoices(),
            voice => _.startsWith(voice.lang.toLowerCase(), this.locale().slice(0, 2))
        );

        return _.find(voices, 'localService') || voices[0];
    },

    stop() {
        this.queue = [];
        this.current = undefined;
        clearTimeout(this.timeout);

        if (this.player) {
            this.player.stop();
            this.player = undefined;
        }

        if (this.hasDevice() && window.speechSynthesis.speaking) {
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
