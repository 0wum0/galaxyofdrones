/**
 * The programs for the graphics card. All positions are measured in the pixels
 * of the largest zoom level of the map, y goes down like on the screen.
 */
const HEAD = `#version 300 es
precision highp float;
precision highp sampler2DArray;
uniform vec2 u_center;
uniform vec2 u_view;
uniform float u_scale;
uniform float u_ratio;
uniform float u_time;
#define PI 3.14159265
`;

const PLACE = `
vec4 place(vec2 pixel) {
    return vec4(pixel / u_view * vec2(2., -2.), 0., 1.);
}
vec2 screen(vec2 world) {
    return (world - u_center) * u_scale;
}
`;

const SKY_VERTEX = `${HEAD}
in vec2 a_corner;
out vec2 v_pixel;
void main() {
    v_pixel = a_corner * u_view * .5;
    gl_Position = vec4(a_corner.x, -a_corner.y, 0., 1.);
}`;

/**
 * Clouds of gas in three depths. Their colors change on the way through the
 * galaxy, so every region looks different. From far away it is the spiral.
 */
const SKY = `${HEAD}
uniform sampler2D u_nebula;
uniform sampler2D u_spiral;
uniform sampler2D u_plasma;
uniform vec2 u_offset;
uniform vec3 u_galaxy;
in vec2 v_pixel;
out vec4 color;
const vec3 GAS[6] = vec3[6](vec3(.1, .42, 1.), vec3(.78, .16, .95), vec3(.05, .8, .85),
    vec3(1., .3, .42), vec3(.32, .25, 1.), vec3(1., .58, .2));
vec3 gas(float t) {
    t = mod(t, 6.);
    int i = int(t);
    return mix(GAS[i], GAS[(i + 1) % 6], smoothstep(.15, .85, fract(t)));
}
float cloud(vec2 p) {
    return dot(texture(u_nebula, p).rgb, vec3(.45, .55, .5));
}
void main() {
    vec2 flow = vec2(sin(u_time * .021), cos(u_time * .017)) * 14.;
    vec2 deep = v_pixel + u_offset * .1 + flow;
    vec2 near = v_pixel + u_offset * .3 - flow * 1.6;
    vec2 wind = texture(u_plasma, deep / 2100.).gb - .5;
    float back = cloud(deep / 1250. + wind * .1);
    float front = cloud(near.yx * vec2(-1., 1.) / 1500. + wind * .16 + .37);
    float fine = texture(u_plasma, near / 520. + wind * .3).r;
    float dust = texture(u_plasma, near / 1350. + wind * .22 + .5).g;
    // The place decides about the colors.
    vec2 zone = (u_offset * .3 + v_pixel) / 1500.;
    float tone = zone.x * .9 + zone.y * .55 + sin(zone.y * 1.3) + sin(zone.x * 1.7 + 1.) * .8 + 60.;
    vec3 low = gas(tone + wind.x * 1.4);
    vec3 high = gas(tone + 1.35 + wind.y * 1.6 + front * 1.2);
    float breath = .92 + .08 * sin(u_time * .12 + v_pixel.x * .004);
    float mist = texture(u_plasma, deep / 1900. + wind * .2 + .3).b;
    float body = smoothstep(.12, .62, back + mist * .36);
    float veil = smoothstep(.12, .7, front + fine * mist * .5) * breath;
    float thread = pow(fine, 2.4) * veil;
    vec3 sky = vec3(.008, .011, .03) + low * low * .06;
    sky += low * body * (.3 + .6 * back);
    sky += high * veil * (.24 + .5 * front) + mix(high, vec3(1.), .45) * thread * .6;
    // The dark dust lies in front of the light.
    sky *= 1. - .72 * smoothstep(.55, .9, dust) * (1. - thread);
    // The heart of a cloud glows.
    sky += mix(high, vec3(1., .85, .75), .4) * pow(front * body, 2.) * .95;
    sky = mix(vec3(dot(sky, vec3(.3, .5, .2))), sky, 1.2);
    sky = max(sky, 0.) / (1. + max(sky.r, max(sky.g, sky.b)) * .55);
    if (u_galaxy.z > .001) {
        vec2 q = v_pixel / u_scale + u_center - u_galaxy.xy;
        float turn = u_time * .003;
        q = mat2(cos(turn), -sin(turn), sin(turn), cos(turn)) * q / (u_galaxy.x * 3.1);
        if (max(abs(q.x), abs(q.y)) < .5) {
            vec3 arms = texture(u_spiral, q + .5).rgb;
            arms = arms / (1. + arms * .75);
            // Old and warm in the middle, young and blue outside.
            vec3 tint = mix(vec3(1.2, .92, .66), vec3(.3, .55, 1.3), smoothstep(.01, .15, length(q)));
            arms = mix(vec3(dot(arms, vec3(.4, .4, .2))), arms, .35);
            arms *= arms * tint * 1.7;
            sky = mix(sky, sky * .14 + arms, u_galaxy.z);
        } else {
            sky *= 1. - .86 * u_galaxy.z;
        }
    }
    float edge = length(v_pixel / u_view);
    color = vec4(sky * (1. - edge * .4), 1.);
}`;

