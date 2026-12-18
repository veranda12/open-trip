// Flat travel-poster covers drawn in SVG, used until the owner uploads real photos.
// Each scene: sky gradient, sun, far layer, landmark, near layer. viewBox 400 x 300.

const P = {
  dawn: ['#1f4fd1', '#7aa4f0', '#ffd8a8'],
  day: ['#1f4fd1', '#4f86e8', '#bfe3f0'],
  dusk: ['#20306e', '#d96a6a', '#ffc58a'],
  lagoon: ['#1f4fd1', '#57b6e6', '#c9f0ec'],
};
const sky = (id, c) => `<defs><linearGradient id="${id}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${c[0]}"/><stop offset=".6" stop-color="${c[1]}"/><stop offset="1" stop-color="${c[2]}"/></linearGradient></defs><rect width="400" height="300" fill="url(#${id})"/>`;
const sun = (x, y, r, c = '#ffd23f') => `<circle cx="${x}" cy="${y}" r="${r}" fill="${c}"/>`;
const hills = (y, c, amp = 14, seed = 1) => {
  let d = `M0 ${y}`;
  for (let x = 0; x <= 400; x += 40) d += ` Q${x + 20} ${y - amp * (0.6 + 0.4 * Math.sin(x * 0.05 + seed))} ${x + 40} ${y}`;
  return `<path d="${d} V300 H0Z" fill="${c}"/>`;
};
const water = (y, c1, c2) => `<rect y="${y}" width="400" height="${300 - y}" fill="${c1}"/>` + [0, 1, 2, 3].map((i) => `<rect x="${40 + i * 90}" y="${y + 14 + i * 12}" width="${60 - i * 6}" height="2" rx="1" fill="${c2}" opacity=".7"/>`).join('');

