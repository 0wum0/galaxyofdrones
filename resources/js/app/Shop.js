import { EventBus } from '../event-bus';
import Ads from './Ads';
import Modal from './Modal';
import Native from './Native';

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
            // The packs of the store with their price for this player.
            prices: {},
            selected: undefined,
            hasConsent: false,
            isSubmitted: false,
            error: ''
        };
    },

    computed: {
        hasStore() {
            return this.data.providers.includes(this.store) && !_.isEmpty(this.prices);
        },

        providers() {
            return this.data.providers.filter(provider => provider !== this.store || this.hasStore);
        },

        isStoreOnly() {
            return this.hasStore && this.providers.length === 1;
        },

        packs() {
            return this.isStoreOnly
                ? this.data.packs.filter(({ product }) => this.prices[product])
                : this.data.packs;
        }
    },

    created() {
        // Google Play or the App Store, they have their own rules.
        this.store = Native.isApple() ? 'apple' : 'google';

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

        if (Native.isApp()) {
            // Something can be paid while the app was closed. Old apps do not know this.
            setTimeout(this.deliverOpen, 4000);
            window.addEventListener('shop-update', this.deliverOpen);
        }
    },

    methods: {
        openPass() {
            this.openAfterHidden(() => EventBus.$emit('pass-click'));
        },

        openOfficers() {
            this.openAfterHidden(() => EventBus.$emit('officers-click'));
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
            return axios.get(this.url).then(({ data }) => this.loadPrices(data));
        },

        /**
         * The store knows the prices in the money of the player.
         */
        loadPrices(data) {
            const products = data.packs.map(({ product }) => product);

            if (!Native.isApp() || !data.providers.includes(this.store)
                || !_.isEmpty(this.prices)) {
                this.data = data;

                return undefined;
            }

            return Native.call('shop-products', { products }, 8000)
                .then(prices => { this.prices = prices; })
                .catch(_.noop)
                .then(() => { this.data = data; });
        },

        priceOf({ price, product }) {
            return (this.isStoreOnly && this.prices[product]) || price;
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
                .then(({ data }) => {
                    if (provider === this.store) {
                        this.buyInStore(data);
                    } else {
                        window.location.href = data.url;
                    }
                })
                .catch(({ response }) => {
                    this.error = _.get(response, 'data.errors.pack[0]') || this.texts.unavailable;
                    this.isSubmitted = false;
                });
        },

        buyInStore(data) {
            // The player needs time for it.
            Native.call('shop-buy', data, 0)
                .then(this.deliver)
                .then(result => {
                    this.selected = undefined;
                    this.notify(result === 'paid' ? 'success' : 'info', this.texts.results[result]);
                })
                .catch(({ name }) => {
                    this.error = name === 'AbortError'
                        ? this.texts.results.cancelled
                        : this.texts.unavailable;
                })
                .finally(() => { this.isSubmitted = false; });
        },

        deliverOpen() {
            Native.call('shop-open').then(this.deliver).catch(_.noop);
        },

        /**
         * The server checks the receipts. If this fails, the app
         * still has them at the next start.
         */
        deliver(items) {
            const paid = items.filter(item => item.is_paid);
            const receipts = paid.map(({ token }) => token);

            if (!receipts.length) {
                return 'pending';
            }

            return axios.post(`${this.url}/${this.store}`, { receipts }, { isSilent: true })
                .then(({ data }) => {
                    this.data = _.omit(data, ['count', 'delivered']);

                    // Apple wants to know it from the app, Google from the server.
                    if (Native.isApple() && data.count) {
                        Native.call('shop-finish', { ids: data.delivered.map(i => paid[i].id) }).catch(_.noop);
                    }

                    return data.count ? 'paid' : 'pending';
                })
                .catch(() => 'pending');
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
            if (!this.data.ads.has_google || this.isHouseTurn()) {
                this.showHouseAd(callback);

                return;
            }

            // In the app Google asks for the consent.
            if (this.data.ads.app || Ads.hasConsent()) {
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

        /**
         * Our own ads and the ones of Google take turns, as often as the
         * administrator wants. The first one is random.
         */
        isHouseTurn() {
            const { has_house: hasHouse, house_percent: percent } = this.data.ads;

            if (!hasHouse) {
                return false;
            }

            this.share = (this.share === undefined ? Math.random() * 100 : this.share) + percent;

            if (this.share < 100) {
                return false;
            }

            this.share -= 100;

            return true;
        },

        showAd(callback) {
            let token;

            Swal.fire({
                title: this.texts.loading,
                showConfirmButton: false,
                allowOutsideClick: false
            });

            const start = () => axios.post(this.adUrl).then(({ data }) => { token = data.token; });
            const { app } = this.data.ads;

            (app ? start().then(() => Native.call('ad-show', app, 0)).catch(() => 'unavailable') : Ads.show({
                client: this.client,
                isTest: this.isTest,
                start: () => start().then(() => Swal.close())
            })).then(result => {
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
