import {
    BLEND_MODES, Container, Graphics, Sprite, Texture
} from 'pixi.js';

import Effects from './Effects';

/**
 * The weather of the planet. It comes and goes, and every kind of planet has
 * its own: rain, fog, sand, meteors, embers, snow and lightning.
 */
// It must not fit to the length of the day, otherwise it always rains at noon.
const PERIOD = 340;
const ACTIVE_SHARE = 0.5;
const FADE_SHARE = 0.05;
const COUNT = { high: 1, low: 0.35, off: 0 };
const BOLT_TIME = 0.45;

const KINDS = {
    1: {
        look: 'line', count: 150, speed: [-190, 1000], alpha: 0.6, size: [0.7, 1.3], tint: 0xbfe0ff
    },
    2: {
        look: 'line', count: 170, speed: [-300, 1050], alpha: 0.65, size: [0.7, 1.5], tint: 0xa8d8ff, fog: 0xb8dcf0
    },
    3: {
        look: 'line', count: 130, speed: [700, 70], alpha: 0.6, size: [0.8, 2.4], tint: 0xffdf9e, fog: 0xe8b870
    },
    4: {
        look: 'line', count: 9, speed: [-560, 680], alpha: 1, size: [2, 4], tint: 0xffe2b0, isLight: true, fog: 0x9aa4ae
    },
    5: {
        look: 'dot', count: 90, speed: [26, -70], alpha: 1, size: [0.1, 0.26], tint: 0xff9440, isLight: true, sway: 26, base: 0.4
    },
    6: {
        look: 'dot', count: 190, speed: [-34, 85], alpha: 1, size: [0.12, 0.34], tint: 0xffffff, sway: 30
    },
    7: {
        look: 'dot', count: 70, speed: [14, -36], alpha: 1, size: [0.1, 0.28], tint: 0xd58bff, isLight: true, sway: 34, bolts: 0xe0b0ff
    }
};

const lineCanvas = () => {
    const canvas = document.createElement('canvas');

    canvas.width = 64;
    canvas.height = 4;

    const context = canvas.getContext('2d');
    const gradient = context.createLinearGradient(0, 0, 64, 0);

    gradient.addColorStop(0, 'rgba(255,255,255,0)');
    gradient.addColorStop(1, 'rgba(255,255,255,1)');
    context.fillStyle = gradient;
    context.fillRect(0, 1, 64, 2);

    return canvas;
};

// What leaves the planet comes back at the other side.
const wrap = (value, size) => {
    const border = 60;

    if (value < -border) {
        return size + border;
    }

    return value > size + border ? -border : value;
};

export default class Weather {
    constructor(width, height, glow, puff) {
        this.width = width;
        this.height = height;
        this.glow = glow;
        this.puff = puff;
        this.line = Texture.from(lineCanvas());
        this.layer = new Container();
        this.layer.interactiveChildren = false;
        this.items = [];
        this.clouds = [];
        this.time = 0;
        this.pause = 4;
    }

    update(kind, seed) {
        this.kind = KINDS[kind];
        this.seed = seed;
        this.layer.removeChildren().forEach(item => item.destroy());
        this.items = [];
        this.clouds = [];
        this.bolt = undefined;

        if (!this.kind || Effects.isOff()) {
            return;
        }

        if (this.kind.fog && Effects.isHigh()) {
            _.times(4, index => this.clouds.push(this.cloud(index)));
        }

        _.times(Math.ceil(this.kind.count * COUNT[Effects.level]), () => {
            this.items.push(this.item());
        });
    }

    item() {
        const { kind } = this;
        const isLine = kind.look === 'line';
        const sprite = new Sprite(isLine ? this.line : this.glow);
        const size = _.random(...kind.size, true);

        sprite.anchor.set(0.5);
        sprite.tint = kind.tint;
        sprite.blendMode = kind.isLight ? BLEND_MODES.ADD : BLEND_MODES.NORMAL;
        sprite.scale.set(size, isLine ? 0.8 : size);

        if (isLine) {
            sprite.rotation = Math.atan2(kind.speed[1], kind.speed[0]);
        }

        this.layer.addChild(sprite);

        return {
            sprite,
            x: _.random(0, this.width),
            y: _.random(0, this.height),
            // The near ones are bigger and faster.
            speed: 0.6 + 0.6 * (size / kind.size[1]),
            phase: _.random(0, 6, true)
        };
    }

