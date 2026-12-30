/**
 * The borders of the alliances, the range of the sensors and the ways of the
 * fleets. The graphics card paints them together with the galaxy, so they never
 * end at the edge of the screen while the player moves the map.
 */
const NUMBERS = 10;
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
 * One line has the start, the end, the color, the width of the border and the
 * length up to its start. A width of zero is a way.
 */
const pushLine = (data, points, color, width) => {
    let length = 0;

    for (let i = 1; i < points.length; i += 1) {
        const [ax, ay] = points[i - 1];
        const [bx, by] = points[i];

        data.push(ax, ay, bx, by, ...color, width, length, 0);
        length += Math.hypot(bx - ax, by - ay);
    }
};

export default class Overlay {
    constructor() {
        this.borders = [];
        this.ways = [];
        this.circles = new Float32Array(0);
        this.version = 0;
    }

    /**
     * @param {Array} areas the color and the closed lines of every alliance
     */
    setBorders(areas) {
        this.borders = [];
        areas.forEach(({ color, rings }) => rings.forEach(
            ring => pushLine(this.borders, ring.concat([ring[0]]), parse(color), 1)
        ));
        this.pack();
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

                properties.path.forEach(part => pushLine(this.ways, part, color, 0));
            } else if (geometry.type === 'LineString') {
                pushLine(this.ways, geometry.coordinates, COLORS.expedition, 0);
            }
        });

        this.circles = new Float32Array(circles.slice(0, MAX_CIRCLES).flat());
        this.pack();
    }

    pack() {
        this.lines = new Float32Array(this.borders.concat(this.ways));
        this.version += 1;
    }

    get lineCount() {
        return this.lines ? this.lines.length / NUMBERS : 0;
    }

    get circleCount() {
        return this.circles.length / 3;
    }
}
