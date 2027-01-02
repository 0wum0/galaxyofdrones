<template>
    <canvas class="surface"></canvas>
</template>
<script>
import {
    autoDetectRenderer, Container, Graphics, Loader, Rectangle, Sprite, utils, Text, Texture
} from 'pixi.js';

import { EventBus } from '../event-bus';
import Effects from './Effects';
import Filters from './Filters';
import image from './Image';
import Sprites, { levelCell, LEVELS, structureCell } from './Sprites';
import SurfaceDecor from './SurfaceDecor';
import SurfaceLife from './SurfaceLife';
import visit from './visitState';

// The menu, the player and the guide cover the border of the surface.
const BORDER = {
    top: 230, right: 60, bottom: 130, left: 130
};
const RING_SIZE = 0.5;
// The window comes from the server, so the tap is visible until then.
const TAP_TIME = 1500;

export default {
    props: {
        width: {
            type: Number,
            required: true
        },

        height: {
            type: Number,
            required: true
        },

        backgroundTexture: {
            type: String,
            required: true
        },

        gridTextureAtlas: {
            type: String,
            required: true
        },

        levelTextureAtlas: {
            type: String,
            required: true
        },

        structureTextureAtlas: {
            type: String,
            required: true
        },

        imagePath: {
            type: String,
            required: true
        }
    },

    data() {
        return {
            // A finger is never completely still.
            clickTreshold: 12,
            isDragging: false,
            isMoved: false,
            isSetupPending: false,
            dragStartX: 0,
            dragStartY: 0,
            breakpoints: [
                {
                    minWidth: 1,
                    maxHeight: 592,
                    ratio: 0.64
                },
                {
                    minWidth: 992,
                    maxHeight: 765,
                    ratio: 0.827
                },
                {
                    minWidth: 1200,
                    maxHeight: false,
                    ratio: 1
                }
            ],
            planet: {
                resource_id: undefined,
                grids: []
            },
            textStyle: {
                fontFamily: 'Exo 2',
                fontSize: '14px',
                fill: '#fff',
                align: 'center',
                stroke: '#0e141c',
                strokeThickness: 4
            }
        };
    },

    created() {
        utils.skipHello();

        // Vue would observe every object of the picture down to the last spark,
        // which costs more time than the drawing. So they are not in the data.
        this.loader = undefined;
        this.renderer = undefined;
        this.stage = undefined;
        this.container = undefined;
        this.fields = {};
        this.textures = {};
    },

    mounted() {
        this.$viewport = $(this.$el).parent();

        EventBus.$on('planet-updated', this.planetUpdated);
        EventBus.$on('effects-changed', this.effectsChanged);
        EventBus.$on('guide-grid', this.locate);
        EventBus.$on('visit-changed', this.visitChanged);
    },

    beforeDestroy() {
        EventBus.$off('planet-updated', this.planetUpdated);
        EventBus.$off('effects-changed', this.effectsChanged);
        EventBus.$off('guide-grid', this.locate);
        EventBus.$off('visit-changed', this.visitChanged);

        this.destoryPixi();
    },

    methods: {
        /**
         * The own planet waits while the player looks at another one.
         */
        visitChanged() {
            if (this.ownPlanet) {
                this.planetUpdated(this.ownPlanet);
                this.align();
            }
        },

        planetUpdated(planet) {
            this.ownPlanet = planet;
            this.planet = visit.planet || planet;

            if (!this.stage) {
                this.initPixi();
            } else {
                this.updatePixi();
            }
        },

        initPixi() {
            this.loader = new Loader();
            this.loader.add(this.backgroundName(), this.background());
            this.loader.add('grid', this.gridTextureAtlas);
            this.loader.add('level', this.levelTextureAtlas);

            if (this.needsStructures()) {
                this.loader.add('structure', this.structureTextureAtlas);
            }

            this.loader.load(() => {
                this.backgroundLoaded();
                this.align();
                this.animate();
            });

            this.stage = new Container();
            this.container = new Container();
            this.container.interactive = true;
            this.container.scale.set(this.containerScale());
            this.container.on('mousedown', this.mouseDown);
            this.container.on('mousemove', this.mouseMove);
            this.container.on('mouseup', this.mouseUp);
            this.container.on('mouseupoutside', this.mouseUp);
            this.container.on('touchstart', this.mouseDown);
            this.container.on('touchmove', this.mouseMove);
            this.container.on('touchend', this.mouseUp);
            this.container.on('touchendoutside', this.mouseUp);
            this.container.on('touchcancel', this.mouseUp);
            this.stage.addChild(this.container);

            // These objects are not observed by Vue, they change with every picture.
            this.life = new SurfaceLife(this.width, this.height, this.imagePath);
            this.decor = new SurfaceDecor(this.width, this.height, this.imagePath);
            this.fieldLayer = new Container();
            this.labels = new Container();
            this.labels.interactiveChildren = false;
            this.ticker = setInterval(this.updateTimers, 1000);

            this.renderer = autoDetectRenderer({
                height: this.rendererHeight(),
                transparent: true,
                view: this.$el,
                width: this.rendererWidth()
            });

            window.addEventListener('resize', this.resize);
        },

        updatePixi() {
            const images = { [this.backgroundName()]: this.background() };

            if (this.needsStructures()) {
                images.structure = this.structureTextureAtlas;
            }

            const missing = Object.keys(images).filter(name => !this.hasTexture(name));

            if (!missing.length) {
                this.setup();
            } else if (!this.loader.loading) {
                missing.forEach(name => {
                    // It may be there without a texture, if the loading failed.
                    delete this.loader.resources[name];

                    this.loader.add(name, images[name]);
                });
                this.loader.load(this.backgroundLoaded);
            }
        },

        // The images of the later buildings are only loaded if the planet has one.
        needsStructures() {
            return this.planet.grids.some(grid => {
                const id = grid.construction ? grid.construction.building_id : grid.building_id;

                return !!id && !!structureCell(image('building', id));
            });
        },

        backgroundLoaded() {
            // The planet may be another one since the start of the loading.
            if (this.loader.resources[this.backgroundName()]) {
                this.setup();
            } else {
                this.updatePixi();
            }
        },

        hasTexture(name) {
            return !!_.get(this.loader.resources[name], 'texture');
        },

        destoryPixi() {
            if (!this.stage) {
                return;
            }

            clearInterval(this.ticker);

            cancelAnimationFrame(this.animationFrame);

            window.removeEventListener('resize', this.resize);

            this.life.destroy();
            this.life = undefined;
            this.decor = undefined;

            this.renderer.destroy();
            this.renderer = undefined;

            this.container.destroy(true, true, true);
            this.container = undefined;

            this.stage.destroy(true, true, true);
            this.stage = undefined;
            this.fields = {};
            this.textures = {};
            this.backgroundKey = undefined;

            this.loader.destroy();
            this.loader = undefined;

            utils.destroyTextureCache();
        },

        setup() {
            // A new picture under the finger would swallow the tap.
            if (this.isDragging) {
                this.isSetupPending = true;

                return;
            }

            this.isSetupPending = false;

            if (this.backgroundKey !== this.backgroundName()) {
                this.setupBackground();
            }

            const grids = _.keyBy(this.planet.grids, 'id');

            Object.keys(this.fields).filter(id => !grids[id]).forEach(this.removeField);
            this.planet.grids.forEach(this.updateField);
            this.updateTimers();
            this.updateLife();
            this.decor.update(this.planet.decor);
        },

        /**
         * The layers stay, only another planet needs another ground.
         */
        setupBackground() {
            const hasBackground = this.hasTexture(this.backgroundName());

            if (hasBackground) {
                this.normalizeTexture(this.backgroundName(), this.width);
            }

            this.normalizeTexture('grid', Sprites.width);
            this.normalizeTexture('level', Sprites.levelWidth);

            if (this.hasTexture('structure')) {
                this.normalizeTexture('structure', Sprites.levelWidth);
            }

            this.container.removeChildren();
            Object.keys(this.fields).forEach(this.removeField);

            if (hasBackground) {
                this.container.addChild(this.backgroundSprite());
            }

            this.container.addChild(
                this.fieldLayer,
                ..._.without(this.life.layers, ...this.life.front),
                this.decor.lights,
                // The names and the stars belong to the buildings, so the
                // monument and the ships are in front of them.
                this.labels,
                this.decor.ground,
                ...this.life.front
            );
            this.backgroundKey = hasBackground ? this.backgroundName() : undefined;
        },

        /**
         * Most of the fields are the same as before, so they are kept.
         */
        updateField(grid) {
            const field = this.fields[grid.id] || {};
            const look = JSON.stringify([
                grid.x, grid.y, grid.type, grid.building_id, grid.level, grid.masterwork,
                _.get(grid.construction, 'building_id'), grid.name
            ]);

            if (field.look !== look) {
                this.removeField(grid.id);
                field.look = look;
                field.sprite = this.gridSprite(grid);
                field.level = this.gridLevel(grid);
                field.name = this.gridName(grid);
                field.timer = undefined;
                this.fields[grid.id] = field;
                this.fieldLayer.addChild(field.sprite);
                // A higher building can cover the one behind it.
                field.sprite.zIndex = _.findIndex(this.planet.grids, { id: grid.id });
                this.fieldLayer.sortChildren();
            }

            field.grid = grid;
            this.gridRemaining(field);
        },

        removeField(id) {
            const field = this.fields[id];

            if (field) {
                _.compact([field.sprite, field.level, field.name, field.timer])
                    .forEach(item => item.destroy());
                delete this.fields[id];
            }
        },

        /**
         * Everything new for the effects, but only if something is different.
         */
        updateLife() {
            const sites = this.planet.grids.map(this.site);
            const key = JSON.stringify([this.planet.id, sites]);

            if (this.lifeKey !== key) {
                this.lifeKey = key;
                this.life.update(sites, this.planet.id || 0, this.planet.resource_id);
            }
        },

        effectsChanged() {
            if (this.life) {
                this.lifeKey = undefined;
                this.updateLife();
            }
        },

        /**
         * What the effects have to know about the grid.
         */
        site(grid) {
            const cell = this.levelCell(grid);

            return {
                x: this.gridX(grid),
                y: this.gridY(grid),
                image: grid.construction || !grid.building_id
                    ? undefined
                    : image('building', grid.building_id),
                // The higher buildings have an own image, so the light is at its top.
                top: cell ? Sprites.levelPlace(cell).top : undefined,
                stars: this.stars(grid),
                isSite: !!(grid.construction || grid.upgrade)
            };
        },

        resize() {
            this.renderer.resize(this.rendererWidth(), this.rendererHeight());
            this.container.scale.set(this.containerScale());
            this.align();
        },

        align() {
            this.container.position.x = this.centerX();
            this.container.position.y = this.centerY();
        },

        animate(time = 0) {
            this.animationFrame = requestAnimationFrame(this.animate);

            // Without the effects half of the pictures are enough.
            if (!Effects.isHigh() && !this.isDragging && time - this.lastTime < 30) {
                return;
            }

            // An open window covers the surface and needs the power itself.
            if (document.body.classList.contains('modal-open') && time - this.lastTime < 60) {
                return;
            }

            this.life.animate((time - (this.lastTime || time)) / 1000);
            this.decor.animate(time / 1000, this.life.tint);
            this.lastTime = time;

            const x = this.containerX();
            const y = this.containerY();

            if (this.container.position.x < x) {
                this.container.position.x = x;
            }

            if (this.container.position.y < y) {
                this.container.position.y = y;
            }

            if (this.container.position.x > 0) {
                this.container.position.x = 0;
            }

            if (this.container.position.y > 0) {
                this.container.position.y = 0;
            }

            this.renderer.render(this.stage);
        },

        /**
         * The picture is only there right after the painting.
         */
        copyTo(canvas) {
            if (!this.stage || !this.renderer) {
                return;
            }

            this.renderer.render(this.stage);
            canvas.width = this.$el.width;
            canvas.height = this.$el.height;
            canvas.getContext('2d').drawImage(this.$el, 0, 0);
        },

        mouseDown(e) {
            const start = e.data.getLocalPosition(this.container.parent);

            this.dragStartX = start.x;
            this.dragStartY = start.y;

            this.isDragging = true;
            this.isMoved = false;
        },

        mouseMove(e) {
            if (!this.isDragging) {
                return;
            }

            const moved = e.data.getLocalPosition(this.container.parent);
            const x = moved.x - this.dragStartX;
            const y = moved.y - this.dragStartY;

            if (!this.isMoved && Math.hypot(x, y) <= this.clickTreshold) {
                return;
            }

            // The first step only starts the move, so the surface does not jump.
            if (this.isMoved) {
                this.container.position.x += x;
                this.container.position.y += y;
            }

            this.isMoved = true;
            this.dragStartX = moved.x;
            this.dragStartY = moved.y;
        },

        mouseUp() {
            this.isDragging = false;

            // The tap comes after this event.
            setTimeout(() => {
                if (this.isSetupPending && this.stage) {
                    this.setup();
                }
            });
        },

        background() {
            return this.backgroundTexture.replace('__resource__', this.resourceImage());
        },

        backgroundName() {
            return `background_${this.resourceImage()}`;
        },

        normalizeTexture(name, width) {
            // A CDN may deliver smaller images than the original ones, but the
            // sprites and the positions are based on the original size.
            const { baseTexture } = this.loader.resources[name].texture;

            baseTexture.setResolution(baseTexture.realWidth / width);
        },

        backgroundSprite() {
            return new Sprite(this.loader.resources[this.backgroundName()].texture);
        },

        rendererWidth() {
            return this.$viewport.width();
        },

        rendererHeight() {
            return this.$viewport.height();
        },

        centerX() {
            return this.containerX() / 2;
        },

        centerY() {
            return this.containerY() / 2;
        },

        containerX() {
            return this.renderer.width - this.width * this.container.scale.x;
        },

        containerY() {
            return this.renderer.height - this.height * this.container.scale.y;
        },

        /**
         * The planet has to fill the whole screen, also on a high tablet.
         */
        containerScale() {
            return Math.max(this.baseScale(), this.rendererHeight() / this.height);
        },

        baseScale() {
            const width = this.rendererWidth();
            const height = this.rendererHeight();

            let current = _.findLast(
                this.breakpoints, breakpoint => breakpoint.minWidth <= width
            );

            if (current.maxHeight === false || current.maxHeight >= height) {
                return current.ratio;
            }

            current = _.findLast(
                this.breakpoints, breakpoint => breakpoint.maxHeight >= height
            );

            if (!_.isUndefined(current)) {
                return current.ratio;
            }

            return 1;
        },

        gridSprite(grid) {
            const sprite = new Sprite(this.gridTexture(grid));

            const cell = this.levelCell(grid);
            const place = cell
                ? Sprites.levelPlace(cell)
                : {
                    x: 0, y: 0, scale: 1, hitArea: Sprites.hitArea
                };

            sprite.interactive = true;
            sprite.hitArea = place.hitArea;
            sprite.scale.set(place.scale);
            sprite.position.set(this.gridX(grid) + place.x, this.gridY(grid) + place.y);

            sprite.on('mouseover', () => this.gridOver(sprite));
            sprite.on('mouseout', () => this.gridOut(sprite));
            // The field gets newer data without a new sprite.
            const click = () => this.gridClick(this.fields[grid.id].grid, sprite);

            sprite.on('click', click);
            sprite.on('tap', click);

            return sprite;
        },

        resourceImage() {
            return image('resource', this.planet.resource_id);
        },

        levelCell(grid) {
            if (grid.construction) {
                return structureCell(image('building', grid.construction.building_id));
            }

            return grid.building_id
                ? levelCell(
                    image('building', grid.building_id),
                    grid.level,
                    this.resourceImage(),
                    this.stars(grid)
                )
                : undefined;
        },

        gridTexture(grid) {
            const cell = this.levelCell(grid);

            if (cell) {
                return this.texture(cell.sheet || 'level', Sprites.levelFrame(cell));
            }

            let frame = Sprites.plain;

            if (grid.construction) {
                frame = Sprites.constructions[image('building', grid.construction.building_id)];
            } else if (grid.building_id) {
                frame = Sprites.buildings[image('building', grid.building_id)];

                // The mine has an own image for every resource.
                if (!(frame instanceof Rectangle)) {
                    frame = frame[this.resourceImage()];
                }
            } else if (grid.type === 1) {
                frame = Sprites.resources[this.resourceImage()];
            }

            return this.texture('grid', frame || Sprites.plain);
        },

        texture(name, frame) {
            const key = `${name}-${frame.x}-${frame.y}`;

            this.textures[key] = this.textures[key]
                || new Texture(this.loader.resources[name].texture, frame);

            return this.textures[key];
        },

        gridX(grid) {
            return (grid.x - grid.y + 4) * 162 + (this.width - 1608) / 2;
        },

        gridY(grid) {
            return (grid.x + grid.y) * 81 + (this.height - 888) / 2;
        },

        /**
         * Tell the guide where one of the grids is on the screen. The surface
         * moves there once, and the other windows should not cover it.
         */
        locate(grids, callback) {
            if (!this.renderer || visit.planet) {
                return;
            }

            const places = _.map(grids, this.place);
            const place = _.find(places, { id: this.located })
                || _.minBy(places, 'hidden');

            if (!place) {
                return;
            }

            if (this.located !== place.id && !this.isDragging) {
                this.located = place.id;
                this.container.position.x = place.moveX;
                this.container.position.y = place.moveY;
            }

            const { left, top } = this.$el.getBoundingClientRect();
            const scale = this.container.scale.x;
            const width = Sprites.plain.width * scale * RING_SIZE;
            const height = Sprites.plain.height * scale * RING_SIZE;

            callback({
                width,
                height,
                left: left + this.container.position.x + place.x - width / 2,
                top: top + this.container.position.y + place.y - height / 2
            });
        },

        /**
         * Get the position of the grid and where the surface has to be, so that
         * it is in the center.
         */
        place(grid) {
            const { x: scale } = this.container.scale;
            const x = (this.gridX(grid) + Sprites.plain.width / 2) * scale;
            const y = (this.gridY(grid) + Sprites.plain.height / 2) * scale;
            const moveX = Math.min(0, Math.max(this.containerX(), this.renderer.width / 2 - x));
            const moveY = Math.min(0, Math.max(this.containerY(), this.renderer.height / 2 - y));

            return {
                id: grid.id,
                x,
                y,
                moveX,
                moveY,
                // How far it is under the menu and the other windows.
                hidden: Math.max(0, BORDER.left - x - moveX)
                    + Math.max(0, x + moveX - this.renderer.width + BORDER.right)
                    + Math.max(0, BORDER.top - y - moveY)
                    + Math.max(0, y + moveY - this.renderer.height + BORDER.bottom)
            };
        },

        gridOver(sprite) {
            sprite.alpha = 0.6;
        },

        gridOut(sprite) {
            sprite.alpha = 1;
        },

        gridClick(grid, sprite) {
            if (this.isMoved) {
                return;
            }

            if (visit.planet) {
                EventBus.$emit('visit-grid', grid.name ? grid : undefined);

                return;
            }

            this.gridOver(sprite);
            setTimeout(() => this.gridOut(sprite), TAP_TIME);

            EventBus.$emit(grid.building_id
                ? 'building-click'
                : 'grid-click', grid);
        },

        // The stars of a masterwork rest while the building is damaged.
        stars(grid) {
            return grid.level >= LEVELS[0] ? grid.masterwork : 0;
        },

        gridStars(grid, count) {
            const stars = new Graphics();

            stars.lineStyle({
                width: 4, color: 0x0e141c, alignment: 1, join: 'round'
            }).beginFill(0xffd35c);
            _.times(count, index => stars.drawPolygon(_.flatten(_.times(10, corner => {
                const angle = (corner / 5 - 0.5) * Math.PI;
                const radius = corner % 2 ? 4 : 9;

                return [
                    (index - (count - 1) / 2) * 21 + Math.cos(angle) * radius,
                    Math.sin(angle) * radius
                ];
            }))));
            stars.endFill();
            stars.position.set(
                this.gridX(grid) + Sprites.plain.width / 2,
                this.gridY(grid) + Sprites.plain.height - 33
            );

            return this.labels.addChild(stars);
        },

        // Everybody sees at once which building it is.
        gridName(grid) {
            if (!grid.name) {
                return undefined;
            }

            const text = new Text(grid.name, {
                ...this.textStyle,
                fontSize: '13px',
                fontWeight: '700',
                fill: this.stars(grid) ? '#ffe08a' : '#e6f3ff'
            });

            text.position.set(
                Math.round(this.gridX(grid) + (Sprites.plain.width - text.width) / 2),
                this.gridY(grid) + Sprites.plain.height - 63
            );

            return this.labels.addChild(text);
        },

        gridLevel(grid) {
            if (!grid.level) {
                return undefined;
            }

            if (this.stars(grid)) {
                return this.gridStars(grid, this.stars(grid));
            }

            // Visitors do not get to know the level.
            if (visit.planet) {
                return undefined;
            }

            const text = new Text(grid.level, {
                ...this.textStyle,
                fontSize: '17px',
                fontWeight: '700',
                strokeThickness: 5
            });

            text.position.x = this.gridX(grid) + (Sprites.plain.width - text.width) / 2;
            text.position.y = this.gridY(grid) + Sprites.plain.height - 44;

            return this.labels.addChild(text);
        },

        gridRemaining(field) {
            const { grid } = field;
            const { remaining } = grid.construction || grid.training || grid.upgrade || {};
            const fill = !grid.construction && grid.training ? '#ebb237' : '#fff';

            if (field.timer && (!remaining || field.fill !== fill)) {
                field.timer.destroy();
                field.timer = undefined;
            }

            if (!remaining) {
                return;
            }

            field.endsAt = Date.now() + remaining * 1000;

            if (!field.timer) {
                field.fill = fill;
                field.timer = this.labels.addChild(new Text('', { ...this.textStyle, fill }));
            }
        },

        /**
         * One clock for all fields.
         */
        updateTimers() {
            const now = Date.now();

            _.filter(this.fields, 'timer').forEach(({ timer, grid, endsAt }) => {
                const text = Filters.timer(Math.max(0, Math.round((endsAt - now) / 1000)));

                if (timer.text === text) {
                    return;
                }

                timer.text = text;
                timer.position.set(
                    this.gridX(grid) + (Sprites.plain.width - timer.width) / 2,
                    this.gridY(grid) + (Sprites.plain.height - timer.height) / 2
                );
            });
        }
    }
};
</script>
