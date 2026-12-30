/**
 * The borders of the alliances. They wrap around the planets like a skin: every
 * planet and every way between two neighbours radiates, and the border is where
 * the radiation gets weaker than the limit.
 */
export const CELL = 160;
const LIMIT = 0.25;
const PLANET_REACH = 1050;
const WAY_REACH = 680;
// Planets which are further apart do not belong to the same area.
const MAX_WAY = 4600;

const distance = (a, b) => Math.hypot(a[0] - b[0], a[1] - b[1]);

// The same planet always has the same size, but not all planets are equal.
const variance = ([x, y]) => 0.88 + (((x * 7 + y * 13) % 100) / 100) * 0.27;

/**
 * The shortest ways which connect all planets.
 */
const connect = points => {
    const ways = [];
    const best = points.map(() => ({ length: Infinity, from: 0 }));
    const open = new Set(points.keys());
    let current = 0;

    while (open.size) {
        const from = current;
        let next;

        open.delete(from);

        if (best[from].length <= MAX_WAY) {
            ways.push([points[best[from].from], points[from]]);
        }

        open.forEach(index => {
            const length = distance(points[from], points[index]);

            if (length < best[index].length) {
                best[index] = { length, from };
            }

            if (next === undefined || best[index].length < best[next].length) {
                next = index;
            }
        });

        current = next;
    }

    return ways;
};

const radiate = (field, [a, b], reach) => {
    const x = b[0] - a[0];
    const y = b[1] - a[1];
    const square = x * x + y * y;

    const left = Math.floor((Math.min(a[0], b[0]) - reach) / CELL);
    const right = Math.ceil((Math.max(a[0], b[0]) + reach) / CELL);
    const top = Math.floor((Math.min(a[1], b[1]) - reach) / CELL);
    const bottom = Math.ceil((Math.max(a[1], b[1]) + reach) / CELL);

    for (let row = top; row <= bottom; row += 1) {
        for (let column = left; column <= right; column += 1) {
            const px = column * CELL - a[0];
            const py = row * CELL - a[1];
            const part = square ? Math.max(0, Math.min(1, (px * x + py * y) / square)) : 0;
            const ratio = ((px - part * x) ** 2 + (py - part * y) ** 2) / (reach * reach);

            if (ratio < 1) {
                const key = `${column},${row}`;

                field.set(key, (field.get(key) || 0) + (1 - ratio) ** 2);
            }
        }
    }
};

/**
 * Follow the limit through the cells until the line is closed.
 */
const outline = value => {
    const links = new Map();
    const places = new Map();
    const cells = new Set();

    value.forEach((strength, key) => {
        const [column, row] = key.split(',').map(Number);

        [[0, 0], [-1, 0], [0, -1], [-1, -1]].forEach(
            ([x, y]) => cells.add(`${column + x},${row + y}`)
        );
    });

    const at = (column, row) => (value.get(`${column},${row}`) || 0) - LIMIT;

    const cut = (from, to) => {
        const start = at(...from);
        const part = start / (start - at(...to));
        // Both cells next to the edge use the same name for it.
        const name = [from, to].sort((a, b) => a[0] - b[0] || a[1] - b[1]).join('|');

        places.set(name, [
            (from[0] + (to[0] - from[0]) * part) * CELL,
            (from[1] + (to[1] - from[1]) * part) * CELL
        ]);

        return name;
    };

    cells.forEach(key => {
        const [x, y] = key.split(',').map(Number);
        const corners = [[x, y], [x + 1, y], [x + 1, y + 1], [x, y + 1]];
        const inside = corners.map(corner => at(...corner) > 0);

        // The strong side is always on the right hand of the line.
        const entries = [];
        const exits = [];

        corners.forEach((corner, index) => {
            const next = (index + 1) % 4;

            if (inside[index] && !inside[next]) {
                exits.push(cut(corner, corners[next]));
            } else if (!inside[index] && inside[next]) {
                entries.push(cut(corner, corners[next]));
            }
        });

        exits.forEach((name, index) => links.set(name, entries[index]));
    });

    const rings = [];

    while (links.size) {
        const ring = [];
        let [name] = links.keys();

        while (links.has(name)) {
            const next = links.get(name);

            ring.push(places.get(name));
            links.delete(name);
            name = next;
        }

        if (ring.length > 3) {
            rings.push(ring);
        }
    }

    return rings;
};

// The cells leave small corners, so every point moves between its neighbours.
const relax = ring => ring.map((point, index) => {
    const before = ring[(index || ring.length) - 1];
    const next = ring[(index + 1) % ring.length];

    return [0, 1].map(axis => (before[axis] + 2 * point[axis] + next[axis]) / 4);
});

const smooth = ring => _.flatMap(ring, (point, index) => {
    const next = ring[(index + 1) % ring.length];

    return [0.25, 0.75].map(part => [
        point[0] + (next[0] - point[0]) * part,
        point[1] + (next[1] - point[1]) * part
    ]);
});

const area = ring => ring.reduce((sum, [x, y], index) => {
    const next = ring[(index + 1) % ring.length];

    return sum + x * next[1] - next[0] * y;
}, 0) / 2;

const isInside = ([x, y], ring) => ring.reduce((inside, [ax, ay], index) => {
    const [bx, by] = ring[(index + 1) % ring.length];

    return (ay > y) !== (by > y) && x < ((bx - ax) * (y - ay)) / (by - ay) + ax ? !inside : inside;
}, false);

/**
 * Get the areas of all alliances: `{ id, rings, top, cells }`, where the top is a
 * good place for the name and the cells have the strength inside of the area.
 */
export default ({ size, territories }) => {
    const planets = {};

    territories.forEach(({
        x, y, alliance_id: id, planets: points
    }) => {
        planets[id] = (planets[id] || []).concat(
            _.isEmpty(points) ? [[(x + 0.5) * size, (y + 0.5) * size]] : points
        );
    });

    const fields = _.mapValues(planets, points => {
        const field = new Map();

        points.forEach(point => radiate(field, [point, point], PLANET_REACH * variance(point)));
        connect(points).forEach(way => radiate(field, way, WAY_REACH));

        return field;
    });

    return _.flatMap(fields, (field, id) => {
        const others = _.filter(fields, (other, key) => key !== id);
        const own = new Map();

        // Two alliances never overlap, there is always a small gap.
        field.forEach((strength, key) => own.set(key, strength - Math.max(
            0, ...others.map(other => other.get(key) || 0)
        )));

        const rings = outline(own).map(ring => smooth(_.times(6).reduce(relax, ring)));
        const direction = Math.sign(_.maxBy(rings.map(area), Math.abs));

        // The holes turn the other way round.
        return rings.filter(ring => Math.sign(area(ring)) === direction).map(ring => ({
            id,
            cells: own,
            rings: [ring].concat(rings.filter(
                hole => Math.sign(area(hole)) !== direction && isInside(hole[0], ring)
            )),
            top: _.minBy(ring, 1)
        }));
    });
};
