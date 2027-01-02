import {
    BLEND_MODES, Container, Graphics, Sprite, Texture
} from 'pixi.js';

import Effects from './Effects';
import Weather from './Weather';

/**
 * Everything which moves on the planet: smoke, lights, sparks at the building
 * sites, drones between the buildings, the change of day and night and the
 * weather.
 */
const MAX_STARS = 5;
const DAY_LENGTH = 600;
const TILE = { x: 160, y: 120 };
const MAX_PARTICLES = { high: 260, low: 80, off: 0 };
const HOVER_DRONES = { high: 5, low: 2, off: 0 };
const FLY_HEIGHT = 95;
// The drones at the building sites: how many sites, and how many at each.
const BUILDERS = { high: [4, 2], low: [2, 1], off: [0, 0] };

// Where the smoke and the lights come from, measured in the tile.
const SMOKE = {
    2: [[160, 45]], 3: [[178, 12]], 5: [[190, 22]], 8: [[95, 45], [225, 95]]
};
const LIGHTS = {
    1: [[163, 24]],
    4: [[34, 20], [190, 8]],
    5: [[216, 4]],
    6: [[159, 6]],
    7: [[170, 4]],
    8: [[215, 6]],
    9: [[150, 48]],
    10: [[165, 42]]
};

// The colors which are laid over the planet: midday, evening, night, morning.
const SKY = [
    [0, [255, 255, 255]], [0.4, [255, 255, 255]],
    [0.5, [255, 196, 158]], [0.58, [122, 130, 196]],
    [0.85, [104, 116, 186]], [0.94, [255, 214, 196]], [1, [255, 255, 255]]
];

const glowCanvas = (size, stops) => {
    const canvas = document.createElement('canvas');

    canvas.width = size;
    canvas.height = size;

    const context = canvas.getContext('2d');
    const half = size / 2;
    const gradient = context.createRadialGradient(half, half, 0, half, half, half);

    stops.forEach(([position, alpha]) => {
        gradient.addColorStop(position, `rgba(255,255,255,${alpha})`);
    });
    context.fillStyle = gradient;
    context.fillRect(0, 0, size, size);

    return canvas;
};

const removeShip = ({ body, shadow }) => {
    body.destroy({ children: true });
    shadow.destroy();
};

const mix = (from, to, share) => from.map((value, index) => value + (to[index] - value) * share);
const toHex = ([red, green, blue]) => (
    Math.round(red) * 65536 + Math.round(green) * 256 + Math.round(blue)
);

export default class SurfaceLife {
    constructor(width, height, imagePath) {
        this.width = width;
        this.height = height;
        this.imagePath = imagePath;
        this.sites = [];
        this.particles = [];
        this.pool = [];
        this.drones = [];
        this.lights = [];
        this.builders = [];
        this.time = 0;
        this.flyover = 6;
        this.isReady = false;
        this.tint = 0xffffff;

        this.glow = Texture.from(glowCanvas(64, [[0, 1], [0.25, 0.55], [1, 0]]));
        this.puff = Texture.from(glowCanvas(64, [[0, 0.55], [0.5, 0.3], [1, 0]]));

        // The sky is over the buildings, but the lights shine through the night.
        this.sky = new Graphics();
        this.sky.beginFill(0xffffff).drawRect(0, 0, width, height).endFill();
        this.sky.blendMode = BLEND_MODES.MULTIPLY;
        this.smokeLayer = new Container();
        this.lightLayer = new Container();
        this.droneLayer = new Container();
        this.sparkLayer = new Container();
        this.weather = new Weather(width, height, this.glow, this.puff);
        this.layers = [
            this.smokeLayer, this.sky, this.lightLayer, this.sparkLayer, this.droneLayer,
            this.weather.layer
        ];
        // They are in front of the names of the buildings.
        this.front = [this.droneLayer, this.weather.layer];
        this.layers.forEach(layer => { layer.interactiveChildren = false; });
    }

    /**
     * The buildings with their position on the planet.
     */
    update(sites, seed, kind) {
        const key = [seed, kind, Effects.level].join();

        // The rain does not start again because of a new building.
        if (this.weatherKey !== key) {
            this.weatherKey = key;
            this.weather.update(kind, seed);
        }

        this.sites = sites;
        this.seed = seed;
        this.isReady = true;
        this.createLights();
        this.createDrones();
        this.createBuilders();
    }

