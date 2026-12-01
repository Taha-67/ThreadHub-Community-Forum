// ThreadHub — Shared Community Dataset (112 Discussions across 7 Categories)
// Clearly designated demonstration data inspired by public community discussion patterns (see RESEARCH-CONTENT-SOURCES.md).

import { REFERENCE_NOW, minsAgo, hoursAgo, daysAgo, makeGifSvg, THREADS_PART_A } from './data-threads-a.js';
import { THREADS_PART_B } from './data-threads-b.js';
import { INITIAL_REPLIES } from './data-replies.js';

export { REFERENCE_NOW, minsAgo, hoursAgo, daysAgo, makeGifSvg, INITIAL_REPLIES };

export const CATEGORIES = [
  {
    id: 'all',
    name: 'Everything',
    slug: 'all',
    shortDesc: 'All 7 community spaces chronologically and by activity',
  },
  {
    id: 'general',
    name: 'General',
    slug: 'general',
    shortDesc: 'Everyday stories, craft hobbies, rituals, reflections, and open questions',
  },
  {
    id: 'gaming',
    name: 'Gaming',
    slug: 'gaming',
    shortDesc: 'PC & console hardware, RPG world design, frame telemetry, and mechanics',
  },
  {
    id: 'anime',
    name: 'Anime',
    slug: 'anime',
    shortDesc: 'Key animation, seasonal standouts, soundtrack motifs, and adaptation pacing',
  },
  {
    id: 'web-novels',
    name: 'Web Novels',
    slug: 'web-novels',
    shortDesc: 'Serialized fiction, progression fantasy, translation nuance, and reading setups',
  },
  {
    id: 'fitness',
    name: 'Fitness',
    slug: 'fitness',
    shortDesc: 'Strength programming, Zone 2 endurance, garage setups, mobility, and recovery',
  },
  {
    id: 'comics',
    name: 'Comics',
    slug: 'comics',
    shortDesc: 'India ink craft, lettering rhythms, graphic noir, manga, and tactile print editions',
  },
  {
    id: 'tech-setup',
    name: 'Tech & Setup',
    slug: 'tech-setup',
    shortDesc: 'Workstations, mechanical keyboards, optics, SQLite/PostgreSQL systems, and UI typography',
  },
];

// Accessible WCAG AA tested handle hues designed cleanly for #000000 – #141114 surfaces
export const USERNAME_COLOR_PRESETS = [
  { id: 'default', name: 'Silver Bone', hex: '#EAE2E5', note: 'Balanced high-contrast neutral' },
  { id: 'velvet-rose', name: 'Oxblood Ruby', hex: '#D96574', note: 'Deep clearcoat garnet tint' },
  { id: 'silk-ember', name: 'Roasted Copper', hex: '#E28674', note: 'Warm metallic ember highlight' },
  { id: 'champagne', name: 'Champagne Gold', hex: '#E6C692', note: 'Editorial warm sand' },
  { id: 'mineral-sage', name: 'Mineral Sage', hex: '#90D4B0', note: 'Muted botanical green' },
  { id: 'frost-slate', name: 'Frost Slate', hex: '#93C6F6', note: 'Crushed steel blue' },
  { id: 'mist-violet', name: 'Mist Violet', hex: '#C6A8F4', note: 'Low-glare amethyst' },
  { id: 'soft-ochre', name: 'Soft Ochre', hex: '#ECA87C', note: 'Roasted terracotta tint' },
];

export const BADGE_DEFINITIONS = [
  {
    id: 'catalyst',
    label: 'Conversation Starter',
    description: 'Originated 8 or more active community threads.',
  },
  {
    id: 'scribe',
    label: 'Threaded Thinker',
    description: 'Contributes detailed replies with clear references and examples.',
  },
  {
    id: 'craftsman',
    label: 'High-Signal Contributor',
    description: 'Maintains strong positive standing from community feedback.',
  },
  {
    id: 'chronicler',
    label: 'Founding Year Member',
    description: 'Joined ThreadHub during the first inaugural season.',
  },
  {
    id: 'helper',
    label: 'Solution Partner',
    description: 'Participates actively in resolved technical and recommendation threads.',
  },
  {
    id: 'curator',
    label: 'Cross-Space Explorer',
    description: 'Engages meaningfully across 3 or more community categories.',
  },
];

