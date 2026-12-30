/**
 * All suns and planets of the galaxy. They are sorted into cells, so only the
 * visible part is painted.
 */
const CELL = 2048;
const KIND_SUN = 0;
// How many numbers belong to one object for the graphics card.
const NUMBERS = 8;
const LIGHTS = {
    current: 1, friendly: 1, ally: 0.95, capital: 0.95, hostile: 0.85, enemy: 0.4
};

const random = value => {
    const x = Math.sin(value * 127.1 + 311.7) * 43758.5453;

    return x - Math.floor(x);
};

// The most suns are yellow and orange, like in our galaxy.
const sunKind = seed => {
    if (seed < 0.34) return 0;
    if (seed < 0.66) return 1;
    if (seed < 0.8) return 2;

    return seed < 0.91 ? 3 : 4;
};

export default class Objects {
    /**
     * Every object has three numbers: x with the kind and the size, y and the id.
     */
    constructor(buffer) {
        const data = new Uint32Array(buffer);

        this.cells = new Map();
        this.suns = new Map();
        this.planets = new Map();
        this.version = 0;

        for (let i = 0; i < data.length; i += 3) {
            /* eslint-disable no-bitwise */
            const kind = (data[i] >>> 20) & 15;
            const size = (data[i] >>> 24) & 15;

            this.add(data[i] & 0xfffff, data[i + 1], kind, size, data[i + 2]);
            /* eslint-enable no-bitwise */
        }

        this.planets.forEach(planet => this.enlighten(planet));
    }

    static key(x, y) {
        return Math.floor(x / CELL) * 1000 + Math.floor(y / CELL);
    }

    cell(x, y) {
        const key = Objects.key(x, y);

        if (!this.cells.has(key)) {
            this.cells.set(key, { suns: [], planets: [] });
        }

        return this.cells.get(key);
    }

    add(x, y, kind, size, id) {
        const isSun = kind === KIND_SUN;
        const seed = random(id + (isSun ? 0.5 : 0));
        const object = {
            id,
            x,
            y,
            radius: isSun ? 56 * (0.85 + 0.35 * random(id * 3)) : 18 + size * 9.5,
            kind: isSun ? sunKind(random(id * 7)) : kind,
            seed,
            sunX: 0.7,
            sunY: -0.7,
            lights: 0
        };

        (isSun ? this.suns : this.planets).set(id, object);
        this.cell(x, y)[isSun ? 'suns' : 'planets'].push(object);

        return object;
    }

    /**
     * The light comes from the nearest sun.
     */
    enlighten(planet) {
        const suns = [];

        for (let dx = -CELL; dx <= CELL; dx += CELL) {
            for (let dy = -CELL; dy <= CELL; dy += CELL) {
                const cell = this.cells.get(Objects.key(planet.x + dx, planet.y + dy));

                suns.push(...(cell ? cell.suns : []));
            }
        }

        let nearest;
        let least = Infinity;

        suns.forEach(sun => {
            const distance = Math.hypot(sun.x - planet.x, sun.y - planet.y);

            if (distance < least) {
                least = distance;
                nearest = sun;
            }
        });

        if (nearest && least > 0) {
            /* eslint-disable no-param-reassign */
            planet.sunX = (nearest.x - planet.x) / least;
            planet.sunY = (nearest.y - planet.y) / least;
            /* eslint-enable no-param-reassign */
        }
    }

    /**
     * The map knows who lives there and also the newest planets.
     */
    update(features, images) {
        let isChanged = false;

        features.forEach(({ properties, geometry }) => {
            if (properties.type !== 'planet') {
                return;
            }

            let planet = this.planets.get(properties.id);

            if (!planet) {
                const [x, y] = geometry.coordinates;
                const { id, size, resource_id: resource } = properties;
                const kind = Math.min(7, images[resource] || resource);

                planet = this.add(x, y, kind, (size - 32) / 16, id);
                this.enlighten(planet);
                isChanged = true;
            }

            const lights = LIGHTS[properties.status] || 0;

            if (planet.lights !== lights) {
                planet.lights = lights;
                isChanged = true;
            }
        });

        this.version += isChanged ? 1 : 0;
    }

    /**
     * Get the objects of this part for the graphics card.
     */
    visible(left, top, right, bottom) {
        const [x1, y1, x2, y2] = [left, top, right, bottom]
            .map(value => Math.floor(value / CELL));
        const key = [x1, y1, x2, y2, this.version].join(' ');

        if (this.key === key) {
            return this.result;
        }

        const suns = [];
        const planets = [];

        for (let x = Math.max(0, x1); x <= Math.min(999, x2); x += 1) {
            for (let y = Math.max(0, y1); y <= Math.min(999, y2); y += 1) {
                const cell = this.cells.get(x * 1000 + y);

                if (cell) {
                    suns.push(...cell.suns);
                    planets.push(...cell.planets);
                }
            }
        }

        this.key = key;
        this.result = {
            key,
            planets,
            suns: Objects.pack(suns),
            sunCount: suns.length,
            planetData: Objects.pack(planets)
        };

        return this.result;
    }

    static pack(objects) {
        const result = new Float32Array(objects.length * NUMBERS);

        objects.forEach((object, index) => result.set([
            object.x, object.y, object.radius, object.kind,
            object.seed, object.sunX, object.sunY, object.lights
        ], index * NUMBERS));

        return result;
    }
}
