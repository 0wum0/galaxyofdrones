import Remaining from './Remaining';

export default Remaining.extend({
    props: [
        'completion',
        'available',
        'isCompletable',
        'store'
    ],

    created() {
        this.initRemaining(
            this.completion.remaining
        );
    },

    watch: {
        completion() {
            this.initRemaining(
                this.completion.remaining
            );
        }
    }
});
