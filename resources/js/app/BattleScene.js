import Effects from './Effects';
import image from './Image';
import Sound from './Sound';

/**
 * Paints a battle out of its report. The same report always shows the same
 * battle: the ships and the losses are real, only the way of the shots is not.
 */
const MAX_SHIPS = { high: 26, low: 16, off: 12 };
const MAX_PARTICLES = { high: 420, low: 160, off: 70 };
const TIMES = { arrive: 2.6, fight: 9.5, end: 3 };
const MAX_BUILDINGS = 5;
// The big moments are slower and nearer.
const HIGHLIGHT = { time: 1.3, speed: 0.32, pause: 2.2 };
const CAPTION_TIME = 1.8;
const CREDITS_TIME = 2.6;
// The longest side of a video, more would be too much for a phone.
const MAX_FILM_SIZE = 1280;
const MISSILE_SUPPLY = 8;

// The colors of the skins, like the filters in the styles.
const SKINS = {
    ember: '#ff5a32', ice: '#8fe4ff', toxic: '#8fe83a', violet: '#a56bff', neon: '#ff4fc3', gold: '#ffc83d'
};

// The places of the buildings in the sheet of the items.
const BUILDING_COLUMNS = 5;
const BUILDING_ROW = 3;

export const DURATION = TIMES.arrive + TIMES.fight + TIMES.end;

// A small generator of random numbers which always gives the same ones.
const createRandom = seed => {
    let state = (seed * 2654435761) % 4294967296;

    return (from = 0, to = 1) => {
        state = (state * 1664525 + 1013904223) % 4294967296;

        return from + (state / 4294967296) * (to - from);
    };
};

const load = url => new Promise(resolve => {
    const picture = new Image();

    picture.onload = () => resolve(picture);
    // The battle also works without a picture.
    picture.onerror = () => resolve(undefined);
    // The app on an iPhone has its files at another address.
    picture.crossOrigin = 'anonymous';
    picture.src = url;
});

// Not every phone knows the filters of a canvas, but all know this way.
const paint = (picture, color) => {
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d');

    canvas.width = picture.naturalWidth;
    canvas.height = picture.naturalHeight;
    context.drawImage(picture, 0, 0);
    context.globalCompositeOperation = 'color';
    context.fillStyle = color;
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.globalCompositeOperation = 'lighter';
    context.globalAlpha = 0.18;
    context.fillRect(0, 0, canvas.width, canvas.height);
    // The space around the ship stays empty.
    context.globalAlpha = 1;
    context.globalCompositeOperation = 'destination-in';
    context.drawImage(picture, 0, 0);

    return canvas;
};

export default class BattleScene {
    /**
     * @param sides the own side and the other one, each with units
     */
    constructor(canvas, {
        id, sides, buildings, enemy, imagePath, texts, background
    }) {
        this.canvas = canvas;
        this.context = canvas.getContext('2d');
        this.imagePath = imagePath;
        this.texts = texts;
        this.background = background;
        this.font = window.getComputedStyle(document.body).fontFamily;
        this.id = id;
        this.sides = sides;
        this.buildings = buildings;
        this.enemy = enemy;
        this.pictures = {};
        this.speed = 1;
        this.resize = this.resize.bind(this);
        window.addEventListener('resize', this.resize);
        this.resize();
        this.reset();
    }

    async load() {
        const ids = _.uniq(_.flatMap(this.sides, side => _.map(side.units, 'id')))
            .map(unit => image('unit', unit));
        const names = [...ids.map(id => `drone-${id}.webp`), 'sprite-item.webp'];

        if (this.enemy) {
            names.push(this.enemy.picture);
        }

        const pictures = await Promise.all(names.map(name => load(`${this.imagePath}/${name}`)));

        names.forEach((name, index) => { this.pictures[name] = pictures[index]; });

        this.ships.filter(ship => ship.skin && !this.pictures[ship.skin]).forEach(ship => {
            const [name, type] = ship.skin.split('#');

            if (this.pictures[name]) {
                this.pictures[ship.skin] = paint(this.pictures[name], SKINS[type]);
            }
        });
    }

