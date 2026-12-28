<template>
    <div class="starmap"></div>
</template>
<script>
import { EventBus } from '../event-bus';
import image from './Image';

const FLEET_INTERVAL = 20000;
// How much is loaded around the visible part, measured in screens, and when
// the next part is needed.
const PADDING = 1;
const DISTANT_PADDING = 0.5;
const SMALL_PADDING = 0.25;
const MIN_PADDING = 0.4;
const MAX_WIDE_AREA = 600000;
const MOVE_INTERVAL = 500;
const FLEET_SIZE = 72;
const MIN_FLEET_SIZE = 32;
const DISCOVERY_SIZES = { wormhole: 150, wreck: 72, works: 130 };
const MIN_DISCOVERY_SIZE = 32;
const SECTOR_ICON_SIZE = 32;
const SECTOR_OPACITY = 0.45;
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
            geoJsonLayer: undefined,
            isTouched: false,
            isStale: false,
            map: undefined,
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
        this.objects = {};
        this.loaded = undefined;
        this.request = 0;
        this.moveThrottled = _.throttle(this.loadAhead, MOVE_INTERVAL);

        this.zoom = Math.ceil(Math.log(this.size / 256) / Math.log(2));
    },

    mounted() {
        EventBus.$on('planet-updated', this.planetUpdated);
        EventBus.$on('starmap-move', this.starmapMove);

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
            const { isTouched } = this;
            const current = {};

            features.forEach(feature => {
                const { type, kind, id } = feature.properties;
                const key = id === undefined
                    ? `${type}-${JSON.stringify(feature.geometry)}`
                    : `${type}-${kind || ''}-${id}`;

                current[key] = true;

                const content = `${zoom}-${JSON.stringify(feature)}`;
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

            if (isTouched) {
                this.isStale = true;
            } else {
                Object.keys(this.objects).filter(key => !current[key]).forEach(this.remove);
            }
        },

        remove(key) {
            if (this.objects[key]) {
                this.geoJsonLayer.removeLayer(this.objects[key].layer);
                delete this.objects[key];
            }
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

            this.map = L.map(this.$el, {
                attributionControl: false,
                boxZoom: false,
                crs: L.CRS.Simple,
                minZoom: 0,
                maxZoom: this.maxZoom,
                zoomControl: false
            });

            this.map.setView(
                _.isUndefined(this.x) ? this.center() : this.unproject(this.x, this.y), this.maxZoom
            );

            L.tileLayer(this.tileUrl, {
                noWrap: true,
                bounds: L.latLngBounds(this.southWest(), this.northEast()),
                // Phones would wait until the finger is gone.
                updateWhenIdle: false,
                keepBuffer: 3
            }).addTo(this.map);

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

            // The ships are moving, so they can not follow the zoom.
            this.map.on('zoomstart', () => Object.keys(this.objects)
                .filter(key => this.objects[key].type === 'fleet')
                .forEach(this.remove));
            this.map.on('move', this.moveThrottled);
            this.map.on('moveend', this.moved);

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
        },

        destoryLeaflet() {
            if (!this.map) {
                return;
            }

            this.map.remove();
            this.map = undefined;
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
                .replace('__zoom__', this.map.getZoom())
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
                    : 'leaflet-icon-object',
                iconSize: [
                    size, size
                ]
            };

            if (geoJsonPoint.properties.status === 'enemy') {
                const icon = geoJsonPoint.properties.is_boss ? 'dragon' : 'skull-crossbones';

                options.html = geoJsonPoint.properties.is_swarm
                    ? `<img src="${this.imagePath}/swarm-nest.webp" alt="">`
                    : `<i class="fas fa-${icon}"></i>`;
            }

            if (geoJsonPoint.properties.is_artifact) {
                options.className += ' artifact';
                options.html = `<img src="${this.imagePath}/artifact-planet.webp" alt="">`;
            }

            if (this.map.getZoom() >= 8) {
                options.html = `${options.html || ''}<span>${geoJsonPoint.properties.name}</span>`;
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
            const size = Math.max(MIN_FLEET_SIZE, FLEET_SIZE / this.multiplier());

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
            const ship = `<i class="fleet-ship unit-${image('unit', properties.unit_id)}" style="transform: ${this.fleetTransform(properties)}"></i>`;

            const marker = new L.FleetMarker(latLng, {
                title: properties.username,
                interval: Math.max(1, properties.interval),
                end: coordsToLatLng(properties.end),
                zIndexOffset: 1000,
                icon: L.divIcon({
                    className: `leaflet-icon-fleet ${properties.status}`,
                    iconSize: [size, size],
                    html: this.map.getZoom() >= 8 ? `${ship}<span>${name}</span>` : ship
                })
            });

            marker.on('click', () => EventBus.$emit('fleet-click', properties.id));

            // The way through a wormhole has two parts.
            const lines = properties.path.map(part => L.polyline(part.map(coordsToLatLng), {
                className: `leaflet-movement ${properties.status}`,
                interactive: false
            }));

            return L.featureGroup([...lines, marker]);
        },

        discoveryMarker(latLng, coordsToLatLng, geoJsonPoint) {
            const { properties, geometry } = geoJsonPoint;
            const url = `${this.imagePath}/discovery-${properties.image}.webp`;
            const name = this.map.getZoom() >= 8 ? `<span>${_.escape(properties.name)}</span>` : '';
            const isSector = _.includes(['sector', 'core'], properties.kind);
            const multiplier = this.multiplier();
            const secret = properties.is_secret ? 'secret' : '';

            const size = isSector
                ? SECTOR_ICON_SIZE
                : Math.max(MIN_DISCOVERY_SIZE, DISCOVERY_SIZES[properties.kind] / multiplier);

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
                opacity: SECTOR_OPACITY,
                interactive: false
            });

            return L.featureGroup([area, marker]);
        },

        /**
         * Show how far the sensors of an own planet can see.
         */
        sensorArea(latLng, coordsToLatLng, { geometry, properties }) {
            const [x, y] = geometry.coordinates;

            return L.circle(latLng, {
                className: 'leaflet-sensor',
                radius: coordsToLatLng([x + properties.radius, y]).lng - latLng.lng,
                interactive: false
            });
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