    createLights() {
        this.lightLayer.removeChildren().forEach(light => light.destroy());
        this.lights = [];

        if (Effects.isOff()) {
            return;
        }

        this.sites.filter(site => site.image).forEach(site => {
            if (site.stars) {
                this.lights.push(...this.masterwork(site));
            }

            const windows = this.light(site.x + TILE.x, site.y + TILE.y - 20, 0x4fc3ff, 3.4);

            this.lights.push({ sprite: windows, type: 'window', phase: Math.random() * 6 });

            // The higher levels have an own image, so only the top still fits.
            _.forEach(LIGHTS[site.image], ([x, y]) => {
                const color = site.image % 2 ? 0xff5040 : 0x7fe0ff;
                const left = site.top === undefined ? x : TILE.x;
                const top = site.top === undefined ? y : site.top;

                this.lights.push({
                    sprite: this.light(site.x + left, site.y + top, color, 0.42),
                    type: 'blink',
                    phase: Math.random() * 6
                });
            });
        });
    }

    /**
     * The golden light of a masterwork, the last star brings a beam to the sky.
     */
    masterwork({
        x, y, top, stars
    }) {
        const aura = this.light(x + TILE.x, y + TILE.y + 8, 0xffb52e, 4.6);

        aura.scale.y = 2.3;

        const lights = [{
            sprite: aura, type: 'aura', strength: 0.16 + stars * 0.05, phase: x
        }];

        if (stars >= MAX_STARS) {
            const height = 300;
            const beam = this.light(x + TILE.x, y + (top || 0) + 20 - height / 2, 0xffd98a, 0.9);

            beam.scale.y = height / 40;
            lights.push({
                sprite: beam, type: 'aura', strength: 0.5, phase: x
            });
        }

        return lights;
    }

    light(x, y, color, scale) {
        const sprite = new Sprite(this.glow);

        sprite.anchor.set(0.5);
        sprite.position.set(x, y);
        sprite.scale.set(scale);
        sprite.tint = color;
        sprite.blendMode = BLEND_MODES.ADD;
        this.lightLayer.addChild(sprite);

        return sprite;
    }

    createDrones() {
        const places = this.sites.filter(site => site.image);
        const count = Math.min(HOVER_DRONES[Effects.level], places.length > 1 ? 8 : 0);

        while (this.drones.length > count) {
            removeShip(this.drones.pop());
        }

        while (this.drones.length < count) {
            this.drones.push(this.createDrone(_.sample(places)));
        }
    }

    createBuilders() {
        this.builders.forEach(({ drone, beam }) => {
            removeShip(drone);
            beam.destroy();
        });

        const [siteCount, count] = BUILDERS[Effects.level];
        const sites = _.take(this.sites.filter(({ isSite }) => isSite), siteCount);

        this.builders = _.flatMap(sites, site => _.times(count, index => {
            const beam = new Sprite(this.weather.line);

            beam.anchor.set(0, 0.5);
            beam.tint = 0x9fe4ff;
            beam.blendMode = BLEND_MODES.ADD;
            this.sparkLayer.addChild(beam);

            return {
                site,
                beam,
                drone: this.createDrone(site),
                angle: index * Math.PI + (site.x % 6)
            };
        }));
    }

    /**
     * Where the welding of the site happens right now.
     */
    weldingPoint(site) {
        const slot = Math.floor(this.time * 0.6 + site.x);

        return [
            site.x + TILE.x + ((slot * 37) % 90) - 45,
            site.y + TILE.y - 10 - ((slot * 23) % 45)
        ];
    }

    isWelding(site) {
        return Math.sin(this.time * 1.7 + site.x) + Math.sin(this.time * 4.3 + site.y) >= -0.4;
    }

    /**
     * They circle around the site and weld from the air.
     */
    moveBuilders(step) {
        this.builders.forEach(builder => {
            const { site, drone, beam } = builder;

            builder.angle += step * 0.55;

            const x = site.x + TILE.x + Math.cos(builder.angle) * 88;
            const y = site.y + TILE.y - 78 + Math.sin(builder.angle) * 30
                + Math.sin(this.time * 2.1 + drone.phase) * 4;
            const [targetX, targetY] = this.weldingPoint(site);

            drone.body.position.set(x, y);
            drone.body.rotation = -Math.sin(builder.angle) * 0.14;
            drone.body.tint = this.tint;
            drone.body.children[0].alpha = 0.6 + 0.3 * Math.sin(this.time * 14 + drone.phase);
            drone.shadow.position.set(x + 10, site.y + TILE.y + Math.sin(builder.angle) * 30 + 14);

            beam.position.set(x, y + 8);
            beam.rotation = Math.atan2(targetY - y - 8, targetX - x);
            beam.scale.set(Math.hypot(targetX - x, targetY - y - 8) / 64, 0.7);
            beam.alpha = this.isWelding(site)
                ? 0.5 + 0.25 * Math.sin(this.time * 9 + drone.phase)
                : 0;
        });
    }