    reset() {
        this.random = createRandom(this.id + 7);
        this.time = 0;
        this.shake = 0;
        // The clock of the spectator does not know the slow motion.
        this.clock = 0;
        this.credits = 0;
        this.highlight = undefined;
        this.caption = undefined;
        this.told = [];
        this.camera = { x: this.width / 2, y: this.height / 2, zoom: 1 };
        this.shots = [];
        this.particles = [];
        this.ships = _.flatMap(this.sides, (side, index) => this.createFleet(side, index));

        if (this.enemy) {
            this.ships.push(this.createEnemy());
        }

        this.sites = this.createSites();
        this.planLosses();
    }

    /**
     * A few ships stand for the whole fleet, but every type is there.
     */
    createFleet({ units, skin }, side) {
        const total = Math.max(1, _.sumBy(units, 'quantity'));
        const maximum = MAX_SHIPS[Effects.level];
        const share = Math.min(1, maximum / total);
        const ships = _.flatMap(_.filter(units, unit => unit.quantity > 0), unit => {
            const count = Math.max(1, Math.round(unit.quantity * share));
            let lost = Math.round((unit.losses / unit.quantity) * count);

            if (unit.losses >= unit.quantity) {
                lost = count;
            } else if (unit.losses > 0) {
                lost = Math.min(count - 1, Math.max(1, lost));
            }

            return _.times(count, index => ({
                side,
                picture: `drone-${image('unit', unit.id)}.webp`,
                skin: SKINS[skin] && `drone-${image('unit', unit.id)}.webp#${skin}`,
                size: 0.8 + Math.min(1.1, Math.sqrt(unit.supply || 1) * 0.17),
                hasMissiles: unit.supply >= MISSILE_SUPPLY,
                isLost: index < lost
            }));
        });

        // The small ships fly in the front.
        const sorted = _.sortBy(ships, 'size');
        const rows = Math.max(1, Math.ceil(Math.sqrt(sorted.length / 2.4)));
        const perRow = Math.ceil(sorted.length / rows);

        return sorted.map((ship, index) => {
            const row = Math.floor(index / perRow);
            const inRow = Math.min(perRow, sorted.length - row * perRow);
            const place = (index % perRow) - (inRow - 1) / 2;

            return this.createShip({
                ...ship,
                along: 0.2 + row * (0.24 / Math.max(3, rows)) + Math.abs(place) * 0.008,
                across: 0.5 + place * Math.min(0.13, 0.84 / perRow)
            });
        });
    }

    createShip(ship) {
        return {
            phase: this.random(0, 6),
            next: TIMES.arrive + this.random(0, 1.2),
            hit: 0,
            hitAngle: 0,
            isDead: false,
            ...ship
        };
    }

    /**
     * Pirates, bosses and nests are one big opponent.
     */
    createEnemy() {
        return this.createShip({
            side: 1,
            picture: this.enemy.picture,
            size: 4.2,
            hasMissiles: true,
            isLost: this.enemy.health <= 0,
            isBig: true,
            along: 0.2,
            across: 0.5
        });
    }

    createSites() {
        const count = Math.min(MAX_BUILDINGS, this.buildings.length);

        // The damaged ones and the turrets are the most interesting.
        return _.orderBy(this.buildings, ['losses', 'id'], ['desc', 'desc'])
            .slice(0, count)
            .map((building, index) => ({
                id: image('building', building.id),
                isLost: building.losses > 0,
                isDead: false,
                along: 0.075,
                across: (index + 0.5) / count
            }));
    }

    planLosses() {
        const lost = _.sortBy([
            ..._.filter(this.ships, 'isLost'), ..._.filter(this.sites, 'isLost')
        ], () => this.random());

        lost.forEach((item, index) => {
            const share = (index + this.random(0.2, 0.9)) / lost.length;

            item.diesAt = TIMES.arrive + 1.2 + share * (TIMES.fight - 1.6);

            // The big opponent falls at the end.
            if (item.isBig) {
                item.diesAt = TIMES.arrive + TIMES.fight - 0.3;
            }
        });
    }

