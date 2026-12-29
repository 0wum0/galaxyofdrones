/**
 * Shows a link which can be copied or sent with the apps of the device.
 */
export default {
    props: ['data'],

    data() {
        return {
            isCopied: false,
            canShare: !!navigator.share
        };
    },

    methods: {
        share() {
            const { link, text, title } = this.data;

            // The promise is also rejected if the player closes the dialog.
            navigator.share({ title, text, url: link }).catch(() => {});
        },

        copy() {
            // In a list the reference would be an array.
            const link = this.$el.querySelector('input');

            link.focus();
            link.select();
            link.setSelectionRange(0, link.value.length);

            const done = () => {
                this.isCopied = true;
                setTimeout(() => { this.isCopied = false; }, 3000);
            };

            const fallback = () => {
                if (document.execCommand('copy')) {
                    done();
                }
            };

            if (navigator.clipboard) {
                navigator.clipboard.writeText(link.value).then(done, fallback);
            } else {
                fallback();
            }
        }
    }
};
