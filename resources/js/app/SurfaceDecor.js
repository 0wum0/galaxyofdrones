import {
    BLEND_MODES, Container, Rectangle, Sprite, Texture
} from 'pixi.js';

import { FLAGS, MONUMENTS } from './decorItems';
import Effects from './Effects';

const MONUMENT = { size: 240, x: 1330, y: 948 };
const FLAG = {
    width: 160, height: 240, frames: 8, speed: 9, x: 515, y: 935
};
const SIZES = {
    'decor-monument': MONUMENT.size * MONUMENTS.length,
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
        this.flag = undefined;
        this.light = undefined;
        this.ground.removeChildren().forEach(sprite => sprite.destroy());
        this.lights.removeChildren().forEach(sprite => sprite.destroy());

        if (flag) {
            this.frames = _.times(FLAG.frames, index => this.texture('decor-flag', new Rectangle(
                index * FLAG.width, FLAGS.indexOf(flag) * FLAG.height, FLAG.width, FLAG.height
            )));
            this.flag = this.stand(this.frames[0], FLAG);
        }

        if (monument) {
            this.stand(this.texture('decor-monument', new Rectangle(
                MONUMENTS.indexOf(monument) * MONUMENT.size, 0, MONUMENT.size, MONUMENT.size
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
        const resize = () => baseTexture.setResolution(baseTexture.realWidth / SIZES[name]);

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

    animate(time) {
        if (Effects.isOff()) {
            return;
        }

        if (this.flag) {
            this.flag.texture = this.frames[Math.floor(time * FLAG.speed) % FLAG.frames];
        }

        if (this.light) {
            this.light.alpha = 0.78 + Math.sin(time * 1.7) * 0.22;
        }
    }
}