    resize() {
        // The size of a video must not change.
        if (this.film && this.film.isReady) {
            return;
        }

        this.width = this.canvas.clientWidth;
        this.height = this.canvas.clientHeight;

        const ratio = Math.min(
            2,
            this.film
                ? MAX_FILM_SIZE / Math.max(this.width, this.height)
                : window.devicePixelRatio || 1
        );

        // A video needs even numbers.
        this.canvas.width = Math.floor((this.width * ratio) / 2) * 2;
        this.canvas.height = Math.floor((this.height * ratio) / 2) * 2;
        this.context.setTransform(ratio, 0, 0, ratio, 0, 0);
        this.isPortrait = this.height > this.width;
        this.unit = Math.min(this.width, this.height)
            * (this.isPortrait ? 0.115 : 0.095);
    }

    /**
     * The own fleet is on the left, on a phone it is below.
     */
    position(along, across, side) {
        const depth = side ? 1 - along : along;

        return this.isPortrait
            ? { x: across * this.width, y: (1 - depth) * this.height * 0.82 + this.height * 0.1 }
            : { x: depth * this.width, y: across * this.height * 0.74 + this.height * 0.15 };
    }

    shipPosition(ship) {
        const arrival = Math.min(1, this.time / TIMES.arrive);
        const ease = 1 - (1 - arrival) ** 3;
        const end = Math.max(0, this.time - TIMES.arrive - TIMES.fight);
        const sway = Math.sin(this.time * 1.1 + ship.phase);
        const place = this.position(
            ship.along - (1 - ease) * 0.75 + sway * 0.012 + end * end * 0.012,
            ship.across + Math.cos(this.time * 0.8 + ship.phase) * 0.012,
            ship.side
        );

        return place;
    }

    angle(side) {
        if (this.isPortrait) {
            return side ? Math.PI : 0;
        }

        return side ? -Math.PI / 2 : Math.PI / 2;
    }

    get isFinished() {
        return this.time >= DURATION && (!this.film || this.credits >= CREDITS_TIME);
    }

    /**
     * Everything has to be in the picture for a video, also the names.
     */
    async startFilm(film) {
        this.film = film;
        this.pictures.background = await load(this.background);
        this.pictures.logo = await load(`${this.imagePath}/logo.png`);
        this.resize();
        film.isReady = true;
        this.reset();
    }

    stopFilm() {
        this.film = undefined;
        this.resize();
        this.draw();
    }

    /**
     * How much of the losses has already happened on this side?
     */
    progress(side) {
        const lost = _.filter(this.ships, { side, isLost: true });

        return lost.length ? _.filter(lost, 'isDead').length / lost.length : 1;
    }

    /**
     * How much of the damage has the big opponent taken?
     */
    damage() {
        return Math.max(0, Math.min(1, (this.time - TIMES.arrive) / TIMES.fight));
    }

    update(seconds) {
        const real = Math.min(0.05, seconds) * this.speed;
        const isSlow = this.highlight && this.clock < this.highlight.end;
        const step = real * (isSlow ? HIGHLIGHT.speed : 1);

        this.clock += real;
        this.time += step;
        this.credits += this.time >= DURATION ? real : 0;

        if (this.time > TIMES.arrive) {
            this.tell('fire');
        }

        this.moveCamera(real);
        this.shake = Math.max(0, this.shake - step * 22);

        [...this.ships, ...this.sites].forEach(item => {
            if (!item.isDead && item.diesAt <= this.time) {
                this.destroyItem(item);
            }
        });

        if (this.time > TIMES.arrive && this.time < TIMES.arrive + TIMES.fight) {
            this.ships.forEach(ship => this.fire(ship));
            this.fireSites(step);
        }

        this.ships.forEach(ship => { ship.hit = Math.max(0, ship.hit - step * 2.6); });
        this.moveShots(step);
        this.moveParticles(step);
    }