export const INITIAL_USERS = [
  {
    id: 'u_alex',
    handle: 'alex',
    displayName: 'Alex Mercer',
    nameColorId: 'velvet-rose',
    avatar: '../../shared/assets/avatars/alex.jpg',
    bio: 'Detail-obsessed automotive finisher, systems architect, and weekend wrencher building quiet interfaces by night.',
    specialty: 'Automotive Finish & Systems',
    joinedAt: '2024-03-14',
    earnedBadges: ['catalyst', 'craftsman', 'chronicler', 'curator'],
  },
  {
    id: 'u_jordan',
    handle: 'jordan',
    displayName: 'Jordan Vance',
    nameColorId: 'champagne',
    avatar: '../../shared/assets/avatars/jordan.jpg',
    bio: 'Custom keyboard acoustic tinkerer, paint-depth nerd, and soundtrack collector with far too many spare springs.',
    specialty: 'Hardware & Acoustics',
    joinedAt: '2024-04-02',
    earnedBadges: ['scribe', 'craftsman', 'chronicler', 'curator'],
  },
  {
    id: 'u_mira',
    handle: 'mira',
    displayName: 'Mira Lin',
    nameColorId: 'mist-violet',
    avatar: '../../shared/assets/avatars/mira.jpg',
    bio: 'Interaction designer obsessed with reading comfort, small-press zines, Saturday gooseneck coffee, and CSS craft.',
    specialty: 'Editorial UI & Motion',
    joinedAt: '2024-04-18',
    earnedBadges: ['catalyst', 'scribe', 'chronicler', 'curator'],
  },
  {
    id: 'u_kael',
    handle: 'kael',
    displayName: 'Kaelen Cross',
    nameColorId: 'frost-slate',
    avatar: '../../shared/assets/avatars/kael.jpg',
    bio: 'Optical engineer, homelab caretaker, and deep-lore fantasy reader testing AR glass coatings and SQLite locks.',
    specialty: 'Optics & Storage',
    joinedAt: '2024-05-09',
    earnedBadges: ['scribe', 'helper', 'chronicler'],
  },
  {
    id: 'u_devon',
    handle: 'devon',
    displayName: 'Devon Sato',
    nameColorId: 'mineral-sage',
    avatar: '../../shared/assets/avatars/devon.jpg',
    bio: 'Database performance generalist, zero-HUD RPG explorer, and thoracic mobility evangelist.',
    specialty: 'Systems & Biomechanics',
    joinedAt: '2024-06-21',
    earnedBadges: ['scribe', 'helper', 'curator'],
  },
  {
    id: 'u_riley',
    handle: 'riley',
    displayName: 'Riley Hart',
    nameColorId: 'soft-ochre',
    avatar: '../../shared/assets/avatars/riley.jpg',
    bio: 'Night-owl frontend accessibility tester chasing calmer OLED palettes, fast morning nutrition, and unplugged walks.',
    specialty: 'A11y & Digital Print',
    joinedAt: '2024-08-12',
    earnedBadges: ['helper', 'curator', 'chronicler'],
  },
  {
    id: 'u_sam',
    handle: 'sam',
    displayName: 'Samir Patel',
    nameColorId: 'default',
    avatar: '../../shared/assets/avatars/sam.jpg',
    bio: 'Here for honest laughs, tabletop-adjacent controller durability checks, and unapologetic alarm-snooze debates.',
    specialty: 'Community & Gear',
    joinedAt: '2025-01-19',
    earnedBadges: ['catalyst', 'curator'],
  },
  {
    id: 'u_elena',
    handle: 'elena',
    displayName: 'Elena Costa',
    nameColorId: 'silk-ember',
    avatar: '../../shared/assets/avatars/elena.jpg',
    bio: 'Crime noir collector, watercolor slice-of-life reader, and fierce defender of quiet weekday PTO afternoons.',
    specialty: 'Noir Fiction & Print',
    joinedAt: '2024-09-05',
    earnedBadges: ['catalyst', 'scribe', 'curator'],
  },
  {
    id: 'u_tomas',
    handle: 'tomas',
    displayName: 'Tomas Novak',
    nameColorId: 'champagne',
    avatar: '../../shared/assets/avatars/tomas.jpg',
    bio: 'Graphic illustrator studying India-ink brushwork, OLED PC hardware builds, and structured deload training.',
    specialty: 'Ink Craft & PC Builds',
    joinedAt: '2024-10-14',
    earnedBadges: ['catalyst', 'craftsman', 'helper'],
  },
  {
    id: 'u_yuki',
    handle: 'yuki',
    displayName: 'Yuki Tanaka',
    nameColorId: 'velvet-rose',
    avatar: '../../shared/assets/avatars/yuki.jpg',
    bio: '2D keyframe enthusiast, bouldering regular, and chronic analyzer of quiet 12-second anime acting cuts.',
    specialty: 'Key Animation & Bouldering',
    joinedAt: '2024-11-28',
    earnedBadges: ['catalyst', 'scribe', 'craftsman'],
  },
  {
    id: 'u_marcus',
    handle: 'marcus',
    displayName: 'Marcus Vance',
    nameColorId: 'mineral-sage',
    avatar: '../../shared/assets/avatars/marcus.jpg',
    bio: '6 AM garage rack minimalist, hardcover comic reader, and fan of worlds that let architecture act as compass.',
    specialty: 'Strength & Open Worlds',
    joinedAt: '2025-02-07',
    earnedBadges: ['catalyst', 'helper'],
  },
  {
    id: 'u_nadia',
    handle: 'nadia',
    displayName: 'Nadia Karim',
    nameColorId: 'frost-slate',
    avatar: '../../shared/assets/avatars/nadia.jpg',
    bio: 'E-ink serial reader deep in 1,000-chapter epics, slow Zone 2 runner, and minimalist shell scripter.',
    specialty: 'Serial Fiction & Running',
    joinedAt: '2025-03-11',
    earnedBadges: ['catalyst', 'scribe', 'curator'],
  },
];