    createDrone(place) {
        const shadow = new Sprite(this.puff);
        const body = new Sprite(Texture.from(`${this.imagePath}/unit-13-sm.webp`));
        const engine = new Sprite(this.glow);

        shadow.anchor.set(0.5);
        shadow.tint = 0x000000;
        shadow.scale.set(0.6, 0.28);
        body.anchor.set(0.5);
        body.scale.set(0.36);
        engine.anchor.set(0.5);
        engine.tint = 0x6fd8ff;
        engine.blendMode = BLEND_MODES.ADD;
        engine.scale.set(0.4, 0.22);
        engine.y = 12;
        body.addChild(engine);
        this.droneLayer.addChild(shadow, body);

        return {
            body,
            shadow,
            x: place.x + TILE.x,
            y: place.y + TILE.y,
            wait: Math.random() * 4,
            phase: Math.random() * 6
        };
    }

    /**
     * @param seconds the time since the last picture
     */
    animate(seconds) {
        if (!this.isReady) {
            return;
        }

        const step = Math.min(seconds, 0.1);

        this.time += step;

        const night = this.updateSky();

        this.updateLights(night);
        this.emit(step);
        this.moveParticles(step);
        this.moveDrones(step);
        this.moveBuilders(step);
        this.weather.animate(step);
        this.flyOver(step);
    }

    /**
     * Every planet has an own time of day.
     */
    updateSky() {
        if (Effects.isOff()) {
            this.sky.visible = false;
            this.tint = 0xffffff;

            return 0;
        }

        const now = (Date.now() / 1000 / DAY_LENGTH + (this.seed % 17) / 17) % 1;
        const index = _.findIndex(SKY, ([start]) => start > now);
        const [start, from] = SKY[index - 1];
        const [end, to] = SKY[index];
        const color = mix(from, to, (now - start) / (end - start));

        this.sky.tint = toHex(color);
        this.sky.visible = color[0] + color[1] + color[2] < 760;
        // What is in front of the names is not under the sky.
        this.tint = this.sky.visible ? this.sky.tint : 0xffffff;

        return 1 - color[0] / 255;
    }

    updateLights(night) {
        this.lights.forEach(({
            sprite, type, phase, strength
        }) => {
            if (type === 'aura') {
                sprite.alpha = strength * (0.8 + 0.2 * Math.sin(this.time * 1.6 + phase));
            } else if (type === 'window') {
                sprite.alpha = night * (0.55 + 0.08 * Math.sin(this.time * 1.3 + phase));
                sprite.visible = sprite.alpha > 0.02;
            } else {
                const wave = Math.sin(this.time * 2.4 + phase);

                sprite.alpha = Math.max(0.08, wave ** 3) * (0.7 + night);
            }
        });
    }

    emit(step) {
        const share = Effects.isHigh() ? 1 : 0.4;

        if (Effects.isOff()) {
            return;
        }

        this.sites.forEach(site => {
            if (site.stars && Math.random() < step * site.stars * 0.5 * share) {
                this.glitter(site);
            }

            if (site.isSite) {
                this.sparks(site, step, share);
            } else {
                _.forEach(SMOKE[site.image], ([x, y]) => {
                    if (Math.random() < step * 6 * share) {
                        const top = site.top === undefined ? y : site.top + 14;

                        this.smoke(site.x + x, site.y + top);
                    }
                });
            }
        });
    }

    /**
     * Golden sparks rise from a masterwork.
     */
    glitter({ x, y }) {
        this.add(this.sparkLayer, this.glow, {
            x: x + TILE.x + _.random(-80, 80, true),
            y: y + TILE.y + _.random(-20, 30, true),
            vx: _.random(-4, 4, true),
            vy: _.random(-38, -20, true),
            life: _.random(1.6, 2.8, true),
            scale: _.random(0.08, 0.16, true),
            grow: -0.03,
            alpha: 1,
            tint: _.sample([0xffd35c, 0xfff1c2]),
            isLight: true
        });
    }

    smoke(x, y) {
        this.add(this.smokeLayer, this.puff, {
            x: x + _.random(-4, 4, true),
            y,
            vx: _.random(5, 13, true),
            vy: _.random(-24, -14, true),
            life: _.random(2.4, 3.8, true),
            scale: 0.28,
            grow: 0.62,
            alpha: 0.75,
            tint: _.sample([0xb8c4d0, 0x93a1b0, 0xd7dee6])
        });
    }

    /**
     * The welding pauses from time to time.
     */
    sparks(site, step, share) {
        if (!this.isWelding(site)) {
            return;
        }

        const [x, y] = this.weldingPoint(site);
        const count = Math.random() < step * 60 * share ? 3 : 0;

        _.times(count, () => this.add(this.sparkLayer, this.glow, {
            x,
            y,
            vx: _.random(-70, 70, true),
            vy: _.random(-110, -20, true),
            gravity: 260,
            life: _.random(0.4, 1, true),
            scale: _.random(0.08, 0.18, true),
            grow: 0,
            alpha: 1,
            tint: _.sample([0xffffff, 0xffe08a, 0xffb347]),
            isLight: true
        }));

        if (Math.random() < step * 22 * share) {
            this.add(this.sparkLayer, this.glow, {
                x,
                y,
                vx: 0,
                vy: 0,
                life: 0.09,
                scale: _.random(0.5, 1.1, true),
                grow: 0,
                alpha: 0.85,
                tint: 0xa8dcff,
                isLight: true
            });
        }
    }

