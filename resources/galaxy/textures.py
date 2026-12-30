"""Paints the surfaces of the planets, the plasma of the suns, the nebula and
the spiral of the galaxy for the Android app.

    pip install numpy pillow
    python resources/galaxy/textures.py

The noise is calculated in the space of the sphere, so no planet has a seam.
"""
import os
import sys
from concurrent.futures import ProcessPoolExecutor

import numpy as np
from PIL import Image, ImageFilter

TARGET = os.path.join(os.path.dirname(__file__), '..', 'images', 'galaxy')
WIDTH, HEIGHT = 1024, 512


def noise(x, y, z, seed, wrap=0):
    """Gradient noise, repeats itself after "wrap" cells."""
    perm = np.random.default_rng(seed).permutation(256).astype(np.int32)
    perm = np.concatenate([perm, perm])
    xi, yi, zi = (np.floor(v).astype(np.int32) for v in (x, y, z))
    xf, yf, zf = x - xi, y - yi, z - zi
    fade = [v * v * v * (v * (v * 6 - 15) + 10) for v in (xf, yf, zf)]

    def corner(dx, dy, dz):
        a, b, c = xi + dx, yi + dy, zi + dz
        if wrap:
            a, b, c = a % wrap, b % wrap, c % wrap
        h = perm[(perm[(perm[a & 255] + b) & 255] + c) & 255] & 15
        px, py, pz = xf - dx, yf - dy, zf - dz
        u = np.where(h < 8, px, py)
        v = np.where(h < 4, py, np.where((h == 12) | (h == 14), px, pz))
        return np.where(h & 1, -u, u) + np.where(h & 2, -v, v)

    def mix(a, b, t):
        return a + (b - a) * t

    return mix(
        mix(mix(corner(0, 0, 0), corner(1, 0, 0), fade[0]),
            mix(corner(0, 1, 0), corner(1, 1, 0), fade[0]), fade[1]),
        mix(mix(corner(0, 0, 1), corner(1, 0, 1), fade[0]),
            mix(corner(0, 1, 1), corner(1, 1, 1), fade[0]), fade[1]), fade[2])


def fbm(p, scale, octaves, seed, ridged=False, gain=0.5, wrap=0):
    total, amplitude, top = 0, 1, 0
    for i in range(octaves):
        f = scale * 2 ** i
        n = noise(p[0] * f, p[1] * f, p[2] * f, seed + i, wrap * 2 ** i if wrap else 0)
        total = total + amplitude * ((1 - np.abs(n) * 1.6) if ridged else n)
        top += amplitude
        amplitude *= gain
    return total / top


def sphere(width=WIDTH, height=HEIGHT):
    lon = (np.arange(width) + 0.5) / width * 2 * np.pi
    lat = (np.arange(height) + 0.5) / height * np.pi
    lon, lat = np.meshgrid(lon, lat)
    return (np.sin(lat) * np.cos(lon) + 7, np.cos(lat) + 7, np.sin(lat) * np.sin(lon) + 7)


def unit(values):
    low, high = np.percentile(values, [0.5, 99.5])
    return np.clip((values - low) / (high - low), 0, 1)


def step(a, b, v):
    t = np.clip((v - a) / (b - a), 0, 1)
    return t * t * (3 - 2 * t)


def ramp(values, *stops):
    places = [s[0] for s in stops]
    return np.stack([np.interp(values, places, [int(s[1][i:i + 2], 16) / 255 for s in stops])
                     for i in (0, 2, 4)], axis=-1)


def blend(a, b, t):
    return a + (b - a) * np.asarray(t)[..., None]


def color(value):
    return np.array([int(value[i:i + 2], 16) / 255 for i in (0, 2, 4)])


def warp(p, amount, scale, seed):
    return tuple(v + amount * fbm(p, scale, 4, seed + 50 * i) for i, v in enumerate(p))


