import Moment from 'moment';
import image from './Image';
import { levelTier } from './Sprites';

// Without a language the numbers look like in English.
const UNITS = {
    de: {
        k: 'k', m: ' Mio.', b: ' Mrd.', t: ' Bio.'
    },
    en: {
        k: 'k', m: 'm', b: 'b', t: 't'
    },
    tr: {
        k: ' B', m: ' Mn', b: ' Mr', t: ' Tn'
    },
    es: {
        k: 'k', m: ' M', b: 'k M', t: ' B'
    },
    fr: {
        k: 'k', m: ' M', b: ' Md', t: ' Bn'
    },
    pl: {
        k: 'k', m: ' mln', b: ' mld', t: ' bln'
    }
};

const language = (document.documentElement.lang || 'en').slice(0, 2);
const units = UNITS[language] || UNITS.en;

function shorten(value, unit, decimals) {
    const result = value.toFixed(decimals);

    return `${units !== UNITS.en ? result.replace('.', ',') : result}${units[unit]}`;
}

export default {
    bracket(value) {
        return `(${value})`;
    },

    fromNow(value) {
        const datetime = Moment.utc(value, 'YYYY-MM-DD HH:mm:ss');

        if (!datetime.isValid()) {
            return value;
        }

        return datetime.fromNow();
    },

    item(value, type = 'resource') {
        const id = value && _.has(value, 'id')
            ? value.id
            : value;

        const name = `${type}-${image(type, id)}`;
        const tier = type === 'building' ? levelTier(_.get(value, 'level'), _.get(value, 'masterwork')) : 1;

        return tier > 1 ? `${name} ${name}-tier-${tier}` : name;
    },

    number(value, decimals = 2) {
        const abs = Math.abs(value);

        if (abs >= 10 ** 13) {
            return shorten(value / (10 ** 12), 't', decimals);
        }

        if (abs >= 10 ** 10) {
            return shorten(value / (10 ** 9), 'b', decimals);
        }

        if (abs >= 10 ** 7) {
            return shorten(value / (10 ** 6), 'm', decimals);
        }

        if (abs >= 10 ** 4) {
            return shorten(value / (10 ** 3), 'k', decimals);
        }

        return Math.round(value);
    },

    /**
     * Three digits are enough where only a little space is left.
     */
    compact(value) {
        const abs = Math.abs(value);
        const step = [[12, 't'], [9, 'b'], [6, 'm'], [3, 'k']].find(([power]) => abs >= 10 ** power);

        if (abs < 10 ** 4) {
            return Math.round(value);
        }

        const short = value / (10 ** step[0]);

        return shorten(short, step[1], Math.max(0, 3 - String(Math.trunc(Math.abs(short))).length));
    },

    percent(value) {
        return `${(value * 100).toFixed(0)}%`;
    },

    sign(value, number) {
        let direction = number;

        if (!direction) {
            direction = value;
        }

        const result = _.isNumber(value)
            ? Math.abs(value)
            : value;

        if (direction < 0) {
            return `-${result}`;
        }

        return `+${result}`;
    },

    timer(value) {
        const abs = Math.abs(value);

        let segments = [
            abs / 3600,
            (abs % 3600) / 60,
            abs % 60
        ];

        segments = _.map(
            segments, segment => _.padStart(Math.floor(segment), 2, '0')
        );

        const [
            hours, minutes, seconds
        ] = segments;

        return `${hours}:${minutes}:${seconds}`;
    }
};