    /**
     * Every title is only shown once.
     */
    tell(name, item) {
        if (!this.texts || this.told.includes(name)) {
            return;
        }

        this.told.push(name);
        this.caption = { text: this.texts[name], start: this.clock };

        const isTooSoon = this.highlight && this.clock < this.highlight.end + HIGHLIGHT.pause;

        if (item && !Effects.isOff() && (!isTooSoon || item.isBig)) {
            this.highlight = {
                ...this.itemPosition(item),
                zoom: item.isBig ? 1.3 : 1.75,
                end: this.clock + HIGHLIGHT.time
            };
        }
    }

    /**
     * Which title fits to the item which was just destroyed?
     */
    tellLoss(item) {
        const isShip = !!item.picture;

        if (item.isBig) {
            this.tell('giant', item);
        } else if (isShip && !_.some(this.ships, { side: item.side, isDead: false })) {
            this.tell('last', item);
        } else {
            this.tell(isShip ? 'first' : 'site', item);
        }
    }

    /**
     * It shows both fleets first and later the big moments.
     */
    cameraTarget() {
        const middle = { x: this.width / 2, y: this.height / 2, zoom: 1 };

        if (Effects.isOff()) {
            return middle;
        }

        if (this.clock < TIMES.arrive * 0.85) {
            const side = this.clock < TIMES.arrive * 0.42 ? 0 : 1;

            return { ...this.position(0.3, 0.5, side), zoom: 1.4 };
        }

        return this.highlight && this.clock < this.highlight.end ? this.highlight : middle;
    }

    moveCamera(seconds) {
        const target = this.cameraTarget();
        const share = Math.min(1, seconds * 4.5);

        ['x', 'y', 'zoom'].forEach(key => {
            this.camera[key] += (target[key] - this.camera[key]) * share;
        });
    }

    /**
     * The picture never ends inside the screen.
     */
    applyCamera() {
        const { x, y, zoom } = this.camera;
        const move = (value, size) => Math.min(
            0, Math.max(size - size * zoom, size / 2 - value * zoom)
        );

        this.context.translate(move(x, this.width), move(y, this.height));
        this.context.scale(zoom, zoom);
    }

    itemPosition(item) {
        return item.picture
            ? this.shipPosition(item)
            : this.position(item.along, item.across, this.siteSide());
    }

    siteSide() {
        return this.sides[0].isDefender ? 0 : 1;
    }

    targets(side) {
        const ships = _.filter(this.ships, ship => ship.side !== side && !ship.isDead);

        return side === this.siteSide() || (ships.length && Math.random() < 0.75)
            ? ships
            : [...ships, ..._.filter(this.sites, site => !site.isDead)];
    }

    fire(ship) {
        if (ship.isDead || ship.next > this.time) {
            return;
        }

        const target = _.sample(this.targets(ship.side));
        const rate = ship.isBig ? 0.22 : 1.1 + this.ships.length * 0.03;

        ship.next = this.time + rate * _.random(0.6, 1.5, true);

        if (target) {
            const isMissile = ship.hasMissiles && Math.random() < 0.55;

            this.shoot(this.shipPosition(ship), target, ship.side, isMissile);
        }
    }

    /**
     * The turrets on the planet help the defender.
     */
    fireSites(step) {
        this.sites.filter(site => Number(site.id) === 9 && !site.isDead).forEach(site => {
            const target = _.sample(this.targets(this.siteSide()));

            if (target && Math.random() < step * 1.4) {
                this.shoot(this.itemPosition(site), target, this.siteSide(), true);
            }
        });
    }

    shoot(from, target, side, isMissile) {
        const to = this.itemPosition(target);
        const distance = Math.hypot(to.x - from.x, to.y - from.y);

        this.shots.push({
            from,
            target,
            isMissile,
            color: side ? '#ff6a4d' : '#62d0ff',
            age: 0,
            life: isMissile ? distance / (this.unit * 9) : 0.2,
            bend: isMissile ? _.random(-0.5, 0.5, true) : 0,
            offset: {
                x: _.random(-0.2, 0.2, true) * this.unit,
                y: _.random(-0.2, 0.2, true) * this.unit
            }
        });

        if (!isMissile) {
            Sound.laser(side);
        }
    }