def craters(p, count, seed, low, high):
    """Bowls with a bright rim."""
    random = np.random.default_rng(seed)
    centers = random.normal(size=(count, 3))
    centers /= np.linalg.norm(centers, axis=1)[:, None]
    q = np.stack([v - 7 for v in p], axis=-1).astype(np.float32)
    result = np.zeros(q.shape[:2], np.float32)
    for center, chance in zip(centers.astype(np.float32), random.random(count)):
        radius = low + (high - low) * chance ** 6
        lat = np.arccos(center[1]) / np.pi * HEIGHT
        rows = slice(max(0, int(lat - radius * 1.7 / np.pi * HEIGHT - 1)),
                     int(lat + radius * 1.7 / np.pi * HEIGHT + 2))
        d = np.sqrt(np.maximum(0, 2 - 2 * q[rows] @ center)) / radius
        bowl = np.where(d < 1, (d * d - 1) * 0.9, 0) + np.exp(-((d - 1) / 0.16) ** 2) * 0.55
        result[rows] += np.where(d < 1.6, bowl, 0) * min(1, radius * 9 + 0.3)
    return result


def save(name, rgb, quality=88):
    data = (np.clip(rgb, 0, 1) * 255 + 0.5).astype(np.uint8)
    Image.fromarray(data).save(os.path.join(TARGET, f'{name}.webp'), quality=quality, method=6)


