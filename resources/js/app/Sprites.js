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

    // The higher images begin over the tile.
    levelLift: LEVEL_SIZE.height - 200,

    levelFrame({ column, row }) {
        return new Rectangle(
            column * LEVEL_SIZE.width,
            row * LEVEL_SIZE.height,
            LEVEL_SIZE.width,
            LEVEL_SIZE.height
        );
    },

    hitArea: new Polygon([
        0, 120,
        160, 40,
        320, 120,
        160, 200
    ]),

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