const scenes = {
  fuji: (id) => sky(id, P.dawn) + sun(300, 90, 34) +
    `<path d="M40 230 L170 110 Q200 92 230 110 L360 230Z" fill="#33467f"/><path d="M170 110 Q200 92 230 110 L250 128 L232 122 L218 134 L200 120 L182 134 L168 122 L150 128Z" fill="#f7f4ee"/>` +
    hills(232, '#24305e', 10, 2) + `<g fill="#e86a8a">${[30, 70, 320, 365].map((x, i) => `<circle cx="${x}" cy="${245 - i % 2 * 8}" r="${16 + (i % 2) * 5}"/>`).join('')}</g>` + `<rect y="262" width="400" height="38" fill="#18224a"/>`,
  torii: (id) => sky(id, P.dusk) + sun(200, 130, 46, '#ffe08a') + hills(210, '#7a3b52', 16, 1) +
    `<g fill="#c8352b"><rect x="120" y="120" width="160" height="14" rx="3"/><rect x="132" y="146" width="136" height="9"/><rect x="146" y="128" width="14" height="140"/><rect x="240" y="128" width="14" height="140"/></g><rect x="106" y="114" width="188" height="8" rx="4" fill="#2a1a22"/>` +
    `<rect y="262" width="400" height="38" fill="#2a1a22"/>`,
  castle: (id) => sky(id, P.day) + sun(80, 70, 26) + hills(230, '#6fa36a', 10, 3) +
    `<g><rect x="150" y="170" width="100" height="62" fill="#f4f1ea"/><path d="M130 172 L200 140 L270 172Z" fill="#2f6b6b"/><rect x="165" y="118" width="70" height="30" fill="#f4f1ea"/><path d="M150 122 L200 96 L250 122Z" fill="#2f6b6b"/><path d="M175 98 L200 80 L225 98Z" fill="#2f6b6b"/><rect x="100" y="228" width="200" height="16" fill="#8d8a80"/></g>` +
    `<rect y="244" width="400" height="56" fill="#3b6f8f"/>`,
  palace: (id) => sky(id, P.dusk) + sun(310, 96, 30, '#ffe08a') + hills(200, '#5d3b6e', 22, 4) +
    `<path d="M90 178 Q200 150 310 178 L292 186 Q200 166 108 186Z" fill="#1f2a3a"/><rect x="120" y="186" width="160" height="40" fill="#b8473a"/><g fill="#2f6b6b">${[130, 160, 190, 220, 250].map((x) => `<rect x="${x}" y="190" width="18" height="10"/>`).join('')}</g><rect x="100" y="226" width="200" height="12" fill="#e9e1cf"/>` +
    `<rect y="238" width="400" height="62" fill="#2b1f33"/>`,
  mosque: (id) => sky(id, P.dusk) + sun(90, 110, 30, '#ffe08a') +
    `<g fill="#2a2440"><path d="M140 210 Q200 120 260 210Z"/><rect x="120" y="200" width="160" height="50"/><path d="M110 214 Q140 170 170 214Z"/><path d="M230 214 Q260 170 290 214Z"/><rect x="96" y="120" width="8" height="130"/><path d="M96 120 L100 100 L104 120Z"/><rect x="296" y="120" width="8" height="130"/><path d="M296 120 L300 100 L304 120Z"/></g>` +
    water(250, '#22436e', '#ffc58a'),
  balloon: (id) => sky(id, P.dawn) + sun(320, 120, 40) +
    `<path d="M0 230 L40 170 L60 200 L95 150 L130 210 L170 175 L210 220 L260 160 L300 215 L340 180 L400 230 V300 H0Z" fill="#c9774f"/>` + hills(250, '#8a4a32', 8, 5) +
    [[90, 80, 22, '#e2533a'], [200, 60, 30, '#ffd23f'], [280, 100, 18, '#17a7a8'], [150, 120, 14, '#e86a8a']].map(([x, y, r, c]) => `<g><ellipse cx="${x}" cy="${y}" rx="${r}" ry="${r * 1.15}" fill="${c}"/><rect x="${x - r * 0.25}" y="${y + r * 1.3}" width="${r * 0.5}" height="${r * 0.35}" fill="#5a3322"/><path d="M${x - r * 0.6} ${y + r * 0.8} L${x - r * 0.25} ${y + r * 1.3} M${x + r * 0.6} ${y + r * 0.8} L${x + r * 0.25} ${y + r * 1.3}" stroke="#5a3322" stroke-width="1.5"/></g>`).join(''),
  karst: (id) => sky(id, P.day) + sun(320, 70, 24) +
    `<g fill="#3d7a5a"><path d="M40 210 Q50 120 90 130 Q120 140 120 210Z"/><path d="M150 210 Q160 90 200 100 Q240 110 230 210Z" fill="#2f6b4a"/><path d="M260 210 Q270 140 300 140 Q340 150 330 210Z"/></g>` +
    water(205, '#2b8fa8', '#c9f0ec') + `<path d="M170 240 L230 240 L222 250 L178 250Z" fill="#6b3a22"/><path d="M198 205 L198 240 L180 238Z" fill="#c8352b"/>`,
  chedi: (id) => sky(id, P.dawn) + sun(90, 90, 28) +
    `<g fill="#e8b04a"><path d="M200 60 L188 150 L212 150Z"/><path d="M175 150 Q200 110 225 150Z"/><rect x="165" y="150" width="70" height="20"/><rect x="150" y="170" width="100" height="18"/><rect x="135" y="188" width="130" height="40"/></g>` +
    `<g fill="#c8352b"><path d="M60 228 L90 190 L120 228Z"/><path d="M280 228 L310 190 L340 228Z"/></g>` + water(228, '#1d5a7a', '#ffd8a8'),
  gate: (id) => sky(id, P.dusk) + sun(200, 120, 40, '#ffe08a') +
    `<g fill="#3a2430"><path d="M100 240 L110 130 L130 100 L150 130 L160 240Z"/><path d="M240 240 L250 130 L270 100 L290 130 L300 240Z"/>${[120, 140, 260, 280].map((x) => `<rect x="${x - 26}" y="${150 + (x % 3) * 20}" width="52" height="4"/>`).join('')}</g>` +
    `<rect x="160" y="236" width="80" height="12" fill="#3a2430"/><rect y="248" width="400" height="52" fill="#2a1a22"/>`,
  komodo: (id) => sky(id, P.lagoon) + sun(80, 70, 24) +
    `<path d="M120 210 Q150 120 200 130 Q240 140 260 100 Q300 120 330 210Z" fill="#8aa35a"/><path d="M200 130 Q230 170 250 210 L230 210 Q220 170 200 130Z" fill="#6b8a44"/>` +
    water(205, '#1aa6b8', '#e6fbf8') + `<path d="M60 208 Q100 200 140 208Z" fill="#f2b8c0"/>`,
  stupa: (id) => sky(id, P.dawn) + sun(300, 100, 34) + hills(200, '#6a7fa8', 26, 2) +
    `<g fill="#4a4048"><rect x="90" y="210" width="220" height="20"/><rect x="110" y="190" width="180" height="20"/><rect x="130" y="172" width="140" height="18"/><path d="M175 172 Q200 120 225 172Z"/><rect x="196" y="110" width="8" height="24"/>${[140, 170, 230, 260].map((x) => `<path d="M${x - 10} 172 Q${x} 150 ${x + 10} 172Z"/>`).join('')}</g>` +
    `<rect y="230" width="400" height="70" fill="#2e4a3a"/>`,
};

export function posterSVG(art, label = '') {
  const id = 'g' + Math.random().toString(36).slice(2, 7);
  const body = (scenes[art] || scenes.karst)(id);
  return `<svg viewBox="0 0 400 300" preserveAspectRatio="xMidYMid slice" role="img" aria-label="Ilustrasi ${label}">${body}</svg>`;
}
export const POSTER_KEYS = Object.keys(scenes);
