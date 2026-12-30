<template>
    <div class="starmap"></div>
</template>
<script>
import { EventBus } from '../event-bus';
import Effects from './Effects';
import image from './Image';
import radarBeam from './RadarBeam';
import StarField from './StarField';
import territoryNebula, { loadGas } from './TerritoryNebula';
import territoryShapes, { CELL } from './TerritoryShapes';

const FLEET_INTERVAL = 20000;
const TERRITORY_INTERVAL = 300000;
// The name of an alliance needs some space.
const TERRITORY_NAME_ZOOM = 5;
// Only for browsers without the clouds: from the glow outside to the bright line.
const TERRITORY_LINES = [
    {
        weight: 18, opacity: 0.1, fill: true, fillOpacity: 0.1
    },
    { weight: 9, opacity: 0.18 },
    { weight: 2.5, opacity: 0.95 }
];
// Many ships fly without the flickering fire.
const MANY_FLEETS = 8;
// How much is loaded around the visible part, measured in screens, and when
// the next part is needed.
const PADDING = 1;
const DISTANT_PADDING = 0.5;
const SMALL_PADDING = 0.25;
const MIN_PADDING = 0.4;
const MAX_WIDE_AREA = 600000;
const MOVE_INTERVAL = 500;
// A whole formation is smaller than the smallest planet.
const FLEET_SIZE = 24;
const MIN_FLEET_SIZE = 13;
// From far away a fleet is only a light with a tail.
const FLEET_LIGHT_SIZE = 7;
const MAX_FLEET_MULTIPLIER = 2;
// The finger needs more space than the ships.
const FLEET_TOUCH_SIZE = 34;
// The places of the ships in a formation, measured in their size.
const FORMATION = [
    [0, -0.35], [-0.55, 0.12], [0.55, 0.12], [-1.1, 0.6], [1.1, 0.6], [-0.42, 0.75], [0.42, 0.75]
];
const FORMATION_SCALES = {
    1: 1, 3: 0.6, 5: 0.48, 7: 0.42
};
// A bigger beam would cost the phones too much.
const MAX_RADAR_SIZE = 1600;
const DISCOVERY_SIZES = {
    wormhole: 150, wreck: 72, works: 130, moon: 30
};
const MIN_DISCOVERY_SIZES = { moon: 12 };
const MIN_DISCOVERY_SIZE = 32;
const SECTOR_ICON_SIZE = 32;
const SECTOR_OPACITY = 0.45;
// The galaxy of the app has its own sky.
const GALAXY_SECTOR_OPACITY = 0.12;
// The app shows real balls, so the player can go nearer.
const NEAR_ZOOMS = 2;
const SECTOR_ICONS = {
    nebula: 'cloud', asteroids: 'gem', pulsar: 'sun', core: 'dove'
};