    moveShots(step) {
        this.shots = this.shots.filter(shot => {
            shot.age += step;

            if (shot.isMissile && shot.age < shot.life && Math.random() < 0.7) {
                const { x, y } = this.shotPosition(shot, shot.age / shot.life);

                this.particle({
                    x, y, life: 0.4, size: 0.09, color: '#ffd9a0', alpha: 0.6
                });
            }

            if (shot.age < shot.life) {
                return true;
            }

            this.impact(shot);

            return false;
        });
    }

    shotPosition(shot, share) {
        const place = this.itemPosition(shot.target);
        const to = { x: place.x + shot.offset.x, y: place.y + shot.offset.y };
        const x = to.x - shot.from.x;
        const y = to.y - shot.from.y;
        const bend = Math.sin(share * Math.PI) * shot.bend * 0.35;

        return { x: shot.from.x + x * share - y * bend, y: shot.from.y + y * share + x * bend, to };
    }

    impact(shot) {
        const { to } = this.shotPosition(shot, 1);

        if (!shot.target.isDead) {
            shot.target.hit = 1;
            shot.target.hitAngle = Math.atan2(shot.from.y - to.y, shot.from.x - to.x);
        }

        _.times(shot.isMissile ? 7 : 3, () => this.particle({
            ...to, speed: 1.6, life: 0.35, size: 0.07, color: shot.color, alpha: 1
        }));

        if (shot.isMissile) {
            this.particle({
                ...to, life: 0.25, size: 0.45, color: '#ffc27a', alpha: 0.9
            });
        }
    }

    destroyItem(item) {
        const { x, y } = this.itemPosition(item);
        const size = item.isBig ? 2.6 : (item.size || 1.5);
        const isHigh = Effects.isHigh();

        item.isDead = true;
        this.tellLoss(item);
        Sound.boom(size);
        this.shake = isHigh ? Math.max(this.shake, 4 * size) : 0;

        this.particle({
            x, y, life: 0.3, size: size * 1.5, color: '#ffffff', alpha: 1
        });
        this.particle({
            x, y, life: 0.7, size: size * 0.4, grow: size * 2.4, color: '#ffb46b', alpha: 0.8, isRing: true
        });

        _.times(isHigh ? 20 : 9, () => this.particle({
            x,
            y,
            speed: size * 1.5,
            life: _.random(0.5, 1.4, true),
            size: size * _.random(0.16, 0.42, true),
            color: _.sample(['#ff7a2f', '#ffb347', '#ffe08a', '#ff4d2f']),
            alpha: 0.9
        }));

        // The wreck stays until the end of the battle.
        _.times(isHigh ? 9 : 4, () => this.particle({
            x,
            y,
            speed: size * 0.45,
            life: DURATION,
            size: size * _.random(0.03, 0.11, true),
            color: _.sample(['#2f3742', '#4a535f', '#1f252d']),
            alpha: 1,
            isDebris: true,
            spin: _.random(-2, 2, true)
        }));
    }

    particle({ speed = 0, ...values }) {
        if (this.particles.length >= MAX_PARTICLES[Effects.level]) {
            return;
        }

        const angle = Math.random() * Math.PI * 2;
        const force = speed * Math.random() * this.unit;

        this.particles.push({
            age: 0,
            grow: 0,
            angle,
            vx: Math.cos(angle) * force,
            vy: Math.sin(angle) * force,
            ...values
        });
    }

    moveParticles(step) {
        this.particles = this.particles.filter(item => {
            item.age += step;
            item.x += item.vx * step;
            item.y += item.vy * step;
            item.vx *= 1 - step * 0.9;
            item.vy *= 1 - step * 0.9;
            item.angle += (item.spin || 0) * step;

            return item.age < item.life;
        });
    }

    draw() {
        const { context } = this;

        context.clearRect(0, 0, this.width, this.height);
        this.drawBackground();
        context.save();
        this.applyCamera();

        if (this.shake > 0.2) {
            context.translate(
                _.random(-this.shake, this.shake, true),
                _.random(-this.shake, this.shake, true)
            );
        }

        this.drawPlanet();
        this.drawParticles(true);
        this.ships.forEach(ship => this.drawShip(ship));
        context.globalCompositeOperation = 'lighter';
        this.shots.forEach(shot => this.drawShot(shot));
        this.drawParticles(false);
        context.restore();
        this.drawTitles();
    }

