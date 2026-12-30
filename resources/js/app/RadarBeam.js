/**
 * The beam of the radar. A small canvas is stretched to the size of the sensors, so
 * the graphics chip only needs one small picture. A gradient of the styles would be
 * painted in the full size and the map would flicker on the phones.
 */
const SIZE = 256;

export default () => {
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d');
    const middle = SIZE / 2;

    canvas.width = SIZE;
    canvas.height = SIZE;

    if (context.createConicGradient) {
        const gradient = context.createConicGradient(-Math.PI / 2, middle, middle);

        gradient.addColorStop(0, 'rgba(127, 212, 255, 0)');
        gradient.addColorStop(0.83, 'rgba(127, 212, 255, 0)');
        gradient.addColorStop(0.997, 'rgba(127, 212, 255, 0.18)');
        gradient.addColorStop(1, 'rgba(127, 212, 255, 0)');
        context.fillStyle = gradient;
        context.beginPath();
        context.arc(middle, middle, middle, 0, Math.PI * 2);
        context.fill();
    }

    return canvas;
};