export const INITIAL_THREADS = [...THREADS_PART_A, ...THREADS_PART_B];

export const MOCK_GIFS = [
  {
    id: 'gif_clearcoat_sweep',
    title: 'Clearcoat Check',
    tags: ['craft', 'paint', 'reflection', 'car', 'pulse'],
    attribution: 'Simulated GIF · ThreadHub Craft Loop',
    url: makeGifSvg({
      title: 'Clearcoat Check',
      subtitle: 'Warm 3500K raking light pass',
      bg: '#110a0c',
      fg: '#ece4e7',
      accent: '#9d243b',
      mode: 'pulse',
    }),
  },
  {
    id: 'gif_spine_branch',
    title: 'Branch Elbow',
    tags: ['tree', 'thread', 'reply', 'diagram', 'connector'],
    attribution: 'Simulated GIF · ThreadHub Craft Loop',
    url: makeGifSvg({
      title: 'Branch Elbow',
      subtitle: 'Nested spine curve reveal',
      bg: '#0c090a',
      fg: '#ece4e7',
      accent: '#9d243b',
      mode: 'branch',
    }),
  },
  {
    id: 'gif_frame_pace',
    title: 'Frame Pace',
    tags: ['gaming', 'fps', 'oled', 'hardware', 'bars'],
    attribution: 'Simulated GIF · ThreadHub Hardware Metric',
    url: makeGifSvg({
      title: 'Frame Pace',
      subtitle: '11.1ms locked render cadence',
      bg: '#0f0c0e',
      fg: '#ece4e7',
      accent: '#9d243b',
      mode: 'bars',
    }),
  },
  {
    id: 'gif_aerobic_pulse',
    title: 'Aerobic Cadence',
    tags: ['fitness', 'running', 'zone2', 'heartrate', 'tempo'],
    attribution: 'Simulated GIF · ThreadHub Endurance Loop',
    url: makeGifSvg({
      title: 'Zone 2 Tempo',
      subtitle: 'Steady cardiac & cadence stability',
      bg: '#110b0d',
      fg: '#ece4e7',
      accent: '#9d243b',
      mode: 'pulse',
    }),
  },
  {
    id: 'gif_orbit_lore',
    title: 'Story Orbit',
    tags: ['web-novels', 'anime', 'arc', 'orbit', 'focus'],
    attribution: 'Simulated GIF · ThreadHub Story Diagram',
    url: makeGifSvg({
      title: 'Arc Progression',
      subtitle: 'Interconnected world threads',
      bg: '#0e0b0d',
      fg: '#ece4e7',
      accent: '#9d243b',
      mode: 'orbit',
    }),
  },
  {
    id: 'gif_switch_matrix',
    title: 'Switch Matrix',
    tags: ['keyboard', 'tech', 'setup', 'grid', 'keys'],
    attribution: 'Simulated GIF · ThreadHub Studio Grid',
    url: makeGifSvg({
      title: 'Key Scan',
      subtitle: 'Low-latency 1kHz tactile matrix',
      bg: '#0b090a',
      fg: '#ece4e7',
      accent: '#9d243b',
      mode: 'grid',
    }),
  },
  {
    id: 'gif_ink_rhythm',
    title: 'Ink Flow',
    tags: ['comics', 'anime', 'drawing', 'ink', 'sketch'],
    attribution: 'Simulated GIF · ThreadHub Studio Motion',
    url: makeGifSvg({
      title: 'Ink Cadence',
      subtitle: 'Brush taper & panel timing',
      bg: '#100c0d',
      fg: '#ece4e7',
      accent: '#9d243b',
      mode: 'wave',
    }),
  },
  {
    id: 'gif_night_focus',
    title: 'Deep Focus',
    tags: ['general', 'coffee', 'reading', 'calm', 'late-night'],
    attribution: 'Simulated GIF · ThreadHub Studio Motion',
    url: makeGifSvg({
      title: 'Night Session',
      subtitle: 'Low-glare obsidian rhythm',
      bg: '#0a0809',
      fg: '#ece4e7',
      accent: '#9d243b',
      mode: 'bars',
    }),
  },
];

export const EMOJI_GROUPS = [
  {
    label: 'Reactions',
    items: ['👏', '🔥', '💯', '👀', '🤔', '😂', '🙏', '✨', '🫡', '❤️', '🥳', '🎯'],
  },
  {
    label: 'Community & Hobbies',
    items: ['🎮', '📚', '🏋️', '🎨', '⌨️', '☕', '🖋️', '🎬', '🎧', '🧩', '🧪', '🏁'],
  },
  {
    label: 'Feedback',
    items: ['✅', '⚡', '💡', '🔧', '📌', '🛡️', '🧵', '🗺️', '⏳', '👍', '👎', '🔖'],
  },
];

export const INITIAL_VOTES_BY_USER = {
  u_riley: {
    'thread:101': 1,
    'thread:301': 1,
    'thread:704': 1,
    'reply:r_101_1': 1,
    'reply:r_703_1': 1,
  },
  u_alex: {
    'thread:201': 1,
    'thread:701': 1,
    'reply:r_101_2': 1,
    'reply:r_101_8': 1,
  },
};

export const INITIAL_SAVES_BY_USER = {
  u_riley: [101, 201, 301, 401, 601, 704],
  u_alex: [201, 501, 602, 701, 703],
};
