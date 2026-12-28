import { EventBus } from '../event-bus';
import HasTab from './HasTab';
import Modal from './Modal';

export default Modal.extend({
    props: [
        'url',
        'sweepUrl',
        'checkUrl',
        'destroyUrl',
        'respondUrl',
        'translations'
    ],

    mixins: [
        HasTab
    ],

    data() {
        return {
            selectedTab: 'posts',
            postId: undefined,
            data: undefined,
            isSubmitted: false,
            notice: '',
            error: ''
        };
    },

    created() {
        EventBus.$on('espionage-click', this.open);
        EventBus.$on('user-updated', () => this.isEnabled && this.fetchData());
    },

    methods: {
        open(tab) {
            this.reset();
            this.selectTab(tab || 'posts');
            this.fetchData().then(() => this.$modal.modal());
        },

        select(tab) {
            this.reset();
            this.selectTab(tab);
        },

        reset() {
            this.notice = '';
            this.error = '';
        },

        fetchData() {
            return axios.get(this.url).then(response => this.update(response.data));
        },

        update(data) {
            this.data = data;
            this.initRemaining(data.sweep_remaining);

            if (!_.find(data.posts, { id: this.postId })) {
                this.postId = _.get(_.first(data.posts), 'id');
            }
        },

        toggle(post) {
            this.postId = this.postId === post.id ? undefined : post.id;
        },

        send(method, url, data) {
            if (this.isSubmitted) {
                return Promise.resolve();
            }

            this.isSubmitted = true;
            this.reset();

            return axios({ method, url, data })
                .then(response => {
                    this.update(response.data);

                    return response.data;
                })
                .catch(error => {
                    this.error = _.get(error.response, 'data.errors.espionage.0', this.translations.failed);
                    this.fetchData();
                })
                .finally(() => { this.isSubmitted = false; });
        },

        check(post) {
            this.send('post', this.checkUrl.replace('__post__', post.id));
        },

        dismantle(post) {
            Swal.fire({
                icon: 'question',
                title: post.planet.name,
                text: this.translations.confirm,
                showCancelButton: true,
                confirmButtonText: this.translations.dismantle,
                cancelButtonText: this.translations.cancel
            }).then(result => {
                if (result.value) {
                    this.send('delete', this.destroyUrl.replace('__post__', post.id));
                }
            });
        },

        sweep() {
            this.send('post', this.sweepUrl).then(data => {
                if (data) {
                    this.notice = this.translations[data.new_count ? 'found' : 'nothing'];
                }
            });
        },

        respond(post, action) {
            this.send('post', this.respondUrl.replace('__post__', post.id), { action });
        },

        show(planet) {
            this.openAfterHidden(() => {
                if (this.$route.name === 'starmap') {
                    EventBus.$emit('starmap-move', planet.x, planet.y);
                } else {
                    this.$router.push({ name: 'starmap', params: { x: planet.x, y: planet.y } });
                }
            });
        }
    }
});
