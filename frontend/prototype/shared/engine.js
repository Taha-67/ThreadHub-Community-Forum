// Shared ThreadHub Interactive State Engine
// Reactive, framework-free store managing auth, routing/history, scroll restoration,
// 7-category + Featured/Solved filtering, collapsible sidebars, XP/reputation, and nested comment trees.

import {
  CATEGORIES,
  INITIAL_USERS,
  INITIAL_THREADS,
  INITIAL_REPLIES,
  INITIAL_VOTES_BY_USER,
  INITIAL_SAVES_BY_USER,
  USERNAME_COLOR_PRESETS,
  BADGE_DEFINITIONS,
  DEMO_ADMIN_USER,
} from './mock-data.js';

function clone(obj) {
  return JSON.parse(JSON.stringify(obj));
}

function makeSlugPrefix(name) {
  return String(name || 'threadhub')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-');
}

export function createThreadHubStore({ conceptName = 'ThreadHub', conceptSlug = '', data = null } = {}) {
  const sourceCategories = data?.categories || CATEGORIES;
  const sourceUsers = data?.users || INITIAL_USERS;
  const sourceThreads = data?.threads || INITIAL_THREADS;
  const sourceReplies = data?.replies || INITIAL_REPLIES;
  const sourceVotes = data?.votesByUser || INITIAL_VOTES_BY_USER;
  const sourceSaves = data?.savesByUser || INITIAL_SAVES_BY_USER;

  const users = clone(sourceUsers);
  const threads = clone(sourceThreads);
  const replies = clone(sourceReplies);
  const categories = clone(sourceCategories);

  const storagePrefix = `threadhub:${conceptSlug || makeSlugPrefix(conceptName)}`;

  function readSidebarPref(key, fallback = false) {
    try {
      const raw = localStorage.getItem(`${storagePrefix}:${key}`);
      if (raw === 'true') return true;
      if (raw === 'false') return false;
      return fallback;
    } catch {
      return fallback;
    }
  }

  function writeSidebarPref(key, val) {
    try {
      localStorage.setItem(`${storagePrefix}:${key}`, String(Boolean(val)));
    } catch {
      // Ignore storage errors inside constrained sandboxes
    }
  }

  const votesByUser = {};
  Object.entries(sourceVotes).forEach(([uid, map]) => {
    votesByUser[uid] = { ...map };
  });

  const savesByUser = {};
  Object.entries(sourceSaves).forEach(([uid, ids]) => {
    savesByUser[uid] = new Set(ids);
  });

  const params = new URLSearchParams(window.location.search);
  const initialRoleParam = params.get('role');
  const initialViewParam = params.get('view');
  const initialThreadParam = Number(params.get('thread'));
  const initialCatParam = params.get('cat');
  const initialTagParam = params.get('tag');
  const initialUserParam = params.get('user');

  const initialRole = ['guest', 'member', 'owner', 'admin'].includes(initialRoleParam)
    ? initialRoleParam
    : 'guest';

  const validViews = ['feed', 'featured', 'solved', 'thread', 'saved', 'my-posts', 'profile', 'rules', 'moderation'];
  const initialView = validViews.includes(initialViewParam) ? initialViewParam : 'feed';

  function readThemePref() {
    try {
      const t = localStorage.getItem(`${storagePrefix}:theme`);
      return ['oled', 'dark', 'light', 'system'].includes(t) ? t : 'oled';
    } catch {
      return 'oled';
    }
  }

  const initialCollapsed = replies
    .filter((r) => r.defaultCollapsed)
    .map((r) => r.id);

  let initialViewedUserId = null;
  if (initialUserParam) {
    const matched = users.find(
      (u) => u.id === initialUserParam || u.handle.toLowerCase() === initialUserParam.toLowerCase()
    );
    if (matched) initialViewedUserId = matched.id;
  }

  const validCat = categories.some((c) => c.id === initialCatParam) ? initialCatParam : 'all';

  const state = {
    conceptName,
    conceptSlug: conceptSlug || makeSlugPrefix(conceptName),
    role: initialRole, // 'guest' | 'member' | 'owner' | 'admin'
    customUserId: null,
    theme: readThemePref(), // 'oled' | 'dark' | 'light' | 'system'
    view: initialView, // 'feed' | 'featured' | 'solved' | 'thread' | 'saved' | 'my-posts' | 'profile' | 'rules' | 'moderation'
    selectedThreadId:
      Number.isFinite(initialThreadParam) && initialThreadParam > 0
        ? initialThreadParam
        : threads[0]?.id || 101,
    viewedProfileUserId: initialViewedUserId,
    categoryFilter: validCat,
    tagFilter: initialTagParam || null,
    featuredFilter: 'all', // 'all' | 'featured' | 'solved'
    profileFilterType: 'all', // 'all' | 'threads' | 'replies'
    profileSort: 'recent', // 'recent' | 'top' | 'oldest'
    searchQuery: '',
    feedSort: 'recent', // 'recent' | 'top' | 'discussed'
    commentSort: 'top', // 'top' | 'new' | 'old'
    page: 1,
    leftSidebarCollapsed: readSidebarPref('leftCollapsed', false),
    rightSidebarCollapsed: readSidebarPref('rightCollapsed', false),
    theme: readThemePref(),
    pendingAuthAction: null,
    collapsedBranches: new Set(initialCollapsed),
    expandedMoreBranches: new Set(),
    viewedInSession: new Set(),
    activeComposer: null, // null | { mode: 'reply'|'edit-reply'|'edit-thread', targetId, parentReplyId }
    drafts: new Map(),
    gifOfflineSimulated: false,
    highlightedReplyId: null,
    commentsRefreshCount: 0,
    lastCommentSyncAt: new Date().toISOString(),
    simulatedPasswords: new Map(), // track demo resets without fake email claims
    toastMessage: '',
    toastVersion: 0,
  };

  let feedReturnSnapshot = null;
  const listeners = new Set();
  let nextReplyNum = 500;
  let nextThreadNum = 900;
  let nextUserNum = 50;
  let toastTimer = null;

  function enrichUser(u) {
    if (!u) return null;
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ...u, username: u.handle };
  }

  function buildLegacyReplyTree(threadId, sortMode = state.commentSort) {
    const rawRoots = getCommentTree(threadId, sortMode);
    const convertNode = (n, depth, isLastChild) => {
      const parentObj = n.parentId ? replies.find((r) => r.id === n.parentId) : null;
      const parentUser = parentObj && !parentObj.isDeletedPlaceholder ? getUserById(parentObj.userId) : null;
      const parentKey = `${threadId}:${n.id}`;
      const expanded = state.expandedMoreBranches.has(parentKey);
      const visibleChildren = expanded ? n.children : n.children.slice(0, 3);
      const hiddenSiblingCount = expanded ? 0 : Math.max(0, n.children.length - 3);
      const isCollapsed = state.collapsedBranches.has(n.id);

      function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return {
        ...n,
        author: enrichUser(getUserById(n.userId)),
        actualDepth: depth,
        visualDepth: Math.min(depth, 3),
        parentUsername: parentUser?.handle || null,
        needsParentRef: depth >= 3,
        hasChildren: n.children.length > 0,
        totalDescendants: n.descendantCount || 0,
        isCollapsed,
        deletedAt: n.isDeletedPlaceholder ? n.createdAt : null,
        hiddenSiblingCount,
        showMoreTerminatesSpine: false,
        collapsedTerminatesSpine: isCollapsed && isLastChild,
        terminatesParentSpine: isLastChild,
        children: visibleChildren.map((c, ci) =>
          convertNode(c, depth + 1, ci === visibleChildren.length - 1 && hiddenSiblingCount === 0)
        ),
      };
    };

    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return {
      totalCount: getReplyCount(threadId),
      nodes: rawRoots.map((r, ri) => convertNode(r, 0, ri === rawRoots.length - 1)),
    };
  }

  function getSnapshot() {
    const cu = enrichUser(getCurrentUser());
    const cStats = getCommunityStats();
    const paginated = getPaginatedThreads();
    const enrichThread = (t) => ({
      ...t,
      author: enrichUser(getUserById(t.userId)),
      category: getCategory(t.categoryId),
      replyCount: getReplyCount(t.id),
      deletedAt: t.isDeleted ? t.createdAt : null,
    });
    const rawVotes = (cu && votesByUser[cu.id]) || {};
    const userVotes = { threads: {}, replies: {} };
    Object.entries(rawVotes).forEach(([k, v]) => {
      if (k.startsWith('thread:')) userVotes.threads[Number(k.slice(7))] = v;
      else if (k.startsWith('reply:')) userVotes.replies[k.slice(6)] = v;
    });

    const activeRaw = threads.find((t) => t.id === state.selectedThreadId && !t.isDeleted) || threads[0] || null;
    const myReplies = cu
      ? replies
          .filter((r) => r.userId === cu.id && !r.isDeletedPlaceholder)
          .map((r) => {
            const pt = threads.find((t) => t.id === r.threadId);
            function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ...r, threadTitle: pt?.title || 'Discussion', author: cu };
          })
      : [];

    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return {
      ...state,
      categories,
      categoryCounts: cStats.categoryCounts,
      currentUser: cu,
      currentUserId: cu?.id || null,
      userVotes,
      userSaves: (cu && savesByUser[cu.id]) || new Set(),
      pageSize: 20,
      pagedThreads: paginated.items.map(enrichThread),
      totalFilteredThreads: paginated.totalCount,
      totalPages: paginated.totalPages,
      myReplies,
      activeThread: activeRaw ? enrichThread(activeRaw) : null,
      replyTree: buildLegacyReplyTree(activeRaw?.id || state.selectedThreadId, state.commentSort),
    };
  }

  function notify() {
    const snap = getSnapshot();
    listeners.forEach((fn) => fn(snap));
  }

  function showToast(msg) {
    state.toastMessage = msg;
    state.toastVersion += 1;
    notify();
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(() => {
      state.toastMessage = '';
      notify();
    }, 3400);
  }

  function buildSearchParamsFromState(overrides = {}) {
    const merged = {
      view: overrides.view ?? state.view,
      cat: overrides.cat ?? state.categoryFilter,
      tag: overrides.tag !== undefined ? overrides.tag : state.tagFilter,
      thread: overrides.thread ?? state.selectedThreadId,
      user: overrides.user !== undefined ? overrides.user : state.viewedProfileUserId,
      role: overrides.role ?? state.role,
    };
    const q = new URLSearchParams();
    if (merged.view && merged.view !== 'feed') q.set('view', merged.view);
    if (merged.view === 'feed' && merged.cat && merged.cat !== 'all') q.set('cat', merged.cat);
    if (merged.tag) q.set('tag', merged.tag);
    if (merged.view === 'thread' && merged.thread) q.set('thread', String(merged.thread));
    if (merged.view === 'profile' && merged.user) {
      const targetUser = getUserById(merged.user);
      q.set('user', targetUser ? targetUser.handle : merged.user);
    }
    if (merged.role && merged.role !== 'guest') q.set('role', merged.role);
    const qs = q.toString();
    return qs ? `?${qs}` : window.location.pathname;
  }

  function snapshotCurrentHistoryState() {
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return {
      view: state.view,
      selectedThreadId: state.selectedThreadId,
      viewedProfileUserId: state.viewedProfileUserId,
      categoryFilter: state.categoryFilter,
      tagFilter: state.tagFilter,
      featuredFilter: state.featuredFilter,
      feedSort: state.feedSort,
      searchQuery: state.searchQuery,
      page: state.page,
      scrollY: typeof window !== 'undefined' ? window.scrollY : 0,
    };
  }

  function replaceCurrentHistorySnapshot() {
    try {
      window.history.replaceState(snapshotCurrentHistoryState(), '', buildSearchParamsFromState());
    } catch {
      // Ignore safely
    }
  }

  function pushBrowserHistory() {
    try {
      const nextUrl = buildSearchParamsFromState();
      window.history.pushState(snapshotCurrentHistoryState(), '', nextUrl);
    } catch {
      // Ignore if sandbox prevents history updates
    }
  }

  function captureCurrentFeedSnapshot() {
    // Capture scroll & filters cleanly BEFORE updating history state, leaving thread entries intact!
    replaceCurrentHistorySnapshot();
    if (['feed', 'featured', 'saved', 'my-posts'].includes(state.view)) {
      feedReturnSnapshot = {
        view: state.view,
        categoryFilter: state.categoryFilter,
        tagFilter: state.tagFilter,
        featuredFilter: state.featuredFilter,
        feedSort: state.feedSort,
        searchQuery: state.searchQuery,
        page: state.page,
        scrollY: typeof window !== 'undefined' ? window.scrollY : 0,
      };
    }
  }

  if (typeof window !== 'undefined') {
    replaceCurrentHistorySnapshot();
    window.addEventListener('popstate', (event) => {
      const s = event.state;
      if (s && typeof s === 'object' && s.view) {
        state.view = validViews.includes(s.view) ? s.view : 'feed';
        if (s.selectedThreadId) state.selectedThreadId = s.selectedThreadId;
        state.viewedProfileUserId = s.viewedProfileUserId ?? null;
        if (s.categoryFilter) state.categoryFilter = s.categoryFilter;
        state.tagFilter = s.tagFilter ?? null;
        if (s.featuredFilter) state.featuredFilter = s.featuredFilter;
        if (s.feedSort) state.feedSort = s.feedSort;
        if (typeof s.searchQuery === 'string') state.searchQuery = s.searchQuery;
        if (s.page) state.page = s.page;
        state.activeComposer = null;
        notify();
        if (typeof s.scrollY === 'number') {
          requestAnimationFrame(() => {
            requestAnimationFrame(() => {
              window.scrollTo({ top: s.scrollY, behavior: 'auto' });
            });
          });
        }
      } else {
        const sp = new URLSearchParams(window.location.search);
        const v = sp.get('view');
        const t = Number(sp.get('thread'));
        const c = sp.get('cat');
        const u = sp.get('user');
        state.view = validViews.includes(v) ? v : 'feed';
        if (Number.isFinite(t) && t > 0) state.selectedThreadId = t;
        state.categoryFilter = c && categories.some((cat) => cat.id === c) ? c : 'all';
        state.tagFilter = sp.get('tag') || null;
        state.viewedProfileUserId = u ? (getUserByHandle(u)?.id || getUserById(u)?.id || null) : null;
        state.activeComposer = null;
        notify();
      }
    });
  }

  function getCurrentUser() {
    if (state.role === 'guest') return null;
    if (state.customUserId) {
      return users.find((u) => u.id === state.customUserId) || users[0];
    }
    if (state.role === 'owner') {
      return users.find((u) => u.id === 'u_alex') || users[0];
    }
    if (state.role === 'admin') {
      return DEMO_ADMIN_USER;
    }
    return users.find((u) => u.id === 'u_riley') || users[5] || users[0];
  }

  function getUserById(id) {
    if (!id) return null;
    if (id === DEMO_ADMIN_USER.id) return DEMO_ADMIN_USER;
    return users.find((u) => u.id === id) || null;
  }

  function getUserByHandle(handle) {
    if (!handle) return null;
    const clean = String(handle).replace(/^@/, '').trim().toLowerCase();
    return users.find((u) => u.handle.toLowerCase() === clean) || null;
  }

  function getUserColorHex(userOrId) {
    const user = typeof userOrId === 'string' ? getUserById(userOrId) : userOrId;
    const presetId = user?.nameColorId || 'default';
    const preset = USERNAME_COLOR_PRESETS.find((p) => p.id === presetId) || USERNAME_COLOR_PRESETS[0];
    return preset.hex;
  }

  function getCategory(id) {
    return categories.find((c) => c.id === id) || categories[1] || categories[0];
  }

  function getUserVote(targetType, targetId) {
    const user = getCurrentUser();
    if (!user) return 0;
    const map = votesByUser[user.id];
    if (!map) return 0;
    return map[`${targetType}:${targetId}`] || 0;
  }

  function isSaved(threadId) {
    const user = getCurrentUser();
    if (!user) return false;
    return Boolean(savesByUser[user.id]?.has(threadId));
  }

  function getReplyCount(threadId) {
    return replies.filter((r) => r.threadId === threadId && !r.isDeletedPlaceholder).length;
  }

  function getUserStats(userId) {
    const user = getUserById(userId);
    if (!user) {
      function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return {
        threadCount: 0,
        replyCount: 0,
        netScore: 0,
        solvedAuthored: 0,
        categoriesUsed: 0,
        threadXp: 0,
        replyXp: 0,
        xp: 0,
        badges: [],
        tierLabel: 'Member',
      };
    }
    const userThreads = threads.filter((t) => t.userId === user.id && !t.isDeleted);
    const userReplies = replies.filter(
      (r) => r.userId === user.id && !r.isDeletedPlaceholder && (r.content || '').trim().length > 0
    );

    const threadCount = userThreads.length;
    const replyCount = userReplies.length;
    const threadXp = threadCount * 50; // SRS / Prompt spec: 50 XP per eligible thread
    const replyXp = replyCount * 20;   // SRS / Prompt spec: 20 XP per eligible reply
    const xp = threadXp + replyXp;

    const netScore =
      userThreads.reduce((sum, t) => sum + (t.score || 0), 0) +
      userReplies.reduce((sum, r) => sum + (r.score || 0), 0);

    const solvedAuthored = userThreads.filter((t) => t.isSolved).length;
    const catSet = new Set(userThreads.map((t) => t.categoryId));
    userReplies.forEach((r) => {
      const parentThread = threads.find((t) => t.id === r.threadId);
      if (parentThread) catSet.add(parentThread.categoryId);
    });

    const badgeIds = new Set(user.earnedBadges || []);
    if (threadCount >= 8) badgeIds.add('catalyst');
    if (replyCount >= 4) badgeIds.add('scribe');
    if (netScore >= 200) badgeIds.add('craftsman');
    if (solvedAuthored >= 1) badgeIds.add('helper');
    if (catSet.size >= 3) badgeIds.add('curator');

    const badges = BADGE_DEFINITIONS.filter((b) => badgeIds.has(b.id));

    let tierLabel = 'Contributor';
    if (xp >= 700) tierLabel = 'Luminance Steward';
    else if (xp >= 500) tierLabel = 'Senior Chronicler';
    else if (xp >= 300) tierLabel = 'Regular Builder';

    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return {
      threadCount,
      replyCount,
      netScore,
      solvedAuthored,
      categoriesUsed: catSet.size,
      threadXp,
      replyXp,
      xp,
      badges,
      tierLabel,
    };
  }

  function getUserActivity(userId, { type = 'all', sort = 'recent' } = {}) {
    const items = [];
    if (type === 'all' || type === 'threads') {
      threads
        .filter((t) => t.userId === userId && !t.isDeleted)
        .forEach((t) => {
          items.push({
            kind: 'thread',
            id: `t:${t.id}`,
            threadId: t.id,
            title: t.title,
            categoryId: t.categoryId,
            excerpt: t.content,
            score: t.score,
            replyCount: getReplyCount(t.id),
            isSolved: t.isSolved,
            createdAt: t.createdAt,
            updatedAt: t.updatedAt,
          });
        });
    }
    if (type === 'all' || type === 'replies') {
      replies
        .filter((r) => r.userId === userId && !r.isDeletedPlaceholder)
        .forEach((r) => {
          const parentThread = threads.find((t) => t.id === r.threadId);
          if (!parentThread) return;
          items.push({
            kind: 'reply',
            id: `r:${r.id}`,
            replyId: r.id,
            threadId: parentThread.id,
            threadTitle: parentThread.title,
            categoryId: parentThread.categoryId,
            excerpt: r.content,
            score: r.score,
            createdAt: r.createdAt,
            updatedAt: r.updatedAt,
          });
        });
    }

    items.sort((a, b) => {
      if (sort === 'top') return (b.score || 0) - (a.score || 0);
      if (sort === 'oldest') return new Date(a.createdAt) - new Date(b.createdAt);
      return new Date(b.createdAt) - new Date(a.createdAt);
    });
    return items;
  }

  function getThreadContributors(threadId) {
    const t = threads.find((x) => x.id === threadId);
    if (!t) return [];
    const counts = new Map();
    if (t.userId) counts.set(t.userId, (counts.get(t.userId) || 0) + 2);
    replies
      .filter((r) => r.threadId === threadId && !r.isDeletedPlaceholder && r.userId)
      .forEach((r) => {
        counts.set(r.userId, (counts.get(r.userId) || 0) + 1);
      });
    return [...counts.entries()]
      .sort((a, b) => {
        if (a[0] === t.userId) return -1;
        if (b[0] === t.userId) return 1;
        return b[1] - a[1];
      })
      .map(([uid, weight]) => {
        const user = getUserById(uid);
        if (!user) return null;
        const replyTotal = replies.filter(
          (r) => r.threadId === threadId && r.userId === uid && !r.isDeletedPlaceholder
        ).length;
        function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { user, replyTotal, isOp: uid === t.userId, weight };
      })
      .filter(Boolean);
  }

  function getCommunityStats() {
    const activeThreads = threads.filter((t) => !t.isDeleted);
    const activeReplies = replies.filter((r) => !r.isDeletedPlaceholder);
    const solvedThreads = activeThreads.filter((t) => t.isSolved).length;
    const featuredThreads = activeThreads.filter((t) => t.isFeatured).length;
    const featuredOrSolvedCount = activeThreads.filter((t) => t.isFeatured || t.isSolved).length;
    const totalViews = activeThreads.reduce((sum, t) => sum + (Number(t.views) || 0), 0);
    const categoryCounts = {};
    categories.forEach((c) => {
      categoryCounts[c.id] =
        c.id === 'all'
          ? activeThreads.length
          : activeThreads.filter((t) => t.categoryId === c.id).length;
    });
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return {
      totalThreads: activeThreads.length,
      totalReplies: activeReplies.length,
      solvedThreads,
      featuredThreads,
      featuredOrSolvedCount,
      totalViews,
      memberCount: users.length,
      categoryCounts,
    };
  }

  function getVisibleThreads() {
    const currentUser = getCurrentUser();
    let list = threads.filter((t) => !t.isDeleted);

    if (state.view === 'saved') {
      const savedSet = currentUser ? savesByUser[currentUser.id] : null;
      list = savedSet ? list.filter((t) => savedSet.has(t.id)) : [];
    } else if (state.view === 'my-posts') {
      list = currentUser ? list.filter((t) => t.userId === currentUser.id) : [];
    } else if (state.view === 'featured') {
      list = list.filter((t) => t.isFeatured);
    } else if (state.view === 'solved') {
      list = list.filter((t) => t.isSolved);
    } else if (state.categoryFilter !== 'all') {
      list = list.filter((t) => t.categoryId === state.categoryFilter);
    }

    if (state.tagFilter && state.view !== 'saved' && state.view !== 'my-posts') {
      const targetTag = state.tagFilter.toLowerCase();
      list = list.filter((t) => (t.tags || []).some((tag) => tag.toLowerCase() === targetTag));
    }

    const q = state.searchQuery.trim().toLowerCase();
    if (q) {
      if (q.startsWith('@')) {
        const handleQ = q.slice(1);
        list = list.filter((t) => {
          const author = getUserById(t.userId);
          return (
            author?.handle.toLowerCase().includes(handleQ) ||
            author?.displayName.toLowerCase().includes(handleQ)
          );
        });
      } else if (q.startsWith('#')) {
        const catQ = q.slice(1);
        list = list.filter((t) => {
          const cat = getCategory(t.categoryId);
          return (
            cat.slug.toLowerCase().includes(catQ) ||
            cat.name.toLowerCase().includes(catQ) ||
            (t.tags || []).some((tag) => tag.toLowerCase().includes(catQ))
          );
        });
      } else {
        list = list.filter((t) => {
          const author = getUserById(t.userId);
          const cat = getCategory(t.categoryId);
          return (
            t.title.toLowerCase().includes(q) ||
            t.content.toLowerCase().includes(q) ||
            (t.tags || []).some((tag) => tag.toLowerCase().includes(q)) ||
            author?.displayName.toLowerCase().includes(q) ||
            author?.handle.toLowerCase().includes(q) ||
            cat?.name.toLowerCase().includes(q)
          );
        });
      }
    }

    list.sort((a, b) => {
      if (state.feedSort === 'top') return b.score - a.score;
      if (state.feedSort === 'discussed') return getReplyCount(b.id) - getReplyCount(a.id);
      return new Date(b.createdAt) - new Date(a.createdAt);
    });

    return list;
  }

  function getPaginatedThreads() {
    const all = getVisibleThreads();
    const perPage = 20; // Per ThreadHub SRS FR-01
    const totalPages = Math.max(1, Math.ceil(all.length / perPage));
    const safePage = Math.min(Math.max(1, state.page), totalPages);
    const start = (safePage - 1) * perPage;
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return {
      items: all.slice(start, start + perPage),
      totalCount: all.length,
      page: safePage,
      totalPages,
      perPage,
    };
  }

  function getCommentTree(threadId, sortMode = state.commentSort) {
    const threadReplies = replies.filter((r) => r.threadId === threadId);
    const byId = new Map();
    const childrenByParent = new Map();

    threadReplies.forEach((r) => {
      byId.set(r.id, { ...r, children: [] });
    });

    threadReplies.forEach((r) => {
      const key = r.parentId || 'root';
      if (!childrenByParent.has(key)) childrenByParent.set(key, []);
      childrenByParent.get(key).push(byId.get(r.id));
    });

    const sortNodes = (arr) => {
      arr.sort((a, b) => {
        if (sortMode === 'new') return new Date(b.createdAt) - new Date(a.createdAt);
        if (sortMode === 'old') return new Date(a.createdAt) - new Date(b.createdAt);
        if (b.score !== a.score) return b.score - a.score;
        return new Date(a.createdAt) - new Date(b.createdAt);
      });
      arr.forEach((node) => {
        const kids = childrenByParent.get(node.id) || [];
        sortNodes(kids);
        node.children = kids;
      });
      return arr;
    };

    const roots = sortNodes(childrenByParent.get('root') || []);

    const countDescendants = (node) => {
      let count = node.children.length;
      node.children.forEach((c) => {
        count += countDescendants(c);
      });
      node.descendantCount = count;
      return count;
    };
    roots.forEach(countDescendants);

    return roots;
  }

  function getAllRepliesForThread(threadId) {
    return replies.filter((r) => r.threadId === threadId);
  }

  function searchGlobal(query) {
    const raw = String(query || '').trim();
    const q = raw.toLowerCase();

    const matchedCategories = categories
      .filter((c) => {
        if (c.id === 'all') return !q;
        if (!q) return true;
        const cleanQ = q.startsWith('#') ? q.slice(1) : q;
        return (
          c.name.toLowerCase().includes(cleanQ) ||
          c.slug.toLowerCase().includes(cleanQ) ||
          c.shortDesc.toLowerCase().includes(cleanQ)
        );
      })
      .slice(0, 7);

    const matchedMembers = users
      .filter((u) => {
        if (!q) return true;
        const cleanQ = q.startsWith('@') ? q.slice(1) : q;
        return (
          u.handle.toLowerCase().includes(cleanQ) ||
          u.displayName.toLowerCase().includes(cleanQ) ||
          (u.specialty || '').toLowerCase().includes(cleanQ)
        );
      })
      .slice(0, 6);

    const activeThreads = threads.filter((t) => !t.isDeleted);
    let matchedThreads = [];
    if (!q) {
      matchedThreads = activeThreads.filter((t) => t.isFeatured || t.isSolved).slice(0, 5);
    } else if (q.startsWith('@')) {
      const handleQ = q.slice(1);
      matchedThreads = activeThreads
        .filter((t) => {
          const u = getUserById(t.userId);
          return u?.handle.toLowerCase().includes(handleQ) || u?.displayName.toLowerCase().includes(handleQ);
        })
        .slice(0, 8);
    } else if (q.startsWith('#')) {
      const catQ = q.slice(1);
      matchedThreads = activeThreads
        .filter((t) => {
          const c = getCategory(t.categoryId);
          return (
            c.slug.toLowerCase().includes(catQ) ||
            c.name.toLowerCase().includes(catQ) ||
            (t.tags || []).some((tag) => tag.toLowerCase().includes(catQ))
          );
        })
        .slice(0, 8);
    } else {
      matchedThreads = activeThreads
        .filter((t) => {
          const u = getUserById(t.userId);
          const c = getCategory(t.categoryId);
          return (
            t.title.toLowerCase().includes(q) ||
            t.content.toLowerCase().includes(q) ||
            (t.tags || []).some((tag) => tag.toLowerCase().includes(q)) ||
            u?.handle.toLowerCase().includes(q) ||
            u?.displayName.toLowerCase().includes(q) ||
            c.name.toLowerCase().includes(q)
          );
        })
        .sort((a, b) => b.score - a.score)
        .slice(0, 8);
    }

    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return {
      categories: matchedCategories,
      members: matchedMembers,
      threads: matchedThreads,
    };
  }

  // ---- Route URLs for accessible <a href> navigation ----
  function getThreadHref(threadId) {
    return buildSearchParamsFromState({ view: 'thread', thread: threadId });
  }

  function getProfileHref(userIdOrHandle) {
    const user =
      typeof userIdOrHandle === 'string'
        ? getUserById(userIdOrHandle) || getUserByHandle(userIdOrHandle)
        : userIdOrHandle;
    return buildSearchParamsFromState({ view: 'profile', user: user?.id || 'u_alex' });
  }

  function getCategoryHref(categoryId) {
    return buildSearchParamsFromState({ view: 'feed', cat: categoryId, tag: null });
  }

  function getViewHref(view, catId = null) {
    return buildSearchParamsFromState({
      view,
      cat: catId !== null ? catId : 'all',
      tag: null,
    });
  }

  // ---- Actions ----
  function setRole(role) {
    if (!['guest', 'member', 'owner', 'admin'].includes(role)) return;
    state.role = role;
    state.customUserId = null;
    state.activeComposer = null;
    if (role === 'guest' && ['saved', 'my-posts', 'moderation'].includes(state.view)) {
      state.view = 'feed';
    }
    if (role !== 'admin' && state.view === 'moderation') {
      state.view = 'feed';
    }
    notify();
  }

  function setTheme(theme) {
    if (!['oled', 'dark', 'light', 'system'].includes(theme)) return;
    state.theme = theme;
    try {
      localStorage.setItem(`${storagePrefix}:theme`, theme);
    } catch {
      // Ignore storage errors
    }
    notify();
  }

  function setPendingAuthAction(fn) {
    state.pendingAuthAction = typeof fn === 'function' ? fn : null;
  }

  function consumePendingAuthAction() {
    const fn = state.pendingAuthAction;
    state.pendingAuthAction = null;
    if (typeof fn === 'function') {
      setTimeout(() => fn(), 40);
    }
  }

  function toggleFeaturedThread(threadId) {
    if (state.role !== 'admin') return { ok: false };
    const t = threads.find((x) => x.id === threadId);
    if (!t) return { ok: false };
    t.isFeatured = !t.isFeatured;
    notify();
    showToast(t.isFeatured ? 'Discussion featured by admin' : 'Removed from Featured');
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: true, isFeatured: t.isFeatured };
  }

  function moderateRemoveThread(threadId) {
    if (state.role !== 'admin') return { ok: false };
    const t = threads.find((x) => x.id === threadId);
    if (!t) return { ok: false };
    t.isDeleted = true;
    if (state.selectedThreadId === threadId && state.view === 'thread') {
      state.view = 'feed';
      pushBrowserHistory();
    }
    notify();
    showToast('Discussion removed by moderator');
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: true };
  }

  function loginDemo({ identifier = '', role = 'member' } = {}) {
    const clean = String(identifier || '').trim().replace(/^@/, '').toLowerCase();
    const matched = clean
      ? users.find((u) => u.handle.toLowerCase() === clean || `${u.handle}@threadhub.demo` === clean)
      : null;

    if (matched) {
      state.customUserId = matched.id;
      state.role = matched.id === 'u_alex' ? 'owner' : 'member';
      showToast(`Signed in as ${matched.displayName} (@${matched.handle})`);
    } else if (role === 'owner') {
      state.customUserId = null;
      state.role = 'owner';
      showToast('Signed in as @alex (Demo Session)');
    } else {
      state.customUserId = null;
      state.role = 'member';
      showToast('Signed in as @riley (Demo Session)');
    }
    state.activeComposer = null;
    notify();
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: true, user: getCurrentUser() };
  }

  function registerDemoAccount({ handle, displayName, email = '', password, nameColorId = 'velvet-rose' }) {
    const cleanHandle = String(handle || '')
      .trim()
      .replace(/^@/, '')
      .toLowerCase()
      .replace(/[^a-z0-9_]/g, '');
    if (cleanHandle.length < 3) {
      function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: false, error: 'Username must be at least 3 letters, numbers, or underscores.' };
    }
    if (users.some((u) => u.handle.toLowerCase() === cleanHandle)) {
      function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: false, error: `@${cleanHandle} is already taken in this community.` };
    }
    if (!String(displayName || '').trim()) {
      function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: false, error: 'Please add a display name for your profile.' };
    }
    if (!password || String(password).length < 12) {
      function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: false, error: 'Password must be at least 12 characters per ThreadHub SRS.' };
    }

    const avatarPool = [
      '../../shared/assets/avatars/elena.jpg',
      '../../shared/assets/avatars/tomas.jpg',
      '../../shared/assets/avatars/yuki.jpg',
      '../../shared/assets/avatars/marcus.jpg',
      '../../shared/assets/avatars/nadia.jpg',
    ];
    const newId = `u_custom_${nextUserNum++}`;
    const newUser = {
      id: newId,
      handle: cleanHandle,
      displayName: String(displayName).trim(),
      nameColorId: USERNAME_COLOR_PRESETS.some((p) => p.id === nameColorId) ? nameColorId : 'velvet-rose',
      avatar: avatarPool[nextUserNum % avatarPool.length],
      bio: `Joined the ThreadHub demo community (${email ? 'demo email linked locally' : 'local showcase profile'}).`,
      specialty: 'New Community Voice',
      joinedAt: new Date().toISOString().slice(0, 10),
      earnedBadges: [],
    };
    users.push(newUser);
    votesByUser[newId] = {};
    savesByUser[newId] = new Set();
    state.customUserId = newId;
    state.role = 'member';
    state.viewedProfileUserId = newId;
    notify();
    showToast(`Welcome to ThreadHub, @${cleanHandle}`);
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: true, user: newUser };
  }

  function requestPasswordReset(identifier) {
    const clean = String(identifier || '').trim().replace(/^@/, '').toLowerCase();
    if (!clean) {
      function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: false, error: 'Enter your username or simulated email address.' };
    }
    const matched = users.find(
      (u) => u.handle.toLowerCase() === clean || `${u.handle}@threadhub.demo` === clean
    );
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return {
      ok: true,
      simulatedCode: 'TH-9482',
      matchedHandle: matched?.handle || clean.split('@')[0] || 'member',
    };
  }

  function completePasswordReset({ handleOrEmail, code, newPassword }) {
    if (String(code || '').trim().toUpperCase() !== 'TH-9482') {
      function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: false, error: 'Enter the simulated reset code TH-9482 shown above.' };
    }
    if (!newPassword || String(newPassword).length < 12) {
      function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: false, error: 'New password must be at least 12 characters.' };
    }
    const clean = String(handleOrEmail || '').trim().replace(/^@/, '').toLowerCase().split('@')[0];
    state.simulatedPasswords.set(clean || 'member', String(newPassword).length);
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: true };
  }

  function logout() {
    state.role = 'guest';
    state.customUserId = null;
    state.activeComposer = null;
    if (['saved', 'my-posts'].includes(state.view)) state.view = 'feed';
    notify();
    showToast('Switched to Guest view');
  }

  function setView(view, opts = {}) {
    if (!validViews.includes(view)) return;
    if (state.view === 'feed' || state.view === 'featured' || state.view === 'saved' || state.view === 'my-posts') {
      captureCurrentFeedSnapshot();
    }
    state.view = view;
    state.page = 1;
    state.activeComposer = null;
    if (opts.categoryFilter) state.categoryFilter = opts.categoryFilter;
    if (opts.tagFilter !== undefined) state.tagFilter = opts.tagFilter;
    if (opts.featuredFilter) state.featuredFilter = opts.featuredFilter;
    if (opts.userId) state.viewedProfileUserId = opts.userId;
    if (view === 'profile' && !opts.userId && !state.viewedProfileUserId) {
      state.viewedProfileUserId = getCurrentUser()?.id || 'u_alex';
    }
    pushBrowserHistory();
    notify();
    if (!opts.preserveScroll) {
      window.scrollTo({ top: 0, behavior: 'auto' });
    }
  }

  function openProfile(userIdOrHandle, opts = {}) {
    const user =
      typeof userIdOrHandle === 'string'
        ? getUserById(userIdOrHandle) || getUserByHandle(userIdOrHandle)
        : userIdOrHandle;
    if (!user) return;
    if (state.view !== 'profile') {
      captureCurrentFeedSnapshot();
    }
    state.viewedProfileUserId = user.id;
    state.profileStudioAutoOpen = Boolean(opts.openStudio);
    state.view = 'profile';
    state.activeComposer = null;
    pushBrowserHistory();
    notify();
    window.scrollTo({ top: 0, behavior: 'auto' });
  }

  function selectThread(threadId, { skipHistory = false } = {}) {
    const t = threads.find((x) => x.id === threadId);
    if (!t) return;
    if (state.view !== 'thread') {
      captureCurrentFeedSnapshot();
    }
    state.selectedThreadId = threadId;
    state.view = 'thread';
    state.activeComposer = null;
    state.highlightedReplyId = null;
    if (!state.viewedInSession.has(threadId)) {
      state.viewedInSession.add(threadId);
      t.views += 1;
    }
    if (!skipHistory) {
      pushBrowserHistory();
    }
    notify();
    window.scrollTo({ top: 0, behavior: 'auto' });
  }

  function returnToFeed() {
    const snap = feedReturnSnapshot;
    if (snap && (snap.view === 'feed' || snap.view === 'featured' || snap.view === 'saved' || snap.view === 'my-posts')) {
      state.view = snap.view;
      state.categoryFilter = snap.categoryFilter ?? 'all';
      state.tagFilter = snap.tagFilter ?? null;
      state.featuredFilter = snap.featuredFilter ?? 'all';
      state.feedSort = snap.feedSort ?? 'recent';
      state.searchQuery = snap.searchQuery ?? '';
      state.page = snap.page ?? 1;
      state.activeComposer = null;
      pushBrowserHistory();
      notify();
      if (typeof snap.scrollY === 'number') {
        requestAnimationFrame(() => {
          requestAnimationFrame(() => {
            window.scrollTo({ top: snap.scrollY, behavior: 'auto' });
          });
        });
      }
    } else {
      setView('feed');
    }
  }

  function setCategoryFilter(categoryId) {
    state.categoryFilter = categoryId;
    state.tagFilter = null;
    state.page = 1;
    if (state.view !== 'feed') state.view = 'feed';
    pushBrowserHistory();
    notify();
    window.scrollTo({ top: 0, behavior: 'auto' });
  }

  function setTagFilter(tag) {
    state.tagFilter = tag || null;
    state.page = 1;
    if (state.view !== 'feed') state.view = 'feed';
    pushBrowserHistory();
    notify();
  }

  function setFeaturedFilter(mode) {
    state.featuredFilter = ['all', 'featured', 'solved'].includes(mode) ? mode : 'all';
    state.page = 1;
    notify();
  }

  function setProfileFilterType(type) {
    state.profileFilterType = ['all', 'threads', 'replies'].includes(type) ? type : 'all';
    notify();
  }

  function setProfileSort(sort) {
    state.profileSort = ['recent', 'top', 'oldest'].includes(sort) ? sort : 'recent';
    notify();
  }

  function setSearchQuery(query) {
    state.searchQuery = query;
    state.page = 1;
    notify();
  }

  function setFeedSort(sort) {
    state.feedSort = sort;
    state.page = 1;
    notify();
  }

  function setCommentSort(sort) {
    state.commentSort = sort;
    notify();
  }

  function setPage(page) {
    state.page = page;
    notify();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function toggleLeftSidebar(force) {
    state.leftSidebarCollapsed = typeof force === 'boolean' ? force : !state.leftSidebarCollapsed;
    writeSidebarPref('leftCollapsed', state.leftSidebarCollapsed);
    notify();
  }

  function toggleRightSidebar(force) {
    state.rightSidebarCollapsed = typeof force === 'boolean' ? force : !state.rightSidebarCollapsed;
    writeSidebarPref('rightCollapsed', state.rightSidebarCollapsed);
    notify();
  }

  function refreshComments(threadId = state.selectedThreadId) {
    state.commentsRefreshCount += 1;
    state.lastCommentSyncAt = new Date().toISOString();
    notify();
    const count = getReplyCount(threadId);
    showToast(`Discussion refreshed · ${count} ${count === 1 ? 'reply' : 'replies'} synced`);
  }

  function toggleCollapsedBranch(replyId) {
    if (state.collapsedBranches.has(replyId)) {
      state.collapsedBranches.delete(replyId);
    } else {
      state.collapsedBranches.add(replyId);
    }
    notify();
  }

  function expandMoreBranch(parentKey) {
    state.expandedMoreBranches.add(parentKey);
    notify();
  }

  function vote(targetType, targetId, direction) {
    const user = getCurrentUser();
    if (!user) return { ok: false, requiresAuth: true, reason: 'auth' };

    if (!votesByUser[user.id]) votesByUser[user.id] = {};
    const key = `${targetType}:${targetId}`;
    const prev = votesByUser[user.id][key] || 0;
    const next = prev === direction ? 0 : direction;
    const delta = next - prev;

    votesByUser[user.id][key] = next;

    if (targetType === 'thread') {
      const t = threads.find((x) => x.id === targetId);
      if (t) t.score += delta;
    } else {
      const r = replies.find((x) => x.id === targetId);
      if (r) r.score += delta;
    }

    notify();
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: true, value: next };
  }

  function toggleSave(threadId) {
    const user = getCurrentUser();
    if (!user) return { ok: false, requiresAuth: true, reason: 'auth' };
    if (!savesByUser[user.id]) savesByUser[user.id] = new Set();
    const set = savesByUser[user.id];
    let savedNow = false;
    if (set.has(threadId)) {
      set.delete(threadId);
      showToast('Removed from Saved discussions');
    } else {
      set.add(threadId);
      savedNow = true;
      showToast('Saved to your library');
    }
    notify();
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: true, saved: savedNow };
  }

  function markThreadSolved(threadId, solved) {
    const user = getCurrentUser();
    const t = threads.find((x) => x.id === threadId);
    if (!t || !user || t.userId !== user.id) return { ok: false };
    t.isSolved = Boolean(solved);
    notify();
    showToast(t.isSolved ? 'Thread marked Solved' : 'Solved badge cleared');
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: true };
  }

  function createThread({ title, categoryId, content, tags = [], mediaPath = null, mediaKind = null, mediaAlt = null, mediaAttribution = null }) {
    const user = getCurrentUser();
    if (!user) return { requiresAuth: true };
    const cleanTitle = (title || '').trim();
    const cleanContent = (content || '').trim();
    if (cleanTitle.length < 3 || cleanContent.length < 3) {
      function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: false, error: 'Title and discussion body must each be at least 3 characters.' };
    }
    const newId = nextThreadNum++;
    const newThread = {
      id: newId,
      userId: user.id,
      categoryId: categoryId || 'general',
      tags: Array.isArray(tags) && tags.length ? tags : ['discussion'],
      title: cleanTitle,
      content: cleanContent,
      mediaPath,
      mediaKind,
      mediaAlt,
      mediaAttribution,
      views: 1,
      score: 1,
      isSolved: false,
      isFeatured: false,
      createdAt: new Date().toISOString(),
      updatedAt: null,
    };
    threads.unshift(newThread);
    if (!votesByUser[user.id]) votesByUser[user.id] = {};
    votesByUser[user.id][`thread:${newId}`] = 1;
    state.viewedInSession.add(newId);
    state.selectedThreadId = newId;
    state.view = 'thread';
    pushBrowserHistory();
    notify();
    showToast('Discussion published · +50 XP awarded');
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: true, thread: newThread };
  }

  function updateThread(threadId, { title, categoryId, content, tags, mediaPath, mediaKind, mediaAlt, mediaAttribution }) {
    const user = getCurrentUser();
    const t = threads.find((x) => x.id === threadId);
    if (!t || !user || t.userId !== user.id) return { ok: false };
    if (title !== undefined) t.title = title.trim();
    if (categoryId !== undefined) t.categoryId = categoryId;
    if (content !== undefined) t.content = content.trim();
    if (tags !== undefined) t.tags = tags;
    if (mediaPath !== undefined) {
      t.mediaPath = mediaPath;
      t.mediaKind = mediaKind;
      t.mediaAlt = mediaAlt;
      t.mediaAttribution = mediaAttribution || null;
    }
    t.updatedAt = new Date().toISOString();
    state.activeComposer = null;
    notify();
    showToast('Thread updated');
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: true };
  }

  function deleteThread(threadId) {
    const user = getCurrentUser();
    const t = threads.find((x) => x.id === threadId);
    if (!t || !user || t.userId !== user.id) return { ok: false };
    t.isDeleted = true;
    if (state.selectedThreadId === threadId && state.view === 'thread') {
      state.view = 'feed';
      pushBrowserHistory();
    }
    notify();
    showToast('Discussion deleted');
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: true };
  }

  function createReply({ threadId, parentId = null, content, mediaPath = null, mediaKind = null, mediaAlt = null, mediaAttribution = null }) {
    const user = getCurrentUser();
    if (!user) return { requiresAuth: true };
    const clean = (content || '').trim();
    if (!clean && !mediaPath) {
      function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: false, error: 'Add a message or attachment before posting your reply.' };
    }
    const id = `r_new_${nextReplyNum++}`;
    const reply = {
      id,
      threadId,
      parentId,
      userId: user.id,
      content: clean,
      mediaPath,
      mediaKind,
      mediaAlt,
      mediaAttribution,
      score: 1,
      createdAt: new Date().toISOString(),
      updatedAt: null,
      isDeletedPlaceholder: false,
      defaultCollapsed: false,
    };
    replies.push(reply);
    if (!votesByUser[user.id]) votesByUser[user.id] = {};
    votesByUser[user.id][`reply:${id}`] = 1;
    if (parentId) state.collapsedBranches.delete(parentId);
    if (parentId) state.expandedMoreBranches.add(`${threadId}:${parentId}`);
    else state.expandedMoreBranches.add(`${threadId}:root`);
    state.activeComposer = null;
    state.drafts.delete(parentId ? `reply:${parentId}` : `thread:${threadId}`);
    state.highlightedReplyId = id;
    notify();
    showToast('Reply posted · +20 XP awarded');
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: true, reply };
  }

  function updateReply(replyId, { content, mediaPath, mediaKind, mediaAlt, mediaAttribution }) {
    const user = getCurrentUser();
    const r = replies.find((x) => x.id === replyId);
    if (!r || !user || r.userId !== user.id) return { ok: false };
    if (content !== undefined) r.content = content.trim();
    if (mediaPath !== undefined) {
      r.mediaPath = mediaPath;
      r.mediaKind = mediaKind;
      r.mediaAlt = mediaAlt;
      r.mediaAttribution = mediaAttribution || null;
    }
    r.updatedAt = new Date().toISOString();
    state.activeComposer = null;
    notify();
    showToast('Reply updated');
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: true };
  }

  function deleteReply(replyId) {
    const user = getCurrentUser();
    const r = replies.find((x) => x.id === replyId);
    if (!r || !user || r.userId !== user.id) return { ok: false };
    const hasChildren = replies.some((child) => child.parentId === replyId);
    if (hasChildren) {
      r.isDeletedPlaceholder = true;
      r.userId = null;
      r.content = '';
      r.mediaPath = null;
      r.mediaKind = null;
      r.score = 0;
    } else {
      const idx = replies.indexOf(r);
      if (idx !== -1) replies.splice(idx, 1);
    }
    notify();
    showToast('Reply removed');
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: true };
  }

  function openInlineComposer(mode, targetId, parentReplyId = null) {
    state.activeComposer = { mode, targetId, parentReplyId };
    notify();
  }

  function closeComposer() {
    state.activeComposer = null;
    notify();
  }

  function setDraft(key, data) {
    if (!data || (!data.text && !data.media && !data.title)) {
      state.drafts.delete(key);
    } else {
      state.drafts.set(key, data);
    }
  }

  function getDraft(key) {
    return state.drafts.get(key) || null;
  }

  function toggleGifOfflineSimulation() {
    state.gifOfflineSimulated = !state.gifOfflineSimulated;
    return state.gifOfflineSimulated;
  }

  function setHighlightedReply(replyId) {
    state.highlightedReplyId = replyId;
    notify();
  }

  function jumpToReply(replyId) {
    let cur = replies.find((r) => r.id === replyId);
    while (cur && cur.parentId) {
      state.collapsedBranches.delete(cur.parentId);
      state.expandedMoreBranches.add(`${cur.threadId}:${cur.parentId}`);
      cur = replies.find((r) => r.id === cur.parentId);
    }
    state.expandedMoreBranches.add(`${cur?.threadId || state.selectedThreadId}:root`);
    state.highlightedReplyId = replyId;
    notify();

    requestAnimationFrame(() => {
      const elNode = document.getElementById(`comment-${replyId}`);
      if (elNode) {
        elNode.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });
  }

  function updateProfile({ displayName, bio, specialty, nameColorId, avatar }) {
    const user = getCurrentUser();
    if (!user) return { ok: false };
    if (typeof displayName === 'string' && displayName.trim()) {
      user.displayName = displayName.trim();
    }
    if (typeof bio === 'string') user.bio = bio.trim();
    if (typeof specialty === 'string') user.specialty = specialty.trim();
    if (nameColorId && USERNAME_COLOR_PRESETS.some((p) => p.id === nameColorId)) {
      user.nameColorId = nameColorId;
    }
    if (avatar !== undefined) user.avatar = avatar;
    notify();
    showToast('Profile appearance saved');
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: true, user };
  }

  function subscribe(fn) {
    listeners.add(fn);
    try {
      fn(getSnapshot());
    } catch (e) {
      console.error(e);
    }
    return () => listeners.delete(fn);
  }

  function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return {
    subscribe,
    getState: () => state,
    getSnapshot,
    getCurrentUser,
    getUserById,
    getUserByHandle,
    getUserColorHex,
    getCategory,
    getCategories: () => categories,
    getUsers: () => users,
    getUserStats,
    getUserActivity,
    getThreadContributors,
    getCommunityStats,
    getUserVote,
    isSaved,
    getReplyCount,
    getVisibleThreads,
    getPaginatedThreads,
    getCommentTree,
    getAllRepliesForThread,
    searchGlobal,
    getThreadHref,
    getProfileHref,
    getCategoryHref,
    getViewHref,
    getResolvedTheme,
    setTheme,
    setPendingAuthAction,
    consumePendingAuthAction,
    setRole,
    toggleFeaturedThread,
    moderateRemoveThread,
    loginDemo,
    registerDemoAccount,
    requestPasswordReset,
    completePasswordReset,
    logout,
    setView,
    openProfile,
    selectThread,
    openThread: (id) => selectThread(id),
    returnToFeed,
    setCategoryFilter,
    setCategory: (id) => setCategoryFilter(id),
    setTagFilter,
    setFeaturedFilter,
    setProfileFilterType,
    setProfileSort,
    setSearchQuery,
    setFeedSort,
    setCommentSort,
    setPage,
    toggleLeftSidebar,
    toggleRightSidebar,
    refreshComments,
    toggleCollapsedBranch,
    toggleBranchCollapse: (id) => toggleCollapsedBranch(id),
    expandMoreBranch,
    expandMoreReplies: (parentId) => expandMoreBranch(`${state.selectedThreadId}:${parentId}`),
    vote,
    voteThread: (id, dir) => vote('thread', id, dir),
    voteReply: (id, dir) => vote('reply', id, dir),
    toggleSave,
    toggleSaveThread: (id) => toggleSave(id),
    markThreadSolved,
    toggleSolved: (id) => {
      const t = threads.find((x) => x.id === id);
      return t ? markThreadSolved(id, !t.isSolved) : { ok: false };
    },
    createThread,
    updateThread,
    deleteThread,
    createReply,
    updateReply,
    deleteReply,
    openInlineComposer,
    openComposer: (cfg = {}) => {
      if (!getCurrentUser()) return { ok: false, requiresAuth: true, reason: 'auth' };
      const mode = cfg.type || cfg.mode || 'reply';
      const target = cfg.replyId || cfg.targetId || cfg.threadId || state.selectedThreadId;
      state.activeComposer = {
        mode,
        type: mode,
        threadId: cfg.threadId || state.selectedThreadId,
        targetId: target,
        replyId: cfg.replyId || null,
        parentReplyId: cfg.parentId || cfg.parentReplyId || null,
        parentId: cfg.parentId || cfg.parentReplyId || null,
      };
      notify();
      function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: true };
    },
    closeComposer,
    setDraft,
    getDraft,
    toggleGifOfflineSimulation,
    setHighlightedReply,
    jumpToReply,
    updateProfile,
    showToast,
  };
}

