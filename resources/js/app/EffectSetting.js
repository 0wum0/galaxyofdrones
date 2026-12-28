import Effects from './Effects';

export default {
    data() {
        return {
            level: Effects.level
        };
    },

    watch: {
        level(level) {
            Effects.save(level);
        }
    }
};
