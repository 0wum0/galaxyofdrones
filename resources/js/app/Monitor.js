import { EventBus } from '../event-bus';
import Sound from './Sound';

export default {
    props: ['url'],

    data() {
        return {
            data: {
                incoming: 0
            }
        };
    },

    created() {
        Sound.start();

        EventBus.$on('user-updated', () => this.fetchData());
    },

    computed: {
        isEnabled() {
            return this.data.incoming > 0;
        }
    },

    methods: {
        fetchData() {
            axios.get(this.url).then(
                response => {
                    this.data = response.data;
                    Sound.watch(this.data.incoming);
                }
            );
        },

        openRadar() {
            EventBus.$emit('mothership-click', 'radar');
        }
    }
};