export function formatRelativeTime(iso) {
  if (!iso) return '';
  const diffMs = Math.max(0, Date.now() - new Date(iso).getTime());
  const mins = Math.floor(diffMs / 60_000);
  if (mins < 1) return 'just now';
  if (mins < 60) return `${mins}m ago`;
  const hrs = Math.floor(mins / 60);
  if (hrs < 24) return `${hrs}h ago`;
  const days = Math.floor(hrs / 24);
  if (days < 30) return `${days}d ago`;
  return new Date(iso).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

export function formatJoinedDate(dateStr) {
  if (!dateStr) return 'Member';
  const d = new Date(dateStr);
  if (Number.isNaN(d.getTime())) return dateStr;
  return d.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
}

export function formatCompactCount(num) {
  const n = Number(num) || 0;
  if (Math.abs(n) >= 1_000_000) return `${(n / 1_000_000).toFixed(1).replace(/\.0$/, '')}M`;
  if (Math.abs(n) >= 1_000) return `${(n / 1_000).toFixed(1).replace(/\.0$/, '')}k`;
  return String(n);
}

const ALLOWED_MEDIA_TYPES = new Set(['image/jpeg', 'image/png', 'image/webp', 'image/gif']);

export function validateMediaFile(file) {
  if (!file) return { ok: false, error: 'No image file provided.' };
  if (!ALLOWED_MEDIA_TYPES.has(file.type)) {
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: false, error: 'Unsupported format. Use JPEG, PNG, WebP, or GIF.' };
  }
  if (file.size > 5 * 1024 * 1024) {
    function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: false, error: 'File exceeds the 5 MB attachment cap.' };
  }
  function getResolvedTheme() {
    if (state.theme === 'system') {
      return typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: light)').matches
        ? 'light'
        : 'oled';
    }
    return state.theme || 'oled';
  }

  return { ok: true };
}
