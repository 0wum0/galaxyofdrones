import { EventBus } from '../event-bus';
import Remaining from './Remaining';

export default Remaining.extend({
    props: [
        'isEnabled',
        'url',
        'storeUrl',
        'pathUrl',
        'translations'
    ],

    data() {
        return {
            energy: 0,
            isSubmitted: false,
            isFailed: false,
            data: undefined
        };
    },

    created() {
        EventBus.$on('energy-updated', energy => { this.energy = energy; });
        EventBus.$on('user-updated', () => this.fetchData());
    },

    computed: {
        chosenPath() {
            return _.find(this.data.paths, { key: this.data.path });
        }
    },

    watch: {
        isEnabled() {
            this.isFailed = false;
            this.fetchData();
        }
    },

    methods: {
        fetchData() {
            if (this.isEnabled) {
                axios.get(this.url).then(response => this.update(response.data));
            }
        },

        update(data) {
            this.data = data;
            this.initRemaining(_.get(data, 'running.remaining', 0));
        },

        send(method, url, data) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.isFailed = false;

            axios({ method, url, data })
                .then(response => this.update(response.data))
                .catch(() => {
                    this.isFailed = true;
                    this.fetchData();
                })
                .finally(() => { this.isSubmitted = false; });
        },

        isRunning(item) {
            return !!this.data.running && this.data.running.type === item.type;
        },

        canResearch(item) {
            return this.data.is_enabled
                && item.is_available
                && !this.data.running
                && !this.isSubmitted
                && this.energy >= item.cost;
        },

        canChoose(path) {
            return this.data.is_enabled
                && this.data.can_choose
                && !this.isSubmitted
                && path.key !== this.data.path
                && this.data.solarion >= this.data.change_cost;
        },

        research(item) {
            this.send('post', this.storeUrl.replace('__type__', item.type));
        },

        cancel() {
            this.send('delete', this.url);
        },

        choose(path) {
            Swal.fire({
                icon: 'question',
                title: path.name,
                text: this.data.path ? this.translations.change : this.translations.choose,
                showCancelButton: true,
                confirmButtonText: this.translations.confirm,
                cancelButtonText: this.translations.cancel
            }).then(result => {
                if (result.value) {
                    this.send('put', this.pathUrl, { path: path.key });
                }
            });
        }
    }
});
