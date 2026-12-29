import { EventBus } from '../event-bus';
import Effects from './Effects';
import ErrorLog from './ErrorLog';
import Modal from './Modal';
import takeScreenshot from './Screenshot';

const TITLE_LENGTH = 100;

/**
 * A bug report with a picture of the screen and the details of the device.
 */
export default Modal.extend({
    props: ['url', 'texts'],

    data() {
        return {
            body: '',
            device: {},
            error: '',
            hasPicture: true,
            isSent: false,
            isSubmitted: false,
            isTaking: false,
            picture: undefined,
            preview: ''
        };
    },

    created() {
        EventBus.$on('bug-click', this.open);

        // The bug may be in a window, so every window has the button.
        $(document).on('shown.bs.modal', '.modal', ({ target }) => {
            const header = target.querySelector('.modal-header');

            if (!header || target === this.$el || header.querySelector('.bug-button')) {
                return;
            }

            $('<button type="button" class="bug-button"><i class="fas fa-bug"></i></button>')
                .attr({ title: this.texts.title, 'aria-label': this.texts.title })
                .on('click', this.open)
                .insertBefore($(header).children('.close'));
        });
    },

    methods: {
        open() {
            if (this.isTaking) {
                return;
            }

            const $window = $('.modal.show').not(this.$el);

            this.isTaking = true;
            this.isSent = false;
            this.error = '';
            this.body = '';
            this.device = this.describe($window.find('.modal-title').first().text());
            this.setPicture();

            const $note = $('<p class="bug-taking" role="status"></p>')
                .text(this.texts.taking).appendTo(document.body);

            takeScreenshot()
                .then(this.setPicture)
                .catch(() => {})
                .then(() => {
                    $note.remove();
                    this.isTaking = false;
                    this.hasPicture = !!this.picture;

                    if ($window.length) {
                        $window.one('hidden.bs.modal', () => this.$modal.modal()).modal('hide');
                    } else {
                        this.$modal.modal();
                    }
                });
        },

        describe(title) {
            const connection = navigator.connection || {};
            const sidebar = document.querySelector('.sidebar');
            const planet = _.get(sidebar, '__vue__.data', {});
            const script = document.querySelector('script[src*="/js/app.js"]');
            const isApp = navigator.standalone || window.matchMedia('(display-mode: standalone)').matches;
            const universe = document.querySelector('meta[name="universe"]');

            return _.pickBy({
                page: window.location.pathname,
                window: _.trim(title),
                planet: planet.id && `${planet.display_name || planet.name} (${planet.id})`,
                browser: navigator.userAgent,
                screen: `${window.innerWidth} × ${window.innerHeight} (${window.screen.width} × `
                    + `${window.screen.height}, ${window.devicePixelRatio || 1}x)`,
                app: isApp ? this.texts.yes : this.texts.no,
                version: script && (script.src.split('id=')[1] || ''),
                effects: `${Effects.level || ''}`,
                connection: `${navigator.onLine ? 'online' : 'offline'} ${connection.effectiveType || ''}`,
                language: navigator.language,
                universe: universe && universe.content,
                errors: ErrorLog.text()
            });
        },

        setPicture(file) {
            if (this.preview) {
                URL.revokeObjectURL(this.preview);
            }

            this.picture = file;
            this.preview = file ? URL.createObjectURL(file) : '';
        },

        choosePicture({ target }) {
            if (target.files[0]) {
                this.setPicture(target.files[0]);
                this.hasPicture = true;
            }

            target.value = '';
        },

        send() {
            if (this.isSubmitted) {
                return;
            }

            const data = new FormData();

            data.append('category', 'bug');
            data.append('subject', _.truncate(
                `${this.texts.title}: ${this.body.replace(/\s+/g, ' ')}`, { length: TITLE_LENGTH }
            ));
            data.append('body', this.body);
            _.forEach(this.device, (value, key) => data.append(`device[${key}]`, value.slice(0, 2000)));

            if (this.picture && this.hasPicture) {
                data.append('picture', this.picture, this.picture.name || 'bild.jpg');
            }

            this.isSubmitted = true;
            this.error = '';

            axios.post(this.url, data).then(() => {
                this.isSent = true;
                this.setPicture();
            }).catch(error => {
                this.error = _.first(_.flatMap(_.get(error, 'response.data.errors', {})))
                    || this.texts.failed;
            }).finally(() => { this.isSubmitted = false; });
        }
    }
});