def planet(kind):
    p = sphere()
    seed = kind * 1000
    lat = np.abs(p[1] - 7)
    clouds = unit(fbm(warp(p, 0.5, 1.5, seed + 700), 2.6, 7, seed + 800))
    glow = np.zeros_like(lat)

    if kind in (1, 2):
        q = warp(p, 0.35, 2, seed)
        height = unit(fbm(q, 1.7, 9, seed + 10, gain=0.54))
        detail = unit(fbm(p, 14, 5, seed + 30))
        moisture = unit(fbm(p, 2.4, 6, seed + 60))
        ridge = unit(fbm(q, 5, 6, seed + 90, ridged=True))
        sea = 0.42 if kind == 1 else 0.6
        land = step(sea - 0.004, sea + 0.012, height)
        level = np.clip((height - sea) / (1 - sea), 0, 1)

        if kind == 1:
            water = ramp(height / sea, (0, '06231c'), (0.6, '0d4a38'), (0.9, '2a8a5a'), (1, '7cc46a'))
            ground = blend(ramp(level, (0, 'b9c65a'), (0.1, '7fae2c'), (0.35, '3f7d1e'),
                                (0.65, '6d6a34'), (0.85, 'a08c62'), (1, 'e8e6d2')),
                           ramp(level, (0, 'd6b765'), (0.25, 'c2843c'), (0.6, '8a5528'), (1, 'e9d9bb')),
                           step(0.62, 0.85, 1 - moisture))
        else:
            water = ramp(height / sea, (0, '020c2b'), (0.55, '062a63'), (0.85, '0f5c9c'), (1, '46b4cf'))
            ground = blend(ramp(level, (0, 'c8bd86'), (0.08, '5d8a4a'), (0.35, '2f6440'),
                                (0.6, '6b6e5c'), (0.8, '9a9a92'), (1, 'ffffff')),
                           ramp(level, (0, 'd8c793'), (0.4, 'b08a58'), (1, 'f1ece1')),
                           step(0.6, 0.85, 1 - moisture))

        ground = ground * (0.72 + 0.4 * detail[..., None]) * (0.75 + 0.35 * ridge[..., None])
        rgb = blend(water, ground, land)
        ice = step(0.86, 0.95, lat + 0.12 * (detail - 0.5) + 0.1 * (height - 0.5))
        rgb = blend(rgb, color('eaf6ff') * (0.85 + 0.15 * detail[..., None]), ice)
        relief = np.where(height > sea, 0.4 + 0.6 * (0.5 * level + 0.5 * ridge * level ** 0.5), 0.4)
        clouds = step(0.52, 0.86, clouds)
        # The water shines, the third channel is only used below this value.
        glow = (1 - land) * (1 - ice)
    elif kind == 3:
        turbulence = warp(p, 0.16, 3, seed)
        y = turbulence[1] - 7 + 0.05 * fbm(p, 5, 5, seed + 20)
        bands = unit(fbm((y * 0 + 3.3, y * 2.4 + 9, y * 0 + 1.7), 2.2, 5, seed + 40, gain=0.65))
        swirl = unit(fbm((turbulence[0], (turbulence[1] - 7) * 5 + 7, turbulence[2]), 3, 7, seed + 60))
        value = np.clip(bands * 0.75 + swirl * 0.3, 0, 1)
        rgb = ramp(value, (0, '6d3513'), (0.2, 'a65a20'), (0.4, 'd98f3e'), (0.55, 'f3c67e'),
                   (0.7, 'c9772f'), (0.85, 'f7dfb0'), (1, 'fff4da'))
        # The great storm.
        storm = np.exp(-(((np.linspace(0, 1, WIDTH)[None] - 0.32) / 0.055) ** 2
                         + ((np.linspace(0, 1, HEIGHT)[:, None] - 0.62) / 0.05) ** 2))
        rgb = blend(rgb, color('b4431c') * (0.8 + 0.4 * swirl[..., None]), np.clip(storm * 1.3, 0, 0.9))
        relief = 0.45 + 0.1 * swirl
        clouds = step(0.75, 1, clouds) * 0.35
    elif kind == 4:
        base = unit(fbm(p, 1.8, 8, seed + 10, gain=0.56))
        holes = craters(p, 60, seed, 0.06, 0.3) + craters(p, 420, seed + 1, 0.018, 0.07)
        seas = step(0.45, 0.62, unit(fbm(warp(p, 0.4, 2, seed + 5), 1.2, 6, seed + 40)))
        relief = np.clip(0.5 + holes * 0.38 + (base - 0.5) * 0.35, 0, 1)
        rgb = ramp(np.clip(base * 0.55 + relief * 0.55, 0, 1), (0, '2b2e36'), (0.35, '666a73'),
                   (0.65, 'a7a9ae'), (1, 'f2f1ec')) * (1 - 0.38 * seas[..., None])
        clouds *= 0
    elif kind == 5:
        q = warp(p, 0.3, 3, seed)
        height = unit(fbm(q, 2.3, 8, seed + 10))
        cracks = unit(fbm(q, 3.4, 6, seed + 40, ridged=True, gain=0.45))
        lava = np.clip(step(0.72, 0.95, cracks) * step(0.35, 0.6, 1 - height) * 1.5
                       + step(0.72, 0.9, 1 - height), 0, 1)
        rgb = ramp(height, (0, '2a0d08'), (0.4, '3d1a12'), (0.7, '5d3426'), (1, '96705c'))
        rgb = blend(rgb, ramp(lava, (0, '571005'), (0.4, 'd6300a'), (0.75, 'ff8a1c'), (1, 'ffe27a')),
                    step(0.05, 0.6, lava))
        relief = np.clip(0.3 + 0.7 * height - 0.3 * lava, 0, 1)
        glow = lava
        clouds = step(0.6, 0.95, clouds) * 0.45
    elif kind == 6:
        q = warp(p, 0.55, 2, seed)
        height = unit(fbm(q, 2.1, 8, seed + 10))
        veins = unit(fbm(q, 4.5, 6, seed + 40, ridged=True))
        rgb = ramp(height, (0, '01161f'), (0.3, '03404f'), (0.5, '067f8c'), (0.7, '18b9b0'),
                   (0.88, '6ff0d2'), (1, 'effff5'))
        glow = step(0.78, 0.98, veins) * step(0.3, 0.6, 1 - height)
        rgb = blend(rgb, color('3affdf'), glow * 0.75)
        relief = 0.3 + 0.7 * height
        clouds = step(0.5, 0.9, clouds) * 0.75
    else:
        q = warp(p, 0.4, 2.5, seed)
        height = unit(fbm(q, 2.2, 8, seed + 10))
        crystal = unit(fbm(q, 6, 5, seed + 40, ridged=True, gain=0.6))
        rgb = ramp(height, (0, '14052b'), (0.3, '3a1170'), (0.55, '7a35bd'), (0.75, 'b97ae6'), (1, 'ffeaff'))
        rgb = rgb * (0.6 + 0.6 * crystal[..., None])
        glow = step(0.86, 1, crystal) * step(0.4, 0.7, height)
        rgb = blend(rgb, color('ffd9ff'), glow * 0.7)
        relief = np.clip(0.25 + 0.5 * height + 0.35 * crystal, 0, 1)
        clouds = step(0.6, 0.95, clouds) * 0.55

    save(f'planet-{kind}', rgb)
    save(f'planet-{kind}-data', np.stack([relief, clouds, glow], axis=-1), 90)


def plane(size, cells):
    line = (np.arange(size) + 0.5) / size * cells
    x, y = np.meshgrid(line, line)
    return x, y, np.full_like(x, 0.37)


