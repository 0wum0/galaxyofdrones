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
            clickTreshold: 5,
            isDragging: false,
            dragStartX: 0,
            dragStartY: 0,
            dragged: 0,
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
    },

    beforeDestroy() {
        EventBus.$off('planet-updated', this.planetUpdated);
        EventBus.$off('effects-changed', this.effectsChanged);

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
                this.setup();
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
            const backgroundName = this.backgroundName();

            if (!this.loader.resources[backgroundName]) {
                this.loader.add(backgroundName, this.background());
                this.loader.load(this.setup);
            } else {
                this.setup();
            }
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
            this.clearIntervals();

            this.normalizeTexture(this.backgroundName(), this.width);
            this.normalizeTexture('grid', Sprites.width);
            this.normalizeTexture('level', Sprites.levelWidth);

            this.container.removeChildren();
            this.labels.removeChildren().forEach(label => label.destroy());
            this.container.addChild(this.backgroundSprite());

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

            this.dragStartX = start.x - this.container.position.x;
            this.dragStartY = start.y - this.container.position.y;

            this.isDragging = true;
            this.dragged = 0;
        },

        mouseMove(e) {
            if (this.isDragging) {
                const moved = e.data.getLocalPosition(this.container.parent);

                const positionX = this.container.position.x;
                const positionY = this.container.position.y;

                this.container.position.x = moved.x - this.dragStartX;
                this.container.position.y = moved.y - this.dragStartY;

                this.dragged += Math.abs(positionX - this.container.position.x);
                this.dragged += Math.abs(positionY - this.container.position.y);
            }
        },

        mouseUp() {
            this.isDragging = false;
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
            sprite.on('click', () => this.gridClick(grid));
            sprite.on('tap', () => this.gridClick(grid));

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

        gridOver(sprite) {
            sprite.alpha = 0.6;
        },

        gridOut(sprite) {
            sprite.alpha = 1;
        },

        gridClick(grid) {
            if (this.dragged > this.clickTreshold) {
                return;
            }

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
