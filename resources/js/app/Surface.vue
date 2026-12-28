<template>
    <canvas class="surface"></canvas>
</template>
<script>
import {
    autoDetectRenderer, Container, Loader, Rectangle, Sprite, utils, Text, Texture
} from 'pixi.js';

import { EventBus } from '../event-bus';
import Filters from './Filters';
import image from './Image';
import Sprites from './Sprites';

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
        }
    },

    data() {
        return {
            $viewport: undefined,
            animationFrame: undefined,
            clickTreshold: 5,
            zoom: 1,
            maxScale: 1.5,
            pinchDistance: 0,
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
        EventBus.$on('surface-zoom', this.zoomBy);
    },

    beforeDestroy() {
        EventBus.$off('planet-updated', this.planetUpdated);
        EventBus.$off('surface-zoom', this.zoomBy);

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

            this.renderer = autoDetectRenderer({
                height: this.rendererHeight(),
                transparent: true,
                view: this.$el,
                width: this.rendererWidth()
            });

            window.addEventListener('resize', this.resize);

            this.$el.addEventListener('wheel', this.wheel, { passive: false });
            this.$el.addEventListener('touchstart', this.touchStart, { passive: false });
            this.$el.addEventListener('touchmove', this.touchMove, { passive: false });
            this.$el.addEventListener('touchend', this.touchEnd);
            this.$el.addEventListener('touchcancel', this.touchEnd);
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

            this.container.removeChildren();
            this.container.addChild(this.backgroundSprite());

            _.forEach(
                this.planet.grids, grid => this.container.addChild(this.gridSprite(grid))
            );
        },

        clearIntervals() {
            _.forEach(
                this.intervals, interval => clearInterval(interval)
            );

            this.intervals = [];
        },

        resize() {
            this.renderer.resize(this.rendererWidth(), this.rendererHeight());
            this.zoom = this.limitZoom(this.zoom);
            this.container.scale.set(this.containerScale() * this.zoom);
            this.align();
        },

        align() {
            this.container.position.x = this.centerX();
            this.container.position.y = this.centerY();
        },

        animate() {
            this.animationFrame = requestAnimationFrame(this.animate);

            const { position } = this.container;

            position.x = this.limitPosition(position.x, this.containerX());
            position.y = this.limitPosition(position.y, this.containerY());

            this.renderer.render(this.stage);
        },

        limitPosition(value, min) {
            // A planet which is smaller than the screen is always in the center.
            return min > 0
                ? min / 2
                : Math.max(min, Math.min(0, value));
        },

        limitZoom(zoom) {
            // The whole planet is visible with the smallest zoom.
            const min = Math.min(
                this.rendererWidth() / this.width, this.rendererHeight() / this.height
            ) / this.containerScale();

            const max = this.maxScale / this.containerScale();

            return Math.max(Math.min(1, min), Math.min(max, zoom));
        },

        zoomBy(factor, centerX, centerY) {
            if (!this.renderer) {
                return;
            }

            const x = _.isUndefined(centerX) ? this.renderer.width / 2 : centerX;
            const y = _.isUndefined(centerY) ? this.renderer.height / 2 : centerY;
            const { position, scale } = this.container;
            const previous = scale.x;

            this.zoom = this.limitZoom(this.zoom * factor);

            scale.set(this.containerScale() * this.zoom);

            // The point under the pointer keeps its place.
            position.x = x - (x - position.x) * (scale.x / previous);
            position.y = y - (y - position.y) * (scale.x / previous);
        },

        wheel(e) {
            e.preventDefault();

            // Some browsers measure in lines instead of pixels.
            const delta = e.deltaMode === 1
                ? e.deltaY * 30
                : e.deltaY;

            const rect = this.$el.getBoundingClientRect();

            this.zoomBy(
                Math.exp(-Math.max(-150, Math.min(150, delta)) / 600),
                e.clientX - rect.left,
                e.clientY - rect.top
            );
        },

        touchStart(e) {
            if (e.touches.length === 2) {
                e.preventDefault();

                this.pinchDistance = this.touchDistance(e.touches);
            }
        },

        touchMove(e) {
            if (!this.pinchDistance || e.touches.length !== 2) {
                return;
            }

            e.preventDefault();

            const distance = this.touchDistance(e.touches);
            const rect = this.$el.getBoundingClientRect();

            this.zoomBy(
                distance / this.pinchDistance,
                (e.touches[0].clientX + e.touches[1].clientX) / 2 - rect.left,
                (e.touches[0].clientY + e.touches[1].clientY) / 2 - rect.top
            );

            this.pinchDistance = distance;

            // Neither a drag nor a click.
            this.isDragging = false;
            this.dragged = this.clickTreshold + 1;
        },

        touchEnd(e) {
            if (e.touches.length < 2) {
                this.pinchDistance = 0;
            }
        },

        touchDistance(touches) {
            return Math.max(1, Math.hypot(
                touches[0].clientX - touches[1].clientX, touches[0].clientY - touches[1].clientY
            ));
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
            return this.renderer.width - this.container.width;
        },

        containerY() {
            return this.renderer.height - this.container.height;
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

            sprite.on('mouseover', () => this.gridOver(sprite));
            sprite.on('mouseout', () => this.gridOut(sprite));
            sprite.on('click', () => this.gridClick(grid));
            sprite.on('tap', () => this.gridClick(grid));

            this.gridLevel(grid, sprite);
            this.gridRemaining(grid, sprite);

            return sprite;
        },

        resourceImage() {
            return image('resource', this.planet.resource_id);
        },

        gridTexture(grid) {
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

        gridLevel(grid, sprite) {
            if (!grid.level) {
                return;
            }

            const text = new Text(grid.level, this.textStyle);

            text.position.x = (sprite.width - text.width) / 2;
            text.position.y = sprite.height - 50;

            sprite.addChild(text);
        },

        gridRemaining(grid, sprite) {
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

            text.position.x = (sprite.width - text.width) / 2;
            text.position.y = (sprite.height - text.height) / 2;

            sprite.addChild(text);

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