    add(layer, texture, values) {
        if (this.particles.length >= MAX_PARTICLES[Effects.level]) {
            return;
        }

        const sprite = this.pool.pop() || new Sprite();

        sprite.texture = texture;
        sprite.anchor.set(0.5);
        sprite.tint = values.tint;
        sprite.blendMode = values.isLight ? BLEND_MODES.ADD : BLEND_MODES.NORMAL;
        layer.addChild(sprite);
        this.particles.push({ ...values, sprite, age: 0 });
    }

    moveParticles(step) {
        this.particles = this.particles.filter(item => {
            item.age += step;

            if (item.age >= item.life) {
                item.sprite.parent.removeChild(item.sprite);
                this.pool.push(item.sprite);

                return false;
            }

            item.vy += (item.gravity || 0) * step;
            item.x += item.vx * step;
            item.y += item.vy * step;

            const share = item.age / item.life;

            item.sprite.position.set(item.x, item.y);
            item.sprite.scale.set(item.scale + item.grow * share);
            item.sprite.alpha = item.alpha * (1 - share);

            return true;
        });
    }

    moveDrones(step) {
        const places = this.sites.filter(site => site.image);

        this.drones.forEach(drone => {
            if (drone.wait > 0) {
                drone.wait -= step;

                if (drone.wait <= 0) {
                    const goal = _.sample(places);

                    drone.goal = {
                        x: goal.x + TILE.x + _.random(-40, 40),
                        y: goal.y + TILE.y + _.random(-15, 25)
                    };
                }
            } else {
                const x = drone.goal.x - drone.x;
                const y = drone.goal.y - drone.y;
                const distance = Math.hypot(x, y);
                // They start and brake softly.
                const speed = Math.min(95, 14 + distance * 0.9, (drone.speed || 0) + 60 * step);

                drone.speed = speed;

                if (distance < 4) {
                    drone.wait = _.random(1.5, 5, true);
                    drone.speed = 0;
                } else {
                    drone.x += (x / distance) * speed * step;
                    drone.y += (y / distance) * speed * step;
                }

                drone.body.rotation = Math.max(-0.16, Math.min(0.16, (x / 600) * (speed / 95)));
            }

            const height = FLY_HEIGHT + Math.sin(this.time * 1.8 + drone.phase) * 5;

            drone.body.position.set(drone.x, drone.y - height);
            drone.shadow.position.set(drone.x + 14, drone.y + 6);
            drone.body.tint = this.tint;
            drone.body.children[0].alpha = 0.6 + 0.3 * Math.sin(this.time * 14 + drone.phase);
        });
    }

    /**
     * From time to time a big ship crosses the sky.
     */
    flyOver(step) {
        if (!this.ship) {
            this.flyover -= Effects.isHigh() ? step : 0;

            if (this.flyover > 0) {
                return;
            }

            const id = _.sample([10, 11, 12, 15, 18, 19]);
            const body = new Sprite(Texture.from(`${this.imagePath}/unit-${id}.webp`));
            const shadow = new Sprite(body.texture);

            body.anchor.set(0.5);
            shadow.anchor.set(0.5);
            shadow.tint = 0x000000;
            shadow.alpha = 0.28;
            shadow.scale.set(0.8);
            this.droneLayer.addChild(shadow, body);
            this.ship = {
                body,
                shadow,
                x: this.width + 160,
                y: _.random(-this.height * 0.2, this.height * 0.45),
                direction: _.sample([1, -1])
            };

            if (this.ship.direction < 0) {
                this.ship.x = -160;
                body.scale.x = -1;
                shadow.scale.x = -0.8;
            }
        }

        const { ship } = this;

        ship.x -= 150 * step * ship.direction;
        ship.y += 75 * step;
        ship.body.position.set(ship.x, ship.y);
        ship.body.tint = this.tint;
        ship.shadow.position.set(ship.x + 40, ship.y + 190);

        if (ship.x < -200 || ship.x > this.width + 200) {
            removeShip(ship);
            this.ship = undefined;
            this.flyover = _.random(18, 45, true);
        }
    }

    destroy() {
        this.isReady = false;
        this.weather.destroy();
        this.layers = _.without(this.layers, this.weather.layer);
        this.layers.forEach(layer => layer.destroy({ children: true }));
        this.pool.forEach(sprite => sprite.destroy());
        this.glow.destroy(true);
        this.puff.destroy(true);
    }
}
