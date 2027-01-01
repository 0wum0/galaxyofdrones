import { EventBus } from '../event-bus';
import Sound from './Sound';

/**
 * An ad of our own, with a picture or a video. The time only runs while the
 * player can see it.
 */
export default {
    data() {
        return {
            ad: undefined,
            remaining: 0,
            hasVideo: false,
            isMuted: false
        };
    },

    created() {
        EventBus.$on('house-ad', this.open);
        document.addEventListener('visibilitychange', this.updateVideo);
    },

    beforeDestroy() {
        document.removeEventListener('visibilitychange', this.updateVideo);
        clearInterval(this.interval);
        Sound.setQuiet(false);
    },

    methods: {
        open({ ad, done, click }) {
            this.ad = ad;
            this.done = done;
            this.click = click;
            this.remaining = ad.seconds;
            this.hasVideo = Boolean(ad.video);
            this.isMuted = Sound.settings.volume < 1;
            this.waiting = 0;
            clearInterval(this.interval);
            this.interval = setInterval(this.tick, 1000);
            this.$nextTick(() => {
                this.$refs.box.focus();
                this.startVideo();
            });
        },

        tick() {
            if (document.hidden || this.remaining <= 0) {
                return;
            }

            if (!this.hasVideo) {
                this.remaining -= 1;

                return;
            }

            // Nobody has to wait for a video which does not come.
            const time = this.$refs.video ? this.$refs.video.currentTime : 0;

            this.waiting = time > this.lastTime ? 0 : this.waiting + 1;
            this.lastTime = time;

            if (this.waiting > 8) {
                this.showImage();
            }
        },

        startVideo() {
            if (!this.hasVideo) {
                return;
            }

            const { video } = this.$refs;

            this.lastTime = 0;
            video.volume = Math.sqrt(Sound.settings.volume / 100);
            Sound.setQuiet(true);

            // Some browsers only allow it without sound.
            Promise.resolve(video.play()).catch(() => {
                this.isMuted = true;
                video.muted = true;

                return video.play();
            }).catch(() => {});
        },

        tickVideo() {
            const { video } = this.$refs;

            if (video && this.ad) {
                const left = Math.ceil(this.ad.seconds - video.currentTime);

                this.remaining = Math.max(0, Math.min(this.remaining, left));
            }
        },

        updateVideo() {
            const { video } = this.$refs;

            if (!this.ad || !video || video.ended) {
                return;
            }

            if (document.hidden) {
                video.pause();
            } else {
                Promise.resolve(video.play()).catch(() => {});
            }
        },

        toggleSound() {
            const { video } = this.$refs;

            this.isMuted = !this.isMuted;
            video.muted = this.isMuted;

            if (!this.isMuted && video.volume < 0.1) {
                video.volume = 0.6;
            }

            if (video.paused && !video.ended) {
                Promise.resolve(video.play()).catch(() => {});
            }
        },

        /**
         * The picture is there if the video does not work.
         */
        showImage() {
            this.hasVideo = false;
            Sound.setQuiet(false);
        },

        close() {
            if (!this.ad) {
                return;
            }

            clearInterval(this.interval);
            Sound.setQuiet(false);
            this.ad = undefined;
            this.done(this.remaining > 0 ? 'dismissed' : 'viewed');
        }
    }
};
