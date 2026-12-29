/**
 * Sends the video with the ships and the link. The messengers show videos in
 * the chat, but they never move the picture of a link.
 */
export default {
    props: ['url', 'share'],

    data() {
        return {
            file: null,
            isFailed: false,
            isCopied: false
        };
    },

    computed: {
        canShare() {
            return !!navigator.canShare && navigator.canShare({ files: [this.file || new File(['x'], 'x.mp4', { type: 'video/mp4' })] });
        }
    },

    created() {
        this.load();
    },

    methods: {
        // It has to be there before the click, because the browser only opens
        // the dialog directly after it.
        load() {
            this.isFailed = false;

            if (!this.canShare) {
                return;
            }

            fetch(this.url).then(response => {
                if (!response.ok) {
                    throw new Error(response.status);
                }

                return response.blob();
            }).then(blob => {
                this.file = new File([blob], 'galaxy-of-drones.mp4', { type: 'video/mp4' });
            }).catch(() => { this.isFailed = true; });
        },

        send() {
            const { link, text } = this.share;

            // Some apps drop the text beside a video, then it can be pasted.
            if (navigator.clipboard) {
                navigator.clipboard.writeText(link).then(() => { this.isCopied = true; }, () => {});
            }

            // The promise is also rejected if the player closes the dialog.
            navigator.share({ files: [this.file], text: `${text} ${link}` }).catch(() => {});
        }
    }
};
