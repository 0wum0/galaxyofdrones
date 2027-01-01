/**
 * All sounds are made by the browser, so there are no files to load.
 */
const KEY = 'sound';
const PING_INTERVAL = 30000;

/**
 * An iPhone does not accept the first touch, only the end of it.
 */
const GESTURES = ['touchend', 'click', 'keydown'];

export default {
    settings: {
        ping: true,
        ambient: false,
        battle: true,
        volume: 40,
        silent: true,
        voice: true,
        voice_building: true,
        voice_drones: true,
        voice_attack: true,
        voice_message: true,
        voice_moment: true
    },
    nextBattle: {},
    context: undefined,
    ambient: undefined,
    interval: undefined,
    incoming: 0,
    isQuiet: false,

    start() {
        try {
            Object.assign(this.settings, JSON.parse(window.localStorage.getItem(KEY)));
        } catch (e) {
            // Nothing is stored or it is not allowed.
        }

        // The browsers allow sounds only after a click. A call or another app can
        // stop them again, so every click checks it.
        GESTURES.forEach(type => document.addEventListener(type, () => {
            if (!this.isRunning()) {
                this.unlock();
            }
        }, { capture: true, passive: true }));

        document.addEventListener('visibilitychange', () => {
            if (!document.hidden && this.context && !this.isRunning()) {
                this.resume();
            }

            this.updateAmbient();
        });
    },

    unlock() {
        const AudioContext = window.AudioContext || window.webkitAudioContext;

        if (!AudioContext) {
            return Promise.resolve();
        }

        this.updateSession();
        this.context = this.context || new AudioContext();

        const promise = this.resume();

        this.updateAmbient();

        return promise;
    },

    isSupported() {
        return !!(window.AudioContext || window.webkitAudioContext);
    },

    isRunning() {
        return !!this.context && this.context.state === 'running';
    },

    /**
     * It is not an error if the browser wants to wait for a click.
     */
    resume() {
        return Promise.resolve(this.context.resume()).catch(() => {});
    },

    /**
     * The mute switch of an iPhone also turns off the sounds of a website,
     * unless they are played like a video.
     */
    hasSession() {
        return 'audioSession' in navigator;
    },

    updateSession() {
        if (!this.hasSession()) {
            return;
        }

        try {
            navigator.audioSession.type = this.settings.silent ? 'playback' : 'ambient';
        } catch (e) {
            // The browser decides on its own.
        }
    },

    save(settings) {
        this.settings = { ...settings };

        try {
            window.localStorage.setItem(KEY, JSON.stringify(this.settings));
        } catch (e) {
            // The browser does not allow to store anything.
        }

        this.unlock();
        this.watch(this.incoming);
    },

    /**
     * Ping for a new fleet and from time to time until it has arrived.
     */
    watch(incoming) {
        if (incoming > this.incoming) {
            this.warn();
        }

        this.incoming = incoming;
        this.interval = clearInterval(this.interval);

        if (incoming > 0 && this.settings.ping) {
            this.interval = setInterval(() => this.warn(), PING_INTERVAL);
        }
    },

    warn() {
        if (this.settings.ping) {
            this.ping();
        }
    },

    ping() {
        if (!this.isRunning()) {
            return;
        }

        const now = this.context.currentTime;

        // A tone with two quiet echoes.
        [1, 0.35, 0.12].forEach((loudness, index) => {
            const peak = Math.max(0.0002, this.volume(0.35) * loudness);
            const start = now + (index * 0.38);
            const oscillator = this.context.createOscillator();
            const gain = this.context.createGain();

            oscillator.frequency.setValueAtTime(1250, start);
            oscillator.frequency.exponentialRampToValueAtTime(1050, start + 0.5);
            gain.gain.setValueAtTime(0.0001, start);
            gain.gain.exponentialRampToValueAtTime(peak, start + 0.015);
            gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.9);

            oscillator.connect(gain).connect(this.context.destination);
            oscillator.start(start);
            oscillator.stop(start + 1);
        });
    },

    /**
     * Four rising tones and a chord for the big moments.
     */
    fanfare() {
        if (!this.isRunning()) {
            return;
        }

        const now = this.context.currentTime;
        const peak = Math.max(0.0002, this.volume(0.22));

        [
            [392, 0, 0.3], [523.3, 0.16, 0.3], [659.3, 0.32, 0.3],
            [784, 0.48, 1.8], [523.3, 0.48, 1.8], [1046.5, 0.5, 1.8]
        ].forEach(([frequency, delay, length]) => {
            const start = now + delay;
            const oscillator = this.context.createOscillator();
            const gain = this.context.createGain();

            oscillator.type = 'triangle';
            oscillator.frequency.value = frequency;
            gain.gain.setValueAtTime(0.0001, start);
            gain.gain.exponentialRampToValueAtTime(peak, start + 0.03);
            gain.gain.exponentialRampToValueAtTime(0.0001, start + length);
            oscillator.connect(gain).connect(this.context.destination);
            oscillator.start(start);
            oscillator.stop(start + length + 0.05);
        });
    },

    /**
     * The sounds of a battle also belong to its video.
     */
    battleOutput() {
        if (!this.battleGain) {
            this.battleGain = this.context.createGain();
            this.battleGain.connect(this.context.destination);
        }

        return this.battleGain;
    },

    capture() {
        if (!this.isRunning() || !this.context.createMediaStreamDestination) {
            return undefined;
        }

        const target = this.context.createMediaStreamDestination();

        this.battleOutput().connect(target);

        return {
            track: target.stream.getAudioTracks()[0],
            stop: () => this.battleOutput().disconnect(target)
        };
    },

    /**
     * The sounds of a battle, many shots at once are only heard once.
     */
    laser(side) {
        const now = this.battleTime('laser', 0.09);

        if (!now) {
            return;
        }

        const oscillator = this.context.createOscillator();
        const gain = this.context.createGain();
        const pitch = (side ? 620 : 900) * (0.9 + Math.random() * 0.25);

        oscillator.type = 'sawtooth';
        oscillator.frequency.setValueAtTime(pitch, now);
        oscillator.frequency.exponentialRampToValueAtTime(pitch / 5, now + 0.16);
        gain.gain.setValueAtTime(Math.max(0.0002, this.volume(0.07)), now);
        gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.17);
        oscillator.connect(gain).connect(this.battleOutput());
        oscillator.start(now);
        oscillator.stop(now + 0.18);
    },

    boom(size) {
        const now = this.battleTime('boom', 0.12);

        if (!now) {
            return;
        }

        const length = 0.5 + size * 0.35;
        const buffer = this.context.createBuffer(
            1, this.context.sampleRate * length, this.context.sampleRate
        );
        const source = this.context.createBufferSource();
        const filter = this.context.createBiquadFilter();
        const gain = this.context.createGain();

        buffer.getChannelData(0).forEach((value, index, data) => {
            data[index] = (Math.random() * 2 - 1) * (1 - index / data.length) ** 2;
        });

        source.buffer = buffer;
        filter.type = 'lowpass';
        filter.frequency.setValueAtTime(900, now);
        filter.frequency.exponentialRampToValueAtTime(70, now + length);
        gain.gain.value = this.volume(Math.min(1, 0.45 + size * 0.2));
        source.connect(filter).connect(gain).connect(this.battleOutput());
        source.start(now);
    },

    /**
     * Get the time for the next sound of a battle if one is allowed now.
     */
    battleTime(name, pause) {
        if (!this.settings.battle || !this.isRunning()) {
            return undefined;
        }

        const now = this.context.currentTime;

        if (now < (this.nextBattle[name] || 0)) {
            return undefined;
        }

        this.nextBattle[name] = now + pause;

        return now;
    },

    /**
     * Play a file. The promise ends with the sound.
     */
    play(url) {
        const player = { isStopped: false };

        player.start = window.fetch(url)
            .then(response => (response.ok ? response.arrayBuffer() : Promise.reject(new Error('missing'))))
            .then(data => this.unlock().then(() => data))
            .then(data => {
                if (!this.isRunning()) {
                    throw new Error('locked');
                }

                // Older devices from Apple do not know the promise.
                return new Promise((resolve, reject) => {
                    this.context.decodeAudioData(data, resolve, reject);
                });
            })
            .then(buffer => {
                const source = this.context.createBufferSource();
                const gain = this.context.createGain();

                source.buffer = buffer;
                gain.gain.value = Math.sqrt(this.settings.volume / 100);
                source.connect(gain).connect(this.context.destination);

                player.end = new Promise(resolve => { source.onended = resolve; });
                player.length = buffer.duration * 1000;

                if (!player.isStopped) {
                    source.start();
                    player.source = source;
                }
            });

        player.stop = () => {
            if (!player.isStopped && player.source) {
                player.source.stop();
            }

            player.isStopped = true;
        };

        return player;
    },

    /**
     * The music waits while a video plays.
     */
    setQuiet(isQuiet) {
        this.isQuiet = isQuiet;
        this.updateAmbient();
    },

    updateAmbient() {
        if (!this.context) {
            return;
        }

        if (this.settings.ambient && !this.ambient) {
            this.ambient = this.createAmbient();
        }

        if (this.ambient) {
            const isHeard = this.settings.ambient && !this.isQuiet && !document.hidden;
            const volume = isHeard ? this.volume(0.25) : 0;

            this.ambient.gain.setTargetAtTime(volume, this.context.currentTime, 0.8);
        }
    },

    /**
     * A deep chord with a slowly moving filter.
     */
    createAmbient() {
        const { context } = this;
        const output = context.createGain();
        const filter = context.createBiquadFilter();

        output.gain.value = 0;
        filter.type = 'lowpass';
        filter.frequency.value = 380;
        filter.Q.value = 2;

        const wave = (frequency, target, loudness, type = 'sine') => {
            const oscillator = context.createOscillator();
            const gain = context.createGain();

            oscillator.type = type;
            oscillator.frequency.value = frequency;
            gain.gain.value = loudness;
            oscillator.connect(gain).connect(target);
            oscillator.start();
        };

        [55, 82.5, 110.4, 164.6].forEach((frequency, index) => {
            wave(frequency, filter, 0.3 / (index + 1), 'sawtooth');
            wave(frequency * 1.004, filter, 0.3 / (index + 1), 'triangle');
        });

        wave(0.05, filter.frequency, 220);
        wave(0.013, filter.detune, 600);

        filter.connect(output).connect(context.destination);

        return output;
    },

    volume(max) {
        return max * ((this.settings.volume / 100) ** 2);
    }
};