export default {
    props: {
        x: {
            type: Number,
            default: undefined
        },

        y: {
            type: Number,
            default: undefined
        },

        size: {
            type: Number,
            required: true
        },

        maxZoom: {
            type: Number,
            required: true
        },

        geoJsonUrl: {
            type: String,
            required: true
        },

        tileUrl: {
            type: String,
            required: true
        },

        imagePath: {
            type: String,
            required: true
        },

        resources: {
            type: Object,
            default: () => ({})
        },

        territoryUrl: {
            type: String,
            default: ''
        },

        territoryTitle: {
            type: String,
            default: ''
        },

        zoomInTitle: {
            type: String,
            required: true
        },

        zoomOutTitle: {
            type: String,
            required: true
        },

        bookmarkTitle: {
            type: String,
            required: true
        },

        discoveryTitle: {
            type: String,
            required: true
        }
    },

    data() {
        return {
            isTouched: false,
            isStale: false,
            zoom: 0,
            fleetInterval: undefined,
            planet: {
                id: undefined,
                x: 0,
                y: 0
            }
        };
    },

    created() {
        // These values are not shown, so Vue does not have to watch them.
        this.map = undefined;
        this.geoJsonLayer = undefined;
        this.galaxy = undefined;
        this.objects = {};
        this.loaded = undefined;
        this.request = 0;
        this.moveThrottled = _.throttle(this.loadAhead, MOVE_INTERVAL);

        this.zoom = Math.ceil(Math.log(this.size / 256) / Math.log(2));
    },

    mounted() {
        EventBus.$on('planet-updated', this.planetUpdated);
        EventBus.$on('starmap-move', this.starmapMove);
        EventBus.$on('effects-changed', this.redraw);
        EventBus.$on('skins-changed', this.redraw);
        EventBus.$on('guide-planet', this.locatePlanet);
        EventBus.$on('territories-changed', this.fetchTerritories);
        this.territoryInterval = setInterval(this.fetchTerritories, TERRITORY_INTERVAL);

        // The other players do not tell us when they start.
        this.fleetInterval = setInterval(() => {
            if (this.map && !document.hidden) {
                this.reload();
            }
        }, FLEET_INTERVAL);
    },

    beforeDestroy() {
        EventBus.$off('planet-updated', this.planetUpdated);
        EventBus.$off('starmap-move', this.starmapMove);
        EventBus.$off('effects-changed', this.redraw);
        EventBus.$off('skins-changed', this.redraw);
        EventBus.$off('guide-planet', this.locatePlanet);
        EventBus.$off('territories-changed', this.fetchTerritories);
        clearInterval(this.territoryInterval);
        clearInterval(this.fleetInterval);
        this.moveThrottled.cancel();
        ['touchend', 'touchcancel', 'mouseup'].forEach(
            name => document.removeEventListener(name, this.release, true)
        );

        this.destoryLeaflet();
    },

    methods: {
        planetUpdated(planet) {
            const isSamePlanet = planet.id === this.planet.id;

            this.planet = planet;

            if (!this.map) {
                this.initLeaflet();
            } else if (isSamePlanet) {
                this.reload();
            } else {
                this.map.setView(this.center(), this.maxZoom);
                // Another planet is the current one now.
                this.reload();
            }
        },

        reload() {
            const zoom = this.map.getZoom();
            const bounds = this.paddedBounds();

            this.request += 1;

            const { request } = this;

            this.isLoading = true;

            axios.get(this.geoJson(bounds), { isSilent: true }).then(({ data }) => {
                // There is already a newer request or another zoom level.
                if (!this.map || request !== this.request || zoom !== this.map.getZoom()) {
                    return;
                }

                this.loaded = { zoom, bounds };
                this.update(data.features || data, zoom);
                this.isLoading = false;
                this.loadAhead();
            }).catch(() => {}).finally(() => {
                if (request === this.request) {
                    this.isLoading = false;
                }
            });
        },

        isLoaded() {
            return !!this.loaded && this.loaded.zoom === this.map.getZoom();
        },

        moved() {
            if (this.isLoaded()) {
                this.loadAhead();
            } else {
                this.reload();
            }
        },

        /**
         * Load the next part before the player gets there.
         */
        loadAhead() {
            if (!this.map || this.isLoading || !this.isLoaded()) {
                return;
            }

            const view = this.map.getPixelBounds();
            const padding = view.getSize().multiplyBy(Math.min(MIN_PADDING, this.padding() / 2));
            const needed = L.bounds(view.min.subtract(padding), view.max.add(padding));

            if (!this.loaded.bounds.contains(needed)) {
                this.reload();
            }
        },

        /**
         * Only touch the objects which have changed. An object under the finger
         * must not be removed, because the browser would stop the movement.
         */
        update(features, zoom) {
            if (this.galaxy) {
                this.galaxy.update(features);
            }

            const { isTouched } = this;
            const current = {};

            features.forEach(feature => {
                const { type, kind, id } = feature.properties;

                // The galaxy of the app paints them itself.
                if (this.galaxy && (type === 'sensor' || feature.geometry.type === 'LineString')) {
                    return;
                }

                const key = id === undefined
                    ? `${type}-${JSON.stringify(feature.geometry)}`
                    : `${type}-${kind || ''}-${id}`;

                current[key] = true;

                const content = this.content(feature, zoom);
                const object = this.objects[key];

                if (object && (object.content === content || isTouched)) {
                    this.isStale = this.isStale || object.content !== content;

                    return;
                }

                this.remove(key);

                this.geoJsonLayer.options.onEachFeature = (item, layer) => {
                    this.objects[key] = { content, layer, type };
                };
                this.geoJsonLayer.addData(feature);
            });

            this.$el.classList.toggle('many-fleets', features.filter(
                ({ properties }) => properties.type === 'fleet'
            ).length > MANY_FLEETS);

            if (isTouched) {
                this.isStale = true;
            } else {
                Object.keys(this.objects).filter(key => !current[key]).forEach(this.remove);
            }
        },

        /**
         * A fleet already flies on its own to the destination, so its position is
         * no reason to paint it again. Otherwise all fleets would flicker.
         */
        content({ properties, geometry }, zoom) {
            return `${zoom}-${JSON.stringify(properties.type === 'fleet'
                ? _.omit(properties, 'interval')
                : { properties, geometry })}`;
        },

        remove(key) {
            if (this.objects[key]) {
                this.geoJsonLayer.removeLayer(this.objects[key].layer);
                delete this.objects[key];
            }
        },

        /**
         * Show the objects with the other effects.
         */
        redraw() {
            if (this.map) {
                Object.keys(this.objects).forEach(this.remove);
                this.reload();
            }
        },

        /**
         * The stars far away follow the map slowly.
         */
        moveStars() {
            if (!this.starField) {
                return;
            }

            const zoom = this.map.getZoom();
            const { min } = this.map.getPixelBounds();

            if (this.starPosition && this.starZoom === zoom) {
                this.starField.moveBy(this.starPosition.x - min.x, this.starPosition.y - min.y);
            }

            this.starPosition = min;
            this.starZoom = zoom;
        },

        touch() {
            this.isTouched = true;
        },

        release(event) {
            this.isTouched = !!event.touches && event.touches.length > 0;

            if (!this.isTouched && this.isStale && this.map) {
                this.isStale = false;
                this.reload();
            }
        },

        starmapMove(x, y) {
            this.map.setView(
                this.unproject(x, y), this.maxZoom
            );
        },

        initLeaflet() {
            L.Icon.Default.imagePath = `${this.imagePath}/`;

            const { GALAXY, GalaxyView } = window;
            const hasGalaxy = !!GALAXY && !!GalaxyView && GalaxyView.isSupported();

            this.map = L.map(this.$el, {
                attributionControl: false,
                boxZoom: false,
                crs: L.CRS.Simple,
                // The lines must not end at the edge while the map moves.
                renderer: L.svg({ padding: 0.6 }),
                minZoom: 0,
                maxZoom: this.maxZoom + (hasGalaxy ? NEAR_ZOOMS : 0),
                zoomControl: false
            });

            this.map.setView(
                _.isUndefined(this.x) ? this.center() : this.unproject(this.x, this.y), this.maxZoom
            );

            if (hasGalaxy) {
                this.showGalaxy(GALAXY, GalaxyView);
            } else {
                this.showTiles();
            }

            const coordsToLatLng = coords => this.map.unproject([
                coords[0], coords[1]
            ], this.maxZoom);

            this.geoJsonLayer = L.geoJson(undefined, {
                coordsToLatLng,

                pointToLayer: (geoJsonPoint, latLng) => {
                    if (geoJsonPoint.properties.type === 'fleet') {
                        return this.fleetMarker(latLng, coordsToLatLng, geoJsonPoint);
                    }

                    if (geoJsonPoint.properties.type === 'sensor') {
                        return this.sensorArea(latLng, coordsToLatLng, geoJsonPoint);
                    }

                    if (geoJsonPoint.properties.type === 'discovery') {
                        return this.discoveryMarker(latLng, coordsToLatLng, geoJsonPoint);
                    }

                    return this.objectMarker(latLng, geoJsonPoint);
                },

                style: feature => {
                    if (feature.geometry.type === 'LineString') {
                        return {
                            className: `leaflet-movement ${feature.properties.type}`
                        };
                    }

                    return {};
                }
            });

            this.geoJsonLayer.addTo(this.map);
            this.reload();
            this.map.createPane('territory').style.zIndex = 250;
            this.fetchTerritories();

            // The ships are moving, so they can not follow the zoom.
            this.map.on('zoomstart', () => Object.keys(this.objects)
                .filter(key => this.objects[key].type === 'fleet')
                .forEach(this.remove));
            this.map.on('move', this.moveThrottled);
            this.map.on('move', this.moveStars);
            this.moveStars();
            this.map.on('moveend', this.moved);
            this.map.on('zoomend', this.nameTerritories);

            ['touchstart', 'mousedown'].forEach(
                name => this.$el.addEventListener(name, this.touch, {
                    capture: true,
                    passive: true
                })
            );
            ['touchend', 'touchcancel', 'mouseup'].forEach(
                name => document.addEventListener(name, this.release, true)
            );

            this.zoomControl().addTo(this.map);
            this.buttonControl(this.bookmarkTitle, 'fas fa-star', 'bookmark-click').addTo(this.map);
            this.buttonControl(this.discoveryTitle, 'fas fa-compass', 'discovery-click').addTo(this.map);

            if (this.territoryUrl) {
                this.buttonControl(this.territoryTitle, 'fas fa-flag', 'territory-click').addTo(this.map);
            }
        },

        /**
         * The server has painted these pictures of the suns and planets.
         */
        showTiles() {
            const layer = L.tileLayer(this.tileUrl, {
                noWrap: true,
                bounds: L.latLngBounds(this.southWest(), this.northEast()),
                maxNativeZoom: this.maxZoom,
                maxZoom: this.maxZoom + NEAR_ZOOMS,
                // Phones would wait until the finger is gone.
                updateWhenIdle: false,
                keepBuffer: 3
            });

            layer.on('tileerror', this.repeatTile);
            layer.addTo(this.map);

            this.starField = new StarField(this.$el);
        },

        /**
         * The server paints only a few pictures at once, the others have to wait.
         */
        repeatTile({ tile }) {
            const count = Number(tile.dataset.repeats || 0);
            const { src } = tile;

            if (count >= 12) {
                return;
            }

            tile.dataset.repeats = count + 1;

            setTimeout(() => {
                // The map has already moved on.
                if (tile.parentNode) {
                    tile.src = src;
                }
            }, 400 + Math.random() * 300 * (count + 2));
        },

        /**
         * The app paints the suns and planets itself.
         */
        showGalaxy({ images, kinds, url }, GalaxyView) {
            this.galaxy = new GalaxyView({
                map: this.map,
                host: this.$el,
                size: this.size,
                maxZoom: this.maxZoom,
                effects: Effects,
                options: {
                    images,
                    kinds,
                    load: () => axios.get(url, { responseType: 'arraybuffer', isSilent: true })
                        .then(({ data }) => data)
                },
                failed: () => {
                    this.galaxy = undefined;

                    if (this.map) {
                        this.showTiles();
                        // The map has to paint the lines now.
                        this.redraw();
                        this.fetchTerritories();
                    }
                }
            });
        },

        fetchTerritories() {
            if (!this.territoryUrl || !this.map || document.hidden) {
                return;
            }

            axios.get(this.territoryUrl, { isSilent: true }).then(({ data }) => {
                if (this.map) {
                    this.drawTerritories(data);
                }
            }).catch(() => {});
        },

        /**
         * The areas wrap around the planets of their alliance.
         */
        drawTerritories(data) {
            const { size, territories, alliances } = data;
            const layers = [];
            const point = ([x, y]) => this.map.unproject([x, y], this.maxZoom);

            const shapes = territoryShapes(data);

            if (this.galaxy) {
                this.galaxy.setAreas(_.uniqBy(shapes, 'id').map(({ id, cells }) => ({
                    cells, color: alliances[id].color
                })), CELL);
            } else {
                this.drawNebulas(shapes, alliances);
            }

            this.territoryNames = shapes.map(({ id, rings, top }) => {
                const { color, tag, name } = alliances[id];
                const shape = rings.map(ring => ring.map(point));

                const lines = this.hasNoGas ? TERRITORY_LINES : [];

                lines.forEach(style => layers.push(L.polygon(shape, {
                    fill: false,
                    smoothFactor: 0.3,
                    ...style,
                    pane: 'territory',
                    interactive: false,
                    color
                })));

                const width = 20 + tag.length * 9;
                const marker = L.marker(point(top), {
                    title: name,
                    zIndexOffset: -1000,
                    icon: L.divIcon({
                        className: 'leaflet-territory-name',
                        iconSize: [width, 22],
                        html: _.escape(tag)
                    })
                });

                const { x, y } = _.minBy(
                    territories.filter(({ alliance_id: owner }) => `${owner}` === id),
                    item => Math.hypot(
                        (item.x + 0.5) * size - top[0], (item.y + 0.5) * size - top[1]
                    )
                );

                marker.on('add', () => marker.getElement().style.setProperty('--color', color));
                marker.on('click', () => EventBus.$emit('territory-click', { x, y }));

                return marker;
            });

            if (this.territoryLayer) {
                this.territoryLayer.remove();
                this.territoryNameLayer.remove();
            }

            this.territoryLayer = L.layerGroup(layers).addTo(this.map);
            this.territoryNameLayer = L.layerGroup(this.territoryNames);
            this.nameTerritories();
        },

        /**
         * Paint one picture for every area, but only if it has changed.
         */
        drawNebulas(shapes, alliances) {
            this.gas = this.gas || loadGas(`${this.imagePath}/galaxy/nebula.webp`);

            this.gas.then(gas => {
                if (!this.map || this.galaxy) {
                    return;
                }

                const before = this.nebulas || {};

                this.nebulas = {};
                shapes.forEach(shape => {
                    const { color } = alliances[shape.id];
                    const key = `${color}-${shape.rings[0].join()}`;

                    this.nebulas[key] = before[key]
                        || this.nebula(territoryNebula(shape, color, gas));
                });
                Object.keys(before).filter(key => !this.nebulas[key])
                    .forEach(key => before[key].remove());
            }).catch(() => {
                if (this.map && !this.hasNoGas) {
                    this.hasNoGas = true;
                    this.fetchTerritories();
                }
            });
        },

        nebula({ url, bounds }) {
            return L.imageOverlay(url, L.latLngBounds(
                bounds.map(corner => this.map.unproject(corner, this.maxZoom))
            ), { pane: 'territory', className: 'leaflet-nebula', interactive: false }).addTo(this.map);
        },

        nameTerritories() {
            if (!this.territoryNameLayer) {
                return;
            }

            if (this.map.getZoom() >= TERRITORY_NAME_ZOOM) {
                this.territoryNameLayer.addTo(this.map);
            } else {
                this.territoryNameLayer.remove();
            }
        },

        destoryLeaflet() {
            if (!this.map) {
                return;
            }

            if (this.starField) {
                this.starField.destroy();
                this.starField = undefined;
            }

            if (this.galaxy) {
                this.galaxy.destroy();
                this.galaxy = undefined;
            }

            this.starPosition = undefined;
            this.map.remove();
            this.map = undefined;
            this.territoryLayer = undefined;
            this.territoryNameLayer = undefined;
            this.nebulas = undefined;
        },

        /**
         * Tell the guide where the next free planet is on the screen.
         */
        locatePlanet(callback) {
            const box = this.$el.getBoundingClientRect();
            const centerX = box.left + box.width / 2;
            const centerY = box.top + box.height / 2;

            const isInside = rect => rect.width > 0
                && rect.left > box.left + 70 && rect.right < box.right - 10
                && rect.top > box.top + 150 && rect.bottom < box.bottom - 10;

            const rects = _.map(
                this.$el.querySelectorAll('.leaflet-icon-object.free'),
                element => element.getBoundingClientRect()
            ).filter(isInside);

            callback(_.minBy(rects, rect => Math.hypot(
                rect.left + rect.width / 2 - centerX, rect.top + rect.height / 2 - centerY
            )));
        },

        padding() {
            const { x, y } = this.map.getSize();

            if (this.map.getZoom() >= 8) {
                return PADDING;
            }

            // A big screen already shows many objects of the distant view.
            return x * y < MAX_WIDE_AREA ? DISTANT_PADDING : SMALL_PADDING;
        },

        paddedBounds() {
            const view = this.map.getPixelBounds();
            const padding = view.getSize().multiplyBy(this.padding());

            return L.bounds(view.min.subtract(padding), view.max.add(padding));
        },

        geoJson(bounds) {
            const multiplier = this.multiplier();

            return this.geoJsonUrl
                .replace('__zoom__', Math.min(this.maxZoom, Math.floor(this.map.getZoom())))
                .replace('__bounds__', [
                    bounds.min.x * multiplier,
                    bounds.min.y * multiplier,
                    bounds.max.x * multiplier,
                    bounds.max.y * multiplier
                ].join(','));
        },

        center() {
            return this.unproject(
                this.planet.x, this.planet.y
            );
        },

        southWest() {
            return this.unproject(
                0, 0
            );
        },

        northEast() {
            return this.unproject(
                this.size, this.size
            );
        },

        unproject(x, y) {
            return this.map.unproject([
                x, y
            ], this.zoom);
        },

        multiplier() {
            return 2 ** (this.maxZoom - this.map.getZoom());
        },

        zoomControl() {
            return L.control.zoom({
                zoomInTitle: this.zoomInTitle,
                zoomOutTitle: this.zoomOutTitle
            });
        },

        buttonControl(title, iconClass, event) {
            const ButtonControl = L.Control.extend({
                options: {
                    position: 'topleft'
                },

                onAdd() {
                    const container = L.DomUtil.create('div', 'leaflet-bar leaflet-control leaflet-control-bookmark');
                    const link = L.DomUtil.create('a', 'leaflet-control-bookmark', container);

                    link.href = '#';
                    link.title = title;
                    link.onclick = e => {
                        e.preventDefault();
                        EventBus.$emit(event);
                    };

                    L.DomUtil.create('i', iconClass, link);

                    return container;
                }
            });

            return new ButtonControl();
        },

        objectMarker(latLng, geoJsonPoint) {
            const size = (geoJsonPoint.properties.size + 16) / this.multiplier();

            const options = {
                className: geoJsonPoint.properties.type === 'planet'
                    ? `leaflet-icon-object ${geoJsonPoint.properties.status}`
                    : `leaflet-icon-object ${geoJsonPoint.properties.type}`,
                iconSize: [
                    size, size
                ]
            };

            if (geoJsonPoint.properties.status === 'enemy') {
                const icon = geoJsonPoint.properties.is_boss ? 'dragon' : 'skull-crossbones';

                options.html = geoJsonPoint.properties.is_swarm || geoJsonPoint.properties.image
                    ? `<img src="${geoJsonPoint.properties.image || `${this.imagePath}/swarm-nest.webp`}" alt="">`
                    : `<i class="fas fa-${icon}"></i>`;
            }

            if (geoJsonPoint.properties.is_artifact) {
                options.className += ' artifact';
                options.html = `<img src="${this.imagePath}/artifact-planet.webp" alt="">`;
            }

            if (geoJsonPoint.properties.skin) {
                options.html = `<b class="planet-skin planet-skin-${geoJsonPoint.properties.skin}"></b>${options.html || ''}`;
            }

            if (this.map.getZoom() >= 8) {
                // Everybody should see at once what the planet is good for.
                const resource = this.resources[geoJsonPoint.properties.resource_id];
                const label = resource ? `<small>${_.escape(resource)}</small>` : '';

                options.html = `${options.html || ''}<span>${geoJsonPoint.properties.name}${label}</span>`;
            }

            const marker = L.marker(latLng, {
                title: geoJsonPoint.properties.name,
                icon: L.divIcon(options)
            });

            marker.on('click', () => EventBus.$emit(`${geoJsonPoint.properties.type}-click`, geoJsonPoint));

            return marker;
        },

        fleetMarker(latLng, coordsToLatLng, geoJsonPoint) {
            const { properties } = geoJsonPoint;
            const isDistant = this.multiplier() > MAX_FLEET_MULTIPLIER;
            const size = isDistant
                ? FLEET_LIGHT_SIZE
                : Math.max(MIN_FLEET_SIZE, FLEET_SIZE / this.multiplier());
            const touchSize = Math.max(FLEET_TOUCH_SIZE, size * 1.5);

            L.FleetMarker = L.FleetMarker || L.Marker.extend({
                onAdd(map) {
                    L.Marker.prototype.onAdd.call(this, map);

                    this._icon.style[L.DomUtil.TRANSITION] = `transform ${this.options.interval}s linear`;
                    this.flyTimeout = setTimeout(() => this.setLatLng(this.options.end), 50);
                },

                onRemove(map) {
                    clearTimeout(this.flyTimeout);
                    L.Marker.prototype.onRemove.call(this, map);
                }
            });

            const name = _.escape(properties.username);
            const ship = this.formation(properties, size, isDistant);

            const marker = new L.FleetMarker(latLng, {
                title: properties.username,
                interval: Math.max(1, properties.interval),
                end: coordsToLatLng(properties.end),
                zIndexOffset: 1000,
                icon: L.divIcon({
                    className: `leaflet-icon-fleet ${properties.status}`,
                    iconSize: [touchSize, touchSize],
                    html: this.map.getZoom() >= 8
                        ? `${ship}<span style="margin-top: ${Math.round(size * 0.9 + 6)}px">${name}</span>`
                        : ship
                })
            });

            marker.on('click', () => EventBus.$emit('fleet-click', properties.id));

            // The way through a wormhole has two parts.
            const lines = this.galaxy ? [] : properties.path.map(
                part => L.polyline(part.map(coordsToLatLng), {
                    className: `leaflet-movement ${properties.status}`,
                    interactive: false
                })
            );

            return L.featureGroup([...lines, marker]);
        },

        discoveryMarker(latLng, coordsToLatLng, geoJsonPoint) {
            const { properties, geometry } = geoJsonPoint;
            const url = `${this.imagePath}/discovery-${properties.image}.webp`;
            const isNamed = this.map.getZoom() >= 8 && properties.kind !== 'moon';
            const name = isNamed ? `<span>${_.escape(properties.name)}</span>` : '';
            const isSector = _.includes(['sector', 'core'], properties.kind);
            const multiplier = this.multiplier();
            const secret = properties.is_secret ? 'secret' : '';

            const size = isSector
                ? SECTOR_ICON_SIZE
                : Math.max(
                    MIN_DISCOVERY_SIZES[properties.kind] || MIN_DISCOVERY_SIZE,
                    DISCOVERY_SIZES[properties.kind] / multiplier
                );

            const marker = L.marker(latLng, {
                title: properties.name,
                icon: L.divIcon({
                    className: `leaflet-icon-discovery ${properties.kind} ${properties.image} ${properties.status || ''} ${secret}`,
                    iconSize: [size, size],
                    html: isSector
                        ? `<i class="fas fa-${SECTOR_ICONS[properties.image]}"></i>${name}`
                        : `<img src="${url}" alt="">${name}`
                })
            });

            marker.on('click', () => EventBus.$emit('discovery-click', properties));

            if (!isSector) {
                return marker;
            }

            const [x, y] = geometry.coordinates;
            const { radius } = properties;

            const area = L.imageOverlay(url, L.latLngBounds(
                coordsToLatLng([x - radius, y - radius]),
                coordsToLatLng([x + radius, y + radius])
            ), {
                className: 'leaflet-sector',
                opacity: this.galaxy ? GALAXY_SECTOR_OPACITY : SECTOR_OPACITY,
                interactive: false
            });

            return L.featureGroup([area, marker]);
        },

        /**
         * Show how far the sensors of an own planet can see.
         */
        sensorArea(latLng, coordsToLatLng, { geometry, properties }) {
            const [x, y] = geometry.coordinates;

            const area = L.circle(latLng, {
                className: 'leaflet-sensor',
                radius: coordsToLatLng([x + properties.radius, y]).lng - latLng.lng,
                interactive: false
            });
            const size = (properties.radius * 2) / this.multiplier();

            if (!Effects.isHigh() || size > MAX_RADAR_SIZE) {
                return area;
            }

            return L.featureGroup([area, L.marker(latLng, {
                interactive: false,
                keyboard: false,
                zIndexOffset: -100000,
                icon: L.divIcon({
                    className: 'leaflet-radar', iconSize: [size, size], html: radarBeam()
                })
            })]);
        },

        /**
         * A big fleet flies as a wedge behind its leader.
         */
        formation(properties, size, isDistant) {
            const style = `height: ${size}px; width: ${size}px; transform: ${this.fleetTransform(properties)}`;

            if (isDistant) {
                return `<i class="fleet-formation" style="${style}"><i class="fleet-light"></i></i>`;
            }

            const ships = _.isEmpty(properties.ships) ? [properties.unit_id] : properties.ships;
            const scale = FORMATION_SCALES[ships.length] || 1;

            const skin = properties.skin ? ` skin-${properties.skin}` : '';

            const items = ships.map((id, index) => {
                const [x, y] = ships.length > 1 ? FORMATION[index] : [0, 0];
                const place = `transform: translate(${x * scale * 100}%, ${y * scale * 100}%) scale(${scale})`;

                return `<i style="${place}"><i class="fleet-trail"></i><i class="fleet-ship unit-${image('unit', id)}${skin}"></i></i>`;
            });

            return `<i class="fleet-formation" style="${style}">${items.join('')}</i>`;
        },

        // The ships are seen from above, their nose is at the top of the image.
        fleetTransform({ start, end }) {
            const x = end[0] - start[0];
            const y = end[1] - start[1];

            return `rotate(${Math.round((Math.atan2(y, x) * 180) / Math.PI) + 90}deg)`;
        }
    }
};
</script>
