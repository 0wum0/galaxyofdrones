/**
 * All sounds are made by the browser, so there are no files to load.
 */
const KEY = 'sound';
const PING_INTERVAL = 30000;

export default {
    settings: {
        ping: true,
        ambient: false,
        battle: true,
        volume: 40,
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

    start() {
        try {
            Object.assign(this.settings, JSON.parse(window.localStorage.getItem(KEY)));
        } catch (e) {
            // Nothing is stored or it is not allowed.
        }

        // The browsers allow sounds only after the first click.
        const unlock = () => {
            ['pointerdown', 'keydown'].forEach(type => document.removeEventListener(type, unlock));
            this.unlock();
        };

        ['pointerdown', 'keydown'].forEach(type => document.addEventListener(type, unlock));

        document.addEventListener('visibilitychange', () => this.updateAmbient());
    },

    unlock() {
        const AudioContext = window.AudioContext || window.webkitAudioContext;

        if (!AudioContext) {
            return;
        }

        this.context = this.context || new AudioContext();
        this.context.resume();
        this.updateAmbient();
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
        if (!this.context || this.context.state !== 'running') {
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
        if (!this.context || this.context.state !== 'running') {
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
        oscillator.connect(gain).connect(this.context.destination);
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
        source.connect(filter).connect(gain).connect(this.context.destination);
        source.start(now);
    },

    /**
     * Get the time for the next sound of a battle if one is allowed now.
     */
    battleTime(name, pause) {
        if (!this.settings.battle || !this.context || this.context.state !== 'running') {
            return undefined;
        }

        const now = this.context.currentTime;

        if (now < (this.nextBattle[name] || 0)) {
            return undefined;
        }

        this.nextBattle[name] = now + pause;

        return now;
    },

    updateAmbient() {
        if (!this.context) {
            return;
        }

        if (this.settings.ambient && !this.ambient) {
            this.ambient = this.createAmbient();
        }

        if (this.ambient) {
            const volume = this.settings.ambient && !document.hidden ? this.volume(0.25) : 0;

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
