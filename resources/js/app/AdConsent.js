import Ads from './Ads';

/**
 * Take back the consent to the ads, as easy as it was given.
 */
export default {
    data() {
        return {
            isGiven: Ads.hasConsent(),
            isDone: false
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

        withdraw() {
            Ads.withdrawConsent();
            this.isDone = true;
        }
    }
};