    /**
     * On the page it is a style, but a video needs it here.
     */
    drawBackground() {
        const { film, context } = this;
        const { background } = this.pictures;

        if (!film || !background) {
            return;
        }

        const scale = Math.max(
            this.width / background.naturalWidth, this.height / background.naturalHeight
        ) * (1 + (this.camera.zoom - 1) * 0.2);
        const width = background.naturalWidth * scale;
        const height = background.naturalHeight * scale;

        const x = (this.width - width) / 2;
        const y = (this.height - height) / 2;

        context.drawImage(background, x, y, width, height);
    }

    write(text, x, y, size, {
        color = '#ffffff', align = 'center', alpha = 1, maxWidth = this.width * 0.9
    } = {}) {
        const { context } = this;

        context.save();
        context.globalAlpha = alpha;
        context.font = `700 ${size}px ${this.font}`;
        context.textAlign = align;
        context.textBaseline = 'middle';
        context.shadowColor = 'rgba(0, 0, 0, .9)';
        context.shadowBlur = size * 0.3;
        context.fillStyle = color;
        context.fillText(text, x, y, maxWidth);
        context.restore();
    }

    /**
     * The bars of a cinema, the names, the big moments and the end.
     */
    drawTitles() {
        const { context, film } = this;
        const size = Math.min(this.width, this.height) * 0.075;
        const middle = this.height / 2;

        if (!this.texts) {
            return;
        }

        const intro = Math.max(0, Math.min(1, (TIMES.arrive - this.clock) / 0.5));

        if (intro > 0) {
            const bar = this.height * 0.11 * intro;
            const alpha = Math.min(intro, this.clock / 0.4);

            context.fillStyle = '#000000';
            context.fillRect(0, 0, this.width, bar);
            context.fillRect(0, this.height - bar, this.width, bar);

            const [own, foe] = this.names();

            this.write(own, this.width / 2, middle - size * 1.3, size, { color: '#62d0ff', alpha });
            this.write(this.texts.versus, this.width / 2, middle, size * 0.6, { alpha });
            this.write(foe, this.width / 2, middle + size * 1.3, size, { color: '#ff7b60', alpha });
        }

        if (this.caption) {
            const age = this.clock - this.caption.start;

            if (age < CAPTION_TIME) {
                const alpha = Math.min(1, age / 0.2, (CAPTION_TIME - age) / 0.5);

                this.write(
                    this.caption.text,
                    this.width / 2,
                    this.height * 0.8,
                    size * (0.85 + 0.25 * Math.max(0, 1 - age / 0.25)),
                    { color: '#ffe08a', alpha }
                );
            }
        }

        if (film) {
            this.drawBars(size * 0.55);
            this.drawCredits(size);
        }
    }

    /**
     * A video goes to other people, so it does not tell who the opponent was.
     */
    names() {
        return this.sides.map((side, index) => (
            index && this.film && !this.enemy ? this.texts.foe : side.name
        ));
    }

    drawBars(size) {
        const { context } = this;
        const names = this.names();
        const border = size;
        const width = this.width * 0.4;

        this.sides.forEach((side, index) => {
            const share = index && this.enemy
                ? this.enemyShare()
                : 1 - (side.losses * this.progress(index)) / Math.max(1, side.total);
            const x = index ? this.width - border - width : border;
            const color = index ? '#ff7b60' : '#62d0ff';

            this.write(names[index], index ? this.width - border : border, border * 1.4, size, {
                color, align: index ? 'right' : 'left', maxWidth: width
            });
            context.fillStyle = 'rgba(255, 255, 255, .2)';
            context.fillRect(x, border * 2.3, width, size * 0.3);
            context.fillStyle = color;
            context.fillRect(
                index ? x + width * (1 - share) : x, border * 2.3, width * share, size * 0.3
            );
        });
    }

    enemyShare() {
        const { damage, health } = this.enemy;

        return (health + damage * (1 - this.damage())) / Math.max(1, damage + health);
    }

