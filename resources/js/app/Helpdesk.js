import { EventBus } from '../event-bus';
import HasTab from './HasTab';
import Modal from './Modal';
import Sync from './Sync';

/**
 * The support: the questions of the player, and for the team also the ones of
 * all players and the reports.
 */
export default Modal.extend({
    props: ['url', 'reportUrl', 'texts'],

    mixins: [HasTab],

    data() {
        return {
            selectedTab: 'mine',
            view: 'list',
            page: 1,
            data: undefined,
            ticket: undefined,
            reports: undefined,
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
            this.selectedTab = isTeam ? 'team' : 'mine';
            this.fetchData().then(() => this.$modal.modal());
        },

        select(tab) {
            this.selectTab(tab);
            this.fetchData();
        },

        fetchData(page = 1) {
            const tab = this.selectedTab;
            const url = { mine: this.url, team: `${this.url}/team`, reports: this.reportUrl }[tab];

            this.error = '';

            return axios.get(url, { params: { page } }).then(({ data }) => {
                if (tab !== this.selectedTab) {
                    return;
                }

                if (tab === 'reports') {
                    this.setReports(data);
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
                Sync.poll();

                this.$nextTick(() => {
                    const { conversation } = this.$refs;

                    conversation.scrollTop = conversation.scrollHeight;
                });
            }).catch(() => { this.error = this.texts.failed; });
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
