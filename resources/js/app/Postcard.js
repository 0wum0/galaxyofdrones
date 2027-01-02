import {
    EPICS, FLAGS, MONUMENTS, TEAM, WORLDS
} from './decorItems';
import image from './Image';

/**
 * A small picture of the planet with its decoration.
 */
export default {
    props: ['resource', 'decor'],

    render(h) {
        const { monument, light, flag } = this.decor || {};
        const row = (index, count) => `${(index / (count - 1)) * 100}%`;

        const kind = _.find([
            { items: TEAM, name: ['is-epic', `is-${monument}`] },
            { items: EPICS, name: ['is-epic', `is-${monument}`] },
            { items: WORLDS, name: ['is-world'] },
            { items: MONUMENTS, name: [] }
        ], ({ items }) => items.includes(monument));

        return h('div', { class: ['postcard', `postcard-${image('resource', this.resource)}`] }, _.compact([
            light && h('i', { key: light, class: ['postcard-light', `is-${light}`] }),
            TEAM.includes(flag) && h('i', { key: flag, class: ['postcard-flag', `is-${flag}`] }),
            FLAGS.includes(flag) && h('i', {
                key: 'flag',
                class: 'postcard-flag',
                style: { backgroundPositionY: row(FLAGS.indexOf(flag), FLAGS.length) }
            }),
            kind && h('i', {
                key: monument,
                class: ['postcard-monument', ...kind.name],
                style: kind.items !== TEAM && {
                    backgroundPositionX: row(kind.items.indexOf(monument), kind.items.length)
                }
            })
        ]));
    }
};
