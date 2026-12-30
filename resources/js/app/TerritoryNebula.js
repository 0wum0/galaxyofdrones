import { CELL } from './TerritoryShapes';

/**
 * The area of an alliance as a cloud of its color, for all browsers which show
 * the painted galaxy of the server.
 */
// How much space one pixel covers, and the largest picture.
const STEP = 14;
const MAX_SIZE = 560;
// The wind tears the edge.
const TEAR = 420;
const PADDING = 480;

const soft = (low, high, value) => {
    const share = Math.max(0, Math.min(1, (value - low) / (high - low)));

    return share * share * (3 - 2 * share);
};

const sampler = ({ data, width, height }) => (x, y, period) => {
    const px = (((x / period) % 1) + 1) % 1;
    const py = (((y / period) % 1) + 1) % 1;
    const at = (Math.floor(py * height) * width + Math.floor(px * width)) * 4;

    return (data[at] * 0.45 + data[at + 1] * 0.55 + data[at + 2] * 0.5) / 255;
};

/**
 * Get the numbers of the cloud which every area uses.
 */
export const loadGas = url => new Promise((resolve, reject) => {
    const picture = new Image();

    picture.onload = () => {
        const canvas = document.createElement('canvas');
        const context = canvas.getContext('2d');

        canvas.width = 512;
        canvas.height = 512;
        context.drawImage(picture, 0, 0, 512, 512);
        resolve(sampler(context.getImageData(0, 0, 512, 512)));
    };
    picture.onerror = () => reject(new Error(url));
    picture.src = url;
});

export default ({ rings: [ring], cells }, color, gas) => {
    const xs = ring.map(([x]) => x);
    const ys = ring.map(([, y]) => y);
    const [left, right] = [Math.min(...xs) - PADDING, Math.max(...xs) + PADDING];
    const [top, bottom] = [Math.min(...ys) - PADDING, Math.max(...ys) + PADDING];
    const step = Math.max(STEP, Math.max(right - left, bottom - top) / MAX_SIZE);
    const canvas = document.createElement('canvas');

    canvas.width = Math.ceil((right - left) / step);
    canvas.height = Math.ceil((bottom - top) / step);

    const context = canvas.getContext('2d');
    const picture = context.createImageData(canvas.width, canvas.height);
    const ink = [1, 3, 5].map(at => parseInt(color.substr(at, 2), 16) / 255);
    const bright = Math.max(0.2, ...ink);
    const cell = (column, row) => Math.max(0, cells.get(`${column},${row}`) || 0);

    const strengthAt = (x, y) => {
        const column = Math.floor(x / CELL);
        const row = Math.floor(y / CELL);
        const across = soft(0, 1, x / CELL - column);
        const down = soft(0, 1, y / CELL - row);

        return (cell(column, row) * (1 - across) + cell(column + 1, row) * across) * (1 - down)
            + (cell(column, row + 1) * (1 - across) + cell(column + 1, row + 1) * across) * down;
    };

    for (let py = 0; py < canvas.height; py += 1) {
        for (let px = 0; px < canvas.width; px += 1) {
            const x = left + px * step;
            const y = top + py * step;
            const wind = gas(x, y, 3100) - 0.35;
            const other = gas(-y, x, 2700) - 0.35;
            const at = strengthAt(x + wind * TEAR, y + other * TEAR);

            if (at > 0.02) {
                const back = gas(x + other * 300, y + wind * 300, 1700);
                const front = gas(y + wind * 240, -x, 1150);
                const fine = gas(x + back * 200, -y + front * 200, 430);
                const strength = at + (front + fine - 0.7) * 0.18;
                const near = soft(0.02, 0.12, at);
                const inside = soft(0.04, 0.5, strength) * near;
                const rim = Math.exp(-((strength - 0.3) ** 2) * 75) * near;
                const light = inside * (0.12 + 0.42 * back + 0.5 * front * (0.4 + fine))
                    + rim * (0.04 + 0.45 * fine);
                // Deep in the back, bright in the front.
                const tone = 0.42 + 0.5 * front + 0.45 * fine;
                const white = Math.max(0, front * fine - 0.14) * 0.6 * inside;
                const place = (py * canvas.width + px) * 4;

                ink.forEach((value, index) => {
                    const shade = (value / bright) * tone + white;

                    picture.data[place + index] = 255 * Math.min(1, shade);
                });
                picture.data[place + 3] = 255 * Math.min(0.75, light * 1.35);
            }
        }
    }

    context.putImageData(picture, 0, 0);

    return {
        url: canvas.toDataURL(),
        bounds: [
            [left, top], [left + canvas.width * step, top + canvas.height * step]
        ]
    };
};
