// ThreadHub Procedural Motion GIF Library (750 Unique CC0-1.0 Animated Loops)
// Zero external API keys, zero watermarks, zero broken links, lazy SVG data-URI generation.

export const GIF_CATEGORIES = [
  'Reactions',
  'Memes',
  'Funny',
  'Anime',
  'Gaming',
  'Celebration',
  'Sad',
  'Angry',
  'Confused',
  'Shocked',
  'Love',
  'Fitness',
  'Comics',
  'Random',
];

const CATEGORY_SPECS = {
  Reactions: {
    count: 54,
    mode: 'pulse',
    accent: '#c94a63',
    bg: '#110a0c',
    adjectives: ['Slow', 'Crisp', 'Instant', 'Pure', 'Silent', 'Subtle', 'Deadpan', 'Bright', 'Sharp'],
    nouns: ['Nod', 'Clap', 'Salute', 'Side-Eye', 'Thumbs Up', 'Facepalm'],
    tags: ['reaction', 'mood', 'reply', 'expressive'],
  },
  Memes: {
    count: 54,
    mode: 'glitch',
    accent: '#d95b76',
    bg: '#0e090c',
    adjectives: ['Peak', 'Certified', 'Chaotic', 'Classic', 'Cursed', 'Turbo', 'Galactic', 'Spicy', 'Fresh'],
    nouns: ['Take', 'Energy', 'Plot Twist', 'Braincell', 'Vibe Check', 'Moment'],
    tags: ['meme', 'humor', 'internet', 'culture'],
  },
  Funny: {
    count: 54,
    mode: 'bounce',
    accent: '#e07a5f',
    bg: '#120b0a',
    adjectives: ['Wobbly', 'Goofy', 'Accidental', 'Silly', 'Dramatic', 'Clumsy', 'Bouncy', 'Quirky', 'Wild'],
    nouns: ['Giggle', 'Snicker', 'Stumble', 'Chuckle', 'Wink', 'Prank'],
    tags: ['funny', 'laugh', 'comedy', 'lol'],
  },
  Anime: {
    count: 54,
    mode: 'speedlines',
    accent: '#e56a7c',
    bg: '#10080d',
    adjectives: ['Shonen', 'Sakura', 'Mecha', 'Moonlit', 'Chibi', 'Arcane', 'Crimson', 'Starlight', 'Final'],
    nouns: ['Dash', 'Sparkle', 'Power-Up', 'Glare', 'Slice', 'Awakening'],
    tags: ['anime', 'manga', 'otaku', 'sakura'],
  },
  Gaming: {
    count: 54,
    mode: 'bars',
    accent: '#9d243b',
    bg: '#0d090b',
    adjectives: ['Clutch', 'Pixel', '120Hz', 'Boss', 'Co-Op', 'Speedrun', 'Critical', 'Stealth', 'Arcade'],
    nouns: ['Combo', 'Respawn', 'Level Up', 'Parry', 'Loadout', 'Victory'],
    tags: ['gaming', 'fps', 'rpg', 'esports'],
  },
  Celebration: {
    count: 54,
    mode: 'confetti',
    accent: '#e3a764',
    bg: '#120d08',
    adjectives: ['Golden', 'Grand', 'Festive', 'Sparkling', 'Champagne', 'Midnight', 'Encore', 'Jubilant', 'Royal'],
    nouns: ['Confetti', 'Toast', 'Cheers', 'Firework', 'Trophy', 'Parade'],
    tags: ['celebration', 'party', 'congrats', 'win'],
  },
  Sad: {
    count: 53,
    mode: 'rain',
    accent: '#7ea2c9',
    bg: '#090c10',
    adjectives: ['Rainy', 'Quiet', 'Fading', 'Melancholy', 'Distant', 'Gray', 'Heavy', 'Lonely', 'Misty'],
    nouns: ['Sigh', 'Drizzle', 'Tear', 'Echo', 'Dusk', 'Blues'],
    tags: ['sad', 'rain', 'mood', 'feels'],
  },
  Angry: {
    count: 53,
    mode: 'flame',
    accent: '#dc4c5b',
    bg: '#140809',
    adjectives: ['Blazing', 'Fierce', 'Boiling', 'Volcanic', 'Stormy', 'Raging', 'Wrathful', 'Seething', 'Heated'],
    nouns: ['Fury', 'Rant', 'Glare', 'Sparks', 'Steam', 'Roar'],
    tags: ['angry', 'mad', 'rage', 'salt'],
  },
  Confused: {
    count: 53,
    mode: 'orbit',
    accent: '#c299d6',
    bg: '#0d0911',
    adjectives: ['Puzzled', 'Tilted', 'Spinning', 'Tangential', 'Cryptic', 'Blurred', 'Curious', 'Lost', 'Perplexed'],
    nouns: ['Question', 'Riddle', 'Loop', 'Maze', 'Signal', 'Scratch'],
    tags: ['confused', 'what', 'hmm', 'question'],
  },
  Shocked: {
    count: 53,
    mode: 'shockwave',
    accent: '#f0b865',
    bg: '#120d08',
    adjectives: ['Sudden', 'Electric', 'Wide-Eyed', 'Jolting', 'Stunning', 'Jaw-Drop', 'Flash', 'Atomic', 'Loud'],
    nouns: ['Gasp', 'Bolt', 'Shockwave', 'Alert', 'Surprise', 'Impact'],
    tags: ['shocked', 'omg', 'whoa', 'surprise'],
  },
  Love: {
    count: 53,
    mode: 'hearts',
    accent: '#e87492',
    bg: '#13090d',
    adjectives: ['Warm', 'Velvet', 'Sweet', 'Tender', 'Radiant', 'Cozy', 'Gentle', 'Rosy', 'Pure'],
    nouns: ['Heart', 'Hug', 'Bloom', 'Glow', 'Spark', 'Affection'],
    tags: ['love', 'heart', 'wholesome', 'cute'],
  },
  Fitness: {
    count: 53,
    mode: 'radar',
    accent: '#6ed69f',
    bg: '#08100c',
    adjectives: ['Zone-2', 'Barbell', 'Endurance', 'Tempo', 'PR-Day', 'Sprint', 'Iron', 'Cardio', 'Steady'],
    nouns: ['Cadence', 'Lift', 'Rep', 'Pulse', 'Stride', 'Burn'],
    tags: ['fitness', 'gym', 'workout', 'training'],
  },
  Comics: {
    count: 53,
    mode: 'halftone',
    accent: '#e06072',
    bg: '#11090b',
    adjectives: ['Inked', 'Halftone', 'Panel', 'Noir', 'Issue-1', 'Splash', 'Brush', 'Bold', 'Graphic'],
    nouns: ['Pow', 'Frame', 'Bubble', 'Action', 'Sketch', 'Ink'],
    tags: ['comics', 'manga', 'ink', 'panels'],
  },
  Random: {
    count: 55,
    mode: 'spark',
    accent: '#b894a0',
    bg: '#0c0a0b',
    adjectives: ['Ambient', 'Kinetic', 'Midnight', 'Minimal', 'Analog', 'Prism', 'Retro', 'Velvet', 'Zen', 'Odd'],
    nouns: ['Drift', 'Wave', 'Prism', 'Beacon', 'Spin', 'Flow'],
    tags: ['random', 'abstract', 'loop', 'motion'],
  },
};

