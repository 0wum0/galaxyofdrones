import Vue from 'vue';
import { EventBus } from '../event-bus';

export default Vue.extend({
    props: {
        isEnabled: Boolean,

        url: {
            type: String,
            required: true
        }
    },

    data() {
        return {
            page: 1,
            // They stay marked until the list is left.
            newIds: [],
            data: {
                current_page: 1,
                last_page: 1,
                total: 0
            }
        };
    },

    computed: {
        isEmpty() {
            return this.data.total === 0;
        },

        hasPrev() {
            return this.data.current_page > 1;
        },

        hasNext() {
            return this.data.current_page < this.data.last_page;
        },

        dataUrl() {
            return this.url;
        },

        startPage() {
            return 1;
        }
    },

    watch: {
        isEnabled() {
            this.page = this.startPage;
            this.newIds = [];
            this.fetchData();
        }
    },

    created() {
        EventBus.$on('user-updated', () => this.fetchData());
    },

    methods: {
        fetchData() {
            if (!this.isEnabled) {
                return;
            }

            axios.get(this.dataUrl, {
                params: {
                    page: this.page
                }
            }).then(
                response => {
                    this.data = response.data;
                    this.newIds = _.union(this.newIds, response.data.new_ids);
                }
            );
        },

        isNew({ id }) {
            return _.includes(this.newIds, id);
        },

        prevPage() {
            this.changePage(this.page - 1);
        },

        nextPage() {
            this.changePage(this.page + 1);
        },

        changePage(page) {
            if (this.page === page) {
                return;
            }

            if (page < 1 || page > this.data.last_page) {
                return;
            }

            this.page = page;
            this.fetchData();
        }
    }
});
