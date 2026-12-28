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

            try {
                this.message = await callback();
            } catch (e) {
                this.message = 'failed';
            }

            this.permission = Push.permission();
            this.isSubmitted = false;
        },

        save() {
            this.submit(async () => {
                const isNew = !this.isActive;

                // Safari only asks directly after the click.
                if (isNew && await Notification.requestPermission() !== 'granted') {
                    return '';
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
            return await Push.test() ? 'tested' : 'failed';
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
