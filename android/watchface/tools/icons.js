// Draws the small pictures of the watch face: node icons.js <drawable folder>
const { chromium } = require('playwright'), out = process.argv[2];
const svg = (w, h, body, size = w) => ({ w, h, size, body });
const S = 'fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"';
const cloud = (c = '#E8F0FF', dy = 0) => `<path transform="translate(0 ${dy})" d="M18 46a11 11 0 0 1-1-21.900A15 15 0 0 1 46 21a12.600 12.600 0 0 1 1 25Z" fill="${c}"/>`;
const sun = (x, y, r) => `<circle cx="${x}" cy="${y}" r="${r}" fill="#FFD35C"/><g stroke="#FFD35C" stroke-width="3.600" stroke-linecap="round">${[...Array(8)].map((_, i) => { const a = i * Math.PI / 4, c = Math.cos(a), s = Math.sin(a); return `<path d="M${x + c * (r + 5)} ${y + s * (r + 5)}L${x + c * (r + 10)} ${y + s * (r + 10)}"/>`; }).join('')}</g>`;
const crescent = '<path d="M41 9a23 23 0 1 0 14 33A19 19 0 0 1 41 9Z" fill="#CFE0FF"/>';
const drops = (n, c = '#5EB5FF') => `<g stroke="${c}" stroke-width="4" stroke-linecap="round">${[...Array(n)].map((_, i) => `<path d="M${(n < 3 ? 25 : 18) + i * 13} 50l-4 9"/>`).join('')}</g>`;
const flakes = n => [...Array(n)].map((_, i) => `<circle cx="${(n < 3 ? 25 : 18) + i * 13}" cy="55" r="3.400" fill="#fff"/>`).join('');
const moon = p => {
    // Eight phases, the lit part is on the right while the moon grows.
    const r = 26, lit = ['', 'M32 6A26 26 0 0 1 32 58A15 26 0 0 0 32 6Z', 'M32 6A26 26 0 0 1 32 58Z', 'M32 6A26 26 0 0 1 32 58A15 26 0 0 1 32 6Z',
        'M32 6A26 26 0 0 1 32 58A26 26 0 0 1 32 6Z', 'M32 6A26 26 0 0 0 32 58A15 26 0 0 0 32 6Z', 'M32 6A26 26 0 0 0 32 58Z', 'M32 6A26 26 0 0 0 32 58A15 26 0 0 1 32 6Z'][p];
    return `<circle cx="32" cy="32" r="${r}" fill="#26324a"/><path d="${lit}" fill="#F2F5FF"/><circle cx="32" cy="32" r="${r}" fill="none" stroke="#9FB2D4" stroke-opacity=".500" stroke-width="2"/>`;
};
const icons = {
    ic_heart: '<path d="M32 55C12 41 6 31 6 21A13 13 0 0 1 32 17A13 13 0 0 1 58 21C58 31 52 41 32 55Z" fill="#fff"/>',
    ic_steps: '<g fill="#fff"><ellipse cx="21" cy="22" rx="9" ry="14" transform="rotate(-8 21 22)"/><ellipse cx="24" cy="45" rx="6.500" ry="7"/><ellipse cx="44" cy="31" rx="9" ry="14" transform="rotate(8 44 31)"/><ellipse cx="41" cy="54" rx="6.500" ry="7"/></g>',
    ic_battery: `<rect x="5" y="18" width="46" height="28" rx="7" ${S}/><path d="M57 27v10" ${S}/><rect x="12" y="25" width="25" height="14" rx="2.500" fill="#fff"/>`,
    ic_charging: '<path d="M37 4L13 36h15l-5 24 26-34H33Z" fill="#fff"/>',
    wx_sunny: sun(32, 32, 14), wx_night: crescent,
    wx_partly: sun(42, 22, 10) + cloud('#E8F0FF', 6), wx_cloudy: cloud('#9DB0CC', -7).replace('translate(0', 'translate(9') + cloud('#E8F0FF', 6),
    wx_rain: cloud() + drops(2), wx_heavy: cloud('#A9BAD4') + drops(3), wx_snow: cloud() + flakes(3),
    wx_sleet: cloud() + drops(1) + '<circle cx="42" cy="55" r="3.400" fill="#fff"/>',
    wx_thunder: cloud('#A9BAD4') + '<path d="M35 38L24 52h8l-4 11 13-16h-8Z" fill="#FFD35C"/>',
    wx_fog: `<g stroke="#C6D4EA" stroke-width="5" stroke-linecap="round"><path d="M14 20h36M8 32h48M14 44h36"/></g>`,
    wx_wind: '<g fill="none" stroke="#C6D4EA" stroke-width="5" stroke-linecap="round"><path d="M6 25h32a8 8 0 1 0-8-8M6 37h44a8 8 0 1 1-8 8M6 49h20"/></g>',
};
for (let i = 0; i < 8; i++) icons[`moon_${i}`] = moon(i);
const jobs = Object.entries(icons).map(([name, body]) => ({ name, ...svg(64, 64, body, 52) }));
// Ring of minutes, the hours are longer.
jobs.push({ name: 'ring', ...svg(450, 450, [...Array(60)].map((_, i) => `<path d="M225 ${i % 5 ? 4.500 : 4.500}v${i % 5 ? 4 : 9}" stroke="#fff" stroke-width="${i % 5 ? 1.600 : 3.200}" stroke-opacity="${i % 5 ? .45 : .95}" stroke-linecap="round" transform="rotate(${i * 6} 225 225)"/>`).join('')) });
// The tail of the drone: it gets thinner and weaker.
let tail = '';
for (let i = 0; i < 90; i++) { const a = (-90 - i * .62) * Math.PI / 180, k = 1 - i / 90; tail += `<circle cx="${225 + 211 * Math.cos(a)}" cy="${225 + 211 * Math.sin(a)}" r="${.7 + 3.300 * k}" fill="#fff" fill-opacity="${(.5 * k * k).toFixed(3)}"/>`; }
jobs.push({ name: 'tail', ...svg(450, 450, `<filter id="b"><feGaussianBlur stdDeviation="1.200"/></filter><g filter="url(#b)">${tail}</g>`) });
// The drone flies to the right, its nose is in front.
jobs.push({ name: 'drone', ...svg(64, 64, `<defs><linearGradient id="m" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#F5F9FF"/><stop offset=".5" stop-color="#9FB0C9"/><stop offset="1" stop-color="#4A5A75"/></linearGradient><radialGradient id="f"><stop offset="0" stop-color="#fff"/><stop offset=".4" stop-color="#7FD4FF"/><stop offset="1" stop-color="#3C84DB" stop-opacity="0"/></radialGradient></defs>
<ellipse cx="10" cy="32" rx="13" ry="7" fill="url(#f)"/><path d="M60 32L38 25 30 10 22 8 25 25 13 27v10l12 2-3 17 8-2 8-15Z" fill="url(#m)" stroke="#0A1220" stroke-width="1.500"/><path d="M50 32l-12-4-10 4 10 4Z" fill="#12233D"/><path d="M47 32l-8-2.200-6 2.200 6 2.200Z" fill="#5FD0FF"/>`, 56) });
// The quiet horizon of the dark display.
jobs.push({ name: 'rim', ...svg(450, 236, '<defs><linearGradient id="r" x1="0" x2="1"><stop offset="0" stop-color="#fff" stop-opacity="0"/><stop offset=".45" stop-color="#fff"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></linearGradient></defs><path d="M21 226A204 204 0 0 1 429 226" fill="none" stroke="url(#r)" stroke-width="2.500"/>') });
(async () => {
    const browser = await chromium.launch(), page = await browser.newPage();
    for (const j of jobs) {
        await page.setViewportSize({ width: j.size, height: Math.round(j.size * j.h / j.w) });
        await page.setContent(`<style>*{margin:0;background:transparent}svg{display:block;width:100vw;height:100vh}</style><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${j.w} ${j.h}">${j.body}</svg>`);
        await page.screenshot({ path: `${out}/${j.name}.png`, omitBackground: true });
    }
    await browser.close();
})();