/**
 * The areas of the alliances are clouds like in the sky, but they belong to the
 * map: they move and grow together with the planets.
 */
const AREA_VERTEX = `${HEAD}${PLACE}
uniform vec4 u_area;
in vec2 a_corner;
out vec2 v_world;
void main() {
    v_world = u_area.xy + (a_corner * .5 + .5) * u_area.zw;
    gl_Position = place(screen(v_world));
}`;

const AREA = `${HEAD}
uniform sampler2D u_areas;
uniform sampler2D u_nebula;
uniform sampler2D u_plasma;
uniform vec4 u_area;
uniform vec2 u_cells;
in vec2 v_world;
out vec4 color;
// Four soft steps, so the cells are never visible.
vec4 area(vec2 world) {
    vec2 p = (world - u_area.xy) / u_area.zw * u_cells - .5;
    vec2 f = fract(p);
    p -= f;
    vec2 f2 = f * f;
    vec2 f3 = f2 * f;
    vec2 a = (1. - 3. * f + 3. * f2 - f3) / 6.;
    vec2 b = (4. - 6. * f2 + 3. * f3) / 6.;
    vec2 d = f3 / 6.;
    vec2 c = 1. - a - b - d;
    vec2 low = (p - .5 + b / (a + b)) / u_cells;
    vec2 high = (p + 1.5 + d / (c + d)) / u_cells;
    vec2 side = c + d;
    return mix(mix(textureLod(u_areas, low, 0.), textureLod(u_areas, vec2(high.x, low.y), 0.), side.x),
        mix(textureLod(u_areas, vec2(low.x, high.y), 0.), textureLod(u_areas, high, 0.), side.x), side.y);
}
float cloud(vec2 p, float period) {
    float lod = max(0., log2(1024. / (period * u_scale * u_ratio)));
    return dot(textureLod(u_nebula, p / period, lod).rgb, vec3(.45, .55, .5));
}
vec3 gas(vec2 p, float period) {
    float lod = max(0., log2(float(textureSize(u_plasma, 0).x) / (period * u_scale * u_ratio)));
    return textureLod(u_plasma, p / period, lod).rgb;
}
void main() {
    vec2 flow = vec2(sin(u_time * .021), cos(u_time * .017)) * 14.;
    vec3 wind = gas(v_world + flow, 2300.);
    // The wind tears the edge into threads.
    vec4 at = area(v_world + (wind.gb - .5) * 420.);
    if (at.a < .02) {
        discard;
    }
    vec3 ink = at.rgb / at.a;
    ink = ink / max(.2, max(ink.r, max(ink.g, ink.b)));
    vec3 fine3 = gas(v_world - flow * 1.6 + wind.gb * 300., 1050.);
    float thin = gas(v_world + flow * 2. + wind.br * 120., 330.).r;
    float back = cloud(v_world + wind.gb * 190. + flow, 1700.);
    float front = cloud(v_world.yx * vec2(-1., 1.) + wind.br * 240. - flow, 1150.);
    float fine = mix(fine3.r, thin, .22);
    float strength = at.a + (fine - .45) * .15 + (back - .3) * .14;
    float inside = smoothstep(.04, .5, strength) * smoothstep(.02, .14, at.a);
    float edge = strength - .3;
    float rim = exp(-edge * edge * 75.) * smoothstep(.02, .14, at.a);
    float body = smoothstep(.1, .62, back + wind.r * .36);
    float veil = smoothstep(.1, .68, front + fine * .3) * (.92 + .08 * sin(u_time * .12 + v_world.x * .004));
    float thread = pow(fine, 2.4) * veil;
    // The same color in many tones: deep in the back, bright in the front.
    vec3 low = mix(ink * ink, ink.brg * .55, .2) * .95 + .015;
    vec3 high = mix(ink, ink.gbr, .16) + .06;
    vec3 light = low * (.16 + body * (.4 + .8 * back));
    light += high * veil * (.2 + .55 * front) + mix(high, vec3(1.), .4) * thread * .55;
    light *= 1. - .45 * smoothstep(.55, .9, fine3.g) * (1. - thread);
    light += mix(high, vec3(1.), .35) * pow(front * body, 2.) * .8;
    light = light * inside + mix(ink, vec3(1.), .25) * rim * (.16 + .66 * fine * (.4 + front));
    light = light / (1. + max(light.r, max(light.g, light.b)) * .5);
    float vignette = 1. - length(gl_FragCoord.xy / (u_view * u_ratio) - .5) * .4;
    color = vec4(light * vignette, inside * .84);
}`;

