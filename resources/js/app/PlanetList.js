import { EventBus } from '../event-bus';
import CompletionLog from './CompletionLog';

export default CompletionLog.extend({
    props: [
        'username',
        'close'
    ],

    computed: {
        dataUrl() {
            return this.url.replace('__user__', this.username);
        }
    },

    methods: {
        move(planet) {
            this.close();

            if (this.$route.name === 'starmap') {
                EventBus.$emit('starmap-move', planet.x, planet.y);
            } else {
                this.$router.push({ name: 'starmap', params: { x: planet.x, y: planet.y } });
            }
        }
    }
});
