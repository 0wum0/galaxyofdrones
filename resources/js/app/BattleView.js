import { EventBus } from '../event-bus';
import BattleScene, { DURATION } from './BattleScene';
import Native from './Native';
import Sound from './Sound';

/**
 * Shows a battle of the logbook as a film over the whole screen.
 */
const SPEEDS = [1, 2, 4];

// The messengers like the first ones most.
const FORMATS = [
    'video/mp4;codecs=avc1.640028,mp4a.40.2',
    'video/mp4;codecs=avc1.42E028,mp4a.40.2',
    'video/mp4;codecs=avc1.640028,opus',
    'video/webm;codecs=vp9,opus',
    'video/webm',
    'video/mp4'
];

const findFormat = () => (window.MediaRecorder && HTMLCanvasElement.prototype.captureStream
    ? _.find(FORMATS, format => window.MediaRecorder.isTypeSupported(format))
    : undefined);

export default {
    props: ['imagePath', 'background', 'texts'],

    data() {
        return {
            battle: undefined,
            isFinished: false,
            isWon: false,
            canRecord: !!findFormat(),
            isRecording: false,
            isRecordFailed: false,
            // The finished video.
            film: undefined,
            sides: [],
            speed: 1,
            time: 0
        };
    },

    created() {
        EventBus.$on('battle-view', this.open);
    },

    computed: {
        progress() {
            return `${Math.min(100, (this.time / DURATION) * 100)}%`;
        }
    },

    methods: {
        async open(battle) {
            const own = battle.is_attack ? 0 : 1;
            const sides = [
                {
                    name: battle.attacker.username,
                    units: battle.attacker_units,
                    skin: battle.attacker.skin,
                    isDefender: false
                },
                {
                    name: battle.defender.username,
                    units: battle.defender_units,
                    skin: battle.defender.skin,
                    isDefender: true
                }
            ].map(side => {
                const count = this.count(side.units);

                return { ...side, ...count, current: count.total };
            });

            // The own fleet is always on the same side.
            this.sides = own ? sides.reverse() : sides;
            this.isWon = battle.winner === own;
            this.battle = battle;
            this.speed = 1;
            this.film = undefined;
            this.isRecordFailed = false;

            await this.$nextTick();

            // The logbook below must neither get the keys nor the focus.
            document.addEventListener('keydown', this.keydown, true);
            $(document).off('focusin.bs.modal');

            const scene = new BattleScene(this.$refs.canvas, {
                id: battle.id,
                sides: this.sides,
                buildings: battle.buildings,
                imagePath: this.imagePath,
                background: this.background,
                texts: this.texts,
                enemy: battle.enemy && {
                    damage: battle.enemy.damage,
                    health: battle.enemy.health,
                    picture: `battle-${['pirate', 'boss', 'nest', 'boss'][battle.enemy.type] || 'pirate'}.webp`
                }
            });

            await scene.load();

            // It was closed while the pictures were loading.
            if (this.battle !== battle) {
                scene.destroy();

                return;
            }

            // Vue must not observe the scene, it changes with every picture.
            this.scene = scene;
            this.replay();
        },

        count(units) {
            return { total: _.sumBy(units, 'quantity'), losses: _.sumBy(units, 'losses') };
        },

        replay() {
            cancelAnimationFrame(this.frame);
            this.isFinished = false;
            this.lastTime = undefined;
            this.scene.reset();
            this.scene.speed = this.speed;
            this.animate();
        },

        animate(time) {
            if (!this.scene) {
                return;
            }

            this.frame = requestAnimationFrame(this.animate);

            if (time && this.lastTime) {
                this.scene.update((time - this.lastTime) / 1000);
            }

            this.lastTime = time;
            this.scene.draw();
            this.time = this.scene.time;

            this.sides.forEach((side, index) => {
                side.current = Math.round(side.total - side.losses * this.scene.progress(index));
            });

            this.isFinished = this.scene.isFinished;

            if (this.isFinished) {
                cancelAnimationFrame(this.frame);
                this.stopRecording();
            }
        },

        enemyHealth() {
            const { damage, health } = this.battle.enemy;
            const share = this.scene ? this.scene.damage() : 0;

            // The time makes sure that it is shown again.
            return this.time >= 0 ? Math.round(health + damage * (1 - share)) : health;
        },

        enemyWidth() {
            const { damage, health } = this.battle.enemy;

            return `${(this.enemyHealth() / Math.max(1, damage + health)) * 100}%`;
        },

        sideWidth(side) {
            return `${(side.current / Math.max(1, side.total)) * 100}%`;
        },

        faster() {
            this.speed = SPEEDS[(SPEEDS.indexOf(this.speed) + 1) % SPEEDS.length];

            if (this.scene) {
                this.scene.speed = this.speed;
            }
        },

        keydown(event) {
            if (event.key === 'Escape') {
                event.stopPropagation();
                this.close();
            }
        },

        /**
         * Play the battle again and make a video of it.
         */
        async record() {
            const format = findFormat();
            const { scene } = this;

            this.isRecording = true;
            this.isRecordFailed = false;
            this.isFinished = false;
            cancelAnimationFrame(this.frame);

            try {
                await scene.startFilm({
                    isWon: this.isWon,
                    result: this.isWon ? this.texts.won : this.texts.lost,
                    address: window.location.host
                });

                // It was closed in the meantime.
                if (this.scene !== scene || !this.isRecording) {
                    return;
                }

                const stream = this.$refs.canvas.captureStream(30);
                const sound = Sound.capture();
                const chunks = [];

                if (sound) {
                    stream.addTrack(sound.track);
                }

                const recorder = new MediaRecorder(stream, {
                    mimeType: format, videoBitsPerSecond: 4500000
                });

                recorder.ondataavailable = ({ data }) => data.size && chunks.push(data);
                recorder.onstop = () => {
                    const type = format.split(';')[0];

                    stream.getTracks().forEach(track => track.stop());

                    if (sound) {
                        sound.stop();
                    }

                    if (this.scene === scene && !recorder.isCanceled) {
                        const name = `galaxy-of-drones-${this.battle.id}.${type.split('/')[1]}`;

                        this.film = new File(chunks, name, { type });
                    }
                };
                this.recorder = recorder;
                this.speed = 1;
                recorder.start(1000);
                document.addEventListener('visibilitychange', this.pauseRecording);
                this.replay();
            } catch (error) {
                this.isRecordFailed = true;
                this.stopRecording(true);
                this.isFinished = true;
            }
        },

        // The browser does not paint anything while the page is hidden.
        pauseRecording() {
            if (this.recorder && this.recorder.state !== 'inactive') {
                this.recorder[document.hidden ? 'pause' : 'resume']();
            }
        },

        stopRecording(isCanceled = false) {
            if (!this.isRecording) {
                return;
            }

            const { recorder } = this;

            document.removeEventListener('visibilitychange', this.pauseRecording);
            this.isRecording = false;
            this.recorder = undefined;

            if (recorder && recorder.state !== 'inactive') {
                recorder.isCanceled = isCanceled;
                recorder.stop();
            }

            if (this.scene) {
                this.scene.stopFilm();
            }
        },

        cancelRecording() {
            cancelAnimationFrame(this.frame);
            this.stopRecording(true);
            this.isFinished = true;
        },

        canSend() {
            return !!navigator.canShare && navigator.canShare({ files: [this.film] });
        },

        send() {
            // The promise is also rejected if the player closes the dialog.
            navigator.share({
                files: [this.film], text: `${this.texts.share_text} ${window.location.origin}`
            }).catch(() => {});
        },

        save() {
            if (Native.isApp()) {
                Native.save(this.film).catch(() => {});

                return;
            }

            const link = document.createElement('a');

            link.href = URL.createObjectURL(this.film);
            link.download = this.film.name;
            document.body.appendChild(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(link.href), 60000);
        },

        share() {
            const { battle } = this;

            this.close();
            EventBus.$emit('battle-share', battle);
        },

        close() {
            document.removeEventListener('keydown', this.keydown, true);
            cancelAnimationFrame(this.frame);
            this.stopRecording(true);

            if (this.scene) {
                this.scene.destroy();
                this.scene = undefined;
            }

            this.battle = undefined;
        }
    }
};