    cloud(index) {
        const sprite = new Sprite(this.puff);

        sprite.anchor.set(0.5);
        sprite.tint = this.kind.fog;
        sprite.scale.set(_.random(13, 18, true), _.random(4, 7, true));
        this.layer.addChild(sprite);

        return {
            sprite,
            x: (index / 4) * this.width,
            y: _.random(0.1, 0.9, true) * this.height,
            speed: _.random(16, 34, true)
        };
    }

    /**
     * How strong is the weather right now?
     */
    strength() {
        const now = (Date.now() / 1000 / PERIOD + (this.seed % 7) / 7) % 1;
        const active = Math.min(1, now / FADE_SHARE, (ACTIVE_SHARE - now) / FADE_SHARE);

        return Math.max(this.kind.base || 0, active);
    }

    animate(step) {
        if (!this.kind || Effects.isOff()) {
            return;
        }

        const strength = this.strength();

        this.layer.visible = strength > 0.01;

        if (!this.layer.visible) {
            return;
        }

        this.time += step;

        const { kind } = this;

        this.items.forEach(item => {
            const { sprite } = item;
            const sway = kind.sway ? Math.sin(this.time * 1.4 + item.phase) * kind.sway : 0;

            item.x = wrap(item.x + kind.speed[0] * item.speed * step, this.width);
            item.y = wrap(item.y + kind.speed[1] * item.speed * step, this.height);
            sprite.position.set(item.x + sway, item.y);
            sprite.alpha = kind.alpha * strength * (kind.isLight && kind.sway
                ? 0.55 + 0.45 * Math.sin(this.time * 3 + item.phase)
                : item.speed / 1.2);
        });

        this.clouds.forEach(cloud => {
            cloud.x += cloud.speed * step;

            if (cloud.x > this.width + 500) {
                cloud.x = -500;
            }

            cloud.sprite.position.set(cloud.x, cloud.y);
            cloud.sprite.alpha = 0.55 * strength;
        });

        if (kind.bolts) {
            this.lightning(step, strength);
        }
    }

    /**
     * A single soft flash with a long pause, it must not flicker.
     */
    lightning(step, strength) {
        if (this.bolt) {
            this.bolt.age += step;
            this.bolt.graphics.alpha = Math.max(0, 1 - this.bolt.age / BOLT_TIME) * strength;

            if (this.bolt.age >= BOLT_TIME) {
                this.layer.removeChild(this.bolt.graphics);
                this.bolt.graphics.destroy();
                this.bolt = undefined;
                this.pause = _.random(7, 16, true);
            }

            return;
        }

        this.pause -= step;

        if (this.pause > 0) {
            return;
        }

        const graphics = new Graphics();
        const points = [[_.random(0.1, 0.9, true) * this.width, -20]];
        const end = _.random(0.25, 0.7, true) * this.height;

        while (_.last(points)[1] < end) {
            const [x, y] = _.last(points);

            points.push([x + _.random(-45, 45), y + _.random(25, 60)]);
        }

        [[16, 0.12], [7, 0.3], [2.5, 1]].forEach(([size, alpha]) => {
            graphics.lineStyle(size, size < 3 ? 0xffffff : this.kind.bolts, alpha);
            graphics.moveTo(...points[0]);
            points.slice(1).forEach(point => graphics.lineTo(...point));
        });

        graphics.blendMode = BLEND_MODES.ADD;
        this.layer.addChild(graphics);
        this.bolt = { graphics, age: 0 };
    }

    destroy() {
        this.kind = undefined;
        this.layer.destroy({ children: true });
        this.line.destroy(true);
    }
}