/** Other galaxies, very far away. */
const ISLAND_VERTEX = `${HEAD}${PLACE}
uniform vec2 u_offset;
in vec2 a_corner;
in vec4 a_star;
in vec3 a_tint;
out vec2 v_p;
flat out vec3 v_color;
void main() {
    vec2 area = max(u_view * 2.2, vec2(1500.));
    vec2 pixel = mod(a_star.xy * area - u_offset * .06, area) - area * .5;
    float size = 26. + a_star.z * a_star.z * 90.;
    float angle = a_star.w * 6.28;
    v_p = a_corner;
    v_color = a_tint;
    vec2 p = a_corner * vec2(1., .3 + .5 * fract(a_star.w * 7.)) * size;
    p = mat2(cos(angle), sin(angle), -sin(angle), cos(angle)) * p;
    gl_Position = place(pixel + p);
}`;

const ISLAND = `${HEAD}
uniform sampler2D u_spiral;
uniform float u_alpha;
in vec2 v_p;
flat in vec3 v_color;
out vec4 color;
void main() {
    float r = length(v_p);
    vec3 arms = texture(u_spiral, v_p * .3 + .5).rgb;
    vec3 light = arms * arms * mix(vec3(1., .9, .75), v_color, smoothstep(.1, .7, r)) * 1.1;
    light += v_color * exp(-r * 5.) * .35;
    color = vec4(light * smoothstep(1., .55, r) * u_alpha, 0.);
}`;

/** The light of a sun in the dust around it and in the lens. */
const GLOW_VERTEX = `${HEAD}${PLACE}
in vec2 a_corner;
in vec4 a_place;
in vec4 a_look;
out vec2 v_p;
flat out vec3 v_color;
flat out float v_seed;
const vec3 SUNS[5] = vec3[5](vec3(1., .42, .1), vec3(1., .62, .2), vec3(1., .22, .08),
    vec3(.25, .5, 1.), vec3(1., .8, .6));
void main() {
    v_p = a_corner * 9.;
    v_color = SUNS[int(a_place.w + .5)];
    v_seed = a_look.x;
    gl_Position = place(screen(a_place.xy) + v_p * a_place.z * u_scale);
}`;

const GLOW = `${HEAD}
uniform sampler2D u_plasma;
in vec2 v_p;
flat in vec3 v_color;
flat in float v_seed;
out vec4 color;
void main() {
    float r = length(v_p);
    float fade = smoothstep(9., 2., r);
    float gas = texture(u_plasma, v_p * .045 + v_seed + u_time * .0011).r;
    float light = exp(-r * .52) * (.18 + 1.05 * gas * gas) * .8;
    float pulse = 1. + .08 * sin(u_time * .8 + v_seed * 40.);
    float streak = exp(-abs(v_p.y) * 11.) * exp(-abs(v_p.x) * .5) * .34;
    color = vec4(v_color * (light + streak * pulse) * fade, 0.);
}`;

/** Fine dust close to the ship. It becomes a line when the map moves. */
const DUST_VERTEX = `${HEAD}${PLACE}
uniform vec2 u_offset;
uniform vec2 u_speed;
in vec2 a_corner;
in vec4 a_star;
in vec3 a_tint;
out vec2 v_p;
flat out vec3 v_color;
void main() {
    vec2 area = max(u_view, vec2(700.)) + 160.;
    float depth = 1.15 + a_star.z * 1.2;
    vec2 pixel = mod(a_star.xy * area - u_offset * depth, area) - area * .5;
    vec2 way = -u_speed * depth * .045;
    float len = length(way);
    way = len > 90. ? way * 90. / len : way;
    len = min(len, 90.);
    vec2 along = len > .01 ? way / len : vec2(1., 0.);
    float width = .8 + a_star.z * 1.1;
    v_p = a_corner;
    v_color = a_tint * (.16 + min(.5, len * .02)) * (.4 + .6 * a_star.w);
    gl_Position = place(pixel + along * a_corner.x * (len * .5 + width)
        + vec2(-along.y, along.x) * a_corner.y * width);
}`;

