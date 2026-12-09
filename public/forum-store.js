import { GIF_CATALOG } from './ui/shared/gif-catalog.js';

const knownViews = ['feed', 'thread', 'profile', 'featured', 'solved', 'saved', 'my-posts', 'rules', 'moderation'];
const localKey = 'threadhub:forum:preferences';
const date = (value) => value ? value.replace(' ', 'T').replace(/(?<=\d\d:\d\d:\d\d)$/, 'Z') : null;
const blankPage = { items: [], totalCount: 0, page: 1, totalPages: 1, perPage: 20 };
const alertText = { reply: 'replied to your discussion', mention: 'mentioned you', upvote: 'upvoted your post', badge: 'New badge earned' };
const gifByFile = new Map(GIF_CATALOG.map((gif) => [gif.url.split('/').pop(), gif]));
const sorts = { recent: 'latest', top: 'top', discussed: 'most_replied' };

function getGuestPrefs() {
  try {
    return JSON.parse(localStorage.getItem(localKey) || '{}') ?? {};
  } catch {
    return {};
  }
}

function toPage(data, map) {
  const p = data?.pagination ?? {};
  return {
    items: (data?.items ?? []).map(map),
    totalCount: p.total_items ?? 0,
    page: p.page ?? 1,
    totalPages: p.total_pages ?? 1,
    perPage: p.per_page ?? 20,
  };
}

function attachmentMetadata(row) {
  const gif = row.media_path?.startsWith('bundled:shared/assets/gifs/')
    ? gifByFile.get(row.media_path.split('/').pop()) : null;
  return {
    mediaPath: row.media_url,
    mediaKind: row.media_kind?.startsWith('gif') ? 'gif' : row.media_kind,
    mediaAlt: gif?.title ?? '',
    mediaAttribution: gif?.attribution ?? null,
  };
}

function uploadForm(fields, mediaPath, existing, inputName = 'media') {
  const form = new FormData();
  for (const [key, value] of Object.entries(fields)) {
    if (value !== null && value !== undefined) form.set(key, String(value));
  }
  if (mediaPath && mediaPath !== existing) {
    const preview = /^data:(image\/(?:jpeg|png|webp|gif));base64,([\s\S]+)$/.exec(mediaPath);
    if (preview) {
      const [, mime, encoded] = preview;
      const bytes = Uint8Array.from(atob(encoded), (character) => character.charCodeAt(0));
      const blob = new Blob([bytes], { type: mime });
      const ext = mime.split('/')[1];
      form.set(inputName, blob, `attachment.${ext}`);
    } else {
      const file = new URL(mediaPath, location.href).pathname.split('/').pop();
      const gif = gifByFile.get(file);
      if (gif && inputName === 'media') form.set('catalog_gif', gif.id);
    }
  }
  return form;
}

