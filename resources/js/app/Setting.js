import { EventBus } from '../event-bus';
import AccountSetting from './AccountSetting';
import DeveloperSetting from './DeveloperSetting';
import DiscordSetting from './DiscordSetting';
import EffectSetting from './EffectSetting';
import Form from './Form';
import HasTab from './HasTab';
import PictureChooser from './Picture';
import PushSetting from './PushSetting';
import SoundSetting from './SoundSetting';
import TwoFactorSetting from './TwoFactorSetting';
import VacationSetting from './VacationSetting';
import WearSetting from './WearSetting';

export default Form.extend({
    components: {
        AccountSetting,
        DeveloperSetting,
        DiscordSetting,
        EffectSetting,
        PictureChooser,
        PushSetting,
        SoundSetting,
        TwoFactorSetting,
        VacationSetting,
        WearSetting
    },

    mixins: [
        HasTab
    ],

    data() {
        return {
            // The account belongs to the main game.
            selectedTab: window.STORAGE_SUFFIX ? 'sound' : 'profile',
            user: {
                email: '',
                avatar: '',
                is_notification_enabled: true,
                is_online_visible: true,
                is_return_enabled: false,
                has_two_factor: false
            }
        };
    },

    created() {
        EventBus.$on('setting-click', this.open);
        EventBus.$on('user-updated', user => { this.user = user; });
        EventBus.$on('two-factor-changed', isActive => { this.user.has_two_factor = isActive; });
    },

    computed: {
        method() {
            return 'put';
        }
    },

    methods: {
        open(tab) {
            if (tab) {
                this.selectTab(tab);
            }

            this.form = this.values();

            this.$nextTick(() => this.$modal.modal());
        },

        values() {
            return {
                email: this.user.email,
                password: '',
                password_confirmation: '',
                is_notification_enabled: this.user.is_notification_enabled,
                is_online_visible: this.user.is_online_visible,
                is_return_enabled: this.user.is_return_enabled
            };
        }
    }
});