    drawCredits(size) {
        const { context, film } = this;
        const alpha = Math.min(1, this.credits / 0.6);

        if (!alpha) {
            return;
        }

        context.save();
        context.globalAlpha = alpha * 0.72;
        context.fillStyle = '#02050c';
        context.fillRect(0, 0, this.width, this.height);
        context.restore();

        const { logo } = this.pictures;
        const middle = this.height / 2;

        if (logo) {
            const width = Math.min(this.width * 0.62, size * 7);
            const height = (width / logo.naturalWidth) * logo.naturalHeight;

            context.save();
            context.globalAlpha = alpha;
            context.drawImage(
                logo, (this.width - width) / 2, middle - size * 1.6 - height, width, height
            );
            context.restore();
        }

        this.write(film.result, this.width / 2, middle, size * 1.5, {
            color: film.isWon ? '#7fe8a0' : '#ff7b60', alpha
        });
        this.write(film.address, this.width / 2, middle + size * 1.8, size * 0.8, { alpha });
    }

    /**
     * The defender protects a planet with buildings.
     */
    drawPlanet() {
        if (!this.sites.length) {
            return;
        }

        const { context } = this;
        const side = this.siteSide();
        const radius = Math.max(this.width, this.height) * 0.9;
        const edge = this.position(0.11, 0.5, side);
        const back = this.position(-1, 0.5, side);
        const length = Math.hypot(back.x - edge.x, back.y - edge.y);
        const x = edge.x + ((back.x - edge.x) / length) * radius;
        const y = edge.y + ((back.y - edge.y) / length) * radius;
        const gradient = context.createRadialGradient(x, y, radius * 0.86, x, y, radius * 1.05);

        gradient.addColorStop(0, '#0d1b2c');
        gradient.addColorStop(0.72, '#2a5f86');
        gradient.addColorStop(0.76, 'rgba(110, 200, 255, .55)');
        gradient.addColorStop(1, 'rgba(110, 200, 255, 0)');
        context.fillStyle = gradient;
        context.beginPath();
        context.arc(x, y, radius * 1.05, 0, Math.PI * 2);
        context.fill();

        const picture = this.pictures['sprite-item.webp'];
        const size = this.unit * 1.7;

        this.sites.forEach(site => {
            const place = this.itemPosition(site);

            if (picture) {
                const index = Number(site.id) - 1;
                // A CDN may deliver a smaller image.
                const cell = picture.naturalWidth / BUILDING_COLUMNS;

                context.save();
                context.filter = site.isDead ? 'brightness(.35)' : 'none';
                context.drawImage(
                    picture,
                    (index % BUILDING_COLUMNS) * cell,
                    (BUILDING_ROW + Math.floor(index / BUILDING_COLUMNS)) * cell,
                    cell,
                    cell,
                    place.x - size / 2,
                    place.y - size / 2,
                    size,
                    size
                );
                context.restore();
            }

            if (site.isDead && Math.random() < 0.25) {
                this.particle({
                    ...place, speed: 0.4, life: 1.2, size: 0.3, color: '#ff8a3d', alpha: 0.5
                });
            }
        });
    }

