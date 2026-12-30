import { EventBus } from '../event-bus';
import Sound from './Sound';
import visit from './visitState';

/**
 * The bar at the bottom while the player looks at a foreign planet.
 */
export default {
    props: ['url', 'heartUrl', 'failed', 'rest'],

    data() {
        return {
            planet: undefined,
            grid: undefined,
            isSubmitted: false,
            // The number of the clicks, so the hearts fly every time.
            flight: 0,
            // Where the player was before.
            origin: undefined
        };
    },

    created() {
        EventBus.$on('visit-planet', this.open);
        EventBus.$on('visit-grid', grid => { this.grid = grid; });
        EventBus.$on('change-planet', this.close);
    },

    watch: {
        $route({ name }) {
            if (name !== 'home') {
                this.close();
            }
        }
    },

    methods: {
        open(id) {
            axios.get(this.url.replace('__planet__', id), { isSilent: true }).then(({ data }) => {
                if (!this.planet) {
                    this.origin = this.$route.name;
                }

                this.show(data);

                if (this.$route.name !== 'home') {
                    this.$router.push({ name: 'home' });
                }
            }).catch(() => Swal.fire({ title: this.failed, icon: 'error' }));
        },

        show(planet) {
            this.planet = planet;
            this.grid = undefined;
            this.flight = 0;
            visit.planet = planet;
            document.body.classList.toggle('is-visiting', !!planet);
            EventBus.$emit('visit-changed');
        },

        toggleHeart() {
            const { planet } = this;

            this.isSubmitted = true;

            axios.post(this.heartUrl.replace('__planet__', planet.id), {}, { isSilent: true })
                .then(({ data }) => {
                    if (this.planet !== planet) {
                        return;
                    }

                    planet.heart = data;

                    if (data.is_given) {
                        this.flight += 1;
                        Sound.fanfare();
                    }
                })
                .catch(({ response }) => Swal.fire({
                    title: _.get(response, 'data.errors.heart.0', this.failed), icon: 'info'
                }))
                .finally(() => { this.isSubmitted = false; });
        },

        close() {
            if (this.planet) {
                this.show(undefined);
            }
        },

        back() {
            const { x, y } = this.planet;

            this.close();

            if (this.origin === 'starmap') {
                this.$router.push({ name: 'starmap', params: { x, y } });
            }
        },

        openUser() {
            EventBus.$emit('profile-click', this.planet.username);
        }
    }
};