const DUST = `${HEAD}
in vec2 v_p;
flat in vec3 v_color;
out vec4 color;
void main() {
    vec2 q = 1. - v_p * v_p;
    color = vec4(v_color * q.x * q.y, 0.);
}`;

/** How deep is this pixel inside of the sensors? The strongest one wins. */
const RANGE_VERTEX = `${HEAD}${PLACE}
in vec2 a_corner;
in vec3 a_circle;
out vec2 v_pixel;
flat out float v_radius;
void main() {
    v_radius = a_circle.z * u_scale;
    v_pixel = a_corner * (v_radius + 14.);
    gl_Position = place(screen(a_circle.xy) + v_pixel);
}`;

const RANGE = `${HEAD}
in vec2 v_pixel;
flat in float v_radius;
out vec4 color;
void main() {
    float r = length(v_pixel);
    // The wave starts at the tower and gets lost on the way.
    float share = fract(u_time * .11);
    float behind = share * v_radius - r;
    float wave = behind > 0. ? exp(-behind / (v_radius * .05 + 3.)) : exp(behind * .9);
    wave *= (1. - share) * smoothstep(0., .08, share) * step(r, v_radius);
    color = vec4(clamp((v_radius - r) / 64. + .25, 0., 1.), wave, 0., 1.);
}`;

/** One common border for all sensors. */
const SENSOR = `${HEAD}
uniform sampler2D u_range;
in vec2 v_pixel;
out vec4 color;
void main() {
    vec2 uv = vec2(v_pixel.x, -v_pixel.y) / u_view + .5;
    vec2 range = texture(u_range, uv).rg;
    float inside = (range.r - .25) * 64.;
    float line = exp(-inside * inside * .5) * .75;
    float inner = inside > 0. ? exp(-inside * .13) * .17 : exp(inside * .7) * .17;
    color = vec4(vec3(.3, .72, 1.) * (range.r > .003 ? line + inner : 0.)
        + vec3(.25, .65, 1.) * range.g * .1, 0.);
}`;

/** The ways of the fleets. */
const LINE_VERTEX = `${HEAD}${PLACE}
in vec2 a_corner;
in vec4 a_ends;
in vec3 a_ink;
in float a_length;
out vec2 v_pixel;
flat out float v_end;
flat out vec3 v_ink;
flat out float v_start;
void main() {
    vec2 start = screen(a_ends.xy);
    vec2 end = screen(a_ends.zw);
    vec2 way = end - start;
    float len = max(length(way), .0001);
    vec2 along = way / len;
    float reach = 5.;
    float at = a_corner.x > 0. ? len + reach : -reach;
    v_pixel = vec2(at, a_corner.y * reach);
    v_end = len;
    v_ink = a_ink;
    v_start = a_length * u_scale;
    gl_Position = place(start + along * at + vec2(-along.y, along.x) * v_pixel.y);
}`;

const LINE = `${HEAD}
in vec2 v_pixel;
flat in float v_end;
flat in vec3 v_ink;
flat in float v_start;
out vec4 color;
void main() {
    float x = clamp(v_pixel.x, 0., v_end);
    float r = length(v_pixel - vec2(x, 0.));
    // The dots fly to the destination.
    float at = fract((v_start + x) / 11. - u_time * .8) - .5;
    float light = exp(-(at * at * 60. + r * r * .75)) * .95 + exp(-r * r * .6) * .16;
    color = vec4(v_ink * light, 0.);
}`;

const STAR_VERTEX = `${HEAD}${PLACE}
uniform vec2 u_offset;
in vec4 a_star;
in vec3 a_tint;
out vec3 v_color;
out float v_size;
void main() {
    vec2 area = max(u_view, vec2(700.));
    vec2 pixel = mod(a_star.xy * area - u_offset * a_star.z, area) - area * .5;
    float twinkle = .72 + .28 * sin(u_time * (1. + a_tint.x * 2.3) + a_star.x * 90.);
    v_size = a_star.w;
    v_color = a_tint * twinkle;
    gl_PointSize = max(1.5, a_star.w * u_ratio * (a_star.w > 5. ? 2.4 : 1.));
    gl_Position = place(pixel);
}`;

