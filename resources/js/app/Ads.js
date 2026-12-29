/**
 * The ads of Google. Nothing is loaded before the player has agreed.
 */
const URL = 'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js';
const TIMEOUT = 12000;
const CONSENT_KEY = 'ad-consent';

let loading;

const load = (client, isTest) => {
    if (!loading) {
        loading = new Promise((resolve, reject) => {
            const script = document.createElement('script');

            window.adsbygoogle = window.adsbygoogle || [];
            window.adsbygoogle.requestNonPersonalizedAds = 1;
            window.adBreak = options => window.adsbygoogle.push(options);
            window.adConfig = window.adBreak;

            script.async = true;
            script.crossOrigin = 'anonymous';
            script.src = `${URL}?client=${encodeURIComponent(client)}`;

            if (isTest) {
                script.setAttribute('data-adbreak-test', 'on');
            }

            script.onerror = reject;
            script.onload = () => window.adConfig({ preloadAdBreaks: 'on', sound: 'on', onReady: resolve });
            document.head.appendChild(script);
            setTimeout(reject, TIMEOUT);
        });

        // The next click can try it again.
        loading.catch(() => { loading = undefined; });
    }

    return loading;
};

export default {
    hasConsent() {
        return Boolean(localStorage.getItem(CONSENT_KEY));
    },

    giveConsent() {
        localStorage.setItem(CONSENT_KEY, new Date().toISOString());
        window.dispatchEvent(new Event('ad-consent'));
    },

    /**
     * Forget the consent and everything Google has stored on this website.
     */
    withdrawConsent() {
        const host = window.location.hostname.split('.');

        localStorage.removeItem(CONSENT_KEY);
        Object.keys(localStorage).filter(key => /^(google_|goog_|__g)/.test(key))
            .forEach(key => localStorage.removeItem(key));

        document.cookie.split(';').map(cookie => cookie.split('=')[0].trim())
            .filter(name => /^(__g|__eoi|_gcl_|FCNEC|FCCDCF|GoogleAdServingTest)/.test(name))
            .forEach(name => {
                host.forEach((part, index) => {
                    const domain = host.slice(index).join('.');

                    document.cookie = `${name}=; Max-Age=0; path=/; domain=.${domain}`;
                });
                document.cookie = `${name}=; Max-Age=0; path=/`;
            });

        window.dispatchEvent(new Event('ad-consent'));

        // The script of Google only leaves the page with a new one.
        if (loading) {
            setTimeout(() => window.location.reload(), 1500);
        }
    },

    /**
     * Show an ad. The result is "viewed", "dismissed" or "unavailable".
     */
    show({ client, isTest, start }) {
        return load(client, isTest).then(() => new Promise(resolve => {
            let result = 'unavailable';
            const timeout = setTimeout(() => resolve(result), TIMEOUT);

            window.adBreak({
                type: 'reward',
                name: 'solarion',
                // The player has already said yes.
                beforeReward: showAd => {
                    clearTimeout(timeout);
                    start().then(showAd).catch(() => resolve('unavailable'));
                },
                adViewed: () => { result = 'viewed'; },
                adDismissed: () => { result = 'dismissed'; },
                adBreakDone: () => {
                    clearTimeout(timeout);
                    resolve(result);
                }
            });
        })).catch(() => 'unavailable');
    }
};
