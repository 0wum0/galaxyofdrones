import Sound from './Sound';

// The folders with recorded sentences.
const LANGUAGES = ['de', 'en', 'es', 'fr', 'pl'];

/**
 * The recorded sentences. They are played like all other sounds, because the
 * own voice of some devices stays silent.
 */
export default {
    index: undefined,

    /**
     * Load the list of the recorded sentences.
     */
    load() {
        const locale = (document.documentElement.lang || 'en').slice(0, 2);
        const path = `${window.GALAXY_FILES || ''}/voice/${LANGUAGES.includes(locale) ? locale : 'en'}`;

        this.loading = this.loading || window
            .fetch(`${path}/index.json`, { cache: 'no-cache' })
            .then(response => (response.ok ? response.json() : Promise.reject()))
            .then(({ version, clips }) => {
                this.index = { path, version, clips: new Set(clips) };
            })
            .catch(() => { this.loading = undefined; });

        return this.loading;
    },

    /**
     * The same number as in record.py (FNV-1a).
     */
    key(text) {
        /* eslint-disable no-bitwise */
        return _.reduce(text.trim().split(''), (value, char) => (
            Math.imul(value ^ char.charCodeAt(0), 0x01000193) >>> 0
        ), 0x811c9dc5).toString(16).padStart(8, '0');
        /* eslint-enable no-bitwise */
    },

    /**
     * Get the address of the first sentence which is recorded.
     */
    find(texts) {
        if (!this.index || !Sound.isSupported()) {
            return undefined;
        }

        const { path, version, clips } = this.index;
        const key = _.find(_.map(_.compact(texts), this.key), item => clips.has(item));

        return key && `${path}/${key}.mp3?v=${version}`;
    }
};
