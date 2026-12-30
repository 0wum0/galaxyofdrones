/**
 * Things which only make the galaxy alive: comets, meteors and the small
 * lights of the traders between the planets. They have no meaning in the game.
 */
const MAX_TRADERS = 14;
const COLORS = {
    trader: [0.55, 0.85, 1], gold: [1, 0.78, 0.42], comet: [0.55, 0.82, 1], meteor: [1, 0.92, 0.75]
};

const between = (low, high) => low + Math.random() * (high - low);

export default class Traffic {
    constructor() {
        this.traders = [];
        this.comet = undefined;
        this.meteor = undefined;
        this.nextComet = between(3, 9);
        this.nextMeteor = between(2, 6);
    }

    /**
     * Get the lines from the head to the tail on the screen.
     */
    lines(time, seconds, view, planets) {
        const result = [];
        const { width, height, scale } = view;

        if (scale >= 0.4) {
            this.trade(seconds, planets, view, result);
        } else {
            this.traders = [];
        }

        this.fly('comet', time, seconds, width, height, result);
        this.fly('meteor', time, seconds, width, height, result);

        return result;
    }

    trade(seconds, planets, view, result) {
        const isFull = this.traders.length >= MAX_TRADERS || planets.length < 2;

        if (!isFull && Math.random() < seconds * 1.6) {
            const start = planets[Math.floor(Math.random() * planets.length)];
            const ends = planets.filter(planet => {
                const distance = Math.hypot(planet.x - start.x, planet.y - start.y);

                return distance > 60 && distance < 900;
            });
            const end = ends[Math.floor(Math.random() * ends.length)];

            if (end) {
                this.traders.push({
                    start,
                    end,
                    share: 0,
                    duration: Math.hypot(end.x - start.x, end.y - start.y) / between(35, 70),
                    bend: between(-0.18, 0.18),
                    color: Math.random() < 0.3 ? COLORS.gold : COLORS.trader
                });
            }
        }

        const point = ({ start, end, bend }, share) => {
            const arc = Math.sin(share * Math.PI) * bend;

            return [
                start.x + (end.x - start.x) * share - (end.y - start.y) * arc,
                start.y + (end.y - start.y) * share + (end.x - start.x) * arc
            ].map((value, index) => (value - view.center[index]) * view.scale);
        };

        this.traders = this.traders.filter(trader => {
            /* eslint-disable no-param-reassign */
            trader.share += seconds / trader.duration;
            /* eslint-enable no-param-reassign */

            if (trader.share >= 1) {
                return false;
            }

            const light = Math.min(1, trader.share * 6, (1 - trader.share) * 6) * 0.8;

            result.push([
                ...point(trader, trader.share),
                ...point(trader, Math.max(0, trader.share - 1.1 / trader.duration)),
                ...trader.color.map(value => value * light),
                2.2 * Math.min(1.6, Math.max(0.8, view.scale))
            ]);

            return true;
        });
    }

    fly(name, time, seconds, width, height, result) {
        const isComet = name === 'comet';
        const next = isComet ? 'nextComet' : 'nextMeteor';

        if (!this[name] && time > this[next]) {
            const angle = between(0.15, 0.6) + (Math.random() < 0.5 ? Math.PI / 2 : 0);
            const way = [Math.cos(angle), Math.sin(angle)];
            const length = Math.hypot(width, height);

            this[name] = {
                way,
                x: between(-0.35, 0.35) * width - way[0] * length * (isComet ? 0.75 : 0.2),
                y: between(-0.35, 0.35) * height - way[1] * length * (isComet ? 0.75 : 0.2),
                age: 0,
                duration: isComet ? between(16, 26) : between(0.6, 1.1),
                distance: length * (isComet ? 1.7 : 0.6)
            };
        }

        const item = this[name];

        if (!item) {
            return;
        }

        item.age += seconds;

        const share = item.age / item.duration;

        if (share >= 1) {
            this[name] = undefined;
            this[next] = time + (isComet ? between(12, 35) : between(4, 14));

            return;
        }

        const x = item.x + item.way[0] * item.distance * share;
        const y = item.y + item.way[1] * item.distance * share;
        const tail = isComet ? 210 : 130 * Math.min(1, share * 3);
        const light = Math.min(1, share * 5, (1 - share) * 4) * (isComet ? 0.8 : 1);

        result.push([
            x, y, x - item.way[0] * tail, y - item.way[1] * tail,
            ...COLORS[name].map(value => value * light), isComet ? 9 : 2
        ]);
    }
}
