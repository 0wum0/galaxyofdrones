import Moment from 'moment';
import image from './Image';
import { levelTier } from './Sprites';

const isGerman = document.documentElement.lang === 'de';

const units = isGerman
    ? {
        k: 'k', m: ' Mio.', b: ' Mrd.', t: ' Bio.'
    }
    : {
        k: 'k', m: 'm', b: 'b', t: 't'
    };

function shorten(value, unit, decimals) {
    const result = value.toFixed(decimals);

    return `${isGerman ? result.replace('.', ',') : result}${units[unit]}`;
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
        const tier = type === 'building' ? levelTier(_.get(value, 'level')) : 1;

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