const STAR = `${HEAD}
in vec3 v_color;
in float v_size;
out vec4 color;
void main() {
    vec2 p = gl_PointCoord * 2. - 1.;
    float r = length(p);
    float light = pow(max(0., 1. - r), 2.2);
    if (v_size > 5.) {
        // The near ones have rays like in a telescope.
        light = exp(-r * 9.) * 1.6 + max(0., 1. - r) * (
            exp(-abs(p.x) * 34.) + exp(-abs(p.y) * 34.)) * .5;
    }
    color = vec4(v_color * light, 0.);
}`;

/** Suns and planets from far away. */
const DOT_VERTEX = `${HEAD}${PLACE}
uniform float u_size;
uniform float u_alpha;
in vec4 a_place;
in vec4 a_look;
out vec4 v_color;
const vec3 PLANETS[8] = vec3[8](vec3(1.), vec3(.55, .8, .25), vec3(.3, .6, 1.), vec3(1., .7, .35),
    vec3(.75), vec3(1., .35, .15), vec3(.2, .9, .9), vec3(.75, .45, 1.));
const vec3 SUNS[5] = vec3[5](vec3(1., .62, .25), vec3(1., .8, .42), vec3(1., .4, .22),
    vec3(.62, .8, 1.), vec3(1., .95, .85));
void main() {
    bool isSun = u_size > 3.;
    int kind = int(a_place.w + .5);
    float seed = a_look.x;
    float twinkle = isSun ? .8 + .2 * sin(u_time * (1. + seed * 2.) + seed * 60.) : .8;
    v_color = vec4((isSun ? SUNS[kind] : PLANETS[kind]) * twinkle * u_alpha, seed);
    gl_PointSize = max(2., (u_size * (.7 + .6 * seed) + a_place.z * u_scale * (isSun ? 3. : 1.)) * u_ratio);
    gl_Position = place(screen(a_place.xy));
}`;

const DOT = `${HEAD}
in vec4 v_color;
out vec4 color;
void main() {
    float r = length(gl_PointCoord * 2. - 1.);
    float light = max(0., 1. - r);
    color = vec4(v_color.rgb * light * light + vec3(1.) * v_color.g * pow(light, 9.), 0.);
}`;

const SUN_VERTEX = `${HEAD}${PLACE}
in vec2 a_corner;
in vec4 a_place;
in vec4 a_look;
out vec2 v_p;
flat out float v_seed;
flat out int v_kind;
flat out float v_pixel;
void main() {
    float radius = a_place.z * u_scale;
    v_p = a_corner * 3.6;
    v_seed = a_look.x;
    v_kind = int(a_place.w + .5);
    v_pixel = 1. / (radius * u_ratio);
    gl_Position = place(screen(a_place.xy) + v_p * radius);
}`;

const SUN = `${HEAD}
uniform sampler2D u_plasma;
in vec2 v_p;
flat in float v_seed;
flat in int v_kind;
flat in float v_pixel;
out vec4 color;
const vec3 DEEP[5] = vec3[5](vec3(.62, .09, .0), vec3(.75, .24, .02), vec3(.4, .02, .0),
    vec3(.05, .16, .75), vec3(.62, .38, .2));
const vec3 WARM[5] = vec3[5](vec3(1., .42, .05), vec3(1., .66, .16), vec3(.95, .2, .05),
    vec3(.3, .58, 1.), vec3(.92, .72, .5));
const vec3 HOT[5] = vec3[5](vec3(1., .9, .58), vec3(1., .97, .8), vec3(1., .66, .36),
    vec3(.9, .97, 1.), vec3(.98, .97, .92));
void main() {
    float r = length(v_p);
    float time = u_time + v_seed * 300.;
    vec3 deep = DEEP[v_kind];
    vec3 warm = WARM[v_kind];
    vec3 hot = HOT[v_kind];
    vec3 light = vec3(0.);
    float alpha = 0.;
    float detail = log2(max(1., v_pixel * 150.));

    if (r < 1. + v_pixel) {
        float z = sqrt(max(0., 1. - r * r));
        // The surface of the ball turns slowly and boils.
        vec2 q = v_p / (.55 + .75 * z) * .42 + vec2(time * .0042, v_seed * 7.);
        vec2 flow = textureLod(u_plasma, q * .55 + time * .0031, detail).gb - .5;
        float cells = textureLod(u_plasma, q * 1.15 + flow * .16 - time * .0023, detail).r;
        float fine = textureLod(u_plasma, q * 2.9 - flow * .1 + time * .005, detail + 1.).r;
        float spots = textureLod(u_plasma, q * .5 - time * .0012, detail).g;
        float heat = cells * .62 + fine * .4 + (spots - .5) * .5;
        heat = smoothstep(.2, 1.08, heat);
        light = mix(deep, warm, smoothstep(0., .55, heat));
        light = mix(light, hot, smoothstep(.5, 1., heat));
        light *= mix(1., .45, smoothstep(.3, .14, spots) * smoothstep(.9, .5, r));
        light *= (.74 + .5 * z) * (v_kind == 4 ? .8 : 1.);
        light += warm * pow(1. - z, 3.) * .95 + hot * pow(heat, 5.) * (v_kind == 4 ? .12 : .5);
        alpha = smoothstep(1. + v_pixel, 1. - v_pixel, r);
        light *= alpha;
    }

    // The corona. A direction is no angle, so it has no seam.
    vec2 way = v_p / max(r, .001);
    float outside = max(0., r - 1.);
    float rays = texture(u_plasma, way * .34 + vec2(v_seed, time * .006)).g;
    float thin = texture(u_plasma, way * .93 + vec2(-time * .009, v_seed + outside * .05)).b;
    float flame = texture(u_plasma, way * .6 + vec2(v_seed * 3., -outside * .55 + time * .02)).r;
    float pulse = 1. + .06 * sin(time * .7) + .04 * sin(time * 1.9);
    float fade = smoothstep(3.6, 1.6, r);
    float corona = exp(-outside * 6.5) * .85 + exp(-outside * 2.3) * (.12 + .5 * rays * rays);
    corona += exp(-outside * 1.5) * smoothstep(.45, .95, rays * .65 + thin * .5) * .3;
    float tongue = smoothstep(.62, 1., flame + rays * .35 - outside * 1.25)
        * smoothstep(.55, .0, outside);
    vec3 glow = (warm * corona + hot * exp(-outside * 13.) * .55 + mix(warm, hot, .35) * tongue * .55)
        * pulse * fade;
    color = vec4(light + glow * (1. - alpha * .75), alpha);
}`;

