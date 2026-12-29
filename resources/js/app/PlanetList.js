import CompletionLog from './CompletionLog';
import ShowsPlanet from './ShowsPlanet';

export default CompletionLog.extend({
    mixins: [
        ShowsPlanet
    ],

    props: [
        'username',
        'close'
    ],

    computed: {
        dataUrl() {
            return this.url.replace('__user__', this.username);
        }
    },

    methods: {
        move(planet) {
            this.showPlanet(planet);
        }
    }
});
