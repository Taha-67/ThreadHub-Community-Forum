import { stat, writeFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import {
  CATEGORIES, INITIAL_USERS, INITIAL_THREADS, INITIAL_REPLIES, INITIAL_SAVES_BY_USER,
  INITIAL_VOTES_BY_USER, USERNAME_COLOR_PRESETS,
} from '../frontend/prototype/shared/mock-data.js';

const [outputPath, ...extraArgs] = process.argv.slice(2);
if (!outputPath || extraArgs.length) {
  throw new Error('Use node database/prepare-community.mjs <output-path>.');
}

const userIds = new Map(INITIAL_USERS.map((user, index) => [user.id, index + 1]));
const categoryIds = new Map(CATEGORIES.filter((category) => category.id !== 'all')
  .map((category, index) => [category.id, index + 1]));
const replyIds = new Map(INITIAL_REPLIES.map((reply, index) => [reply.id, reply.fixtureId ?? index + 1]));
const threadIds = new Set(INITIAL_THREADS.map((thread) => thread.id));
const byReplyKey = new Map(INITIAL_REPLIES.map((reply) => [reply.id, reply]));
const colors = new Map(USERNAME_COLOR_PRESETS.map((preset) => [preset.id, preset.hex]));
const fixtureDate = '2026-11-30 10:00:00';
const mysqlDate = (value) => value ? new Date(value).toISOString().slice(0, 19).replace('T', ' ') : null;

if (userIds.size !== INITIAL_USERS.length || replyIds.size !== INITIAL_REPLIES.length
    || new Set(replyIds.values()).size !== replyIds.size
    || threadIds.size !== INITIAL_THREADS.length || categoryIds.size !== 7) {
  throw new Error('The community fixtures have duplicate identifiers or missing categories.');
}

function requiredId(ids, key) {
  if (!ids.has(key)) throw new Error(`Unknown community fixture ${key}.`);
  return ids.get(key);
}

async function bundledMedia(path) {
  if (!path) return null;
  const match = /^\.\.\/\.\.\/(shared\/assets\/(?:[a-z]+\/)?[a-z0-9_-]+\.(?:jpg|jpeg|png|webp|gif))$/i.exec(path);
  if (!match) throw new Error(`Expected a bundled media path, received ${path.slice(0, 100)}.`);
  const asset = new URL(`../frontend/prototype/${match[1]}`, import.meta.url);
  if (!(await stat(fileURLToPath(asset))).isFile()) throw new Error(`Missing media ${match[1]}.`);
  return `frontend/prototype/${match[1]}`;
}

const replies = await Promise.all(INITIAL_REPLIES.map(async (reply) => {
  if (!threadIds.has(reply.threadId) || (reply.parentId && byReplyKey.get(reply.parentId)?.threadId !== reply.threadId)) {
    throw new Error(`Invalid discussion or parent for reply ${reply.id}.`);
  }
  const deleted = reply.isDeletedPlaceholder;
  return {
    id: requiredId(replyIds, reply.id),
    thread_id: reply.threadId,
    user_id: requiredId(userIds, deleted && !reply.userId ? 'u_alex' : reply.userId),
    parent_id: reply.parentId ? requiredId(replyIds, reply.parentId) : null,
    content: deleted ? null : reply.content,
    media_path: deleted ? null : await bundledMedia(reply.mediaPath),
    media_kind: deleted ? null : reply.mediaKind === 'gif' ? 'gif_upload' : reply.mediaKind,
    vote_score: reply.score,
    deleted_at: deleted ? mysqlDate(reply.createdAt) : null,
    created_at: mysqlDate(reply.createdAt),
    updated_at: mysqlDate(reply.updatedAt),
  };
}));
const activeReplies = replies.filter((reply) => reply.deleted_at === null);

const threads = await Promise.all(INITIAL_THREADS.map(async (thread) => ({
  id: thread.id,
  user_id: requiredId(userIds, thread.userId),
  category_id: requiredId(categoryIds, thread.categoryId),
  title: thread.title,
  content: thread.content,
  media_path: await bundledMedia(thread.mediaPath),
  media_kind: thread.mediaKind,
  views: thread.views,
  is_solved: Number(thread.isSolved),
  is_featured: Number(thread.isFeatured),
  vote_score: thread.score,
  reply_count: activeReplies.filter((reply) => reply.thread_id === thread.id).length,
  created_at: mysqlDate(thread.createdAt),
  updated_at: mysqlDate(thread.updatedAt),
  tags: thread.tags ?? [],
})));

const threadVotes = [];
const replyVotes = [];
for (const [user, votes] of Object.entries(INITIAL_VOTES_BY_USER)) {
  const userId = requiredId(userIds, user);
  for (const [key, value] of Object.entries(votes)) {
    const [type, target] = key.split(':');
    if (type === 'reply') {
      replyVotes.push({ user_id: userId, reply_id: requiredId(replyIds, target), value });
    } else if (type === 'thread' && threadIds.has(Number(target))) {
      threadVotes.push({ user_id: userId, thread_id: Number(target), value });
    } else {
      throw new Error(`Invalid community vote target ${key}.`);
    }
  }
}

const savedPosts = Object.entries(INITIAL_SAVES_BY_USER).flatMap(([user, saved]) => saved.map((threadId) => {
  if (!threadIds.has(threadId)) throw new Error(`Invalid saved discussion ${threadId}.`);
  return { user_id: requiredId(userIds, user), thread_id: threadId, created_at: fixtureDate };
}));

const reputationEvents = [
  ...threads.map((thread) => ({
    user_id: thread.user_id, event_type: 'thread_created', source_type: 'thread',
    source_id: thread.id, context_thread_id: thread.id, delta_xp: 50, created_at: thread.created_at,
  })),
  ...activeReplies.filter((reply) => reply.content.replace(/\s/gu, '').length >= 10).map((reply) => ({
    user_id: reply.user_id, event_type: 'reply_created', source_type: 'reply',
    source_id: reply.id, context_thread_id: reply.thread_id, delta_xp: 20, created_at: reply.created_at,
  })),
];

const users = await Promise.all(INITIAL_USERS.map(async (user) => {
  const id = requiredId(userIds, user.id);
  return {
    id,
    username: user.handle,
    display_name: user.displayName,
    email: `${user.handle}@example.test`,
    avatar_path: user.avatar?.startsWith('data:') ? null : await bundledMedia(user.avatar),
    bio: user.bio,
    username_color: colors.get(user.nameColorId) ?? '#F3ECEE',
    reputation_xp: reputationEvents.filter((event) => event.user_id === id).reduce((sum, event) => sum + event.delta_xp, 0),
    session_version: 1,
    created_at: `${user.joinedAt} 12:00:00`,
  };
}));

const userBadges = users.flatMap((user) => {
  const authored = threads.filter((thread) => thread.user_id === user.id);
  const contributed = activeReplies.filter((reply) => reply.user_id === user.id);
  const badges = [];
  if (authored.length) badges.push('first-thread');
  if (contributed.length >= 5) badges.push('active-replier');
  if (authored.some((thread) => thread.is_solved)) badges.push('problem-solver');
  if (user.reputation_xp >= 100) badges.push('rising-member');
  if (user.reputation_xp >= 500) badges.push('veteran-member');
  if ([...authored, ...contributed].some((post) => post.vote_score > 0)) badges.push('helpful-voice');
  return badges.map((slug) => ({ user_id: user.id, badge_slug: slug, awarded_at: fixtureDate }));
});

const data = {
  schema_version: '2.0.0',
  note: 'Original fictional demonstration content. Fixture accounts have no login or recovery credentials.',
  users, threads, replies,
  thread_votes: threadVotes, reply_votes: replyVotes, saved_posts: savedPosts,
  reputation_events: reputationEvents, user_badges: userBadges, user_preferences: [],
};

await writeFile(outputPath, JSON.stringify(data, null, 2) + '\n', { flag: 'wx' });
console.log(`Prepared ${users.length} profiles, ${threads.length} discussions, and ${replies.length} replies (${activeReplies.length} active).`);
