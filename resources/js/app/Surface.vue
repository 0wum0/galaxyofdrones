<template>
    <canvas class="surface"></canvas>
</template>
<script>
import {
    autoDetectRenderer, Container, Loader, Rectangle, Sprite, utils, Text, Texture
} from 'pixi.js';

import { EventBus } from '../event-bus';
import Effects from './Effects';
import Filters from './Filters';
import image from './Image';
import Sprites, { levelCell } from './Sprites';
import SurfaceLife from './SurfaceLife';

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

        imagePath: {
            type: String,
            required: true
        }
    },

    data() {
        return {
            $viewport: undefined,
            animationFrame: undefined,
            // A finger is never completely still.
            clickTreshold: 12,
            isDragging: false,
            isMoved: false,
            isSetupPending: false,
            dragStartX: 0,
            dragStartY: 0,
            container: undefined,
            intervals: [],
            loader: undefined,
            renderer: undefined,
            stage: undefined,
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
    },

    mounted() {
        this.$viewport = $(this.$el).parent();

        EventBus.$on('planet-updated', this.planetUpdated);
        EventBus.$on('effects-changed', this.effectsChanged);
        EventBus.$on('guide-grid', this.locate);
    },

    beforeDestroy() {
        EventBus.$off('planet-updated', this.planetUpdated);
        EventBus.$off('effects-changed', this.effectsChanged);
        EventBus.$off('guide-grid', this.locate);

        this.destoryPixi();
    },

    methods: {
        planetUpdated(planet) {
            this.planet = planet;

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
            this.labels = new Container();
            this.labels.interactiveChildren = false;

            this.renderer = autoDetectRenderer({
                height: this.rendererHeight(),
                transparent: true,
                view: this.$el,
                width: this.rendererWidth()
            });

            window.addEventListener('resize', this.resize);
        },

        updatePixi() {
            const name = this.backgroundName();

            if (this.hasTexture(name)) {
                this.setup();
            } else if (!this.loader.loading) {
                // It may be there without a texture, if the loading failed.
                delete this.loader.resources[name];

                this.loader.add(name, this.background());
                this.loader.load(this.backgroundLoaded);
            }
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

            this.clearIntervals();

            cancelAnimationFrame(this.animationFrame);

            window.removeEventListener('resize', this.resize);

            this.life.destroy();
            this.life = undefined;

            this.renderer.destroy();
            this.renderer = undefined;

            this.container.destroy(true, true, true);
            this.container = undefined;

            this.stage.destroy(true, true, true);
            this.stage = undefined;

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
            this.clearIntervals();

            const hasBackground = this.hasTexture(this.backgroundName());

            if (hasBackground) {
                this.normalizeTexture(this.backgroundName(), this.width);
            }

            this.normalizeTexture('grid', Sprites.width);
            this.normalizeTexture('level', Sprites.levelWidth);

            this.container.removeChildren();
            this.labels.removeChildren().forEach(label => label.destroy());

            if (hasBackground) {
                this.container.addChild(this.backgroundSprite());
            }

            _.forEach(
                this.planet.grids, grid => this.container.addChild(this.gridSprite(grid))
            );

            this.container.addChild(...this.life.layers, this.labels);
            this.effectsChanged();
        },

        effectsChanged() {
            if (this.life) {
                this.life.update(this.planet.grids.map(this.site), this.planet.id || 0);
            }
        },

        /**
         * What the effects have to know about the grid.
         */
        site(grid) {
            return {
                x: this.gridX(grid),
                y: this.gridY(grid),
                image: grid.construction || !grid.building_id
                    ? undefined
                    : image('building', grid.building_id),
                // The higher buildings are bigger, so the light is higher too.
                top: this.levelCell(grid) ? 8 - Sprites.levelLift / 2 : undefined,
                isSite: !!(grid.construction || grid.upgrade)
            };
        },

        clearIntervals() {
            _.forEach(
                this.intervals, interval => clearInterval(interval)
            );

            this.intervals = [];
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

            this.life.animate((time - (this.lastTime || time)) / 1000);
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

        containerScale() {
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

            sprite.interactive = true;
            sprite.hitArea = Sprites.hitArea;

            sprite.x = this.gridX(grid);
            sprite.y = this.gridY(grid);

            if (this.levelCell(grid)) {
                sprite.anchor.y = Sprites.levelLift / sprite.height;
            }

            sprite.on('mouseover', () => this.gridOver(sprite));
            sprite.on('mouseout', () => this.gridOut(sprite));
            sprite.on('click', () => this.gridClick(grid, sprite));
            sprite.on('tap', () => this.gridClick(grid, sprite));

            this.gridLevel(grid);
            this.gridRemaining(grid);

            return sprite;
        },

        resourceImage() {
            return image('resource', this.planet.resource_id);
        },

        levelCell(grid) {
            return grid.construction || !grid.building_id
                ? undefined
                : levelCell(image('building', grid.building_id), grid.level, this.resourceImage());
        },

        gridTexture(grid) {
            const cell = this.levelCell(grid);

            if (cell) {
                return new Texture(this.loader.resources.level.texture, Sprites.levelFrame(cell));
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

            return new Texture(this.loader.resources.grid.texture, frame);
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
            if (!this.renderer) {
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

            this.gridOver(sprite);
            setTimeout(() => this.gridOut(sprite), TAP_TIME);

            EventBus.$emit(grid.building_id
                ? 'building-click'
                : 'grid-click', grid);
        },

        gridLevel(grid) {
            if (!grid.level) {
                return;
            }

            const text = new Text(grid.level, {
                ...this.textStyle,
                fontSize: '17px',
                fontWeight: '700',
                strokeThickness: 5
            });

            text.position.x = this.gridX(grid) + (Sprites.plain.width - text.width) / 2;
            text.position.y = this.gridY(grid) + Sprites.plain.height
                - (this.levelCell(grid) ? 34 : 50);

            this.labels.addChild(text);
        },

        gridRemaining(grid) {
            let remaining;
            let textStyle;

            if (grid.construction) {
                ({ remaining } = grid.construction);
                ({ textStyle } = this);
            } else if (grid.training) {
                ({ remaining } = grid.training);
                textStyle = _.assignIn({}, this.textStyle, {
                    fill: '#ebb237'
                });
            } else if (grid.upgrade) {
                ({ remaining } = grid.upgrade);
                ({ textStyle } = this);
            }

            if (!remaining) {
                return;
            }

            const text = new Text(Filters.timer(remaining), textStyle);

            text.position.x = this.gridX(grid) + (Sprites.plain.width - text.width) / 2;
            text.position.y = this.gridY(grid) + (Sprites.plain.height - text.height) / 2;

            this.labels.addChild(text);

            const interval = setInterval(() => {
                remaining -= 1;

                text.text = Filters.timer(remaining);

                if (!remaining) {
                    clearInterval(interval);
                }
            }, 1000);

            this.intervals.push(interval);
        }
    }
};
</script>