const PLANET_VERTEX = `${HEAD}${PLACE}
in vec2 a_corner;
in vec4 a_place;
in vec4 a_look;
out vec2 v_p;
flat out vec4 v_look;
flat out int v_kind;
flat out float v_pixel;
flat out float v_ring;
void main() {
    float radius = a_place.z * u_scale;
    v_kind = int(a_place.w + .5);
    v_ring = (v_kind == 3 && a_look.x > .35) || a_look.x > .93 ? 1. : 0.;
    v_look = a_look;
    v_pixel = 1. / (radius * u_ratio);
    v_p = a_corner * (v_ring > .5 ? 2.35 : 1.5);
    gl_Position = place(screen(a_place.xy) + v_p * radius);
}`;

const PLANET = `${HEAD}
uniform sampler2DArray u_surface;
uniform sampler2DArray u_data;
uniform sampler2D u_extra;
in vec2 v_p;
flat in vec4 v_look;
flat in int v_kind;
flat in float v_pixel;
flat in float v_ring;
out vec4 color;
const vec3 AIR[8] = vec3[8](vec3(1.), vec3(.5, .85, .35), vec3(.32, .62, 1.), vec3(1., .72, .38),
    vec3(.45, .48, .55), vec3(1., .3, .08), vec3(.15, .95, .95), vec3(.72, .4, 1.));
const float AIR_POWER[8] = float[8](1., 1., 1.15, .8, .25, .8, 1., 1.);
const vec3 CLOUD[8] = vec3[8](vec3(1.), vec3(1., 1., .94), vec3(1.), vec3(1., .93, .8),
    vec3(1.), vec3(.32, .25, .24), vec3(.75, 1., .97), vec3(1., .88, 1.));
const vec3 GLOW[8] = vec3[8](vec3(0.), vec3(0.), vec3(0.), vec3(0.), vec3(0.),
    vec3(1.5, .5, .1), vec3(.1, 1.1, .9), vec3(1., .5, 1.2));
const float SLOPE = .33;
const vec3 RING_AXIS = vec3(0., .9496, .3134);

float ringAt(float r) {
    float t = (r - 1.32) / .98;
    return t < 0. || t > 1. ? 0. : textureLod(u_extra, vec2(t, .5), clamp(log2(v_pixel * 900.), 0., 6.)).g;
}

void main() {
    float seed = v_look.x;
    float layer = float(v_kind - 1);
    float tilt = (seed * 7.3 - floor(seed * 7.3) - .5) * 1.1;
    mat2 turn = mat2(cos(tilt), -sin(tilt), sin(tilt), cos(tilt));
    vec2 q = turn * vec2(v_p.x, -v_p.y);
    vec3 sun = normalize(vec3(turn * vec2(v_look.y, -v_look.z) * .95, .52));
    float r = length(q);
    vec3 light = vec3(0.);
    float alpha = 0.;
    vec3 air = AIR[v_kind];

    if (r < 1. + v_pixel) {
        float z = sqrt(max(0.0004, 1. - r * r));
        vec3 n = normalize(vec3(q, z));
        float spin = u_time * (.018 + .02 * seed) * (seed > .5 ? 1. : -1.) + seed * 40.;
        vec2 uv = vec2((atan(n.x, n.z) + spin) / (2. * PI), acos(clamp(n.y, -1., 1.)) / PI);
        float lod = max(0., log2(v_pixel * 163. / max(z, .22)));
        vec3 ground = textureLod(u_surface, vec3(uv, layer), lod).rgb;
        vec3 data = textureLod(u_data, vec3(uv, layer), lod).rgb;

        // The mountains.
        float e = max(1.2, exp2(lod)) / 1024.;
        float east = textureLod(u_data, vec3(uv + vec2(e, 0.), layer), lod).r - data.r;
        float south = textureLod(u_data, vec3(uv + vec2(0., e * 2.), layer), lod).r - data.r;
        vec3 t = normalize(vec3(n.z, 0., -n.x));
        vec3 b = cross(t, n);
        float steep = 2.6 / (1. + lod * .8) * (v_kind == 3 ? .3 : 1.)
            * (v_kind < 3 ? 1. - data.b * .95 : 1.);
        vec3 bumped = normalize(n - (t * east + b * south) * steep * 2.2);

        float day = dot(n, sun);
        float lit = max(0., dot(bumped, sun)) * smoothstep(-.12, .2, day);
        float night = 1. - smoothstep(-.18, .16, day);

        if (v_ring > .5) {
            float s = -dot(n, RING_AXIS) / dot(sun, RING_AXIS);
            if (s > 0.) {
                lit *= 1. - .62 * ringAt(length(n + sun * s));
            }
        }

        light = ground * (.035 + 1.55 * lit);

        if (v_kind < 3) {
            // The sun in the ocean.
            float shine = pow(max(0., dot(reflect(-sun, n), vec3(0., 0., 1.))), 26.);
            light += vec3(1., .93, .8) * shine * data.b * .75 * smoothstep(0., .3, day);
        } else {
            float beat = .82 + .18 * sin(u_time * .8 + uv.x * 40. + seed * 20.);
            light += GLOW[v_kind] * data.b * beat * (.3 + .75 * night);
        }

        float drift = u_time * .0016 * (1. + seed);
        float cloud = textureLod(u_data, vec3(uv + vec2(drift, 0.), layer), lod).g;
        float shade = textureLod(u_data, vec3(uv + vec2(drift, 0.)
            + vec2(-dot(t, sun), dot(b, -sun)) * .006, layer), lod + .7).g;
        light *= 1. - .5 * shade * smoothstep(0., .3, day);
        light = mix(light, CLOUD[v_kind] * (.03 + 1.3 * max(0., day * .92 + .08) * smoothstep(-.15, .25, day)),
            cloud * .92);

        // The lights of the people.
        float land = v_kind < 3 ? 1. - data.b : (v_kind == 3 ? .12 : .6);
        light += vec3(1., .72, .32) * textureLod(u_extra, uv, lod).r * v_look.w * night * land
            * (1. - cloud * .7) * 2.4;

        float rim = pow(1. - z, 2.6);
        light += air * AIR_POWER[v_kind] * rim * (smoothstep(-.25, .7, day) * 1.25 + .06);
        light = mix(light, air * light * 1.2 + air * .06 * max(0., day), .16 * AIR_POWER[v_kind]);
        light = light / (1. + max(0., max(light.r, max(light.g, light.b)) - .75) * .45);
        alpha = smoothstep(1. + v_pixel, 1. - v_pixel, r);
        light *= alpha;
    }

    // The air shines on the side of the sun.
    float outside = max(0., r - 1.);
    float side = .5 + .5 * dot(q / max(r, .001), normalize(sun.xy + .0001));
    float halo = (exp(-outside * 17.) * .6 + exp(-outside * 6.) * .2) * smoothstep(1.5, 1.15, r);
    light += air * AIR_POWER[v_kind] * halo * (.12 + side * side) * (1. - alpha);

    if (v_ring > .5) {
        vec2 flat2 = vec2(q.x, q.y / SLOPE);
        float ring = ringAt(length(flat2));
        bool isFront = q.y < 0.;
        if (ring > .003 && (isFront || r > 1. - v_pixel)) {
            vec3 at = vec3(q, -q.y / SLOPE * .9496);
            float depth = dot(at, sun);
            float away = length(at - sun * depth);
            float shadow = depth < 0. ? smoothstep(.93, 1.03, away) : 1.;
            vec3 dust = mix(vec3(.93, .8, .62), air, .3) * (.55 + .6 * ring) * (.08 + .92 * shadow);
            float cover = ring * .88 * (isFront ? 1. : 1. - alpha);
            light = mix(light, dust, cover);
            alpha = max(alpha, cover);
        }
    }

    color = vec4(light, alpha);
}`;

