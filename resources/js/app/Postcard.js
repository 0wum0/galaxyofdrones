import { FLAGS, MONUMENTS } from './decorItems';
import image from './Image';

/**
 * A small picture of the planet with its decoration.
 */
export default {
    props: ['resource', 'decor'],

    render(h) {
        const { monument, light, flag } = this.decor || {};
        const row = (index, count) => `${(index / (count - 1)) * 100}%`;

        return h('div', { class: ['postcard', `postcard-${image('resource', this.resource)}`] }, _.compact([
            light && h('i', { key: light, class: ['postcard-light', `is-${light}`] }),
            flag && h('i', {
                class: 'postcard-flag',
                style: { backgroundPositionY: row(FLAGS.indexOf(flag), FLAGS.length) }
            }),
            monument && h('i', {
                class: 'postcard-monument',
                style: { backgroundPositionX: row(MONUMENTS.indexOf(monument), MONUMENTS.length) }
            })
        ]));
    }
};
