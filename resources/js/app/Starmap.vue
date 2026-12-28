<template>
    <div class="starmap"></div>
</template>
<script>
import { EventBus } from '../event-bus';
import image from './Image';

const FLEET_INTERVAL = 20000;
const FLEET_SIZE = 64;
const MIN_FLEET_SIZE = 28;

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
        }
    },

    data() {
        return {
            geoJsonLayer: undefined,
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
            }
        },

        // Replace the objects only if the new ones are here, so nothing flickers.
        reload() {
            const url = this.geoJson();

            axios.get(url, { isSilent: true }).then(response => {
                if (this.map && url === this.geoJson()) {
                    this.geoJsonLayer.clearLayers();
                    this.geoJsonLayer.addData(response.data);
                    this.geoJsonLayer.urls = [url];
                }
            }).catch(() => {});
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
                bounds: L.latLngBounds(this.southWest(), this.northEast())
            }).addTo(this.map);

            const coordsToLatLng = coords => this.map.unproject([
                coords[0], coords[1]
            ], this.maxZoom);

            this.geoJsonLayer = L.geoJson.ajax(this.geoJson(), {
                coordsToLatLng,

                pointToLayer: (geoJsonPoint, latLng) => {
                    if (geoJsonPoint.properties.type === 'fleet') {
                        return this.fleetMarker(
                            latLng,
                            coordsToLatLng(geoJsonPoint.properties.start),
                            coordsToLatLng(geoJsonPoint.properties.end),
                            geoJsonPoint
                        );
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

            this.geoJsonLayer.ajaxParams.headers = axios.defaults.headers.common;
            this.geoJsonLayer.addTo(this.map);

            this.map.on('zoomstart', () => this.geoJsonLayer.clearLayers());
            this.map.on('moveend', () => this.geoJsonLayer.refresh(this.geoJson()));

            this.zoomControl().addTo(this.map);
            this.bookmarkControl().addTo(this.map);
        },

        destoryLeaflet() {
            if (!this.map) {
                return;
            }

            this.map.remove();
            this.map = undefined;
        },

        geoJson() {
            const bounds = this.map.getPixelBounds();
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

        bookmarkControl() {
            const BookmarkControl = L.Control.extend({
                options: {
                    position: 'topleft',
                    bookmarkTitle: this.bookmarkTitle,
                    bookmarkIconClass: 'fas fa-star'
                },

                onAdd() {
                    const container = L.DomUtil.create('div', 'leaflet-bar leaflet-control leaflet-control-bookmark');
                    const link = L.DomUtil.create('a', 'leaflet-control-bookmark', container);

                    link.href = '#';
                    link.title = this.options.bookmarkTitle;
                    link.onclick = e => {
                        e.preventDefault();
                        EventBus.$emit('bookmark-click');
                    };

                    L.DomUtil.create('i', this.options.bookmarkIconClass, link);

                    return container;
                }
            });

            return new BookmarkControl();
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

                options.html = `<i class="fas fa-${icon}"></i>`;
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

        fleetMarker(latLng, startLatLng, endLatLng, geoJsonPoint) {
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
                end: endLatLng,
                zIndexOffset: 1000,
                icon: L.divIcon({
                    className: `leaflet-icon-fleet ${properties.status}`,
                    iconSize: [size, size],
                    html: this.map.getZoom() >= 8 ? `${ship}<span>${name}</span>` : ship
                })
            });

            marker.on('click', () => EventBus.$emit('fleet-click', properties.id));

            const line = L.polyline([startLatLng, endLatLng], {
                className: `leaflet-movement ${properties.status}`,
                interactive: false
            });

            return L.featureGroup([line, marker]);
        },

        // The ships of the images fly to the bottom left.
        fleetTransform({ start, end }) {
            const x = end[0] - start[0];
            const y = end[1] - start[1];
            const isFlipped = x > 0;
            const base = isFlipped ? 37 : 143;
            const angle = Math.round((Math.atan2(y, x) * 180) / Math.PI) - base;

            return `rotate(${angle}deg)${isFlipped ? ' scaleX(-1)' : ''}`;
        }
    }
};
</script>