/** Stones which fly around some suns. */
const ROCK_VERTEX = `${HEAD}${PLACE}
in vec4 a_rock;
in vec4 a_place;
in vec4 a_look;
out float v_light;
void main() {
    float seed = a_look.x;
    float radius = a_place.z * u_scale * (1.75 + a_rock.y * .75);
    float angle = a_rock.x + u_time * .05 / (1. + a_rock.y) * (seed > .5 ? 1. : -1.);
    float tilt = seed * 19.;
    vec2 p = vec2(cos(angle), sin(angle) * .36);
    float size = (.5 + a_rock.z * a_rock.z * 1.9) * a_place.z * u_scale * .019;
    bool isHidden = seed < .55 || (p.y < 0. && length(p) * (1.75 + a_rock.y * .75) < 1.);
    p = mat2(cos(tilt), sin(tilt), -sin(tilt), cos(tilt)) * p * radius;
    v_light = (.55 + .45 * a_rock.w) * clamp(size, .25, 1.);
    gl_PointSize = max(1.3, size) * 2. * u_ratio;
    gl_Position = isHidden ? vec4(3., 3., 0., 1.) : place(screen(a_place.xy) + p);
}`;

const ROCK = `${HEAD}
in float v_light;
out vec4 color;
void main() {
    vec2 p = gl_PointCoord * 2. - 1.;
    float r = dot(p, p);
    float alpha = smoothstep(1., .55, r) * min(1., v_light * 1.3);
    color = vec4(vec3(.95, .74, .52) * (v_light * (.9 - .45 * r)) * alpha, alpha);
}`;

