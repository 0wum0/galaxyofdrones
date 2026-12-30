import Ads from './Ads';
import Native from './Native';

/**
 * Take back the consent to the ads, as easy as it was given.
 */
export default {
    props: [
        'app'
    ],

    data() {
        return {
            isGiven: Ads.hasConsent(),
            isDone: false,
            hasNoOptions: false
        };
    },

    created() {
        window.addEventListener('ad-consent', this.update);
    },

    beforeDestroy() {
        window.removeEventListener('ad-consent', this.update);
    },

    methods: {
        update() {
            this.isGiven = Ads.hasConsent();
        },

        /**
         * Google has its own window for the consent in the app.
         */
        openOptions() {
            this.hasNoOptions = false;

            Native.call('ad-privacy', { app: this.app.app }, 0)
                .catch(() => false)
                .then(isShown => { this.hasNoOptions = !isShown; });
        },

        withdraw() {
            Ads.withdrawConsent();
            this.isDone = true;
        }
    }
};
