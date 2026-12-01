// ThreadHub — Shared Community Dataset (112 Discussions across 7 Categories)
// Clearly designated demonstration data inspired by public community discussion patterns (see RESEARCH-CONTENT-SOURCES.md).

import { REFERENCE_NOW, minsAgo, hoursAgo, daysAgo, makeGifSvg, makeAvatarSvg, THREADS_PART_A } from './data-threads-a.js';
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
  {
    id: 'u_maya',
    handle: 'maya_k',
    displayName: 'Maya Kapoor',
    nameColorId: 'champagne',
    avatar: makeAvatarSvg({ initials: 'MK', bg: '#211419', accent: '#e6c692' }),
    bio: 'Tactical RPG player, weekend trail hiker, and sucker for games under 20 hours.',
    specialty: 'Indie & Tactical RPGs',
    joinedAt: '2025-04-04',
    earnedBadges: ['curator'],
  },
  {
    id: 'u_ren',
    handle: 'ren_t',
    displayName: 'Ren Takahashi',
    nameColorId: 'mist-violet',
    avatar: makeAvatarSvg({ initials: 'RT', bg: '#16111e', accent: '#c6a8f4' }),
    bio: 'Late-night mecha and mystery anime fan hunting shows that actually finish cleanly.',
    specialty: 'Seasonal Anime & OVAs',
    joinedAt: '2025-04-19',
    earnedBadges: ['scribe'],
  },
  {
    id: 'u_claire',
    handle: 'claire_w',
    displayName: 'Claire Wu',
    nameColorId: 'mineral-sage',
    avatar: makeAvatarSvg({ initials: 'CW', bg: '#101a16', accent: '#90d4b0' }),
    bio: 'Half-marathon runner learning hypertrophy basics and simple meal prep.',
    specialty: 'Running & Gym Basics',
    joinedAt: '2025-05-02',
    earnedBadges: ['helper'],
  },
  {
    id: 'u_hana',
    handle: 'hana_b',
    displayName: 'Hana Baek',
    nameColorId: 'silk-ember',
    avatar: makeAvatarSvg({ initials: 'HB', bg: '#221216', accent: '#f48a8e' }),
    bio: 'Action manhwa reader, amateur ink sketcher, and collector of clean panel layouts.',
    specialty: 'Manhwa & Fight Panels',
    joinedAt: '2025-05-14',
    earnedBadges: ['curator'],
  },
  {
    id: 'u_darius',
    handle: 'darius_m',
    displayName: 'Darius Brooks',
    nameColorId: 'frost-slate',
    avatar: makeAvatarSvg({ initials: 'DB', bg: '#101720', accent: '#93c6f6' }),
    bio: 'Practical desk builder proving you do not need a $2,000 setup to stay comfortable.',
    specialty: 'Budget Setups & Audio',
    joinedAt: '2025-06-08',
    earnedBadges: ['helper'],
  },
  {
    id: 'u_leo',
    handle: 'leo_f',
    displayName: 'Leo Fernandez',
    nameColorId: 'soft-ochre',
    avatar: makeAvatarSvg({ initials: 'LF', bg: '#201610', accent: '#eca87c' }),
    bio: 'Hudless RPG explorer and weekend street photographer.',
    specialty: 'Open Worlds & Cameras',
    joinedAt: '2025-06-22',
    earnedBadges: ['curator'],
  },
  {
    id: 'u_noah',
    handle: 'noah_g',
    displayName: 'Noah Gallagher',
    nameColorId: 'velvet-rose',
    avatar: makeAvatarSvg({ initials: 'NG', bg: '#221017', accent: '#ee7d95' }),
    bio: 'Audiobook and web-serial binge reader who refuses to juggle 12 weekly chapters.',
    specialty: 'Serials & Audiobooks',
    joinedAt: '2025-07-11',
    earnedBadges: ['scribe'],
  },
  {
    id: 'u_chloe',
    handle: 'chloe_r',
    displayName: 'Chloe Rivera',
    nameColorId: 'default',
    avatar: makeAvatarSvg({ initials: 'CR', bg: '#181416', accent: '#eae2e5' }),
    bio: 'Slow-Thursday cook, thrift-store lamp restorer, and casual reader.',
    specialty: 'Everyday Life & Cooking',
    joinedAt: '2025-08-03',
    earnedBadges: ['curator'],
  },
];

