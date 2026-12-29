/**
 * Lets the numbers and charts grow. "t" goes from 0 to 1.
 */
export default {
    data() {
        return { t: 1 };
    },

    beforeDestroy() {
        cancelAnimationFrame(this.frame);
    },

    methods: {
        animate(duration = 900) {
            cancelAnimationFrame(this.frame);

            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                this.t = 1;
                return;
            }

            let start;
            this.t = 0;

            const step = now => {
                start = start || now;
                const part = Math.min(1, (now - start) / duration);

                this.t = 1 - (1 - part) ** 3;

                if (part < 1) {
                    this.frame = requestAnimationFrame(step);
                }
            };

            this.frame = requestAnimationFrame(step);
        }
    }
};
