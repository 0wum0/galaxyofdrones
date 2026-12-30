import Objects from './Objects';
import Overlay from './Overlay';
import shaders from './shaders';
import Traffic from './Traffic';

/**
 * Paints the galaxy behind the map with the graphics card. It replaces the
 * pictures of the server, so the planets turn and the suns boil.
 */
const LAYER_WIDTH = 1024;
const LAYER_HEIGHT = 512;
const PLANET_KINDS = 7;
const STAR_COUNT = 1300;
const ROCK_COUNT = 70;
const ISLAND_COUNT = 9;
const DUST_COUNT = 90;
// The range of the sensors is soft, so a small picture is enough.
const RANGE_RATIO = 0.5;
// How fast the lines of the dust follow the finger.
const SPEED_FADE = 0.09;
const MAX_STREAKS = 24;
const MAX_RATIO = 2;
// Leaflet needs this time for one step of the zoom.
const ZOOM_TIME = 250;
// Below this scale a sun is only a point of light.
const FAR = 0.13;
const PLANET_DOTS = 0.03;
// The picture gets smaller until the device is fast enough.
const QUALITIES = [1, 0.8, 0.65, 0.5];
const SLOW = 1 / 45;
const IDLE_TIME = 6000;
const CORNERS = new Float32Array([-1, -1, 1, -1, -1, 1, 1, 1]);

const loadImage = url => new Promise((resolve, reject) => {
    const picture = new Image();

    picture.onload = () => resolve(picture);
    picture.onerror = () => reject(new Error(url));
    // The app on an iPhone has its files at another address.
    picture.crossOrigin = 'anonymous';
    picture.src = url;
});

// The same curve as the style of the map.
const ease = value => {
    let low = 0;
    let high = 1;

    for (let i = 0; i < 12; i += 1) {
        const t = (low + high) / 2;

        if (3 * (1 - t) * t * t * 0.25 + t * t * t < value) {
            low = t;
        } else {
            high = t;
        }
    }

    return 3 * low * low * (1 - low) + low ** 3;
};

export default class GalaxyView {
    static isSupported() {
        try {
            return !!document.createElement('canvas').getContext('webgl2');
        } catch (e) {
            return false;
        }
    }

    constructor({
        map, host, size, maxZoom, options, effects, failed
    }) {
        Object.assign(this, {
            map, host, size, maxZoom, options, effects, failed
        });

        this.traffic = new Traffic();
        this.overlay = new Overlay();
        this.offset = undefined;
        this.speed = [0, 0];
        this.time = Math.random() * 200;
        this.quality = 0;
        this.frames = [];
        this.touchedAt = 0;
        this.features = [];
        this.canvas = document.createElement('canvas');
        this.canvas.className = 'galaxy-view';
        this.canvas.setAttribute('aria-hidden', 'true');
        host.insertBefore(this.canvas, host.firstChild);

        this.canvas.addEventListener('webglcontextlost', event => {
            event.preventDefault();
            this.isReady = false;
        });
        this.canvas.addEventListener('webglcontextrestored', () => this.prepare());

        this.zoomStarted = event => this.startZoom(event);
        this.touched = () => this.moved();
        map.on('zoomanim', this.zoomStarted);
        map.on('move zoom', this.touched);

        this.start();
    }

    async start() {
        const names = ['nebula', 'spiral', 'plasma', 'extra'];

        try {
            const surfaces = [];
            const data = [];

            for (let i = 1; i <= PLANET_KINDS; i += 1) {
                surfaces.push(loadImage(this.options.images[`planet-${i}`]));
                data.push(loadImage(this.options.images[`planet-${i}-data`]));
            }

            const [objects, single, ...layers] = await Promise.all([
                this.options.load(),
                Promise.all(names.map(name => loadImage(this.options.images[name]))),
                Promise.all(surfaces),
                Promise.all(data)
            ]);

            if (this.isDestroyed) {
                return;
            }

            this.objects = new Objects(objects);
            this.objects.update(this.features, this.options.kinds);
            this.pictures = { names, single, layers };
            this.prepare();
            this.canvas.classList.add('is-ready');
            this.canvas.parentNode.classList.add('has-galaxy');
            this.last = performance.now();
            this.frame = requestAnimationFrame(now => this.tick(now));
        } catch (error) {
            if (!this.isDestroyed) {
                this.destroy();
                this.failed(error);
            }
        }
    }