def plasma():
    """The granules, the big spots and soft clouds. It repeats in both directions."""
    p = plane(512, 1)
    save('plasma', np.stack([
        unit(fbm(p, 10, 5, 11, ridged=True, wrap=10)),
        unit(fbm(p, 3, 6, 31, wrap=3)),
        unit(fbm(p, 5, 7, 51, wrap=5)),
    ], axis=-1), 92)


def nebula():
    p = plane(1024, 1)
    q = tuple(v + 0.09 * fbm(p, 4, 5, 70 + 20 * i, wrap=4) for i, v in enumerate(p[:2])) + (p[2],)
    a, b, c = (unit(fbm(q, 3, 8, s, gain=0.55, wrap=3)) for s in (101, 141, 181))
    dust = unit(fbm(q, 5, 8, 221, ridged=True, wrap=5))
    rgb = (color('0a1c4c') * step(0.25, 1, a)[..., None] * 0.95
           + color('5a1a78') * (step(0.5, 1, b) ** 1.3)[..., None] * 0.9
           + color('0c6f86') * (step(0.55, 1, c) ** 1.5)[..., None] * 0.75
           + color('e06a4a') * (step(0.62, 1, a * b * 1.7) ** 2)[..., None] * 0.55)
    save('nebula', (rgb * (0.35 + 0.75 * dust[..., None]) + color('02040b')) ** 0.92, 86)


def spiral():
    size = 1024
    line = np.linspace(-1, 1, size)
    x, y = np.meshgrid(line, line)
    r = np.hypot(x, y)
    angle = np.arctan2(y, x)
    p = (x * 3 + 20, y * 3 + 20, x * 0 + 0.5)
    cloud = unit(fbm(p, 1.6, 9, 301, gain=0.6))
    dust = unit(fbm(p, 2.4, 8, 341, ridged=True))
    arms = 0.5 + 0.5 * np.cos(2 * (angle - 3.4 * np.log(r + 0.06)) + (cloud - 0.5) * 2.6)
    disk = np.exp(-(r / 0.5) ** 2) * (1 - step(0.8, 1, r))
    light = disk * (0.18 + 0.95 * arms ** 2 * (0.35 + cloud))
    core = np.exp(-(r / 0.11) ** 1.4)
    rgb = light[..., None] * blend(np.ones(x.shape + (3,)) * color('ffd9a8'),
                                   np.ones(x.shape + (3,)) * color('6f9cff'), step(0.08, 0.5, r))
    rgb += (disk * step(0.72, 0.95, arms * (0.5 + 0.6 * cloud)))[..., None] * color('d05a9a') * 0.35
    rgb *= (1 - 0.6 * step(0.7, 0.95, dust) * step(0.05, 0.2, r))[..., None]
    rgb += core[..., None] * color('fff0d0')
    sparks = np.random.default_rng(5).random(x.shape)
    rgb += ((sparks > 0.9965) * light * 2.2)[..., None]
    save('spiral', rgb, 88)


def extra():
    """The lights of the cities and the rings."""
    p = sphere(1024, 512)
    region = step(0.4, 0.75, unit(fbm(p, 2.5, 5, 401)))
    grid = np.random.default_rng(9).random((512, 1024))
    dots = np.clip((grid > 0.982 - 0.05 * region) * region, 0, 1)
    image = Image.fromarray((dots * 255).astype(np.uint8))
    soft = np.asarray(image.filter(ImageFilter.GaussianBlur(1.6)), float) / 255 * 3
    lines = unit(fbm(p, 9, 5, 441, ridged=True))
    cities = np.clip(dots + soft + step(0.86, 1, lines) * region * 0.55, 0, 1)
    line = np.linspace(0, 1, 1024)
    ring = unit(fbm((line * 9 + 3, line * 0 + 0.5, line * 0 + 0.5), 1.5, 7, 461, gain=0.75))
    ring = np.clip(0.25 + ring, 0, 1) * step(0, 0.05, line) * (1 - step(0.93, 1, line))
    ring *= 1 - 0.93 * np.exp(-((line - 0.66) / 0.022) ** 2)
    save('extra', np.stack([cities, np.tile(ring, (512, 1)), region], axis=-1), 90)


if __name__ == '__main__':
    os.makedirs(TARGET, exist_ok=True)
    with ProcessPoolExecutor(3) as pool:
        jobs = [pool.submit(planet, i) for i in range(1, 8)]
        jobs += [pool.submit(job) for job in (plasma, nebula, spiral, extra)]
        for job in jobs:
            job.result()
