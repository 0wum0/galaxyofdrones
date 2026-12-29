import Vue from 'vue';
import Sound from './Sound';
import Voice from './Voice';

/**
 * The commanders of the player for all windows which can send a fleet.
 */
export default new Vue({
    data() {
        return {
            url: undefined,
            state: undefined,
            isFailed: false
        };
    },

    computed: {
        own() {
            return _.filter(_.get(this.state, 'commanders'), 'id');
        }
    },

    methods: {
        load() {
            return this.url
                ? axios.get(this.url, { isSilent: true }).then(({ data }) => {
                    this.state = data;
                    this.isFailed = false;
                }).catch(() => { this.isFailed = true; })
                : Promise.resolve();
        },

        isFree({ rest, fleet }) {
            return !rest && !fleet;
        },

        /**
         * Get an effect of the commander as a factor, for example 1.12.
         */
        factor(id, ability) {
            return 1 + _.get(_.find(this.own, { id }), ['effects', ability], 0) / 100;
        },

        speak(text) {
            Voice.stop();
            Voice.speak(text);
        },

        /**
         * The fleet of the commander has started.
         */
        sent(id) {
            const commander = _.find(this.own, { id });

            if (commander && Sound.settings.voice) {
                this.speak(commander.voices.go);
            }

            return this.load();
        }
    }
});
