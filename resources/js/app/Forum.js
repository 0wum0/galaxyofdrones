import { EventBus } from '../event-bus';
import Modal from './Modal';
import Sync from './Sync';

/**
 * The forum of the game. There is one window with four pages: the sections,
 * the topics of a section, one topic and the form for a new topic.
 */
export default Modal.extend({
    props: ['url', 'texts'],

    data() {
        return {
            view: 'home',
            home: undefined,
            list: undefined,
            topic: undefined,
            // What the list shows: a section or a search.
            filter: {},
            search: '',
            title: '',
            body: '',
            editId: undefined,
            editBody: '',
            shownIds: [],
            muted: undefined,
            isManaging: false,
            form: {},
            error: '',
            isLoading: false,
            isSubmitted: false
        };
    },

    created() {
        EventBus.$on('forum-click', this.open);
    },

    mounted() {
        // A link to a topic.
        const id = parseInt(new URLSearchParams(window.location.search).get('thema'), 10);

        if (id) {
            this.open(id);
        }
    },

    computed: {
        data() {
            return {
                list: this.list && this.list.topics,
                topic: this.topic && this.topic.posts
            }[this.view];
        },

        hasPrev() {
            return !!this.data && this.data.current_page > 1;
        },

        hasNext() {
            return !!this.data && this.data.current_page < this.data.last_page;
        },

        category() {
            return this.view === 'topic' ? this.topic.category : _.get(this.list, 'category');
        },

        heading() {
            if (this.view === 'home') {
                return this.texts.title;
            }

            if (this.view === 'list' && !this.category) {
                return this.filter.q
                    ? this.texts.found.replace(':text', this.filter.q)
                    : this.texts.latest;
            }

            return this.category.name;
        },

        categories() {
            return _.flatMap(_.get(this.home, 'groups', []), 'categories');
        },

        unreadCount() {
            return _.sumBy(this.categories, 'unread_count');
        }
    },

    methods: {
        open(topicId) {
            this.search = '';
            this.isLoading = false;
            this.isSubmitted = false;

            const load = topicId ? this.openTopic(topicId) : this.openHome();

            load.then(() => this.$modal.modal());
        },

        /**
         * Only the last page the player has asked for is shown.
         */
        load(url, params, callback) {
            const request = {};

            this.request = request;
            this.isLoading = true;
            this.error = '';

            return axios.get(`${this.url}${url}`, { params }).then(({ data }) => {
                if (this.request === request) {
                    callback(data);
                }
            }).catch(() => {
                this.error = this.texts.failed;
            }).then(() => {
                if (this.request === request) {
                    this.isLoading = false;
                }
            });
        },

        openHome() {
            return this.load('', {}, data => {
                this.home = data;
                this.show('home');
                this.list = undefined;
            });
        },

        openList(filter, page = 1) {
            return this.load('/topic', { ...filter, page }, data => {
                this.filter = filter;
                this.list = data;
                this.show('list');
            });
        },

        openTopic(id, page) {
            return this.load(`/topic/${id}`, { page }, data => {
                const isSame = _.get(this.topic, 'topic.id') === id;

                this.topic = data;
                this.editId = undefined;
                this.muted = undefined;
                this.isManaging = false;

                if (!isSame) {
                    this.body = '';
                    this.shownIds = [];
                }

                this.form = _.pick(data.topic, [
                    'title', 'status', 'category_id', 'is_pinned', 'is_closed'
                ]);
                this.show('topic');
                // The number at the button gets smaller.
                Sync.poll();

                const post = _.find(data.posts.data, 'is_new');

                if (post && !page) {
                    this.$nextTick(() => this.scrollTo(post));
                }
            });
        },

        scrollTo(post) {
            const element = this.$el.querySelector(`[data-post="${post.id}"]`);

            if (element && post !== _.first(this.topic.posts.data)) {
                element.scrollIntoView({ block: 'start' });
            }
        },

        show(view) {
            this.view = view;
            this.$nextTick(() => { this.$el.scrollTop = 0; });
        },

        back() {
            if (this.view === 'topic' && this.list) {
                return this.openList(this.filter, this.list.topics.current_page);
            }

            if (this.view === 'topic') {
                return this.openList({ category: this.topic.category.id });
            }

            if (this.view === 'write') {
                return this.show('list');
            }

            return this.openHome();
        },

        find() {
            const q = this.search.trim();

            if (q) {
                this.openList({ q });
            }
        },

        prevPage() {
            this.changePage(this.data.current_page - 1);
        },

        nextPage() {
            this.changePage(this.data.current_page + 1);
        },

        changePage(page) {
            if (this.view === 'list') {
                this.openList(this.filter, page);
            } else {
                this.openTopic(this.topic.topic.id, page);
            }
        },

        write() {
            this.title = '';
            this.body = '';
            this.error = '';
            this.show('write');
        },

        /**
         * Send something to the server and show the reason if it is refused.
         */
        send(method, url, data, callback) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.error = '';

            axios[method](`${this.url}${url}`, data).then(response => {
                this.isSubmitted = false;
                callback(response.data);
            }).catch(error => {
                this.isSubmitted = false;
                const errors = _.get(error, 'response.data.errors', {});

                this.error = _.first(_.flatMap(errors)) || this.texts.failed;
            });
        },

        create() {
            const { title, body } = this;

            this.send('post', '/topic', { category_id: this.category.id, title, body }, ({ id }) => {
                this.topic = undefined;
                this.openTopic(id);
            });
        },

        reply() {
            const { id } = this.topic.topic;

            this.send('post', `/topic/${id}`, { body: this.body }, () => {
                this.body = '';
                // The new post is on the last page.
                const page = Math.ceil((this.topic.posts.total + 1) / this.topic.posts.per_page);

                this.openTopic(id, page).then(() => {
                    const post = _.last(this.topic.posts.data);

                    this.$nextTick(() => post && this.scrollTo(post));
                });
            });
        },

        quote({ author, text }) {
            const lines = _.filter(text.split('\n'), line => line.trim() && !_.startsWith(line, '>'));
            const quote = [`${author.name} ${this.texts.wrote}`, ...lines]
                .map(line => `> ${line}`)
                .join('\n');

            this.body = `${this.body ? `${this.body}\n\n` : ''}${quote}\n\n`;
            this.$nextTick(() => this.$refs.reply.focus());
        },

        edit(post) {
            this.editId = post.id;
            this.editBody = post.text;
            this.error = '';
        },

        save(post) {
            this.send('put', `/post/${post.id}`, { body: this.editBody }, this.refresh);
        },

        like(post) {
            if (post.is_own) {
                return;
            }

            this.send('post', `/post/${post.id}/like`, {}, () => {
                post.is_liked = !post.is_liked;
                post.like_count += post.is_liked ? 1 : -1;
            });
        },

        isFirst(post) {
            return this.topic.posts.current_page === 1 && post === this.topic.posts.data[0];
        },

        remove(post) {
            Swal.fire({
                title: this.isFirst(post)
                    ? this.texts.delete_topic_confirm
                    : this.texts.delete_confirm,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: this.texts.delete,
                cancelButtonText: this.texts.cancel
            }).then(({ isConfirmed }) => {
                if (isConfirmed) {
                    this.send('delete', `/post/${post.id}`, undefined, data => {
                        if (data.has_topic) {
                            this.refresh();
                        } else {
                            this.back();
                        }
                    });
                }
            });
        },

        refresh() {
            const { topic, posts } = this.topic;
            const isLast = posts.data.length < 2 && posts.current_page > 1;

            this.openTopic(topic.id, isLast ? posts.current_page - 1 : posts.current_page);
        },

        manage() {
            const { form } = this;
            const data = _.omit(form, form.status ? [] : ['status']);

            this.send('put', `/topic/${this.topic.topic.id}`, data, this.refresh);
        },

        mute(username, days) {
            this.send('put', `/mute/${encodeURIComponent(username)}`, { days }, this.refresh);
        },

        readAll() {
            this.send('post', '/read', {}, () => {
                this.openHome();
                Sync.poll();
            });
        },

        report(post) {
            this.openAfterHidden(() => EventBus.$emit('report-click', 'post', post.id, post.author.name));
        },

        openChapter(index) {
            this.$el.querySelector(`[data-chapter="${index}"]`).scrollIntoView({ block: 'start', behavior: 'smooth' });
        },

        openWindow(event) {
            this.openAfterHidden(() => EventBus.$emit(event));
        },

        openUser(username) {
            if (username) {
                this.openAfterHidden(() => EventBus.$emit('profile-click', username));
            }
        }
    }
});
