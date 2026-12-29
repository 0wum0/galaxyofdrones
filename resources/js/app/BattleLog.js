import { EventBus } from '../event-bus';
import CompletionLog from './CompletionLog';
import ShareLink from './ShareLink';

export default CompletionLog.extend({
    components: { ShareLink },

    props: ['openAfterHidden', 'shareUrl'],

    data() {
        return {
            collapsed: [],
            // The battle whose link is shown.
            shared: undefined,
            isSharing: false,
            isShareFailed: false
        };
    },

    created() {
        // There is one list for the battles and one for the scouts.
        EventBus.$on('battle-share', battleLog => {
            if (this.isEnabled) {
                this.share(battleLog);
            }
        });
    },

    methods: {
        isCollapsed(battleLog) {
            return _.includes(
                this.collapsed, battleLog.id
            );
        },

        collapse(battleLog) {
            const index = _.indexOf(
                this.collapsed, battleLog.id
            );

            if (index > -1) {
                this.collapsed.splice(index, 1);
            } else {
                this.collapsed.push(battleLog.id);
            }
        },

        canView(battleLog) {
            return battleLog.attacker_units.length > 0;
        },

        view(battleLog) {
            EventBus.$emit('battle-view', battleLog);
        },

        sendToChat({ id, attacker, defender }) {
            EventBus.$emit('chat-attach', {
                type: 'battle', id, title: `${attacker.username} – ${defender.username}`
            });
        },

        // A second click closes the link again.
        toggleShare(battleLog) {
            if (this.shared === battleLog.id) {
                this.shared = undefined;
            } else {
                this.share(battleLog);
            }
        },

        async share(battleLog) {
            this.shared = battleLog.id;
            this.isShareFailed = false;

            if (!battleLog.share) {
                await this.changeShare(battleLog, 'post');
            }

            await this.$nextTick();

            const panel = this.$el.querySelector('.battle-log-share');

            if (panel) {
                panel.scrollIntoView({ block: 'nearest' });
            }
        },

        async unshare(battleLog) {
            await this.changeShare(battleLog, 'delete');

            if (!this.isShareFailed) {
                this.shared = undefined;
            }
        },

        async changeShare(battleLog, method) {
            if (this.isSharing) {
                return;
            }

            this.isSharing = true;
            this.isShareFailed = false;

            try {
                const { data } = await axios[method](this.shareUrl.replace('__battle__', battleLog.id));

                // The list could have been loaded again.
                const current = _.find(this.data.data, { id: battleLog.id });

                if (current) {
                    current.share = data || null;
                }
            } catch (error) {
                this.isShareFailed = true;
            } finally {
                this.isSharing = false;
            }
        },

        openUser(username) {
            this.openAfterHidden(
                () => EventBus.$emit('profile-click', username)
            );
        }
    }
});