/** Comets, meteors and the lights of the traders, from the head to the tail. */
const STREAK_VERTEX = `${HEAD}${PLACE}
in vec2 a_corner;
in vec4 a_line;
in vec4 a_paint;
out vec2 v_p;
out vec4 v_paint;
void main() {
    vec2 way = a_line.xy - a_line.zw;
    float len = max(length(way), .001);
    vec2 along = way / len;
    vec2 side = vec2(-along.y, along.x);
    float width = a_paint.w;
    v_p = vec2(a_corner.x * .5 + .5, a_corner.y);
    v_paint = vec4(a_paint.rgb, len / width);
    vec2 pixel = mix(a_line.zw, a_line.xy + along * width, v_p.x) + side * width * a_corner.y;
    gl_Position = place(pixel);
}`;

const STREAK = `${HEAD}
in vec2 v_p;
in vec4 v_paint;
out vec4 color;
void main() {
    float total = v_paint.a + 1.;
    vec2 head = vec2((v_p.x * total - v_paint.a), v_p.y);
    float open = mix(.14, 1., pow(1. - v_p.x, .7)) * (v_paint.a > 16. ? 1. : .3);
    float tail = pow(v_p.x, 2.2) * exp(-abs(v_p.y) / open * 3.2) * smoothstep(1., .6, abs(v_p.y))
        * step(head.x, 0.);
    float core = exp(-dot(head, head) * 9.) * 1.5;
    color = vec4(v_paint.rgb * (tail * .75 + core) + vec3(core * core * .4), 0.);
}`;

export default {
    sky: [SKY_VERTEX, SKY],
    areas: [AREA_VERTEX, AREA],
    islands: [ISLAND_VERTEX, ISLAND],
    stars: [STAR_VERTEX, STAR],
    glow: [GLOW_VERTEX, GLOW],
    dust: [DUST_VERTEX, DUST],
    range: [RANGE_VERTEX, RANGE],
    sensor: [SKY_VERTEX, SENSOR],
    lines: [LINE_VERTEX, LINE],
    dots: [DOT_VERTEX, DOT],
    suns: [SUN_VERTEX, SUN],
    planets: [PLANET_VERTEX, PLANET],
    rocks: [ROCK_VERTEX, ROCK],
    streaks: [STREAK_VERTEX, STREAK]
};
