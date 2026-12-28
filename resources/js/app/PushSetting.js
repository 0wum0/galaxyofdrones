import Push from './Push';

export default {
    props: ['defaultTypes'],

    data() {
        return {
            isSubmitted: false,
            isActive: false,
            canInstall: false,
            isApp: Push.isApp(),
            needsApp: Push.needsApp(),
            isSupported: Push.isSupported(),
            permission: Push.permission(),
            message: '',
            code: '',
            types: []
        };
    },

    created() {
        const settings = Push.settings();

        this.types = settings ? settings.types : this.defaultTypes;
        this.isActive = !!settings && this.permission === 'granted';

        this.updateInstall();
        Push.listeners.push(this.updateInstall);
    },

    beforeDestroy() {
        Push.listeners = _.without(Push.listeners, this.updateInstall);
    },

    methods: {
        updateInstall() {
            this.canInstall = !!Push.installEvent;
        },

        install() {
            Push.install();
        },

        async submit(callback) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.message = '';
            this.code = '';

            try {
                this.message = await callback();
            } catch (e) {
                this.code = e.response ? `HTTP ${e.response.status}` : e.name;
                this.message = ['AbortError', 'TimeoutError'].includes(e.name) ? 'service' : 'failed';
            }

            this.permission = Push.permission();
            this.isSubmitted = false;
        },

        save() {
            this.submit(async () => {
                const isNew = !this.isActive;

                // Safari only asks directly after the click.
                if (isNew && await Notification.requestPermission() !== 'granted') {
                    return Push.permission() === 'denied' ? '' : 'dismissed';
                }

                await Push.enable(this.types);
                this.isActive = true;

                return isNew ? this.sendTest() : 'saved';
            });
        },

        test() {
            this.submit(() => this.sendTest());
        },

        async sendTest() {
            let result = await Push.test();

            if ([404, 410].includes(result.status)) {
                await Push.renew(this.types);
                result = await Push.test();
            }

            if (result.is_sent) {
                return 'tested';
            }

            this.code = `Push ${result.status}`;

            return 'failed';
        },

        disable() {
            this.submit(async () => {
                await Push.disable();
                this.isActive = false;

                return 'disabled';
            });
        }
    }
};
