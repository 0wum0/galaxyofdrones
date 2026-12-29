import { EventBus } from '../event-bus';
import HasTab from './HasTab';
import Modal from './Modal';
import ShowsPlanet from './ShowsPlanet';

/**
 * The friends of the player with the requests and the search for new ones.
 */
export default Modal.extend({
    mixins: [
        HasTab,
        ShowsPlanet
    ],

    props: ['url', 'itemUrl', 'searchUrl', 'planetsUrl', 'giftUrl', 'translations'],

    data() {
        return {
            selectedTab: 'friends',
            isSubmitted: false,
            isLoaded: false,
            failure: '',
            success: '',
            planets: undefined,
            query: '',
            results: [],
            hasSearched: false,
            data: {
                friends: [],
                requests: [],
                sent: [],
                suggestions: [],
                limit: 0,
                gift_energy: 0,
                gifts_left: 0
            }
        };
    },

    created() {
        EventBus.$on('friends-click', this.open);
        EventBus.$on('user-updated', () => this.isEnabled && this.fetchData());

        this.search = _.debounce(this.search, 250);
    },

    computed: {
        giftCount() {
            return _.filter(this.data.friends, 'has_gift').length;
        },

        canGiftAll() {
            return _.some(this.data.friends, 'can_gift');
        },

        onlineCount() {
            return _.filter(this.data.friends, 'is_online').length;
        },

        // The players of the search who are not in the list yet.
        found() {
            const { friends, requests, sent } = this.data;
            const known = _.map([...friends, ...requests, ...sent], 'username');

            return this.results.map(username => ({
                username,
                isKnown: _.includes(known, username)
            }));
        }
    },

    methods: {
        open(tab) {
            this.selectedTab = tab || 'friends';
            this.failure = '';
            this.success = '';
            this.planets = undefined;
            this.query = '';
            this.results = [];
            this.hasSearched = false;
            this.$nextTick(() => this.$modal.modal());
            this.fetchData().then(() => {
                if (!tab && !this.data.friends.length) {
                    this.selectedTab = this.data.requests.length ? 'requests' : 'add';
                }
            });
        },

        fetchData() {
            if (this.isSelectedTab('planets')) {
                this.fetchPlanets();
            }

            return axios.get(this.url)
                .then(({ data }) => this.show(data))
                .catch(() => { this.failure = this.translations.failed; });
        },

        fetchPlanets() {
            return axios.get(this.planetsUrl)
                .then(({ data }) => { this.planets = data; })
                .catch(() => { this.failure = this.translations.failed; });
        },

        openPlanets() {
            this.selectTab('planets');
            this.fetchPlanets();
        },

        guard(planet, { username }) {
            this.openAfterHidden(
                () => EventBus.$emit('fleets-click', { ...planet, username })
            );
        },

        gift(friend) {
            this.send(axios.post(friend ? `${this.giftUrl}/${friend.id}` : this.giftUrl));
        },

        openGifts() {
            this.isSubmitted = true;
            this.failure = '';

            axios.put(this.giftUrl).then(({ data }) => {
                this.show(data);
                this.success = this.translations.opened.replace(':energy', data.energy.toLocaleString(document.documentElement.lang));
                EventBus.$emit('user-update');
            }).catch(() => {
                this.failure = this.translations.failed;
            }).finally(() => { this.isSubmitted = false; });
        },

        show(data) {
            this.data = data;
            this.isLoaded = true;
        },

        send(request) {
            this.isSubmitted = true;
            this.failure = '';
            this.success = '';

            return request
                .then(({ data }) => this.show(data))
                .catch(error => {
                    this.failure = _.get(error, 'response.data.errors.username.0', this.translations.failed);
                })
                .finally(() => { this.isSubmitted = false; });
        },

        add(username) {
            this.send(axios.post(this.url, { username }));
        },

        accept({ id }) {
            this.send(axios.put(this.itemUrl.replace('__id__', id)));
        },

        remove({ id }) {
            this.send(axios.delete(this.itemUrl.replace('__id__', id)));
        },

        end(friend) {
            Swal.fire({
                icon: 'warning',
                text: this.translations.confirm.replace(':name', friend.username),
                showCancelButton: true,
                confirmButtonText: this.translations.yes,
                cancelButtonText: this.translations.cancel
            }).then(({ value }) => {
                if (value) {
                    this.remove(friend);
                }
            });
        },

        search() {
            const q = this.query.trim();

            if (!q) {
                this.results = [];
                this.hasSearched = false;
                return;
            }

            axios.get(this.searchUrl, { params: { q } }).then(({ data }) => {
                // An old answer can be the last one.
                if (q === this.query.trim()) {
                    this.results = data;
                    this.hasSearched = true;
                }
            });
        },

        write(username) {
            this.openAfterHidden(() => EventBus.$emit('message-click', username));
        },

        openUser(username) {
            this.openAfterHidden(() => EventBus.$emit('profile-click', username));
        },

        openReferral() {
            this.openAfterHidden(() => EventBus.$emit('referral-click'));
        }
    }
});
