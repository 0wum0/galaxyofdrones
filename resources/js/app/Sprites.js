import { Polygon, Rectangle } from 'pixi.js';

// The buildings with a higher level have an own image, the mine one for every resource.
const LEVEL_SIZE = { width: 320, height: 300, columns: 8 };
const MINE = 2;
const OTHERS = [1, 3, 4, 5, 6, 7, 8, 9, 10];

// From this level on the building has the bigger image, the highest one is golden.
export const LEVELS = [10, 8, 4];

// The golden images fill the free places of the sheet.
const GOLD = 4;
const GOLD_MINE_ROW = 5;
const GOLD_CELLS = [[2, 4], [3, 4], [4, 4], [5, 4], [6, 4], [7, 4], [7, 5], [7, 0], [7, 1]];

// Where the building is in its image: left, top, right and bottom. The shadow is
// not part of it. A new image needs new numbers here.
const BODIES = [
    [...Array(7).fill([44, 47, 198, 282]), [40, 60, 268, 294]],
    [...Array(7).fill([23, 25, 255, 292]), [40, 71, 259, 292]],
    [
        [43, 77, 275, 283], [43, 125, 276, 283], [44, 131, 274, 283], [48, 142, 272, 283],
        [88, 6, 230, 257], [70, 59, 250, 270], [42, 51, 278, 283], [67, 100, 210, 270]
    ],
    [
        [67, 145, 221, 266], [26, 59, 294, 291], [23, 72, 255, 291], [23, 119, 281, 291],
        [59, 133, 293, 290], [94, 14, 226, 256], [51, 82, 228, 279], [22, 23, 298, 290]
    ],
    [
        [50, 60, 259, 279], [50, 71, 250, 278], [16, 56, 304, 295], [13, 72, 264, 295],
        [14, 119, 289, 295], [48, 133, 303, 295], [83, 14, 235, 265], [41, 82, 237, 292]
    ],
    [...Array(7).fill([13, 25, 264, 295]), [12, 23, 307, 295]]
];

// A building may not be bigger than this, otherwise it stands in the next field.
const MAX_BODY = { width: 216, height: 190 };
const CENTER = { x: 160, y: 122 };

const HIT_AREA = [0, 120, 160, 40, 320, 120, 160, 200];

export const levelTier = level => {
    const index = LEVELS.findIndex(minimum => level >= minimum);

    return index < 0 ? 1 : LEVELS.length + 1 - index;
};

/**
 * Get the place of the image in the sheet, a building without an own one has none.
 */
export const levelCell = (building, level, resource = 1) => {
    const tier = levelTier(level);
    const index = OTHERS.indexOf(Number(building));

    if (tier === 1) {
        return undefined;
    }

    if (Number(building) === MINE) {
        return { column: resource - 1, row: tier === GOLD ? GOLD_MINE_ROW : tier - 2 };
    }

    if (index < 0) {
        return undefined;
    }

    if (tier === GOLD) {
        const [column, row] = GOLD_CELLS[index];

        return { column, row };
    }

    const place = index + (tier - 2) * OTHERS.length;

    return {
        column: place % LEVEL_SIZE.columns,
        row: 2 + Math.floor(place / LEVEL_SIZE.columns)
    };
};

export default {
    width: 1920,
    levelWidth: LEVEL_SIZE.width * LEVEL_SIZE.columns,

    /**
     * Get the size and the place of the image, so that the building stands in
     * the middle of its tile.
     */
    levelPlace({ column, row }) {
        const [left, top, right, bottom] = BODIES[row][column];
        const scale = Math.min(
            MAX_BODY.width / (right - left), MAX_BODY.height / (bottom - top), 1
        );
        // The ground of a building is half as deep as it is wide.
        const ground = CENTER.y + ((right - left) * scale) / 4;
        const x = CENTER.x - ((left + right) / 2) * scale;
        const y = ground - bottom * scale;

        return {
            scale,
            x,
            y,
            top: y + top * scale,
            // The tile is still the place to tap.
            hitArea: new Polygon(HIT_AREA.map(
                (value, index) => (value - (index % 2 ? y : x)) / scale
            ))
        };
    },

    levelFrame({ column, row }) {
        return new Rectangle(
            column * LEVEL_SIZE.width,
            row * LEVEL_SIZE.height,
            LEVEL_SIZE.width,
            LEVEL_SIZE.height
        );
    },

    hitArea: new Polygon(HIT_AREA),

    plain: new Rectangle(0, 0, 320, 200),

    resources: {
        1: new Rectangle(320, 0, 320, 200),
        2: new Rectangle(640, 0, 320, 200),
        3: new Rectangle(960, 0, 320, 200),
        4: new Rectangle(1280, 0, 320, 200),
        5: new Rectangle(1600, 0, 320, 200),
        6: new Rectangle(0, 200, 320, 200),
        7: new Rectangle(320, 200, 320, 200)
    },

    buildings: {
        1: new Rectangle(640, 200, 320, 200),
        2: {
            1: new Rectangle(960, 200, 320, 200),
            2: new Rectangle(1280, 200, 320, 200),
            3: new Rectangle(1600, 200, 320, 200),
            4: new Rectangle(0, 400, 320, 200),
            5: new Rectangle(320, 400, 320, 200),
            6: new Rectangle(640, 400, 320, 200),
            7: new Rectangle(960, 400, 320, 200)
        },
        3: new Rectangle(1280, 400, 320, 200),
        4: new Rectangle(1600, 400, 320, 200),
        5: new Rectangle(0, 600, 320, 200),
        6: new Rectangle(320, 600, 320, 200),
        7: new Rectangle(640, 600, 320, 200),
        8: new Rectangle(960, 600, 320, 200),
        9: new Rectangle(1280, 600, 320, 200),
        10: new Rectangle(1600, 600, 320, 200)
    },

    constructions: {
        1: new Rectangle(0, 800, 320, 200),
        2: new Rectangle(320, 800, 320, 200),
        3: new Rectangle(640, 800, 320, 200),
        4: new Rectangle(960, 800, 320, 200),
        5: new Rectangle(1280, 800, 320, 200),
        6: new Rectangle(1600, 800, 320, 200),
        7: new Rectangle(0, 1000, 320, 200),
        8: new Rectangle(320, 1000, 320, 200),
        9: new Rectangle(640, 1000, 320, 200),
        10: new Rectangle(960, 1000, 320, 200)
    }
};
