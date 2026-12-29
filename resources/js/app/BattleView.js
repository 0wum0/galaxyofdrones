import { EventBus } from '../event-bus';
import BattleScene, { DURATION } from './BattleScene';

/**
 * Shows a battle of the logbook as a film over the whole screen.
 */
const SPEEDS = [1, 2, 4];

export default {
    props: ['imagePath'],

    data() {
        return {
            battle: undefined,
            isFinished: false,
            isWon: false,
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

            await this.$nextTick();

            // The logbook below must neither get the keys nor the focus.
            document.addEventListener('keydown', this.keydown, true);
            $(document).off('focusin.bs.modal');

            const scene = new BattleScene(this.$refs.canvas, {
                id: battle.id,
                sides: this.sides,
                buildings: battle.buildings,
                imagePath: this.imagePath,
                enemy: battle.enemy && {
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

        share() {
            const { battle } = this;

            this.close();
            EventBus.$emit('battle-share', battle);
        },

        close() {
            document.removeEventListener('keydown', this.keydown, true);
            cancelAnimationFrame(this.frame);

            if (this.scene) {
                this.scene.destroy();
                this.scene = undefined;
            }

            this.battle = undefined;
        }
    }
};