    /**
     * The map has loaded this part.
     */
    update(features) {
        this.features = features;
        this.overlay.update(features);

        if (this.objects) {
            this.objects.update(features, this.options.kinds);
        }
    }

    /**
     * The map moves its names with its own timer. If it does that after us, the
     * planets would always be one picture behind, so we get in line again.
     */
    moved() {
        const { currentTime } = document.timeline || {};

        this.touchedAt = performance.now();

        if (this.frame && currentTime && currentTime === this.tickedAt) {
            cancelAnimationFrame(this.frame);
            this.frame = requestAnimationFrame(now => this.tick(now));
        }
    }

    setAreas(areas, size) {
        this.overlay.setAreas(areas, size);
    }

    prepare() {
        const gl = this.canvas.getContext('webgl2', {
            alpha: false, antialias: false, depth: false, powerPreference: 'high-performance'
        });

        if (!gl) {
            throw new Error('WebGL');
        }

        this.gl = gl;
        this.programs = {};

        Object.keys(shaders).forEach(name => {
            this.programs[name] = this.compile(...shaders[name]);
        });

        const { names, single, layers } = this.pictures;

        this.textures = {};
        names.forEach((name, index) => {
            this.textures[name] = this.texture(single[index], name === 'spiral');
        });
        this.textures.surface = this.textureArray(layers[0]);
        this.textures.data = this.textureArray(layers[1]);

        this.corners = this.buffer(CORNERS);
        this.stars = this.buffer(GalaxyView.starData());
        this.dust = this.buffer(GalaxyView.dustData());
        this.lines = this.buffer();
        this.circles = this.buffer();
        this.range = undefined;
        this.overlayVersion = undefined;
        this.areas = undefined;
        this.areaVersion = undefined;
        this.rocks = this.buffer(Float32Array.from({ length: ROCK_COUNT * 4 }, (value, index) => (
            index % 4 ? Math.random() : Math.random() * Math.PI * 2
        )));
        this.suns = this.buffer();
        this.planets = this.buffer();
        this.streaks = this.buffer();
        this.uploaded = undefined;

        gl.disable(gl.DEPTH_TEST);
        gl.enable(gl.BLEND);
        gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA);
        this.isReady = true;
    }

    static starData() {
        const colors = [[1, 1, 1], [0.7, 0.85, 1], [1, 0.88, 0.7], [0.6, 0.75, 1], [1, 0.75, 0.6]];
        const data = [];

        for (let i = 0; i < STAR_COUNT; i += 1) {
            const depth = Math.random();
            const isBright = i % 70 === 0;
            const light = isBright ? 0.75 : 0.4 + 0.75 * Math.random() ** 2;
            const color = colors[Math.floor(Math.random() * colors.length)];

            data.push(
                Math.random(), Math.random(), 0.08 + depth * 0.5,
                isBright ? 6 + Math.random() * 7 : 1.1 + depth * 2,
                ...color.map(value => value * light)
            );
        }

        return new Float32Array(data);
    }

    static dustData() {
        const colors = [[0.6, 0.8, 1], [1, 0.85, 0.7], [0.85, 0.7, 1]];
        const data = [];

        for (let i = 0; i < DUST_COUNT; i += 1) {
            data.push(
                Math.random(), Math.random(), Math.random(), Math.random(),
                ...colors[i % colors.length]
            );
        }

        return new Float32Array(data);
    }

    compile(vertex, fragment) {
        const { gl } = this;
        const program = gl.createProgram();

        [[gl.VERTEX_SHADER, vertex], [gl.FRAGMENT_SHADER, fragment]].forEach(([type, source]) => {
            const shader = gl.createShader(type);

            gl.shaderSource(shader, source);
            gl.compileShader(shader);
            gl.attachShader(program, shader);

            if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS) && !gl.isContextLost()) {
                throw new Error(gl.getShaderInfoLog(shader));
            }
        });

        gl.linkProgram(program);

        if (!gl.getProgramParameter(program, gl.LINK_STATUS) && !gl.isContextLost()) {
            throw new Error(gl.getProgramInfoLog(program));
        }

        const uniforms = {};
        const attributes = {};

        for (let i = gl.getProgramParameter(program, gl.ACTIVE_UNIFORMS) - 1; i >= 0; i -= 1) {
            const { name } = gl.getActiveUniform(program, i);

            uniforms[name] = gl.getUniformLocation(program, name);
        }

        for (let i = gl.getProgramParameter(program, gl.ACTIVE_ATTRIBUTES) - 1; i >= 0; i -= 1) {
            const { name } = gl.getActiveAttrib(program, i);

            attributes[name] = gl.getAttribLocation(program, name);
        }

        return { program, uniforms, attributes };
    }

    buffer(data) {
        const { gl } = this;
        const buffer = gl.createBuffer();

        if (data) {
            gl.bindBuffer(gl.ARRAY_BUFFER, buffer);
            gl.bufferData(gl.ARRAY_BUFFER, data, gl.STATIC_DRAW);
        }

        return buffer;
    }

    texture(picture, isSingle) {
        const { gl } = this;
        const texture = gl.createTexture();
        const wrap = isSingle ? gl.CLAMP_TO_EDGE : gl.REPEAT;

        gl.bindTexture(gl.TEXTURE_2D, texture);
        gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGB8, gl.RGB, gl.UNSIGNED_BYTE, picture);
        this.filter(gl.TEXTURE_2D, wrap, wrap);

        return texture;
    }

    textureArray(pictures) {
        const { gl } = this;
        const texture = gl.createTexture();
        const levels = Math.log2(LAYER_WIDTH) + 1;

        gl.bindTexture(gl.TEXTURE_2D_ARRAY, texture);
        gl.texStorage3D(
            gl.TEXTURE_2D_ARRAY, levels, gl.RGB8, LAYER_WIDTH, LAYER_HEIGHT, pictures.length
        );
        pictures.forEach((picture, layer) => gl.texSubImage3D(
            gl.TEXTURE_2D_ARRAY, 0, 0, 0, layer, LAYER_WIDTH, LAYER_HEIGHT, 1,
            gl.RGB, gl.UNSIGNED_BYTE, picture
        ));
        this.filter(gl.TEXTURE_2D_ARRAY, gl.REPEAT, gl.CLAMP_TO_EDGE);

        return texture;
    }

    filter(target, wrapX, wrapY) {
        const { gl } = this;

        gl.generateMipmap(target);
        gl.texParameteri(target, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR);
        gl.texParameteri(target, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
        gl.texParameteri(target, gl.TEXTURE_WRAP_S, wrapX);
        gl.texParameteri(target, gl.TEXTURE_WRAP_T, wrapY);
    }

    /**
     * Where the first pixel of the galaxy is on the screen.
     */
    position(center, zoom) {
        const half = this.map.getSize().divideBy(2);
        const point = this.map.project(center, zoom);

        return { x: half.x - point.x, y: half.y - point.y, scale: 2 ** (zoom - this.maxZoom) };
    }

    current() {
        const { map } = this;
        // The public methods round, and then the planets would shake.
        /* eslint-disable no-underscore-dangle */
        const pane = map._getMapPanePos();
        /* eslint-enable no-underscore-dangle */
        const origin = map.getPixelOrigin();

        return {
            x: pane.x - origin.x, y: pane.y - origin.y, scale: 2 ** (map.getZoom() - this.maxZoom)
        };
    }

    startZoom({ center, zoom, noUpdate }) {
        this.zoom = {
            from: this.current(),
            to: this.position(center, zoom),
            at: performance.now(),
            noUpdate
        };
    }

    /**
     * The map moves its layers with a style, so we have to do the same.
     */
    camera(now) {
        if (this.zoom && now - this.zoom.at < ZOOM_TIME) {
            const { from, to, at } = this.zoom;
            const share = ease((now - at) / ZOOM_TIME);
            const mix = key => from[key] + (to[key] - from[key]) * share;

            return { x: mix('x'), y: mix('y'), scale: mix('scale') };
        }

        if (this.zoom && now - this.zoom.at < ZOOM_TIME + 60) {
            return this.zoom.to;
        }

        this.zoom = undefined;

        return this.current();
    }

    resize(width, height) {
        const base = Math.min(MAX_RATIO, window.devicePixelRatio || 1);
        const ratio = Math.max(0.75, base * QUALITIES[this.quality]);
        const x = Math.round(width * ratio);
        const y = Math.round(height * ratio);

        if (this.canvas.width !== x || this.canvas.height !== y) {
            this.canvas.width = x;
            this.canvas.height = y;
        }

        this.ratio = ratio;
    }

    tick(now) {
        this.frame = requestAnimationFrame(next => this.tick(next));

        this.tickedAt = now;

        const passed = now - this.last;
        const isIdle = now - this.touchedAt > IDLE_TIME;
        const { level } = this.effects;

        // Nobody touches the map, so the battery is more important.
        if (document.hidden || !this.isReady || (passed < 30 && (isIdle || level === 'low'))) {
            return;
        }

        this.last = now;

        const seconds = Math.min(0.1, passed / 1000);

        if (level !== 'off') {
            this.time += seconds;
        }

        if (!isIdle && level === 'high') {
            this.measure(passed / 1000);
        }

        this.draw(now, level === 'off' ? 0 : seconds);
    }

    measure(seconds) {
        // A pause says nothing about the device.
        if (seconds > 0.25) {
            return;
        }

        this.frames.push(seconds);

        if (this.frames.length < 45) {
            return;
        }

        const middle = this.frames.sort((a, b) => a - b)[22];

        this.frames = [];

        if (middle > SLOW && this.quality < QUALITIES.length - 1) {
            this.quality += 1;
        }
    }

    use(name) {
        const { gl, view } = this;
        const program = this.programs[name];
        const { uniforms } = program;

        gl.useProgram(program.program);
        gl.uniform2f(uniforms.u_center, ...view.center);
        gl.uniform2f(uniforms.u_view, view.width, view.height);
        gl.uniform1f(uniforms.u_scale, view.scale);
        gl.uniform1f(uniforms.u_ratio, this.ratio);
        gl.uniform1f(uniforms.u_time, this.time);
        gl.uniform2f(uniforms.u_offset, ...this.offset);

        return program;
    }

    bind({ uniforms }, name, texture, unit, isArray = false) {
        const { gl } = this;

        gl.activeTexture(gl.TEXTURE0 + unit);
        gl.bindTexture(isArray ? gl.TEXTURE_2D_ARRAY : gl.TEXTURE_2D, texture);
        gl.uniform1i(uniforms[name], unit);
    }

    /**
     * Connect the numbers of a buffer with the program.
     */
    attributes({ attributes }, buffer, parts, divisor = 0) {
        const { gl } = this;
        const stride = parts.reduce((sum, [, count]) => sum + count, 0) * 4;
        let start = 0;

        gl.bindBuffer(gl.ARRAY_BUFFER, buffer);

        parts.forEach(([name, count]) => {
            const place = attributes[name];

            if (place !== undefined) {
                gl.enableVertexAttribArray(place);
                gl.vertexAttribPointer(place, count, gl.FLOAT, false, stride, start);
                gl.vertexAttribDivisor(place, divisor);
                this.places.push(place);
            }

            start += count * 4;
        });
    }

    paint(mode, count, instances) {
        const { gl } = this;

        if (instances === undefined) {
            gl.drawArrays(mode, 0, count);
        } else if (instances > 0) {
            gl.drawArraysInstanced(mode, 0, count, instances);
        }

        this.places.forEach(place => {
            gl.disableVertexAttribArray(place);
            gl.vertexAttribDivisor(place, 0);
        });
        this.places = [];
    }

    draw(now, seconds) {
        const { gl } = this;
        const { x: width, y: height } = this.map.getSize();

        if (!width || !height) {
            return;
        }

        this.resize(width, height);
        this.places = [];

        const { x, y, scale } = this.camera(now);
        const center = [(width / 2 - x) / scale, (height / 2 - y) / scale];

        // The same place always has the same sky.
        this.offset = this.offset || center.slice();

        if (this.view) {
            // The sky far away follows slowly, but not during the zoom.
            [0, 1].forEach(index => {
                const way = (center[index] - this.view.center[index]) * scale;

                const isSame = scale === this.view.scale;
                const isMove = isSame && Math.abs(way) < 400;

                this.offset[index] += isSame ? way : 0;

                if (seconds > 0) {
                    const share = Math.min(1, seconds / SPEED_FADE);

                    this.speed[index] += ((isMove ? way / seconds : 0) - this.speed[index]) * share;
                }
            });
        }

        this.view = {
            center, scale, width, height
        };

        gl.viewport(0, 0, this.canvas.width, this.canvas.height);
        this.uploadOverlay();
        this.drawSky();

        const margin = 450;
        const halfX = width / 2 / scale + margin;
        const halfY = height / 2 / scale + margin;
        const visible = this.objects.visible(
            center[0] - halfX, center[1] - halfY, center[0] + halfX, center[1] + halfY
        );

        if (this.uploaded !== visible.key) {
            this.uploaded = visible.key;
            gl.bindBuffer(gl.ARRAY_BUFFER, this.suns);
            gl.bufferData(gl.ARRAY_BUFFER, visible.suns, gl.DYNAMIC_DRAW);
            gl.bindBuffer(gl.ARRAY_BUFFER, this.planets);
            gl.bufferData(gl.ARRAY_BUFFER, visible.planetData, gl.DYNAMIC_DRAW);
        }

        const planetCount = visible.planets.length;

        if (scale >= FAR) {
            this.drawGlow(visible.sunCount);
        }

        this.drawOverlay();
        this.drawDust();

        // The planets are nearer than the comets.
        this.drawStreaks(seconds, visible.planets);

        if (scale < FAR) {
            if (scale > PLANET_DOTS) {
                const alpha = Math.min(1, (scale - PLANET_DOTS) * 22);

                this.drawDots(this.planets, planetCount, 1.6, alpha);
            }

            const isTiny = scale < 0.012;

            this.drawDots(this.suns, visible.sunCount, isTiny ? 3.05 : 5, isTiny ? 0.4 : 1);
        } else {
            this.drawSuns(visible.sunCount);
            this.drawPlanets(planetCount);
        }
    }

    drawSky() {
        const { gl } = this;
        const program = this.use('sky');
        const zoom = Math.log2(this.view.scale) + this.maxZoom;
        const isFar = Math.max(0, Math.min(1, (5.6 - zoom) / 2.2));

        gl.uniform3f(program.uniforms.u_galaxy, this.size / 2, this.size / 2, isFar);
        this.bind(program, 'u_nebula', this.textures.nebula, 0);
        this.bind(program, 'u_spiral', this.textures.spiral, 1);
        this.bind(program, 'u_plasma', this.textures.plasma, 2);
        this.attributes(program, this.corners, [['a_corner', 2]]);
        this.paint(gl.TRIANGLE_STRIP, 4);
        this.drawAreas();

        if (isFar < 1) {
            const islands = this.use('islands');

            gl.uniform1f(islands.uniforms.u_alpha, 1 - isFar);
            this.bind(islands, 'u_spiral', this.textures.spiral, 0);
            this.attributes(islands, this.corners, [['a_corner', 2]]);
            this.attributes(islands, this.dust, [['a_star', 4], ['a_tint', 3]], 1);
            this.paint(gl.TRIANGLE_STRIP, 4, ISLAND_COUNT);
        }

        this.attributes(this.use('stars'), this.stars, [['a_star', 4], ['a_tint', 3]]);
        this.paint(gl.POINTS, STAR_COUNT);
    }

    uploadOverlay() {
        const { gl, overlay } = this;

        if (this.overlayVersion !== overlay.version) {
            this.overlayVersion = overlay.version;
            gl.bindBuffer(gl.ARRAY_BUFFER, this.lines);
            gl.bufferData(gl.ARRAY_BUFFER, overlay.lines || new Float32Array(0), gl.DYNAMIC_DRAW);
            gl.bindBuffer(gl.ARRAY_BUFFER, this.circles);
            gl.bufferData(gl.ARRAY_BUFFER, overlay.circles, gl.DYNAMIC_DRAW);
        }

        if (this.areaVersion !== overlay.areaVersion) {
            this.areaVersion = overlay.areaVersion;
            this.uploadAreas();
        }

        this.hasRange = overlay.circleCount > 0;

        if (this.hasRange) {
            this.drawRange(overlay.circleCount);
        }
    }

    uploadAreas() {
        const { gl } = this;
        const { areas } = this.overlay;

        if (this.areas) {
            gl.deleteTexture(this.areas);
            this.areas = undefined;
        }

        if (!areas) {
            return;
        }

        this.areas = gl.createTexture();
        gl.activeTexture(gl.TEXTURE0);
        gl.bindTexture(gl.TEXTURE_2D, this.areas);
        gl.texImage2D(
            gl.TEXTURE_2D, 0, gl.RGBA8, areas.width, areas.height, 0,
            gl.RGBA, gl.UNSIGNED_BYTE, areas.pixels
        );
        [gl.TEXTURE_MIN_FILTER, gl.TEXTURE_MAG_FILTER].forEach(
            name => gl.texParameteri(gl.TEXTURE_2D, name, gl.LINEAR)
        );
        [gl.TEXTURE_WRAP_S, gl.TEXTURE_WRAP_T].forEach(
            name => gl.texParameteri(gl.TEXTURE_2D, name, gl.CLAMP_TO_EDGE)
        );
    }

    /**
     * The alliances live in clouds of their own color.
     */
    drawAreas() {
        const { gl } = this;

        if (!this.areas) {
            return;
        }

        const program = this.use('areas');
        const { width, height, place } = this.overlay.areas;

        gl.uniform4f(program.uniforms.u_area, ...place);
        gl.uniform2f(program.uniforms.u_cells, width, height);
        this.bind(program, 'u_areas', this.areas, 0);
        this.bind(program, 'u_nebula', this.textures.nebula, 1);
        this.bind(program, 'u_plasma', this.textures.plasma, 2);
        this.attributes(program, this.corners, [['a_corner', 2]]);
        this.paint(gl.TRIANGLE_STRIP, 4);
    }

    /**
     * Join all sensors in a small picture, so only their common border is left.
     */
    drawRange(count) {
        const { gl, canvas } = this;
        const width = Math.ceil(canvas.width * RANGE_RATIO);
        const height = Math.ceil(canvas.height * RANGE_RATIO);

        if (!this.range || this.range.width !== width || this.range.height !== height) {
            this.createRange(width, height);
        }

        gl.bindFramebuffer(gl.FRAMEBUFFER, this.range.frame);
        gl.viewport(0, 0, width, height);
        gl.clearColor(0, 0, 0, 0);
        gl.clear(gl.COLOR_BUFFER_BIT);
        gl.blendEquation(gl.MAX);

        const program = this.use('range');

        this.attributes(program, this.corners, [['a_corner', 2]]);
        this.attributes(program, this.circles, [['a_circle', 3]], 1);
        this.paint(gl.TRIANGLE_STRIP, 4, count);

        gl.blendEquation(gl.FUNC_ADD);
        gl.bindFramebuffer(gl.FRAMEBUFFER, null);
        gl.viewport(0, 0, canvas.width, canvas.height);
    }

    createRange(width, height) {
        const { gl } = this;

        if (this.range) {
            gl.deleteTexture(this.range.texture);
            gl.deleteFramebuffer(this.range.frame);
        }

        const texture = gl.createTexture();
        const frame = gl.createFramebuffer();

        gl.activeTexture(gl.TEXTURE0);
        gl.bindTexture(gl.TEXTURE_2D, texture);
        gl.texStorage2D(gl.TEXTURE_2D, 1, gl.RGBA8, width, height);
        [gl.TEXTURE_MIN_FILTER, gl.TEXTURE_MAG_FILTER].forEach(
            name => gl.texParameteri(gl.TEXTURE_2D, name, gl.LINEAR)
        );
        [gl.TEXTURE_WRAP_S, gl.TEXTURE_WRAP_T].forEach(
            name => gl.texParameteri(gl.TEXTURE_2D, name, gl.CLAMP_TO_EDGE)
        );
        gl.bindFramebuffer(gl.FRAMEBUFFER, frame);
        gl.framebufferTexture2D(
            gl.FRAMEBUFFER, gl.COLOR_ATTACHMENT0, gl.TEXTURE_2D, texture, 0
        );

        this.range = {
            texture, frame, width, height
        };
    }

    drawOverlay() {
        const { gl, overlay } = this;

        if (this.hasRange) {
            const program = this.use('sensor');

            this.bind(program, 'u_range', this.range.texture, 0);
            this.attributes(program, this.corners, [['a_corner', 2]]);
            this.paint(gl.TRIANGLE_STRIP, 4);
        }

        if (overlay.lineCount) {
            const program = this.use('lines');

            // The joints of the lines must not be brighter.
            gl.blendEquation(gl.MAX);
            this.attributes(program, this.corners, [['a_corner', 2]]);
            this.attributes(program, this.lines, [
                ['a_ends', 4], ['a_ink', 3], ['a_length', 1]
            ], 1);
            this.paint(gl.TRIANGLE_STRIP, 4, overlay.lineCount);
            gl.blendEquation(gl.FUNC_ADD);
        }
    }

    drawGlow(count) {
        const { gl } = this;
        const program = this.use('glow');

        this.bind(program, 'u_plasma', this.textures.plasma, 0);
        this.attributes(program, this.corners, [['a_corner', 2]]);
        this.attributes(program, this.suns, [['a_place', 4], ['a_look', 4]], 1);
        this.paint(gl.TRIANGLE_STRIP, 4, count);
    }

    drawDust() {
        const { gl } = this;

        if (this.effects.level !== 'high') {
            return;
        }

        const program = this.use('dust');

        gl.uniform2f(program.uniforms.u_speed, ...this.speed);
        this.attributes(program, this.corners, [['a_corner', 2]]);
        this.attributes(program, this.dust, [['a_star', 4], ['a_tint', 3]], 1);
        this.paint(gl.TRIANGLE_STRIP, 4, DUST_COUNT);
    }

    drawDots(buffer, count, size, alpha) {
        const { gl } = this;
        const program = this.use('dots');

        gl.uniform1f(program.uniforms.u_size, size);
        gl.uniform1f(program.uniforms.u_alpha, alpha);
        this.attributes(program, buffer, [['a_place', 4], ['a_look', 4]]);
        this.paint(gl.POINTS, count);
    }

    drawSuns(count) {
        const { gl } = this;
        const program = this.use('suns');

        this.bind(program, 'u_plasma', this.textures.plasma, 0);
        this.attributes(program, this.corners, [['a_corner', 2]]);
        this.attributes(program, this.suns, [['a_place', 4], ['a_look', 4]], 1);
        this.paint(gl.TRIANGLE_STRIP, 4, count);

        if (this.view.scale >= 0.4) {
            const rocks = this.use('rocks');

            this.attributes(rocks, this.rocks, [['a_rock', 4]]);
            this.attributes(rocks, this.suns, [['a_place', 4], ['a_look', 4]], 1);
            this.paint(gl.POINTS, ROCK_COUNT, count);
        }
    }

    drawPlanets(count) {
        const { gl } = this;
        const program = this.use('planets');

        this.bind(program, 'u_surface', this.textures.surface, 0, true);
        this.bind(program, 'u_data', this.textures.data, 1, true);
        this.bind(program, 'u_extra', this.textures.extra, 2);
        this.attributes(program, this.corners, [['a_corner', 2]]);
        this.attributes(program, this.planets, [['a_place', 4], ['a_look', 4]], 1);
        this.paint(gl.TRIANGLE_STRIP, 4, count);
    }

    drawStreaks(seconds, planets) {
        const { gl } = this;

        if (this.effects.level !== 'high') {
            return;
        }

        const lines = this.traffic.lines(this.time, seconds, this.view, planets)
            .slice(0, MAX_STREAKS);

        if (!lines.length) {
            return;
        }

        gl.bindBuffer(gl.ARRAY_BUFFER, this.streaks);
        gl.bufferData(gl.ARRAY_BUFFER, new Float32Array(lines.flat()), gl.DYNAMIC_DRAW);

        const program = this.use('streaks');

        this.attributes(program, this.corners, [['a_corner', 2]]);
        this.attributes(program, this.streaks, [['a_line', 4], ['a_paint', 4]], 1);
        this.paint(gl.TRIANGLE_STRIP, 4, lines.length);
    }

    destroy() {
        this.isDestroyed = true;
        this.isReady = false;
        cancelAnimationFrame(this.frame);
        this.map.off('zoomanim', this.zoomStarted);
        this.map.off('move zoom', this.touched);

        if (this.canvas.parentNode) {
            this.canvas.parentNode.classList.remove('has-galaxy');
            this.canvas.remove();
        }

        // The device only has a few of them.
        const lose = this.gl && this.gl.getExtension('WEBGL_lose_context');

        if (lose) {
            lose.loseContext();
        }
    }
}
