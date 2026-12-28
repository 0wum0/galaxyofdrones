import Effects from './Effects';
import StarField from './StarField';

// How far the stars drift in a second.
const SPEED = 60;

/**
 * Let the stars behind the login drift by.
 */
export default {
    start() {
        const scene = document.querySelector('.start-scene');

        if (!scene) {
            return;
        }

        const field = new StarField(scene);
        let last = 0;

        // The picture with the planet is behind the stars.
        scene.insertBefore(scene.querySelector('.start-scene-bg'), scene.firstChild);

        const animate = time => {
            requestAnimationFrame(animate);

            if (Effects.isHigh()) {
                field.moveBy((Math.min(100, time - last) / 1000) * SPEED, 0);
            }

            last = time;
        };

        animate(0);
    }
};
