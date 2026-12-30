import Effects from './Effects';

/**
 * Three layers of stars which move at a different speed, so the space gets a
 * depth. The stars are painted once, after that only the layers are moved.
 */
const SIZE = 512;
const LAYERS = [
    { count: 70, radius: 0.7, speed: 0.08 },
    { count: 32, radius: 1.1, speed: 0.2 },
    { count: 9, radius: 1.7, speed: 0.4 }
];
const COLORS = ['#ffffff', '#cfe4ff', '#ffe9c4', '#9fd0ff'];
const METEOR_DELAY = [9000, 26000];

const paint = ({ count, radius }) => {
    const canvas = document.createElement('canvas');

    canvas.width = SIZE;
    canvas.height = SIZE;

    const context = canvas.getContext('2d');

    _.times(count, () => {
        const size = radius * _.random(0.6, 1.2, true);
        const x = _.random(4, SIZE - 4);
        const y = _.random(4, SIZE - 4);

        context.fillStyle = _.sample(COLORS);
        context.shadowColor = context.fillStyle;
        context.shadowBlur = size * 4;
        context.globalAlpha = _.random(0.45, 0.95, true);
        context.beginPath();
        context.arc(x, y, size, 0, Math.PI * 2);
        context.fill();
    });

    return canvas;
};

export default class StarField {
    constructor(host) {
        this.x = 0;
        this.y = 0;
        this.element = document.createElement('div');
        this.element.className = 'star-field';
        this.element.setAttribute('aria-hidden', 'true');

        this.layers = LAYERS.map((options, index) => {
            const layer = document.createElement('canvas');

            layer.className = `star-layer star-layer-${index + 1}`;
            layer.pattern = paint(options);
            this.element.appendChild(layer);

            return layer;
        });

        host.insertBefore(this.element, host.firstChild);
        this.resize();
        this.resized = _.debounce(() => this.resize(), 200);
        window.addEventListener('resize', this.resized);
        this.planMeteor();
    }

    /**
     * The canvas needs far less memory than a background in the resolution of the phone.
     */
    resize() {
        const { clientWidth, clientHeight } = this.element;

        this.layers.forEach(layer => {
            /* eslint-disable no-param-reassign */
            layer.width = clientWidth + SIZE;
            layer.height = clientHeight + SIZE;
            /* eslint-enable no-param-reassign */

            const context = layer.getContext('2d');

            context.fillStyle = context.createPattern(layer.pattern, 'repeat');
            context.fillRect(0, 0, layer.width, layer.height);
        });
    }

    /**
     * Move the stars by these pixels of the foreground.
     */
    moveBy(x, y) {
        if (Effects.isOff()) {
            return;
        }

        this.x += x;
        this.y += y;

        this.layers.forEach((layer, index) => {
            const { speed } = LAYERS[index];
            // The pattern repeats itself, so the layer never has to go further.
            const left = (((this.x * speed) % SIZE) - SIZE) % SIZE;
            const top = (((this.y * speed) % SIZE) - SIZE) % SIZE;

            layer.style.transform = `translate3d(${left}px, ${top}px, 0)`;
        });
    }

    planMeteor() {
        this.timeout = setTimeout(() => {
            if (Effects.isHigh() && !document.hidden) {
                this.meteor();
            }

            this.planMeteor();
        }, _.random(...METEOR_DELAY));
    }

    meteor() {
        const meteor = document.createElement('i');

        meteor.className = 'star-meteor';
        meteor.style.left = `${_.random(10, 95)}%`;
        meteor.style.top = `${_.random(0, 45)}%`;
        meteor.addEventListener('animationend', () => meteor.remove());
        this.element.appendChild(meteor);
    }

    destroy() {
        clearTimeout(this.timeout);
        this.resized.cancel();
        window.removeEventListener('resize', this.resized);
        this.element.remove();
    }
}