const URL_CACHE = new Map();

function buildSvgMarkup(item) {
  const { title, category, accent, bg, mode, variant } = item;
  const dur = (1.3 + (variant % 5) * 0.25).toFixed(2);
  const rot = (variant * 29) % 360;
  let anim = '';

  switch (mode) {
    case 'confetti':
      anim = `<circle cx="70" cy="40" r="4" fill="${accent}"><animate attributeName="cy" values="20;155" dur="${dur}s" repeatCount="indefinite"/><animate attributeName="opacity" values="1;0" dur="${dur}s" repeatCount="indefinite"/></circle>
      <rect x="140" y="25" width="7" height="7" rx="1.5" fill="#f3ecee" transform="rotate(${rot} 143 28)"><animate attributeName="y" values="15;160" dur="1.7s" repeatCount="indefinite"/></rect>
      <circle cx="210" cy="30" r="4.5" fill="${accent}"><animate attributeName="cy" values="25;155" dur="1.5s" repeatCount="indefinite"/></circle>`;
      break;
    case 'bars':
      anim = [0, 1, 2, 3, 4].map((i) => {
        const x = 86 + i * 24;
        const hMax = 44 + ((variant + i * 7) % 40);
        return `<rect x="${x}" y="68" width="12" height="32" rx="4" fill="${i % 2 === 0 ? accent : '#dcd2d6'}"><animate attributeName="height" values="18;${hMax};18" dur="${(0.85 + i * 0.14).toFixed(2)}s" repeatCount="indefinite"/><animate attributeName="y" values="92;${92 - hMax / 2};92" dur="${(0.85 + i * 0.14).toFixed(2)}s" repeatCount="indefinite"/></rect>`;
      }).join('');
      break;
    case 'speedlines':
      anim = [0, 1, 2, 3].map((i) => {
        const y = 42 + i * 24;
        return `<line x1="-40" y1="${y}" x2="70" y2="${y}" stroke="${accent}" stroke-width="2.5" stroke-linecap="round" opacity="0.8"><animate attributeName="x1" values="-60;290" dur="${(0.65 + i * 0.12).toFixed(2)}s" repeatCount="indefinite"/><animate attributeName="x2" values="40;380" dur="${(0.65 + i * 0.12).toFixed(2)}s" repeatCount="indefinite"/></line>`;
      }).join('');
      break;
    case 'rain':
      anim = [0, 1, 2, 3, 4].map((i) => {
        const x = 52 + i * 44;
        return `<line x1="${x}" y1="20" x2="${x - 8}" y2="42" stroke="${accent}" stroke-width="2" stroke-linecap="round"><animate attributeName="y1" values="10;150" dur="${(0.9 + i * 0.15).toFixed(2)}s" repeatCount="indefinite"/><animate attributeName="y2" values="28;168" dur="${(0.9 + i * 0.15).toFixed(2)}s" repeatCount="indefinite"/><animate attributeName="opacity" values="0.85;0" dur="${(0.9 + i * 0.15).toFixed(2)}s" repeatCount="indefinite"/></line>`;
      }).join('');
      break;
    case 'hearts':
      anim = `<path d="M140 108 C140 108 106 84 106 64 C106 53 115 46 125 46 C132 46 138 50 140 56 C142 50 148 46 155 46 C165 46 174 53 174 64 C174 84 140 108 140 108 Z" fill="${accent}"><animateTransform attributeName="transform" type="scale" additive="sum" values="1;1.14;1" dur="${dur}s" repeatCount="indefinite"/></path>`;
      break;
    case 'shockwave':
      anim = `<circle cx="140" cy="78" r="14" fill="none" stroke="${accent}" stroke-width="3"><animate attributeName="r" values="10;62" dur="${dur}s" repeatCount="indefinite"/><animate attributeName="opacity" values="0.95;0" dur="${dur}s" repeatCount="indefinite"/></circle>
      <circle cx="140" cy="78" r="9" fill="${accent}"/>`;
      break;
    case 'orbit':
      anim = `<circle cx="140" cy="78" r="38" fill="none" stroke="rgba(255,255,255,0.16)" stroke-width="1.5" stroke-dasharray="4 4"/>
      <g><circle cx="178" cy="78" r="7" fill="${accent}"/><animateTransform attributeName="transform" type="rotate" from="${rot} 140 78" to="${rot + 360} 140 78" dur="${dur}s" repeatCount="indefinite"/></g>`;
      break;
    case 'flame':
      anim = `<circle cx="140" cy="84" r="24" fill="${accent}" opacity="0.25"><animate attributeName="r" values="18;32;18" dur="0.9s" repeatCount="indefinite"/></circle>
      <polygon points="140,42 158,86 140,76 122,86" fill="${accent}"><animateTransform attributeName="transform" type="translate" values="0 2;0 -4;0 2" dur="0.7s" repeatCount="indefinite"/></polygon>`;
      break;
    case 'glitch':
      anim = `<rect x="78" y="64" width="124" height="24" rx="5" fill="none" stroke="${accent}" stroke-width="2"><animate attributeName="x" values="78;82;75;78" dur="0.8s" repeatCount="indefinite"/></rect>
      <line x1="64" y1="76" x2="216" y2="76" stroke="#f3ecee" stroke-width="1.5" opacity="0.5"><animate attributeName="y1" values="60;95;60" dur="1.2s" repeatCount="indefinite"/><animate attributeName="y2" values="60;95;60" dur="1.2s" repeatCount="indefinite"/></line>`;
      break;
    default:
      anim = `<circle cx="140" cy="78" r="22" fill="none" stroke="${accent}" stroke-width="2.5"><animate attributeName="r" values="14;42;14" dur="${dur}s" repeatCount="indefinite"/><animate attributeName="opacity" values="0.9;0.25;0.9" dur="${dur}s" repeatCount="indefinite"/></circle>
      <circle cx="140" cy="78" r="8" fill="${accent}"/>`;
  }

  const safeTitle = String(title).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  const safeCat = String(category).toUpperCase();
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 280 175" width="280" height="175"><rect width="280" height="175" rx="10" fill="${bg}"/>${anim}<text x="14" y="24" fill="${accent}" font-family="ui-monospace,monospace" font-size="10" font-weight="700" letter-spacing="1">${safeCat}</text><text x="14" y="156" fill="#ece4e7" font-family="system-ui,sans-serif" font-size="12" font-weight="600">${safeTitle}</text></svg>`;
  return `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`;
}

export function getGifDataUrl(item) {
  if (!item) return '';
  if (item.url) return item.url;
  if (URL_CACHE.has(item.id)) return URL_CACHE.get(item.id);
  const url = buildSvgMarkup(item);
  URL_CACHE.set(item.id, url);
  return url;
}

export const GIF_CATALOG = (() => {
  const list = [];
  let seq = 1;
  for (const category of GIF_CATEGORIES) {
    const spec = CATEGORY_SPECS[category];
    let idx = 0;
    for (const adj of spec.adjectives) {
      for (const noun of spec.nouns) {
        if (idx >= spec.count) break;
        const title = `${adj} ${noun}`;
        list.push({
          id: `gif_${category.toLowerCase()}_${seq}`,
          title,
          category,
          tags: [category.toLowerCase(), adj.toLowerCase(), noun.toLowerCase(), ...spec.tags],
          mode: spec.mode,
          accent: spec.accent,
          bg: spec.bg,
          variant: idx,
          license: 'CC0-1.0 / ThreadHub Original',
          attribution: `ThreadHub Motion · ${category} (CC0-1.0)`,
        });
        idx++;
        seq++;
      }
      if (idx >= spec.count) break;
    }
  }
  return list;
})();
