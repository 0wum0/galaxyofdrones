import { EventBus } from '../event-bus';

/**
 * Shows the last headline until the newspaper is opened.
 */
export default {
    props: ['url'],

    data() {
        return {
            isLoading: false,
            knownId: undefined,
            seenId: 0,
            articles: []
        };
    },

    created() {
        try {
            this.seenId = Number(window.localStorage.getItem(`seen-news${window.STORAGE_SUFFIX || ''}`)) || 0;
        } catch (e) {
            // The browser does not allow to store anything.
        }

        this.fetchData();

        EventBus.$on('sync', this.sync);
        EventBus.$on('news-seen', this.see);
    },

    computed: {
        unread() {
            return _.filter(this.articles, article => article.id > this.seenId);
        }
    },

    watch: {
        unread() {
            EventBus.$emit('news-unread', this.unread.length);
        }
    },

    methods: {
        fetchData() {
            this.isLoading = true;

            return axios.get(this.url, { isSilent: true })
                .then(({ data }) => {
                    this.articles = data.data;

                    EventBus.$emit('news-updated', data);
                })
                .catch(() => { this.knownId = undefined; })
                .finally(() => { this.isLoading = false; });
        },

        sync({ news }) {
            const isNew = this.knownId === undefined
                ? news > _.get(this.articles, '[0].id', 0)
                : news > this.knownId;

            if (isNew && !this.isLoading) {
                this.knownId = news;
                this.fetchData();
            }
        },

        see(id) {
            this.seenId = Math.max(this.seenId, id);

            try {
                window.localStorage.setItem(`seen-news${window.STORAGE_SUFFIX || ''}`, this.seenId);
            } catch (e) {
                // The browser does not allow to store anything.
            }
        },

        hide() {
            this.see(_.get(this.articles, '[0].id', 0));
        },

        open() {
            EventBus.$emit('news-click');
        }
    }
};
