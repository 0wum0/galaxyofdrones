import { EventBus } from '../event-bus';

export default {
    props: [
        'url',
        'help'
    ],

    data() {
        return {
            data: undefined
        };
    },

    created() {
        EventBus.$on('user-updated', this.fetchData);
        this.fetchData();
    },

    beforeDestroy() {
        EventBus.$off('user-updated', this.fetchData);
    },

    computed: {
        protection() {
            // The server sends its time zone, the player reads the own one.
            return this.help.replace(
                '__datetime__', moment.utc(this.data.protected_until).local().format('L LT')
            );
        }
    },

    methods: {
        fetchData() {
            axios.get(this.url).then(
                response => { this.data = response.data; }
            );
        }
    }
};
