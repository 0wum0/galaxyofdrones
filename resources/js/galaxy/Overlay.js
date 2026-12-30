/**
 * The areas of the alliances, the range of the sensors and the ways of the
 * fleets. The graphics card paints them together with the galaxy, so they never
 * end at the edge of the screen while the player moves the map.
 */
const NUMBERS = 8;
const MAX_CIRCLES = 400;
const COLORS = {
    own: [0.25, 0.6, 1],
    ally: [0.2, 0.9, 0.6],
    neutral: [0.66, 0.71, 0.76],
    hostile: [1, 0.3, 0.3],
    expedition: [1, 0.75, 0.3]
};
const STRENGTHS = { hostile: 0.55, neutral: 0.4 };

const parse = color => {
    const [, hex] = /^#([0-9a-f]{6})$/i.exec(color) || [];

    return hex ? [0, 2, 4].map(at => parseInt(hex.substr(at, 2), 16) / 255) : COLORS.own;
};

/**
 * One line has the start, the end, the color and the length up to its start.
 */
const pushLine = (data, points, color) => {
    let length = 0;

    for (let i = 1; i < points.length; i += 1) {
        const [ax, ay] = points[i - 1];
        const [bx, by] = points[i];

        data.push(ax, ay, bx, by, ...color, length);
        length += Math.hypot(bx - ax, by - ay);
    }
};

export default class Overlay {
    constructor() {
        this.areas = undefined;
        this.areaVersion = 0;
        this.ways = [];
        this.circles = new Float32Array(0);
        this.version = 0;
    }

    /**
     * Every cell of the map becomes one point of a small picture. It has the color
     * of the alliance, and the alpha is the strength inside of the area.
     *
     * @param {Array} areas the color and the cells of every alliance
     * @param {number} size how large one cell is
     */
    setAreas(areas, size) {
        const points = [];

        areas.forEach(({ color, cells }) => {
            const ink = parse(color);

            cells.forEach((strength, key) => {
                if (strength > 0) {
                    points.push([...key.split(',').map(Number), Math.min(1, strength), ink]);
                }
            });
        });

        this.areas = undefined;
        this.areaVersion += 1;

        if (!points.length) {
            return;
        }

        const range = index => points.reduce(([low, high], point) => [
            Math.min(low, point[index]), Math.max(high, point[index])
        ], [Infinity, -Infinity]);
        const [[left, right], [top, bottom]] = [range(0), range(1)];

        // An empty border, so nothing leaks to the other side.
        const width = right - left + 5;
        const height = bottom - top + 5;
        const pixels = new Uint8Array(width * height * 4);

        points.forEach(([x, y, strength, ink]) => pixels.set(
            [...ink, 1].map(value => Math.round(value * strength * 255)),
            ((y - top + 2) * width + x - left + 2) * 4
        ));

        this.areas = {
            width,
            height,
            pixels,
            // The middle of a point is the corner of the cell.
            place: [(left - 2.5) * size, (top - 2.5) * size, width * size, height * size]
        };
    }

    update(features) {
        const circles = [];

        this.ways = [];

        features.forEach(({ properties, geometry }) => {
            const { type, status } = properties;

            if (type === 'sensor') {
                circles.push([...geometry.coordinates, properties.radius]);
            } else if (type === 'fleet') {
                const strength = STRENGTHS[status] || 1;
                const color = (COLORS[status] || COLORS.neutral).map(value => value * strength);

                properties.path.forEach(part => pushLine(this.ways, part, color));
            } else if (geometry.type === 'LineString') {
                pushLine(this.ways, geometry.coordinates, COLORS.expedition);
            }
        });

        this.circles = new Float32Array(circles.slice(0, MAX_CIRCLES).flat());
        this.pack();
    }

    pack() {
        this.lines = new Float32Array(this.ways);
        this.version += 1;
    }

    get lineCount() {
        return this.lines ? this.lines.length / NUMBERS : 0;
    }

    get circleCount() {
        return this.circles.length / 3;
    }
}
