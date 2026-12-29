import { EventBus } from '../event-bus';
import AllianceHelp from './AllianceHelp';
import HasTab from './HasTab';
import Modal from './Modal';
import PictureChooser from './Picture';

export default Modal.extend({
    components: { PictureChooser },

    props: [
        'urls',
        'translations'
    ],

    mixins: [
        AllianceHelp,
        HasTab
    ],

    data() {
        return {
            selectedTab: 'chat',
            isLoaded: false,
            isSubmitted: false,
            isFounding: false,
            errors: {},
            failure: '',
            success: '',
            form: this.values(),
            invited: '',
            message: '',
            search: '',
            page: 1,
            works: null,
            council: null,
            war: null,
            warSearch: '',
            donation: {},
            list: { data: [], last_page: 1, total: 0 },
            messages: [],
            messagePage: 1,
            lastMessagePage: 1,
            data: {
                alliance: null,
                invitations: [],
                role: 0
            }
        };
    },

    created() {
        EventBus.$on('alliance-click', this.open);
        EventBus.$on('user-updated', this.refresh);

        this.searchWarLater = _.debounce(() => this.fetchWar(), 250);
        this.searchLater = _.debounce(() => this.fetchList(1), 250);
    },

    computed: {
        alliance() {
            return this.data.alliance;
        },

        donationResource() {
            const { resource_id: id } = this.donation;

            return _.find(this.works.resources, { id }) || { quantity: 0, value: 1 };
        },

        isOfficer() {
            return this.data.role > 0;
        },

        isLeader() {
            return this.data.role > 1;
        }
    },

    methods: {
        open(search) {
            this.reset();
            this.isLoaded = false;
            this.isFounding = false;
            this.messages = [];
            this.search = search || '';
            this.selectedTab = search ? 'list' : 'chat';
            this.fetchData();
            this.fetchList(1);

            this.$nextTick(() => this.$modal.modal());
        },

        openTerritory() {
            this.openAfterHidden(() => EventBus.$emit('territory-click'));
        },

        values() {
            return {
                name: '',
                tag: '',
                description: '',
                is_open: true
            };
        },

        reset() {
            this.errors = {};
            this.failure = '';
            this.success = '';
        },

        refresh() {
            if (this.isEnabled) {
                this.fetchData();
            }
        },

        select(tab) {
            this.reset();
            this.selectTab(tab);

            if (tab === 'chat') {
                this.fetchMessages(1);
            } else if (tab === 'aid') {
                this.noticeText = null;
                this.fetchAid();
            } else if (tab === 'defense') {
                this.station = null;
                this.fetchDefense();
            } else if (tab === 'works') {
                this.fetchWorks();
            } else if (tab === 'council') {
                this.fetchCouncil();
            } else if (tab === 'war') {
                this.fetchWar();
            } else if (tab === 'list') {
                this.fetchList(1);
            } else if (tab === 'edit') {
                this.form = _.pick(this.alliance, _.keys(this.values()));
            }
        },

        fetchData() {
            return axios.get(this.urls.own).then(response => {
                const id = _.get(this.alliance, 'id');

                this.data = response.data;
                this.isLoaded = true;

                if (id !== _.get(this.alliance, 'id')) {
                    this.messages = [];
                    this.messagePage = 1;
                }

                if (this.alliance && this.isSelectedTab('chat')) {
                    this.fetchMessages(1);
                } else if (this.alliance && this.isSelectedTab('aid')) {
                    this.fetchAid();
                } else if (this.alliance && this.isSelectedTab('defense')) {
                    this.fetchDefense();
                } else if (this.alliance && this.isSelectedTab('works')) {
                    this.fetchWorks();
                } else if (this.alliance && this.isSelectedTab('council')) {
                    this.fetchCouncil();
                } else if (this.alliance && this.isSelectedTab('war')) {
                    this.fetchWar();
                }
            });
        },

        fetchWorks() {
            axios.get(this.urls.works).then(response => { this.works = response.data; });
        },

        fetchCouncil() {
            axios.get(this.urls.council).then(response => { this.council = response.data; });
        },

        fetchWar() {
            const q = this.warSearch;

            axios.get(this.urls.war, { params: { q } }).then(response => {
                if (q === this.warSearch) {
                    this.war = response.data;
                }
            });
        },

        warShare({ own, enemy }) {
            const total = own.points + enemy.points;

            return total ? (own.points / total) * 100 : 50;
        },

        declareWar(target) {
            const text = this.translations.declare.replace('__name__', target.name);

            this.confirm(text, () => {
                this.send('post', this.urls.declare.replace('__id__', target.id)).then(response => {
                    this.war = response.data;
                }).catch(() => {});
            });
        },

        surrender() {
            this.confirm(this.translations.surrender, () => {
                this.send('delete', this.urls.war).then(response => {
                    this.war = response.data;
                }).catch(() => {});
            });
        },

        openPlace(item) {
            this.openAfterHidden(() => EventBus.$emit('discovery-click', {
                kind: 'works',
                id: item.place.id
            }));
        },

        startDonation(item) {
            this.reset();
            this.donation = this.donation.type === item.type ? {} : {
                type: item.type,
                energy: '',
                resource_id: _.get(_.first(this.works.resources), 'id'),
                quantity: ''
            };
        },

        maxEnergy(item) {
            return Math.max(0, Math.min(this.works.energy, item.cost.energy - item.energy));
        },

        maxQuantity(item) {
            const { quantity, value } = this.donationResource;

            return Math.min(quantity, Math.ceil((item.cost.material - item.material) / value));
        },

        donate() {
            const values = _.pickBy(this.donation);

            if (!values.quantity) {
                delete values.resource_id;
            }

            this.send('post', this.urls.works, values).then(response => {
                this.works = response.data;
                this.donation = {};
            }).catch(() => {});
        },

        vote(law) {
            this.send('post', this.urls.council, { law: law.key }).then(response => {
                this.council = response.data;
            }).catch(() => {});
        },

        fetchList(page) {
            const { search } = this;

            axios.get(this.urls.list, { params: { page, q: search } }).then(response => {
                if (search === this.search) {
                    this.page = page;
                    this.list = response.data;
                }
            });
        },

        fetchMessages(page) {
            axios.get(this.urls.message, { params: { page } }).then(response => {
                const lastId = _.get(_.last(this.messages), 'id');

                this.messages = _.sortBy(
                    _.unionBy(response.data.data, this.messages, 'id'), 'id'
                );
                this.messagePage = Math.max(this.messagePage, page);
                this.lastMessagePage = response.data.last_page;

                EventBus.$emit('alliance-read', this.isOfficer
                    ? _.reject(this.alliance.requests, 'is_invitation').length
                    : 0);

                // Do not disturb the reading of the older messages.
                if (_.get(_.last(this.messages), 'id') !== lastId) {
                    this.$nextTick(this.scrollDown);
                }
            });
        },

        scrollDown() {
            const { conversation } = this.$refs;

            if (conversation) {
                conversation.scrollTop = conversation.scrollHeight;
            }
        },

        send(method, url, parameters) {
            if (this.isSubmitted) {
                return Promise.reject();
            }

            this.reset();
            this.isSubmitted = true;

            return axios[method](url, parameters)
                .catch(error => {
                    this.errors = _.get(error, 'response.data.errors', {});
                    this.failure = _.first(this.errors.alliance)
                        || (_.isEmpty(this.errors) ? this.translations.failed : '');

                    throw error;
                })
                .finally(() => { this.isSubmitted = false; });
        },

        run(method, url, parameters) {
            return this.send(method, url, parameters)
                .then(() => Promise.all([this.fetchData(), this.fetchList(this.page)]))
                .catch(() => {});
        },

        confirm(text, callback) {
            Swal.fire({
                icon: 'warning',
                text,
                showCancelButton: true,
                confirmButtonText: this.translations.yes,
                cancelButtonText: this.translations.cancel
            }).then(result => {
                if (result.value) {
                    callback();
                }
            });
        },

        error(name) {
            return _.first(this.errors[name]);
        },

        found() {
            this.send('post', this.urls.store, this.form).then(() => {
                this.isFounding = false;
                this.form = this.values();
                this.selectTab('members');
                this.fetchData();
            }).catch(() => {});
        },

        edit() {
            this.send('put', this.urls.store, this.form).then(() => {
                this.selectTab('members');
                this.fetchData();
            }).catch(() => {});
        },

        dissolve() {
            this.confirm(this.translations.dissolve, () => this.run('delete', this.urls.store));
        },

        leave() {
            this.confirm(this.translations.leave, () => this.run('post', this.urls.leave));
        },

        join(alliance) {
            this.selectTab(alliance.is_open || alliance.is_invited ? 'chat' : 'list');
            this.run('post', this.urls.join.replace('__id__', alliance.id));
        },

        decline(alliance) {
            this.run('delete', this.urls.join.replace('__id__', alliance.id));
        },

        invite() {
            this.send('post', this.urls.invite, { username: this.invited.trim() }).then(() => {
                this.invited = '';
                this.success = this.translations.invited;
                this.fetchData();
            }).catch(() => {});
        },

        accept(request) {
            this.run('post', this.urls.request.replace('__id__', request.id));
        },

        reject(request) {
            this.run('delete', this.urls.request.replace('__id__', request.id));
        },

        changeRole(member, role) {
            const url = this.urls.member.replace('__id__', encodeURIComponent(member.username));
            const callback = () => this.run('put', url, { role });

            if (role > 1) {
                this.confirm(this.translations.leader, callback);
            } else {
                callback();
            }
        },

        kick(member) {
            this.confirm(this.translations.kick, () => this.run(
                'delete', this.urls.member.replace('__id__', encodeURIComponent(member.username))
            ));
        },

        write() {
            if (!this.message.trim()) {
                return;
            }

            this.send('post', this.urls.message, { message: this.message }).then(() => {
                this.message = '';
                this.fetchMessages(1);
            }).catch(() => {});
        },

        report(item) {
            this.openAfterHidden(
                () => EventBus.$emit('report-click', 'chat', item.id, item.username)
            );
        },

        openUser(username) {
            this.openAfterHidden(
                () => EventBus.$emit('profile-click', username)
            );
        }
    }
});
