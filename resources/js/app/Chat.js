import { EventBus } from '../event-bus';

const CHANNEL_KEY = 'chat-channel';
const CHANNELS = ['global', 'alliance', 'private'];
const NAME = /(^|[^\w.@-])@([a-z0-9._-]{3,20})/gi;

/**
 * The radio console at the bottom of the game. Closed it is only an arrow, which
 * shows the number of the new messages. The private channel uses the messages of
 * the mailbox.
 */
export default {
    props: ['url', 'messageUrl', 'initial', 'username', 'translations'],

    data() {
        return {
            isOpen: false,
            channel: this.load(),
            notes: { ...this.initial, private: { unread: 0 } },
            rooms: _.fromPairs(CHANNELS.map(name => [name, {
                messages: [], hasMore: false, isLoaded: false, draft: '', last: undefined
            }])),
            online: 0,
            isSubmitted: false,
            isFailed: false,
            isAway: false,
            isAttaching: false,
            // The planet, battle or offer that will be sent.
            link: null,
            planet: null,
            // The message whose menu is open, and which one.
            menu: { id: 0, name: '' },
            names: [],
            partner: null,
            conversations: [],
            isListed: false,
            search: '',
            found: [],
            error: '',
            offset: 0
        };
    },

    created() {
        EventBus.$on('sync', ({ chat }) => this.sync(chat));
        EventBus.$on('chat-click', () => this.open());
        EventBus.$on('chat-attach', this.attach);
        EventBus.$on('planet-updated', planet => { this.planet = planet; });
        EventBus.$on('user-updated', ({ mailbox }) => {
            this.notes.private.unread = _.get(mailbox, 'players', 0);

            if (this.isOpen && this.channel === 'private') {
                this.fetchMessages();
            }
        });

        this.findNames = _.debounce(this.findNames, 250);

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

        // The private channel starts with the list of the players.
        isList() {
            return this.channel === 'private' && !this.partner;
        },

        unread() {
            return {
                global: this.count('global'),
                alliance: this.count('alliance'),
                private: this.count('private')
            };
        },

        style() {
            return this.offset ? { bottom: `${this.offset}px` } : null;
        }
    },

    watch: {
        'room.draft'(text) {
            const match = this.channel !== 'private' && /(?:^|\s)@([a-z0-9._-]{1,20})$/i.exec(text);

            this.names = [];
            this.findNames(match ? match[1] : '');
        },

        search(text) {
            this.findNames(text.trim());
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
            const isRead = this.isOpen && this.channel === channel && channel !== 'private';

            return isRead ? 0 : _.get(this.notes, [channel, 'unread'], 0);
        },

        label(channel) {
            const count = this.unread[channel];

            // Somebody has called the name of the player.
            return (_.get(this.notes, [channel, 'is_called']) ? '@' : '') + (count > 99 ? '99+' : count);
        },

        sync(notes) {
            if (!notes) {
                return;
            }

            // The player has left the alliance or has joined another one.
            if (!notes.alliance && this.notes.alliance) {
                Object.assign(this.rooms.alliance, { messages: [], isLoaded: false });
            }

            this.notes = { ...notes, private: this.notes.private };

            if (this.isLonely) {
                this.isFailed = false;
            } else if (this.isOpen && _.get(notes[this.channel], 'last') !== this.room.last) {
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
            this.isAttaching = false;
            this.closeMenu();
            document.activeElement.blur();
        },

        select(channel) {
            this.channel = channel;
            this.error = '';
            this.isFailed = false;
            this.isAway = false;
            this.names = [];
            this.closeMenu();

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
            if (this.channel === 'private') {
                return this.partner ? this.fetchPrivate(1, isForced) : this.fetchConversations();
            }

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

        fetchConversations() {
            return axios.get(`${this.messageUrl}/conversation`, { isSilent: true }).then(({ data }) => {
                this.conversations = data.data;
                this.isListed = true;
                this.isFailed = false;
            }).catch(() => { this.isFailed = true; });
        },

        // One page has the newest messages first.
        fetchPrivate(page, isForced) {
            const { partner, room } = this;
            const url = `${this.messageUrl}/conversation/${partner}`;

            return axios.get(url, { params: { page }, isSilent: true }).then(({ data }) => {
                if (partner !== this.partner) {
                    return;
                }

                const { list } = this.$refs;
                const isAtEnd = isForced || this.isAtEnd();
                const height = list.scrollHeight - list.scrollTop;
                const messages = data.data.map(item => this.prepare({
                    ...item,
                    username: item.is_own ? this.username : partner,
                    avatar: item.is_own ? '' : data.partner.avatar,
                    message: _.get(item.link, 'title') === item.message ? '' : item.message,
                    reactions: []
                }));

                room.messages = _.sortBy(_.unionBy(messages, room.messages, 'id'), 'id');
                room.hasMore = room.messages.length < data.total;
                room.isLoaded = true;
                this.isFailed = false;
                this.$nextTick(() => {
                    if (page > 1) {
                        list.scrollTop = list.scrollHeight - height;
                    } else if (isAtEnd) {
                        this.scrollDown();
                    }
                });
            }).catch(() => { this.isFailed = true; });
        },

        openPartner(username) {
            Object.assign(this.rooms.private, { messages: [], isLoaded: false, hasMore: false });
            this.partner = username;
            this.search = '';
            this.found = [];
            this.select('private');
        },

        leavePartner() {
            this.partner = null;
            this.error = '';
            this.fetchConversations();
        },

        // The search of the private channel and the names behind an at sign.
        findNames(text) {
            if (!text) {
                this.found = [];
                this.names = [];
                return;
            }

            axios.get(`${this.messageUrl}/recipient`, { params: { q: text }, isSilent: true }).then(({ data }) => {
                if (this.isList) {
                    this.found = this.search.trim() ? data : [];
                } else if (_.endsWith(this.room.draft, `@${text}`)) {
                    this.names = data;
                }
            }).catch(() => {});
        },

        complete(name) {
            this.room.draft = `${this.room.draft.replace(/@[a-z0-9._-]*$/i, '')}@${name} `;
            this.$refs.input.focus();
        },

        reply(item) {
            this.room.draft = `@${item.username} ${this.room.draft}`;
            this.closeMenu();
            this.$refs.input.focus();
        },

        attach(link) {
            $('.modal.show').modal('hide');
            this.link = link;
            this.isAttaching = false;
            this.open();
        },

        attachPlanet() {
            const { id, display_name: name, name: title } = this.planet;

            this.attach({ type: 'planet', id, title: name || title });
        },

        // The battles and the offers have their own button in these windows.
        pick(event, value) {
            this.close();
            EventBus.$emit(event, value);
        },

        follow(link) {
            const { type, id } = link;

            this.error = '';

            if (!link.is_here && type !== 'battle') {
                this.error = this.translations.elsewhere;
            } else if (type === 'battle') {
                axios.get(`${this.url}/battle/${id}`)
                    .then(({ data }) => EventBus.$emit('battle-view', data))
                    .catch(() => { this.error = this.translations.gone; });
            } else if (type === 'offer') {
                this.pick('market-click', { offer: id });
            } else {
                const { x, y } = link;

                this.close();

                if (this.$route.name === 'starmap') {
                    EventBus.$emit('starmap-move', x, y);
                } else {
                    this.$router.push({ name: 'starmap', params: { x, y } });
                }
            }
        },

        toggleMenu(item, name) {
            const isShown = this.isMenu(item, name);

            this.menu = isShown ? { id: 0, name: '' } : { id: item.id, name };

            if (!isShown && item.id === _.get(_.last(this.room.messages), 'id')) {
                this.$nextTick(this.scrollDown);
            }
        },

        isMenu(item, name) {
            return this.menu.id === item.id && this.menu.name === name;
        },

        closeMenu() {
            this.menu = { id: 0, name: '' };
        },

        react(item, emoji) {
            const { channel, room } = this;

            this.closeMenu();
            axios.post(`${this.url}/${channel}/${item.id}/react`, { emoji }).then(({ data }) => {
                const isAtEnd = this.isAtEnd();

                Object.assign(_.find(room.messages, { id: item.id }) || {}, data);

                if (isAtEnd) {
                    this.$nextTick(this.scrollDown);
                }
            }).catch(() => { this.error = this.translations.failed; });
        },

        // The called names are shown in another color.
        parts(text) {
            const parts = [];
            let index = 0;

            text.replace(NAME, (match, before, name, offset) => {
                const start = offset + before.length;

                parts.push(
                    { text: text.slice(index, start) },
                    { text: `@${name}`, name: name.replace(/[._-]+$/, '') }
                );
                index = start + name.length + 1;
            });

            return parts.concat({ text: text.slice(index) });
        },

        isMe(name) {
            return Boolean(name) && name.toLowerCase() === this.username.toLowerCase();
        },

        fetchOlder() {
            if (this.channel === 'private') {
                this.fetchPrivate(Math.floor(this.room.messages.length / 20) + 1);
                return;
            }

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

            if ((!message && !this.link) || this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.error = '';

            const isPrivate = channel === 'private';
            const link = this.link ? _.pick(this.link, ['type', 'id']) : undefined;

            axios.post(isPrivate ? this.messageUrl : `${this.url}/${channel}`, {
                message, link, recipient: isPrivate ? this.partner : undefined
            }).then(() => {
                room.draft = '';
                this.link = null;

                return this.fetchMessages(true);
            }).catch(({ response }) => {
                this.error = _.get(response, 'status') === 429
                    ? this.translations.too_fast
                    : _.get(response, 'data.errors.message[0]') || _.get(
                        response, 'data.errors.recipient[0]', this.translations.failed
                    );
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
            const type = { global: 'global', alliance: 'chat', private: 'message' }[this.channel];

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
