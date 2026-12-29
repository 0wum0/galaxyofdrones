/**
 * Choose a picture of the game or upload an own one. The own one is made small
 * in the browser, so nothing else of the photo leaves the device.
 */
export default {
    props: ['url', 'presets', 'value', 'texts'],

    data() {
        return {
            image: this.value,
            isSubmitted: false,
            notice: '',
            error: ''
        };
    },

    watch: {
        value(value) {
            this.image = value;
        }
    },

    methods: {
        choose(name) {
            this.send({ preset: name });
        },

        upload({ target }) {
            const file = _.first(target.files);

            if (!file) {
                return;
            }

            this.error = '';

            this.shrink(file).then(blob => {
                const data = new FormData();

                data.append('image', blob, 'image.jpg');
                this.send(data);
            }).catch(() => {
                this.error = this.texts.file;
            }).then(() => {
                target.value = '';
            });
        },

        shrink(file) {
            return new Promise((resolve, reject) => {
                const image = new Image();
                const url = URL.createObjectURL(file);

                image.onerror = reject;
                image.onload = () => {
                    const size = Math.min(image.width, image.height);
                    const canvas = document.createElement('canvas');
                    const context = canvas.getContext('2d');

                    canvas.width = 512;
                    canvas.height = 512;
                    context.fillStyle = '#111925';
                    context.fillRect(0, 0, 512, 512);
                    context.drawImage(
                        image, (image.width - size) / 2, (image.height - size) / 2, size, size,
                        0, 0, 512, 512
                    );
                    URL.revokeObjectURL(url);
                    canvas.toBlob(blob => (blob ? resolve(blob) : reject()), 'image/jpeg', 0.9);
                };
                image.src = url;
            });
        },

        send(data) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.notice = '';
            this.error = '';

            axios.post(this.url, data).then(response => {
                this.image = response.data.avatar || response.data.logo;
                this.notice = this.texts.saved;
                this.$emit('changed', this.image);
            }).catch(error => {
                this.error = _.first(_.flatMap(_.get(error, 'response.data.errors', {})))
                    || this.texts.failed;
            }).then(() => {
                this.isSubmitted = false;
            });
        }
    }
};
