import { EventBus } from '../event-bus';
import HasTab from './HasTab';
import Modal from './Modal';
import Sync from './Sync';

/**
 * The support: the questions of the player, and for the team also the ones of
 * all players and the reports.
 */
export default Modal.extend({
    props: ['url', 'reportUrl', 'watchUrl', 'texts'],

    mixins: [HasTab],

    data() {
        return {
            selectedTab: 'mine',
            view: 'list',
            page: 1,
            data: undefined,
            ticket: undefined,
            // The addresses of the pictures by the message.
            pictures: {},
            reports: undefined,
            cases: undefined,
            // The chosen decision and the reason for every reported player.
            decisions: {},
            form: {},
            body: '',
            error: '',
            isSubmitted: false
        };
    },

    created() {
        EventBus.$on('helpdesk-click', this.open);
    },

    computed: {
        hasPrev() {
            return this.data.tickets.current_page > 1;
        },

        hasNext() {
            return this.data.tickets.current_page < this.data.tickets.last_page;
        }
    },

    methods: {
        open(isTeam) {
            this.isSubmitted = false;
            const tab = isTeam ? 'team' : 'mine';

            this.selectedTab = tab;
            this.fetchData().then(() => {
                // The notice about a suspicious player opens the last tab.
                if (isTeam === 'watch') {
                    this.select('watch');
                }

                this.$modal.modal();
            });
        },

        select(tab) {
            this.selectTab(tab);
            this.fetchData();
        },

        fetchData(page = 1) {
            const tab = this.selectedTab;
            const url = {
                mine: this.url,
                team: `${this.url}/team`,
                reports: this.reportUrl,
                watch: this.watchUrl
            }[tab];

            this.error = '';

            return axios.get(url, { params: { page } }).then(({ data }) => {
                if (tab !== this.selectedTab) {
                    return;
                }

                if (tab === 'reports') {
                    this.setReports(data);
                } else if (tab === 'watch') {
                    this.setCases(data);
                } else {
                    this.data = data;
                }

                this.view = 'list';
            }).catch(() => { this.error = this.texts.failed; });
        },

        setReports(data) {
            this.reports = data;
            this.decisions = _.fromPairs(
                _.map(data.reports, ({ username }) => [username, { action: '', note: '' }])
            );
            this.data.report_count = _.sumBy(data.reports, 'items.length');
        },

        setCases({ cases }) {
            this.cases = cases;
            this.decisions = _.fromPairs(
                _.map(cases, ({ id }) => [`case-${id}`, { action: '', note: '' }])
            );
            this.data.watch_count = _.reject(cases, item => item.is_watched || item.level === 'watched').length;
        },

        decideCase({ id }) {
            this.send('put', `${this.watchUrl}/${id}`, this.decisions[`case-${id}`], data => {
                this.setCases(data);
                Sync.poll();
            });
        },

        prevPage() {
            this.fetchData(this.data.tickets.current_page - 1);
        },

        nextPage() {
            this.fetchData(this.data.tickets.current_page + 1);
        },

        show(id) {
            this.error = '';

            return axios.get(`${this.url}/${id}`).then(({ data }) => {
                this.ticket = data;
                this.body = '';
                this.view = 'ticket';
                this.loadPictures();
                Sync.poll();

                this.$nextTick(() => {
                    const { conversation } = this.$refs;

                    conversation.scrollTop = conversation.scrollHeight;
                });
            }).catch(() => { this.error = this.texts.failed; });
        },

        /**
         * Only the owner and the team can load them.
         */
        loadPictures() {
            const { ticket, messages } = this.ticket;

            _.forEach(this.pictures, URL.revokeObjectURL);
            this.pictures = {};

            _.forEach(_.filter(messages, 'has_picture'), ({ id }) => {
                axios.get(`${this.url}/${ticket.id}/picture/${id}`, { responseType: 'blob' })
                    .then(({ data }) => this.$set(this.pictures, id, URL.createObjectURL(data)))
                    .catch(() => {});
            });
        },

        reportBug() {
            this.openAfterHidden(() => EventBus.$emit('bug-click'));
        },

        write() {
            this.form = { category: '', subject: '', body: '' };
            this.error = '';
            this.view = 'write';
        },

        send(method, url, data, callback) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.error = '';

            axios[method](url, data).then(response => {
                this.isSubmitted = false;
                callback(response.data);
            }).catch(error => {
                this.isSubmitted = false;
                this.error = _.first(_.flatMap(_.get(error, 'response.data.errors', {}))) || this.texts.failed;
            });
        },

        create() {
            this.send('post', this.url, this.form, ({ id }) => this.show(id));
        },

        reply() {
            const { id } = this.ticket.ticket;

            this.send('post', `${this.url}/${id}`, { body: this.body }, () => this.show(id));
        },

        change(status) {
            const { id } = this.ticket.ticket;

            this.send('put', `${this.url}/${id}`, { status }, () => {
                Sync.poll();
                this.fetchData();
            });
        },

        decide({ username, items }) {
            const data = { ids: _.map(items, 'id'), ...this.decisions[username] };

            this.send('put', `${this.reportUrl}/${encodeURIComponent(username)}`, data, reports => {
                this.setReports(reports);
                Sync.poll();
            });
        },

        openFaq() {
            this.openAfterHidden(() => EventBus.$emit('faq-click'));
        },

        openUser(username) {
            this.openAfterHidden(() => EventBus.$emit('profile-click', username));
        }
    }
});