// Development-only simulated moderator/administrator persona (never exposed in public signup)
export const DEMO_ADMIN_USER = {
  id: 'u_admin_demo',
  handle: 'staff_mod',
  displayName: 'Morgan Hale (Staff)',
  nameColorId: 'velvet-rose',
  avatar: makeAvatarSvg({ initials: 'MH', bg: '#2a0d16', accent: '#ee7d95' }),
  bio: 'Simulated administrator review state for testing feature/unfeature and moderation queue controls.',
  specialty: 'Community Stewardship (Demo)',
  joinedAt: '2024-02-01',
  earnedBadges: ['chronicler', 'curator'],
  isAdminDemo: true,
};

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

// Export helper mapping prototype dataset to the production database/seed.php JSON contract.
export function buildHydrogenSeedExport({ users = INITIAL_USERS, threads = INITIAL_THREADS, replies = INITIAL_REPLIES } = {}) {
  const catIdMap = {
    general: 1,
    gaming: 2,
    anime: 3,
    'web-novels': 4,
    fitness: 5,
    comics: 6,
    'tech-setup': 7,
  };
  const userIdMap = new Map();
  users.forEach((u, idx) => userIdMap.set(u.id, idx + 1));

  const replyIdMap = new Map();
  replies.forEach((r, idx) => replyIdMap.set(r.id, idx + 1));

  const toMysqlDate = (iso) => (iso ? new Date(iso).toISOString().slice(0, 19).replace('T', ' ') : null);

  return {
    schema_version: '2.0.0',
    users: users.map((u, idx) => ({
      id: idx + 1,
      username: u.handle,
      display_name: u.displayName,
      email: `${u.handle}@example.test`,
      password_hash: '$2y$12$demoPlaceholderHashNotForProductionUse00000000000000000',
      avatar_path: u.avatar,
      bio: u.bio,
      username_color: '#F3ECEE',
      reputation_xp: 0,
      session_version: 1,
      created_at: `${u.joinedAt || '2025-01-01'} 12:00:00`,
    })),
    threads: threads
      .filter((t) => !t.isDeleted)
      .map((t) => ({
        id: Number(t.id),
        user_id: userIdMap.get(t.userId) || 1,
        category_id: catIdMap[t.categoryId] || 1,
        title: t.title,
        content: t.content,
        media_path: t.mediaPath || null,
        media_kind: t.mediaKind || null,
        views: t.views || 0,
        is_solved: t.isSolved ? 1 : 0,
        is_featured: t.isFeatured ? 1 : 0,
        vote_score: t.score || 0,
        reply_count: replies.filter((r) => r.threadId === t.id && !r.isDeletedPlaceholder).length,
        created_at: toMysqlDate(t.createdAt),
        updated_at: toMysqlDate(t.updatedAt),
      })),
    replies: replies.map((r) => ({
      id: replyIdMap.get(r.id),
      thread_id: Number(r.threadId),
      user_id: userIdMap.get(r.userId) || 1,
      parent_id: r.parentId ? replyIdMap.get(r.parentId) || null : null,
      content: r.isDeletedPlaceholder ? null : r.content,
      media_path: r.mediaPath || null,
      media_kind: r.mediaKind || null,
      vote_score: r.score || 0,
      deleted_at: r.isDeletedPlaceholder ? toMysqlDate(r.createdAt) : null,
      created_at: toMysqlDate(r.createdAt),
      updated_at: toMysqlDate(r.updatedAt),
    })),
  };
}