    drawShip(ship) {
        if (ship.isDead) {
            return;
        }

        const { context } = this;
        const { x, y } = this.shipPosition(ship);
        const size = this.unit * ship.size;
        const picture = this.pictures[ship.skin] || this.pictures[ship.picture];
        const color = ship.side ? '#ff6a4d' : '#62d0ff';

        context.save();
        context.translate(x, y);
        context.save();
        context.rotate(this.angle(ship.side));

        if (!ship.isBig) {
            const flame = size * (0.55 + 0.12 * Math.sin(this.time * 40 + ship.phase));
            const gradient = context.createLinearGradient(0, size * 0.3, 0, size * 0.3 + flame);

            gradient.addColorStop(0, '#ffffff');
            gradient.addColorStop(0.3, color);
            gradient.addColorStop(1, 'rgba(0, 0, 0, 0)');
            context.globalCompositeOperation = 'lighter';
            context.globalAlpha = 0.8;
            context.fillStyle = gradient;
            context.beginPath();
            context.ellipse(0, size * 0.3 + flame / 2, size * 0.1, flame / 2, 0, 0, Math.PI * 2);
            context.fill();
            context.globalCompositeOperation = 'source-over';
            context.globalAlpha = 1;
        }

        if (picture) {
            context.drawImage(picture, -size / 2, -size / 2, size, size);
        }

        context.restore();

        if (ship.hit > 0) {
            const radius = size * (ship.isBig ? 0.5 : 0.56);

            // The shield only shines where it was hit.
            context.globalCompositeOperation = 'lighter';
            context.globalAlpha = ship.hit * 0.9;
            context.strokeStyle = color;
            context.lineWidth = Math.min(6, Math.max(2, size * 0.05));
            context.beginPath();
            context.arc(0, 0, radius, ship.hitAngle - 0.9, ship.hitAngle + 0.9);
            context.stroke();
            context.globalAlpha = ship.hit * (ship.isBig ? 0.07 : 0.22);
            context.fillStyle = color;
            context.beginPath();
            context.arc(0, 0, radius, 0, Math.PI * 2);
            context.fill();
        }

        context.restore();
    }

    drawShot(shot) {
        const { context } = this;
        const share = Math.min(1, shot.age / shot.life);
        const { x, y, to } = this.shotPosition(shot, share);

        if (shot.isMissile) {
            this.drawGlow(x, y, this.unit * 0.2, '#ffe6b0', 1);

            return;
        }

        context.globalAlpha = 1 - share * 0.7;
        [[shot.color, 0.07], ['#ffffff', 0.022]].forEach(([color, width]) => {
            context.strokeStyle = color;
            context.lineWidth = Math.max(1, this.unit * width);
            context.beginPath();
            context.moveTo(shot.from.x, shot.from.y);
            context.lineTo(to.x, to.y);
            context.stroke();
        });
        context.globalAlpha = 1;
    }

    drawGlow(x, y, radius, color, alpha) {
        const { context } = this;

        context.globalAlpha = alpha;
        context.drawImage(this.glow(color), x - radius, y - radius, radius * 2, radius * 2);
        context.globalAlpha = 1;
    }

    /**
     * Every color is only painted once.
     */
    glow(color) {
        this.glows = this.glows || {};

        if (!this.glows[color]) {
            const canvas = document.createElement('canvas');

            canvas.width = 64;
            canvas.height = 64;

            const context = canvas.getContext('2d');
            const gradient = context.createRadialGradient(32, 32, 0, 32, 32, 32);

            gradient.addColorStop(0, '#ffffff');
            gradient.addColorStop(0.25, color);
            gradient.addColorStop(1, `${color}00`);
            context.fillStyle = gradient;
            context.fillRect(0, 0, 64, 64);
            this.glows[color] = canvas;
        }

        return this.glows[color];
    }

    drawParticles(isDebris) {
        const { context } = this;

        this.particles.filter(item => !!item.isDebris === isDebris).forEach(item => {
            const share = item.age / item.life;
            const radius = this.unit * (item.size + item.grow * share);

            if (item.isDebris) {
                context.save();
                context.translate(item.x, item.y);
                context.rotate(item.angle);
                context.fillStyle = item.color;
                context.beginPath();
                context.moveTo(-radius, -radius * 0.4);
                context.lineTo(radius * 0.3, -radius);
                context.lineTo(radius, radius * 0.5);
                context.lineTo(-radius * 0.4, radius * 0.7);
                context.fill();
                context.restore();
            } else if (item.isRing) {
                context.globalAlpha = item.alpha * (1 - share);
                context.strokeStyle = item.color;
                context.lineWidth = this.unit * 0.08 * (1 - share) + 1;
                context.beginPath();
                context.arc(item.x, item.y, radius, 0, Math.PI * 2);
                context.stroke();
                context.globalAlpha = 1;
            } else {
                this.drawGlow(item.x, item.y, radius, item.color, item.alpha * (1 - share));
            }
        });
    }

    destroy() {
        window.removeEventListener('resize', this.resize);
    }
}
