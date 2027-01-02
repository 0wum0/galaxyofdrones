import {
    BLEND_MODES, Container, Rectangle, Sprite, Texture
} from 'pixi.js';

import {
    EPICS, FLAGS, MONUMENTS, WORLDS
} from './decorItems';
import Effects from './Effects';

const MONUMENT = { size: 240, x: 1330, y: 948 };
const EPIC = {
    width: 300, height: 340, columns: 5, frames: 20, speed: 10, x: 1385, y: 1015
};
const FLAG = {
    width: 160, height: 240, frames: 8, speed: 9, x: 515, y: 935
};
const SIZES = {
    'decor-monument': MONUMENT.size * MONUMENTS.length,
    'decor-world': MONUMENT.size * WORLDS.length,
    'decor-flag': FLAG.width * FLAG.frames
};

/**
 * The monument, the lights and the flag of the planet. The images are only
 * loaded if something of them stands there.
 */
export default class SurfaceDecor {
    constructor(width, height, imagePath) {
        this.width = width;
        this.height = height;
        this.imagePath = imagePath;
        this.ground = new Container();
        this.lights = new Container();
        this.moving = [];
        this.ground.interactiveChildren = false;
        this.lights.interactiveChildren = false;
    }

    update(decor) {
        const key = JSON.stringify(decor || {});

        if (this.key === key) {
            return;
        }

        const { monument, light, flag } = decor || {};

        this.key = key;
        this.moving = [];
        this.light = undefined;
        this.ground.removeChildren().forEach(sprite => sprite.destroy());
        this.lights.removeChildren().forEach(sprite => sprite.destroy());

        if (flag) {
            this.move(FLAG, _.times(FLAG.frames, index => this.texture('decor-flag', new Rectangle(
                index * FLAG.width, FLAGS.indexOf(flag) * FLAG.height, FLAG.width, FLAG.height
            ))));
        }

        if (EPICS.includes(monument)) {
            this.move(EPIC, _.times(EPIC.frames, index => this.texture(`decor-epic-${monument}`, new Rectangle(
                (index % EPIC.columns) * EPIC.width,
                Math.floor(index / EPIC.columns) * EPIC.height,
                EPIC.width,
                EPIC.height
            ))));
        } else if (monument) {
            const isWorld = WORLDS.includes(monument);

            this.stand(this.texture(isWorld ? 'decor-world' : 'decor-monument', new Rectangle(
                (isWorld ? WORLDS : MONUMENTS).indexOf(monument) * MONUMENT.size,
                0,
                MONUMENT.size,
                MONUMENT.size
            )), MONUMENT);
        }

        if (light) {
            this.light = new Sprite(Texture.from(`${this.imagePath}/decor-light-${light}.webp`));
            this.light.width = this.width;
            this.light.height = this.height;
            this.light.blendMode = BLEND_MODES.ADD;
            this.lights.addChild(this.light);
        }
    }

    move({ speed, ...place }, frames) {
        this.moving.push({ frames, speed, sprite: this.stand(frames[0], place) });
    }

    stand(texture, { x, y }) {
        const sprite = new Sprite(texture);

        sprite.anchor.set(0.5, 1);
        sprite.position.set(x, y);

        return this.ground.addChild(sprite);
    }

    texture(name, frame) {
        const { baseTexture } = Texture.from(`${this.imagePath}/${name}.webp`);
        const key = `${name}-${frame.x}-${frame.y}`;
        // A CDN may deliver a smaller image than the original one.
        const resize = () => baseTexture.setResolution(
            baseTexture.realWidth / (SIZES[name] || EPIC.width * EPIC.columns)
        );

        this.textures = this.textures || {};

        if (!this.textures[key]) {
            if (baseTexture.valid) {
                resize();
            } else {
                baseTexture.once('loaded', resize);
            }

            this.textures[key] = new Texture(baseTexture, frame);
        }

        return this.textures[key];
    }

    animate(time, tint) {
        this.ground.children.forEach(sprite => { sprite.tint = tint; });

        if (Effects.isOff()) {
            return;
        }

        this.moving.forEach(item => {
            item.sprite.texture = item.frames[Math.floor(time * item.speed) % item.frames.length];
        });

        if (this.light) {
            this.light.alpha = 0.78 + Math.sin(time * 1.7) * 0.22;
        }
    }
}
