import { EventBus } from '../event-bus';
import Ads from './Ads';
import Modal from './Modal';

/**
 * The shop and everything which costs Solarion or gives it for an ad.
 */
export default Modal.extend({
    props: [
        'url',
        'adUrl',
        'speedupUrl',
        'client',
        'isTest',
        'texts'
    ],

    data() {
        return {
            data: undefined,
            selected: undefined,
            hasConsent: false,
            isSubmitted: false,
            error: ''
        };
    },

    created() {
        EventBus.$on('shop-click', this.open);
        EventBus.$on('speedup-click', this.speedup);
        EventBus.$on('user-updated', () => this.isEnabled && this.fetchData());
    },

    mounted() {
        const { shop, ...query } = this.$route.query;

        // The player comes back from the payment page.
        if (this.texts.results[shop]) {
            this.$router.replace({ query }).catch(() => {});
            this.notify(shop === 'paid' ? 'success' : 'info', this.texts.results[shop]);
        }
    },

    methods: {
        openPass() {
            this.openAfterHidden(() => EventBus.$emit('pass-click'));
        },

        openStyle() {
            this.openAfterHidden(() => EventBus.$emit('style-click', 'decor'));
        },

        openSkins() {
            this.openAfterHidden(() => EventBus.$emit('skins-click'));
        },

        open() {
            this.selected = undefined;
            this.error = '';

            this.closeWindows(() => this.fetchData().then(() => this.$modal.modal()));
        },

        closeWindows(callback) {
            const $modals = $('.modal.show');

            if (!$modals.length) {
                callback();

                return;
            }

            $modals.one('hidden.bs.modal', () => setTimeout(callback, 50)).modal('hide');
        },

        fetchData() {
            return axios.get(this.url).then(({ data }) => { this.data = data; });
        },

        select(pack) {
            this.selected = pack;
            this.hasConsent = false;
            this.error = '';
            this.$nextTick(() => this.$refs.order.scrollIntoView({ behavior: 'smooth', block: 'center' }));
        },

        buy(provider) {
            if (this.isSubmitted) {
                return;
            }

            this.isSubmitted = true;
            this.error = '';

            axios.post(this.url, { pack: this.selected.key, provider, consent: this.hasConsent })
                .then(({ data }) => { window.location.href = data.url; })
                .catch(({ response }) => {
                    this.error = _.get(response, 'data.errors.pack[0]') || this.texts.unavailable;
                    this.isSubmitted = false;
                });
        },

        /**
         * Skip a part of the time. The caller gets the new time.
         */
        speedup({
            type, id, done, finish = _.noop
        }) {
            if (this.isSubmitted) {
                finish();

                return;
            }

            this.isSubmitted = true;

            axios.post(this.speedupUrl.replace('__type__', type).replace('__id__', id))
                .then(({ data }) => done(data.remaining))
                .catch(({ response }) => {
                    const status = _.get(response, 'status');

                    if (status === 402) {
                        this.offer(() => this.speedup({ type, id, done }));
                    } else {
                        this.notify('info', status === 400 ? this.texts.gone : this.texts.failed);
                    }
                })
                .finally(() => {
                    this.isSubmitted = false;
                    finish();
                });
        },

        /**
         * The player has no Solarion, but nobody has to see an ad.
         */
        offer(callback) {
            this.fetchData().then(() => {
                const { is_enabled: isEnabled, left } = this.data.ads;
                const canWatch = isEnabled && left > 0;
                const noAd = isEnabled ? this.texts.noAdLeft : this.texts.noAd;

                Swal.fire({
                    imageUrl: this.texts.adImage,
                    imageWidth: 128,
                    imageHeight: 128,
                    imageAlt: '',
                    title: this.texts.empty,
                    text: canWatch ? this.texts.ask : noAd,
                    customClass: { popup: 'offer' },
                    showDenyButton: true,
                    showCancelButton: true,
                    confirmButtonText: this.texts.watchFor,
                    denyButtonColor: '#2ebd93',
                    denyButtonText: this.texts.shop,
                    cancelButtonText: this.texts.wait,
                    // All three ways stay visible, even if there is no ad.
                    didOpen: () => { Swal.getConfirmButton().disabled = !canWatch; }
                }).then(({ isConfirmed, isDenied }) => {
                    if (isConfirmed) {
                        this.watch(callback);
                    } else if (isDenied) {
                        this.open();
                    }
                });
            });
        },

        watch(callback) {
            if (!this.data.ads.has_google) {
                this.showHouseAd(callback);

                return;
            }

            if (Ads.hasConsent()) {
                this.showAd(callback);

                return;
            }

            Swal.fire({
                icon: 'info',
                title: this.texts.watch,
                text: this.texts.consent,
                footer: this.texts.consentLinks,
                showCancelButton: true,
                confirmButtonText: this.texts.accept,
                cancelButtonText: this.texts.cancel
            }).then(({ isConfirmed }) => {
                if (isConfirmed) {
                    Ads.giveConsent();
                    this.showAd(callback);
                }
            });
        },

        showAd(callback) {
            let token;

            Swal.fire({
                title: this.texts.loading,
                showConfirmButton: false,
                allowOutsideClick: false
            });

            Ads.show({
                client: this.client,
                isTest: this.isTest,
                start: () => axios.post(this.adUrl).then(({ data }) => {
                    token = data.token;
                    Swal.close();
                })
            }).then(result => {
                // Google has nothing or is blocked.
                if (result === 'unavailable' && this.data.ads.has_house) {
                    Swal.close();
                    this.showHouseAd(callback);

                    return;
                }

                if (result !== 'viewed') {
                    this.notify('info', this.texts[result]);

                    return;
                }

                this.finishAd(token, callback);
            });
        },

        /**
         * An ad of our own needs no consent, because nothing goes to others.
         */
        showHouseAd(callback) {
            axios.post(this.adUrl, { source: 'house' })
                .then(({ data: { ad, token } }) => EventBus.$emit('house-ad', {
                    ad,
                    click: () => axios.post(`${this.adUrl}/${token}/click`),
                    done: result => {
                        if (result === 'viewed') {
                            this.finishAd(token, callback);
                        } else {
                            this.notify('info', this.texts[result]);
                        }
                    }
                }))
                .catch(() => this.notify('error', this.texts.failed));
        },

        finishAd(token, callback) {
            axios.post(`${this.adUrl}/${token}`)
                .then(({ data }) => {
                    this.data = data;
                    this.notify('success', this.texts.rewarded);

                    if (_.isFunction(callback)) {
                        callback();
                    }
                })
                .catch(() => this.notify('error', this.texts.failed));
        },

        notify(icon, title) {
            Swal.fire({ icon, title });
        }
    }
});
