import { EventBus } from '../event-bus';

const CHANNEL_KEY = 'chat-channel';
const CHANNELS = ['global', 'alliance'];

/**
 * The radio console at the bottom of the game. Closed it is only an arrow, which
 * shows the number of the new messages of both channels.
 */
export default {
    props: ['url', 'initial', 'translations'],

    data() {
        return {
            isOpen: false,
            channel: this.load(),
            notes: this.initial || {},
            rooms: _.fromPairs(CHANNELS.map(name => [name, {
                messages: [], hasMore: false, isLoaded: false, draft: '', last: undefined
            }])),
            online: 0,
            isSubmitted: false,
            isFailed: false,
            isAway: false,
            error: '',
            offset: 0
        };
    },

    created() {
        EventBus.$on('sync', ({ chat }) => this.sync(chat));
        EventBus.$on('chat-click', () => this.open());

        document.addEventListener('keydown', ({ key }) => {
            if (key === 'Escape' && this.isOpen && !document.querySelector('.modal.show, .swal2-container')) {
                this.close();
            }
        });

        // The keyboard of an iPhone covers the page instead of making it smaller.
        if (window.visualViewport) {
            ['resize', 'scroll'].forEach(type => window.visualViewport.addEventListener(type, this.lift));
        }
    },

    computed: {
        room() {
            return this.rooms[this.channel];
        },

        isLonely() {
            return this.channel === 'alliance' && this.notes.alliance === null;
        },

        unread() {
            return {
                global: this.count('global'),
                alliance: this.count('alliance')
            };
        },

        style() {
            return this.offset ? { bottom: `${this.offset}px` } : null;
        }
    },

    methods: {
        load() {
            try {
                const channel = window.localStorage.getItem(CHANNEL_KEY);

                return CHANNELS.includes(channel) ? channel : 'global';
            } catch (e) {
                return 'global';
            }
        },

        lift() {
            const { height, offsetTop, scale } = window.visualViewport;
            const hidden = Math.round(window.innerHeight - height - offsetTop);

            // A zoomed page is not a keyboard.
            this.offset = this.isOpen && scale < 1.05 && hidden > 80 ? hidden : 0;
        },

        // What is on the screen has been read.
        count(channel) {
            return this.isOpen && this.channel === channel ? 0 : _.get(this.notes, [channel, 'unread'], 0);
        },

        label(count) {
            return count > 99 ? '99+' : count;
        },

        sync(notes) {
            if (!notes) {
                return;
            }

            // The player has left the alliance or has joined another one.
            if (!notes.alliance && this.notes.alliance) {
                Object.assign(this.rooms.alliance, { messages: [], isLoaded: false });
            }

            this.notes = notes;

            if (this.isLonely) {
                this.isFailed = false;
            } else if (this.isOpen && notes[this.channel].last !== this.room.last) {
                this.fetchMessages();
            }
        },

        toggle() {
            if (this.isOpen) {
                this.close();
            } else {
                this.open();
            }
        },

        open(channel) {
            this.isOpen = true;
            this.select(channel || this.channel);
        },

        close() {
            this.isOpen = false;
            this.offset = 0;
            this.$refs.input.blur();
        },

        select(channel) {
            this.channel = channel;
            this.error = '';
            this.isFailed = false;
            this.isAway = false;

            try {
                window.localStorage.setItem(CHANNEL_KEY, channel);
            } catch (e) {
                // The browser does not allow to store anything.
            }

            if (!this.isLonely) {
                this.fetchMessages(true);
            }

            this.$nextTick(() => {
                this.scrollDown();

                // The keyboard of a phone would cover the messages at once.
                if (window.matchMedia('(hover: hover)').matches) {
                    this.$refs.input.focus({ preventScroll: true });
                }
            });
        },

        fetchMessages(isForced) {
            const { channel } = this;
            const room = this.rooms[channel];
            const last = _.get(this.notes, [channel, 'last']);

            return axios.get(`${this.url}/${channel}`, { isSilent: true }).then(({ data }) => {
                const firstId = _.get(_.first(data.messages), 'id', Infinity);
                const isNew = _.get(_.last(data.messages), 'id') !== _.get(_.last(room.messages), 'id');
                const isAtEnd = this.isAtEnd();
                const old = _.keyBy(room.messages, 'id');

                // Deleted messages are missing in the answer.
                room.messages = _.filter(room.messages, ({ id }) => id < firstId && data.has_more)
                    .concat(data.messages.map(item => this.prepare(item, old[item.id])));

                if (!room.isLoaded || !data.has_more) {
                    room.hasMore = data.has_more;
                }

                room.isLoaded = true;
                room.last = last;
                this.isFailed = false;
                this.apply(data);

                if (_.get(this.notes, channel)) {
                    this.notes[channel].unread = 0;
                }

                if (channel !== this.channel) {
                    return;
                }

                if (isForced || isAtEnd) {
                    this.$nextTick(this.scrollDown);
                } else if (isNew) {
                    this.isAway = true;
                }
            }).catch(() => { this.isFailed = true; });
        },

        fetchOlder() {
            const { room, channel } = this;
            const { list } = this.$refs;

            const before = _.get(_.first(room.messages), 'id');

            axios.get(`${this.url}/${channel}`, { params: { before } }).then(({ data }) => {
                const height = list.scrollHeight - list.scrollTop;

                room.messages = _.uniqBy(data.messages.map(item => this.prepare(item)).concat(room.messages), 'id');
                room.hasMore = data.has_more;

                // The player still sees the same lines.
                this.$nextTick(() => { list.scrollTop = list.scrollHeight - height; });
            }).catch(() => { this.isFailed = true; });
        },

        apply(data) {
            this.online = data.online;

            if (data.alliance_count !== null) {
                EventBus.$emit('alliance-read', data.alliance_count);
            }
        },

        prepare(item, old) {
            return {
                translation: '',
                note: '',
                isTranslating: false,
                isTranslated: false,
                ..._.pick(old, ['translation', 'note', 'isTranslating', 'isTranslated']),
                ...item
            };
        },

        isAtEnd() {
            const { list } = this.$refs;

            return !list || list.scrollHeight - list.scrollTop - list.clientHeight < 60;
        },

        scrollDown() {
            const { list } = this.$refs;

            this.isAway = false;

            if (list) {
                list.scrollTop = list.scrollHeight;
            }
        },

        handleScroll() {
            if (this.isAway && this.isAtEnd()) {
                this.isAway = false;
            }
        },

        send() {
            const { room, channel } = this;
            const message = room.draft.trim();

            if (!message || this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.error = '';

            axios.post(`${this.url}/${channel}`, { message }).then(() => {
                room.draft = '';

                return this.fetchMessages(true);
            }).catch(({ response }) => {
                this.error = _.get(response, 'status') === 429
                    ? this.translations.too_fast
                    : _.get(response, 'data.errors.message[0]', this.translations.failed);
            }).finally(() => { this.isSubmitted = false; });
        },

        translate(item) {
            if (item.isTranslating) {
                return;
            }

            if (item.translation) {
                item.isTranslated = !item.isTranslated;
                return;
            }

            // The list can be replaced while the service is working.
            const { room, channel } = this;
            const change = values => Object.assign(
                _.find(room.messages, { id: item.id }) || {}, values
            );

            change({ isTranslating: true, note: '' });

            axios.post(`${this.url}/${channel}/${item.id}/translate`).then(({ data }) => {
                if (data.text.toLowerCase() === item.message.trim().toLowerCase()) {
                    change({ note: this.translations.same });
                } else {
                    change({ translation: data.text, isTranslated: true });
                }
            }).catch(({ response }) => {
                change({
                    note: _.get(response, 'status') === 429
                        ? this.translations.translate_fast
                        : _.get(response, 'data.problem') || this.translations.translate_failed
                });
            }).finally(() => {
                const isAtEnd = this.isAtEnd();

                change({ isTranslating: false });

                // The answer below the last message shall be seen.
                if (isAtEnd) {
                    this.$nextTick(this.scrollDown);
                }
            });
        },

        remove(item) {
            Swal.fire({
                title: this.translations.delete_confirm,
                showCancelButton: true,
                confirmButtonText: this.translations.yes,
                cancelButtonText: this.translations.no
            }).then(({ isConfirmed }) => {
                if (isConfirmed) {
                    axios.delete(`${this.url}/global/${item.id}`)
                        .then(() => this.fetchMessages())
                        .catch(() => { this.error = this.translations.failed; });
                }
            });
        },

        report(item) {
            const type = this.channel === 'global' ? 'global' : 'chat';

            EventBus.$emit('report-click', type, item.id, item.username);
        },

        openUser(username) {
            EventBus.$emit('profile-click', username);
        },

        openAlliance() {
            this.close();
            EventBus.$emit('alliance-click');
        },

        time(date) {
            const value = moment.utc(date).local();

            return value.isSame(moment(), 'day') ? value.format('HH:mm') : value.format('DD.MM. HH:mm');
        }
    }
};
