import Sound from './Sound';

export default {
    data() {
        return {
            form: { ...Sound.settings }
        };
    },

    watch: {
        form: {
            deep: true,

            handler() {
                Sound.save(this.form);
            }
        }
    },

    methods: {
        test() {
            Sound.unlock();
            // The first sound needs a moment until the browser is ready.
            setTimeout(() => Sound.ping(), 100);
        }
    }
};