export async function createForumStore({ root, initialView, initialThread, initialUser, passwordMinLength }) {
  const base = new URL(root, location.origin);
  let csrf;
  let viewer = null;
  let palette = [];
  const users = new Map();
  const threads = new Map();
  const userProfiles = new Map();
  const subscribers = new Set();
  const drafts = new Map();
  const allCategory = { id: 'all', slug: 'all', name: 'Everything', shortDesc: 'All discussions' };
  let categories = [allCategory];
  let activeThreads = [];
  let relatedThreads = [];
  let contributors = [];
  let community = { totalThreads: 0, totalReplies: 0, solvedThreads: 0, featuredThreads: 0, totalViews: 0, memberCount: 0, categoryCounts: {} };
  let feed = blankPage;
  let replies = [];
  let replyTree = [];
  let notifications = [];
  let unreadCount = 0;
  let activeThread = null;
  let activity = { threads: blankPage, replies: blankPage };
  let toastTimer;
  let navigation = 0;
  let previousFeed = null;
  let sessionCheck;
  const state = {
    isProduction: true,
    role: 'guest', view: 'feed', selectedThreadId: null, viewedProfileUserId: null,
    categoryFilter: 'all', tagFilter: null, searchQuery: '', page: 1,
    feedSort: 'recent', commentSort: 'top', profileFilterType: 'all', profileSort: 'recent',
    theme: 'oled', leftSidebarCollapsed: false, rightSidebarCollapsed: false,
    collapsedBranches: new Set(), expandedMoreBranches: new Set(),
    activeComposer: null, highlightedReplyId: null, pendingAuthAction: null,
    toastMessage: '', profileStudioAutoOpen: false, loading: false, error: '',
  };

  async function request(path, query = {}, body) {
    const url = new URL(path, base);
    for (const [key, value] of Object.entries(query)) {
      if (value !== null && value !== undefined && value !== '') url.searchParams.set(key, value);
    }
    const headers = { Accept: 'application/json' };
    if (body) headers['X-CSRF-Token'] = csrf;
    if (body && !(body instanceof FormData)) headers['Content-Type'] = 'application/json';
    const response = await fetch(url, {
      method: body ? 'POST' : 'GET', headers, cache: 'no-store',
      body: body instanceof FormData ? body : body ? JSON.stringify(body) : undefined,
    });
    const payload = await response.json().catch(() => null);
    if (!response.ok || !payload?.ok) {
      const message = Object.values(payload?.errors ?? {})[0] ?? payload?.error ?? 'ThreadHub could not complete the request.';
      throw Object.assign(new Error(message), { status: response.status });
    }
    return payload.data;
  }
  const api = (name, query, body) => request(`api/${name}.php`, query, body);
  const post = (name, body) => api(name, {}, body);

  function member(row) {
    if (!row?.id) return null;
    const id = String(row.id);
    const known = users.get(id) ?? {};
    const color = row.username_color ?? known.colorHex;
    const user = {
      ...known, id, username: row.username, handle: row.username,
      displayName: row.display_name ?? row.username,
      avatar: row.avatar_url ?? null, colorHex: color,
      nameColorId: color ?? 'default', xp: row.reputation_xp ?? known.xp ?? 0,
      bio: row.bio ?? known.bio ?? '', joinedAt: date(row.created_at) ?? known.joinedAt,
      threadCount: row.thread_count ?? known.threadCount, replyCount: row.reply_count ?? known.replyCount,
    };
    users.set(id, user);
    return user;
  }

  const category = (row) => ({
    id: row.slug, slug: row.slug, dbId: row.id, name: row.name,
    accent: row.accent_color, color: row.accent_color,
    shortDesc: row.description ?? '', description: row.description ?? '',
    count: row.thread_count ?? 0,
  });

  function thread(row) {
    const author = member(row.author);
    const item = {
      ...attachmentMetadata(row),
      id: Number(row.id), title: row.title, content: row.content ?? '',
      categoryId: row.category?.slug ?? state.categoryFilter, userId: author?.id,
      tags: row.tags ?? [], score: row.score ?? row.vote_score ?? 0,
      views: row.views ?? 0, replyCount: row.reply_count ?? 0,
      userVote: row.user_vote ?? 0, isSaved: Boolean(row.is_saved),
      isSolved: Boolean(row.is_solved), isFeatured: Boolean(row.is_featured),
      createdAt: date(row.created_at), updatedAt: date(row.updated_at),
    };
    if (author) threads.set(item.id, item);
    return item;
  }

  function reply(row) {
    return {
      ...attachmentMetadata(row),
      id: String(row.id), threadId: Number(row.thread_id), parentId: row.parent_id ? String(row.parent_id) : null,
      userId: member(row.author)?.id, isDeletedPlaceholder: Boolean(row.is_deleted),
      content: row.content ?? '', score: row.score ?? 0, userVote: row.user_vote ?? 0,
      descendantCount: row.descendant_count ?? 0, createdAt: date(row.created_at), updatedAt: date(row.updated_at),
      children: row.children?.map(reply) ?? [], depth: row.depth ?? 0,
      threadTitle: row.thread_title, categoryId: row.category?.slug,
    };
  }

  function applyPrefs(prefs) {
    state.theme = ['oled', 'dark', 'light', 'system'].includes(prefs.theme) ? prefs.theme : 'oled';
    state.leftSidebarCollapsed = prefs.left_sidebar_collapsed === true;
    state.rightSidebarCollapsed = prefs.right_sidebar_collapsed === true;
  }

  function applyCommunity(data) {
    categories = [allCategory, ...data.categories.map(category)];
    const stats = data.communityStats;
    contributors = (data.categoryContext?.top_contributors ?? stats.top_contributors).map(member);
    community = {
      totalThreads: stats.total_threads, totalReplies: stats.total_active_replies, solvedThreads: stats.total_solved_threads,
      featuredThreads: stats.total_featured_threads, totalViews: stats.total_community_views, memberCount: stats.total_members,
      categoryCounts: { all: stats.total_threads, ...Object.fromEntries(categories.slice(1).map((cat) => [cat.id, cat.count])) },
    };
    activeThreads = data.active.map(thread);
  }

  function applyNotifications(data) {
    unreadCount = data.unread_count;
    notifications = data.items.map((row) => {
      const actor = member(row.actor);
      return {
        id: row.id, type: row.type, actorId: actor?.id, threadId: row.thread_id,
        replyId: row.reply_id === null ? null : String(row.reply_id),
        title: actor ? `${actor.displayName} ${alertText[row.type]}` : alertText[row.type],
        excerpt: row.excerpt || row.title, isRead: row.is_read, createdAt: date(row.created_at),
      };
    });
  }

  function emit() {
    for (const listener of subscribers) listener(snapshot());
  }
  function snapshot() {
    return { ...state, currentUser: viewer, activeThread, myReplies: activity.replies.items };
  }
  function showToast(message) {
    state.toastMessage = message;
    clearTimeout(toastTimer);
    emit();
    toastTimer = setTimeout(() => { state.toastMessage = ''; emit(); }, 4200);
  }
  function href(view, values = {}) {
    const params = new URLSearchParams();
    if (view !== 'feed') params.set('view', view);
    Object.entries(values).forEach(([key, val]) => { if (val && val !== 'all') params.set(key, val); });
    return base.pathname + (params.size ? '?' + params : '');
  }
  function routeFromLocation({ legacy = false } = {}) {
    const p = new URLSearchParams(location.search);
    const view = p.get('view') || (legacy && initialView) || 'feed';
    state.view = knownViews.includes(view) ? view : 'feed';
    state.selectedThreadId = Number(p.get('thread') || (legacy && initialThread)) || null;
    state.viewedProfileUserId = p.get('user') || (legacy && initialUser) || viewer?.id || null;
    state.categoryFilter = p.get('cat') || p.get('category') || 'all';
    state.tagFilter = p.get('tag');
    state.searchQuery = p.get('q') ?? '';
    state.page = Math.max(1, Number(p.get('page')) || 1);
    state.feedSort = Object.hasOwn(sorts, p.get('sort')) ? p.get('sort') : 'recent';
    state.highlightedReplyId = /^#(?:comment|reply)-(\d+)$/.exec(location.hash)?.[1] ?? null;
  }
  function routeHref() {
    return href(state.view, {
      cat: state.categoryFilter, tag: state.tagFilter, q: state.searchQuery,
      page: state.page > 1 ? state.page : null, sort: state.feedSort !== 'recent' ? state.feedSort : null,
      thread: state.view === 'thread' ? state.selectedThreadId : null,
      user: state.view === 'profile' ? users.get(state.viewedProfileUserId)?.handle ?? state.viewedProfileUserId : null,
    });
  }
  async function session(data) {
    const next = data ?? await api('auth');
    const nextViewer = member(next.user);
    if (viewer && viewer.id !== nextViewer?.id) {
      drafts.clear();
      threads.clear();
      userProfiles.clear();
      activity = { threads: blankPage, replies: blankPage };
      applyNotifications({ items: [], unread_count: 0 });
      state.activeComposer = null;
      state.pendingAuthAction = null;
    }
    csrf = next.csrf_token;
    viewer = nextViewer;
    state.role = next.user?.role ?? (viewer ? 'member' : 'guest');
    if (next.palette) palette = Object.values(next.palette.username_colors).map((p) => ({ id: p.hex, hex: p.hex, name: p.label }));
    if (viewer) {
      const [prefs, inbox] = await Promise.allSettled([api('preferences'), api('notifications')]);
      if (viewer !== nextViewer) return;
      if (prefs.status === 'fulfilled') applyPrefs(prefs.value);
      else applyPrefs({});
      if (inbox.status === 'fulfilled') applyNotifications(inbox.value);
    } else {
      applyPrefs(getGuestPrefs());
      applyNotifications({ items: [], unread_count: 0 });
    }
  }

  function recheckSession() {
    sessionCheck ??= (async () => {
      const previousCsrf = csrf;
      const next = await api('auth');
      if (previousCsrf !== csrf) return null;
      const nextId = next.user ? String(next.user.id) : undefined;
      const nextRole = next.user?.role ?? (nextId ? 'member' : 'guest');
      csrf = next.csrf_token;
      if (viewer?.id === nextId && state.role === nextRole) return false;

      await session(next);
      const needsMember = ['saved', 'my-posts'].includes(state.view);
      const needsAdmin = state.view === 'moderation';
      if ((needsMember && !viewer) || (needsAdmin && state.role !== 'admin')) {
        await navigate({ view: 'feed', page: 1 }, { replace: true });
      } else {
        await load();
      }
      if (!viewer) showToast('Your session ended. Log in to continue.');
      return true;
    })().catch(() => null).finally(() => { sessionCheck = null; });
    return sessionCheck;
  }

  async function load({ countView = false, background = false } = {}) {
    const current = ++navigation;
    const route = { ...state };
    if (!background) {
      state.loading = true;
      state.error = '';
      emit();
    }
    try {
      const isDiscussion = route.view === 'thread';
      const showProfile = route.view === 'profile';
      const backedFeed = ['feed', 'featured', 'solved', 'moderation'].includes(route.view);
      const query = {
        category: route.categoryFilter, tag: route.tagFilter, q: route.searchQuery,
        sort: sorts[route.feedSort], page: route.page,
        featured: route.view === 'featured' ? 1 : null, status: route.view === 'solved' ? 'solved' : null,
      };
      const feedRequest = api('threads', backedFeed ? query : { category: route.categoryFilter });
      const numericUser = /^\d+$/.test(route.viewedProfileUserId ?? '');
      let viewRequest;
      if (isDiscussion) {
        viewRequest = api('threads', { id: route.selectedThreadId || 'invalid', count_view: Number(countView), reply_sort: route.commentSort === 'old' ? 'oldest' : route.commentSort });
      } else if (showProfile) {
        const target = numericUser ? { id: route.viewedProfileUserId } : { u: route.viewedProfileUserId };
        viewRequest = api('profile', { ...target, tab: 'all' });
      } else if (route.view === 'saved' || route.view === 'my-posts') {
        viewRequest = api(route.view === 'saved' ? 'save' : 'my-posts', { page: route.page });
      }
      const [feedPayload, detail] = await Promise.all([feedRequest, viewRequest]);
      if (current !== navigation) return false;
      applyCommunity(feedPayload);
      if (detail && isDiscussion) {
        activeThread = thread(detail.thread);
        member(detail.threadContext.author);
        replies = detail.replies.flat.map(reply);
        replyTree = detail.replies.tree.map(reply);
        relatedThreads = detail.threadContext.related_threads.map((row) => thread({ ...row, category: detail.thread.category }));
      } else if (detail && showProfile) {
        const profile = member(detail.profile);
        userProfiles.set(profile.id, detail.profile);
        state.viewedProfileUserId = profile.id;
        activity = { threads: toPage(detail.threads, thread), replies: toPage(detail.replies, reply) };
      }
      if (route.view === 'my-posts') {
        const ownThreads = toPage(detail.threads, thread);
        const ownReplies = toPage(detail.replies, reply);
        const totalPages = Math.max(ownThreads.totalPages, ownReplies.totalPages);
        const page = Math.min(route.page, totalPages);
        activity = {
          threads: { ...ownThreads, items: ownThreads.page === page ? ownThreads.items : [] },
          replies: { ...ownReplies, items: ownReplies.page === page ? ownReplies.items : [] },
        };
        feed = { ...activity.threads, totalCount: ownThreads.totalCount + ownReplies.totalCount, page, totalPages };
      } else {
        feed = toPage(route.view === 'saved' ? detail : feedPayload.feed, thread);
      }
      if (!isDiscussion) activeThread = null;
      if (['saved', 'my-posts'].includes(route.view) || backedFeed) state.page = feed.page;
      state.error = '';
      return true;
    } catch (error) {
      if (current !== navigation) return false;
      if (!background) {
        state.error = error.message;
        activeThread = null;
        feed = blankPage;
      }
      return false;
    } finally {
      if (current === navigation) {
        state.loading = false;
        emit();
      }
    }
  }

  async function navigate(patch, { replace = false, scroll = true } = {}) {
    Object.assign(state, patch);
    history[replace ? 'replaceState' : 'pushState']({}, '', routeHref());
    if (scroll) window.scrollTo(0, 0);
    return load({ countView: state.view === 'thread' });
  }
  async function selectThread(id) {
    if (state.view === 'feed' || state.view === 'featured' || state.view === 'solved') {
      previousFeed = { route: routeHref(), y: scrollY };
    }
    return navigate({
      view: 'thread', selectedThreadId: Number(id), activeComposer: null, highlightedReplyId: null,
      collapsedBranches: new Set(), expandedMoreBranches: new Set(),
    });
  }
  function jumpToReply(id) {
    const key = String(id);
    const selected = replies.find((item) => item.id === key);
    if (!selected) return;
    const expand = (parent) => {
      state.expandedMoreBranches.add(`${state.selectedThreadId}:${parent ?? 'root'}`);
      if (!parent) return;
      state.collapsedBranches.delete(parent);
      expand(replies.find((item) => item.id === parent)?.parentId);
    };
    expand(selected.parentId);
    state.highlightedReplyId = key;
    history.replaceState({}, '', routeHref() + '#comment-' + key);
    emit();
    requestAnimationFrame(() => document.getElementById('comment-' + key)?.scrollIntoView({ block: 'center' }));
  }
  function openProfile(id, options = {}) {
    return navigate({ view: 'profile', viewedProfileUserId: String(id), page: 1, profileStudioAutoOpen: Boolean(options.openStudio) });
  }
  async function mutate(action, after, message) {
    if (!viewer) return { ok: false, requiresAuth: true, error: 'Log in to continue.' };
    try {
      const data = await action();
      await after?.(data);
      if (message) showToast(message);
      return { ok: true, data };
    } catch (error) {
      if ([401, 403].includes(error.status) && await recheckSession()) {
        return {
          ok: false,
          error: viewer ? 'Your account changed. Review the page and try again.' : 'Your session ended. Log in to continue.',
        };
      }
      return { ok: false, error: error.message, requiresAuth: error.status === 401 };
    }
  }
  function background() { return load({ background: true }); }
  async function feedback(result) {
    const value = await result;
    if (value.error && !value.requiresAuth) showToast(value.error);
    return value;
  }
  function savePreference(key, value) {
    if (!viewer) {
      const next = { ...getGuestPrefs(), [key]: value };
      try { localStorage.setItem(localKey, JSON.stringify(next)); } catch {}
      applyPrefs(next);
      emit();
      return;
    }
    return feedback(mutate(() => post('preferences', { [key]: value }), (prefs) => { applyPrefs(prefs); emit(); }));
  }
  function getUserStats(id) {
    const profile = userProfiles.get(id);
    const cached = users.get(id);
    const stats = profile?.stats;
    const xp = profile?.reputation_xp ?? cached?.xp ?? 0;
    return {
      xp, threadCount: stats?.thread_count ?? cached?.threadCount ?? 0,
      replyCount: stats?.reply_count ?? cached?.replyCount ?? 0,
      solvedAuthored: stats?.solved_thread_count ?? 0, netScore: stats?.total_score ?? 0,
      categoriesUsed: stats?.category_count,
      badges: (profile?.badges ?? []).map((b) => ({ id: b.slug, label: b.name, description: b.description })),
      tierLabel: xp >= 700 ? 'Luminance Steward' : xp >= 500 ? 'Senior Chronicler' : xp >= 300 ? 'Regular Builder' : 'Contributor',
    };
  }
  async function refreshProfile(id) {
    if (userProfiles.has(String(id))) return;
    try {
      const detail = await api('profile', { id, tab: 'summary' });
      member(detail.profile);
      userProfiles.set(String(id), detail.profile);
    } catch {
      // The hovercard still has the available public author information.
    }
  }
  function getUserActivity(_id, { type = 'all', sort = 'recent' } = {}) {
    const items = [];
    if (type !== 'replies') items.push(...activity.threads.items.map((t) => ({ ...t, kind: 'thread', threadId: t.id, excerpt: t.content })));
    if (type !== 'threads') items.push(...activity.replies.items.map((r) => ({ ...r, kind: 'reply', replyId: r.id, excerpt: r.content })));
    return items.sort((a, b) => sort === 'top' ? b.score - a.score : sort === 'oldest'
      ? new Date(a.createdAt) - new Date(b.createdAt) : new Date(b.createdAt) - new Date(a.createdAt));
  }
  async function authResult(action) {
    try {
      const result = await action();
      return { ok: true, ...result };
    } catch (error) {
      return { ok: false, error: error.message };
    }
  }
  async function login({ identifier, password }) {
    return authResult(async () => {
      await session(await post('auth', { action: 'login', identity: identifier, password }));
      await background();
      showToast(`Signed in as @${viewer.handle}`);
    });
  }
  async function register({ handle, displayName, email, password }) {
    return authResult(async () => {
      await post('auth', { action: 'register', username: handle, display_name: displayName, email, password, password_confirm: password });
      const result = await login({ identifier: handle, password });
      if (!result.ok) throw new Error('Account created. Log in with your new credentials.');
    });
  }
  async function updateInbox(data) {
    const before = JSON.stringify(notifications);
    const previousUnreadCount = unreadCount;
    applyNotifications(data);
    if (previousUnreadCount !== unreadCount || before !== JSON.stringify(notifications)) emit();
  }
  function refreshNotifications() {
    const recipient = viewer;
    if (!recipient) return Promise.resolve();
    return api('notifications').then((data) => {
      if (viewer === recipient) return updateInbox(data);
    }).catch((error) => {
      if (error.status === 401) return recheckSession();
    });
  }
  function updateThreadPayload(action, id, payload) {
    return mutate(() => post('threads', uploadForm({
      action, thread_id: id, title: payload.title, content: payload.content,
      category_id: categories.find((cat) => cat.slug === payload.categoryId)?.dbId,
      tags: payload.tags.join(','), remove_media: action === 'update' && !payload.mediaPath ? 1 : 0,
    }, payload.mediaPath, threads.get(Number(id))?.mediaPath)), action === 'create'
      ? (data) => selectThread(data.id) : background, action === 'create' ? 'Discussion published' : 'Discussion updated');
  }
  function updateReplyPayload(action, id, payload) {
    return mutate(() => post('replies', uploadForm({
      action, reply_id: id, thread_id: payload.threadId, parent_id: payload.parentId,
      content: payload.content, remove_media: action === 'edit' && !payload.mediaPath ? 1 : 0,
    }, payload.mediaPath, replies.find((item) => item.id === String(id))?.mediaPath)), async (data) => {
      drafts.delete(payload.draftKey);
      state.activeComposer = null;
      await background();
      jumpToReply(data.id);
    }, action === 'create' ? 'Reply posted' : 'Reply updated');
  }
  function deleteThread(id, moderation = false) {
    const action = moderation ? 'delete_thread' : 'delete';
    return feedback(mutate(() => post(moderation ? 'moderation' : 'threads', { action, thread_id: id }), () =>
      state.view === 'thread' && state.selectedThreadId === id ? navigate({ view: 'feed', selectedThreadId: null }) : background(), 'Discussion deleted'));
  }

  await session();
  routeFromLocation({ legacy: true });
  await load({ countView: state.view === 'thread' });
  window.addEventListener('popstate', async () => {
    routeFromLocation();
    state.activeComposer = null;
    await load({ countView: state.view === 'thread' });
    if (state.highlightedReplyId) jumpToReply(state.highlightedReplyId);
  });
  document.addEventListener('visibilitychange', async () => {
    if (!document.hidden && viewer && await recheckSession() === false) await refreshNotifications();
  });
  if (state.highlightedReplyId) setTimeout(() => jumpToReply(state.highlightedReplyId), 0);

  return {
    isProduction: true, passwordMinLength, login, register,
    getState: () => state, getCurrentUser: () => viewer, getActiveThread: () => activeThread,
    getUsers: () => [...users.values()], getCategory: (id) => categories.find((cat) => cat.id === id) ?? categories[0],
    getCategories: () => categories, getCommunityStats: () => community,
    getActiveDiscussions: () => activeThreads, getRelatedThreads: () => relatedThreads,
    getTopContributors: () => contributors, getUsernameColors: () => palette,
    getUserById: (id) => users.get(String(id)), getUserByHandle: (handle) => [...users.values()].find((u) => u.handle?.toLowerCase() === String(handle).replace(/^@/, '').toLowerCase()),
    getUserStats, getUserActivity, refreshProfile, getMyReplies: () => activity.replies.items,
    getUserColorHex: (user) => (typeof user === 'object' ? user : users.get(String(user)))?.colorHex ?? '#F3ECEE',
    getReplyCount: (id) => threads.get(Number(id))?.replyCount
      ?? relatedThreads.find((item) => item.id === Number(id))?.replyCount
      ?? replies.filter((r) => r.threadId === Number(id) && !r.isDeletedPlaceholder).length,
    getVisibleThreads: () => feed.items, getPaginatedThreads: () => feed,
    getCommentTree: () => replyTree, getAllRepliesForThread: () => replies,
    getThreadContributors(id) {
      const owner = threads.get(Number(id))?.userId;
      const counts = new Map(owner ? [[owner, 0]] : []);
      for (const item of replies) if (item.userId) counts.set(item.userId, (counts.get(item.userId) ?? 0) + 1);
      return [...counts].map(([uid, replyTotal]) => ({ user: users.get(uid), replyTotal, isOp: uid === owner }));
    },
    getThreadHref: (id) => href('thread', { thread: id }),
    getProfileHref: (id) => href('profile', { user: users.get(String(id))?.handle ?? id }),
    getCategoryHref: (id) => href('feed', { cat: id }), getViewHref: (view, cat) => href(view, { cat }),
    getUserVote: (kind, id) => kind === 'thread' ? threads.get(Number(id))?.userVote ?? 0 : replies.find((r) => r.id === String(id))?.userVote ?? 0,
    isSaved: (id) => Boolean(threads.get(Number(id))?.isSaved),
    getResolvedTheme: () => state.theme === 'system' ? (matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark') : state.theme,
    subscribe(listener) { subscribers.add(listener); listener(snapshot()); return () => subscribers.delete(listener); },
    setPendingAuthAction: (action) => { state.pendingAuthAction = action; },
    consumePendingAuthAction() {
      const action = state.pendingAuthAction;
      state.pendingAuthAction = null;
      action?.();
    },
    logout: () => feedback(mutate(() => post('auth', { action: 'logout' }), async (data) => {
      await session(data);
      if (['saved', 'my-posts', 'moderation'].includes(state.view)) await navigate({ view: 'feed', page: 1 });
      else await background();
    }, 'You have signed out')),
    requestPasswordReset: (email) => authResult(() => request('forgot-password.php', {}, { email })),
    completePasswordReset: ({ code, newPassword }) => authResult(async () => {
      const result = await request('reset-password.php', {}, { token: code, password: newPassword, password_confirm: newPassword });
      await session();
      await background();
      return result;
    }),
    setTheme: (theme) => savePreference('theme', theme),
    toggleLeftSidebar: (force) => savePreference('left_sidebar_collapsed', force ?? !state.leftSidebarCollapsed),
    toggleRightSidebar: (force) => savePreference('right_sidebar_collapsed', force ?? !state.rightSidebarCollapsed),
    setView: (view, options = {}) => navigate({ view, categoryFilter: options.categoryId ?? 'all', page: 1, tagFilter: null, searchQuery: '', activeComposer: null }),
    selectThread, openProfile, jumpToReply,
    async returnToFeed() {
      if (!previousFeed) return navigate({ view: 'feed', selectedThreadId: null, activeComposer: null });
      const prior = previousFeed;
      previousFeed = null;
      history.pushState({}, '', prior.route);
      routeFromLocation();
      await load();
      requestAnimationFrame(() => window.scrollTo(0, prior.y));
    },
    setCategoryFilter: (id) => navigate({ view: 'feed', categoryFilter: id, tagFilter: null, searchQuery: '', page: 1 }),
    setTagFilter: (tag) => navigate({ view: 'feed', tagFilter: tag, page: 1 }),
    setSearchQuery: (query) => navigate({ view: 'feed', searchQuery: query, page: 1 }),
    setFeedSort: (sort) => navigate({ feedSort: sort, page: 1 }),
    setPage: (page) => navigate({ page }),
    setProfileFilterType: (filter) => { state.profileFilterType = filter; emit(); },
    setProfileSort: (sort) => { state.profileSort = sort; emit(); },
    setCommentSort: (sort) => { state.commentSort = sort; return background(); },
    refreshComments: () => background().then((ok) => showToast(ok ? 'Discussion refreshed' : 'Could not refresh discussion')),
    toggleCollapsedBranch(id) { state.collapsedBranches.has(id) ? state.collapsedBranches.delete(id) : state.collapsedBranches.add(id); emit(); },
    expandMoreBranch(key) { state.expandedMoreBranches.add(key); emit(); },
    openInlineComposer(mode, targetId, parentReplyId = null) { state.activeComposer = { mode, targetId, parentReplyId }; emit(); },
    closeComposer() { state.activeComposer = null; emit(); },
    getDraft: (key) => drafts.get(key),
    setDraft(key, value) { if (value) drafts.set(key, value); else drafts.delete(key); },
    vote(kind, id, dir) {
      const current = kind === 'thread' ? threads.get(Number(id))?.userVote : replies.find((r) => r.id === String(id))?.userVote;
      return feedback(mutate(() => post('vote', { target_type: kind, target_id: id, value: current === dir ? 0 : dir }), background));
    },
    toggleSave: (id) => feedback(mutate(() => post('save', { thread_id: id }), background)),
    markThreadSolved: (id, solved) => feedback(mutate(() => post('solve', { thread_id: id, is_solved: solved }), background)),
    createThread: (payload) => updateThreadPayload('create', null, payload),
    updateThread: (id, payload) => updateThreadPayload('update', id, payload),
    deleteThread,
    createReply: (payload) => updateReplyPayload('create', null, payload),
    updateReply: (id, payload) => updateReplyPayload('edit', id, payload),
    deleteReply: (id) => feedback(mutate(() => post('replies', { action: 'delete', reply_id: id }), background, 'Reply deleted')),
    toggleThreadFeatured: (id) => feedback(mutate(() => post('moderation', { action: 'feature', thread_id: id, is_featured: !threads.get(Number(id))?.isFeatured }), background)),
    removeThreadModeration: (id) => deleteThread(id, true),
    removeReplyModeration: (id) => feedback(mutate(() => post('moderation', { action: 'delete_reply', reply_id: id }), background, 'Reply removed')),
    updateProfile: (payload) => mutate(() => post('profile', uploadForm({
      display_name: payload.displayName, bio: payload.bio, username_color: payload.nameColorId,
      remove_avatar: payload.avatar === null ? 1 : undefined,
    }, payload.avatar, viewer.avatar, 'avatar')), async (data) => { viewer = member(data); await background(); }, 'Profile saved'),
    changeUsername: (username, password) => mutate(() => post('profile', {
      action: 'change_username', new_username: username, current_password: password,
    }), async (data) => { viewer = member(data); history.replaceState({}, '', routeHref()); await background(); }, 'Username updated'),
    changePassword: (currentPassword, password, confirm) => mutate(() => post('profile', {
      action: 'change_password', current_password: currentPassword, password, password_confirm: confirm,
    }), (data) => { csrf = data.csrf_token; }, 'Password changed'),
    async searchGlobal(q) {
      try {
        const result = await api('search-suggest', { q });
        return {
          categories: result.categories.map(category),
          members: result.members.map(member),
          threads: result.threads.map((row) => ({ ...thread(row), authorHandle: row.author?.username })),
        };
      } catch {
        return { categories: [], members: [], threads: [] };
      }
    },
    refreshNotifications,
    getNotifications: (filter) => filter === 'unread' ? notifications.filter((item) => !item.isRead) : notifications,
    getUnreadNotificationCount: () => unreadCount,
    markNotificationRead: (id) => feedback(mutate(() => post('notifications', { action: 'mark_read', notification_id: id }), updateInbox)),
    markAllNotificationsRead: () => feedback(mutate(() => post('notifications', { action: 'mark_all_read' }), updateInbox)),
    async openNotificationTarget(item) {
      if (!item.isRead) await post('notifications', { action: 'mark_read', notification_id: item.id }).then(updateInbox).catch(() => {});
      if (item.threadId) {
        await selectThread(item.threadId);
        if (item.replyId) jumpToReply(item.replyId);
      } else if (viewer) {
        await openProfile(viewer.id);
      }
    },
    showToast,
  };
}
