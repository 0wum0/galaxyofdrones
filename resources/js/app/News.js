import { EventBus } from '../event-bus';
import HasTab from './HasTab';
import Modal from './Modal';
import ShowsPlanet from './ShowsPlanet';

export default Modal.extend({
    props: [
        'url',
        'fameUrl',
        'fairnessUrl'
    ],

    mixins: [
        HasTab,
        ShowsPlanet
    ],

    data() {
        return {
            selectedTab: 'news',
            isFailed: false,
            page: 1,
            news: undefined,
            fame: undefined,
            fairness: undefined
        };
    },

    created() {
        EventBus.$on('news-click', this.open);
        EventBus.$on('news-updated', data => {
            // Do not change the page which is being read.
            if (!this.isEnabled || this.page === 1) {
                this.page = 1;
                this.news = data;
                this.see();
            }
        });
    },

    computed: {
        hasPrev() {
            return this.page > 1;
        },

        hasNext() {
            return this.news && this.page < this.news.last_page;
        }
    },

    methods: {
        open() {
            this.isFailed = false;
            this.selectTab('news');
            this.changePage(1);

            this.$nextTick(() => this.$modal.modal());
        },

        show(tab) {
            this.selectTab(tab);

            const url = { fame: this.fameUrl, wanted: this.fairnessUrl }[tab];

            if (url) {
                axios.get(url)
                    .then(response => {
                        this.isFailed = false;
                        this[tab === 'fame' ? 'fame' : 'fairness'] = response.data;
                    })
                    .catch(() => { this.isFailed = true; });
            }
        },

        changePage(page) {
            axios.get(this.url, { params: { page } })
                .then(response => {
                    this.isFailed = false;
                    this.page = response.data.current_page;
                    this.news = response.data;
                    this.see(true);
                })
                .catch(() => { this.isFailed = true; });
        },

        prevPage() {
            this.changePage(this.page - 1);
        },

        nextPage() {
            this.changePage(this.page + 1);
        },

        see(isOpening) {
            if (isOpening || this.isEnabled) {
                EventBus.$emit('news-seen', _.get(this.news, 'data[0].id', 0));
            }
        },

        openUser(username) {
            this.openAfterHidden(() => EventBus.$emit('profile-click', username));
        }
    }
});
