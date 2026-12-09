// ThreadHub — Final Obsidian Bordeaux Flagship Prototype
// Persistent global header, 3-column collapsible shell, sans-serif typography,
// multi-theme support (OLED / Dark / Light / System), Chikari nested discussions,
// procedural 3D WebGL authentication, and complete member profiles.

import { formatCompactCount, formatRelativeTime } from '../../shared/presentation.js';
import {
  attachCardNavigation,
  copyText,
  createAnimatedEmblem,
  createAnimatedWordmark,
  createMemberAvatar,
  createMemberLink,
  el,
  pluralize,
  renderFormattedText,
  svgIcon,
} from '../../shared/ui-helpers.js';
import {
  buildMemberProfileView,
  buildModerationView,
  buildRulesHandbookView,
} from '../../shared/views-kit.js';
import { createOverlayController, ICONS } from './overlays.js';

function getCategoryIcon(catId) {
  switch (catId) {
    case 'all':
      return [
        { tag: 'rect', width: '7', height: '7', x: '3', y: '3', rx: '1.5' },
        { tag: 'rect', width: '7', height: '7', x: '14', y: '3', rx: '1.5' },
        { tag: 'rect', width: '7', height: '7', x: '3', y: '14', rx: '1.5' },
        { tag: 'rect', width: '7', height: '7', x: '14', y: '14', rx: '1.5' },
      ];
    case 'general':
      return [
        'M20.24 12.24a6 6 0 0 0-8.49-8.49L5 10.5V19h8.5z',
        'M16 8 2 22',
        'M17.5 15H9',
      ];
    case 'gaming':
      return [
        { tag: 'rect', width: '20', height: '12', x: '2', y: '6', rx: '4' },
        'M6 12h4',
        'M8 10v4',
        { tag: 'circle', cx: '15.5', cy: '11', r: '1' },
        { tag: 'circle', cx: '17.5', cy: '13', r: '1' },
      ];
    case 'anime':
      return [
        'm12 3-1.9 5.8a2 2 0 0 1-1.3 1.3L3 12l5.8 1.9a2 2 0 0 1 1.3 1.3L12 21l1.9-5.8a2 2 0 0 1 1.3-1.3L21 12l-5.8-1.9a2 2 0 0 1-1.3-1.3L12 3Z',
      ];
    case 'web-novels':
      return [
        'M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z',
        'M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z',
      ];
    case 'fitness':
      return ['M6.5 6.5v11', 'M17.5 6.5v11', 'M3.5 8.5v7', 'M20.5 8.5v7', 'M6.5 12h11'];
    case 'comics':
      return [{ tag: 'rect', width: '18', height: '18', x: '3', y: '3', rx: '2' }, 'M3 11h18', 'M12 3v18'];
    case 'tech-setup':
      return ['M4 17l6-6-6-6', 'M12 19h8'];
    default:
      return ICONS.reply;
  }
}

const appEl = document.getElementById('app');
const production = Boolean(appEl.dataset.forumStore);
let demoDataset;
let mountDemoSwitcher;
let store;
let resetToken;
if (production) {
  if (appEl.dataset.authMode === 'reset') {
    resetToken = new URLSearchParams(location.hash.slice(1)).get('token');
    if (location.hash) history.replaceState({}, '', location.pathname + location.search);
  }
  try {
    const { createForumStore } = await import(appEl.dataset.forumStore);
    store = await createForumStore({
      root: appEl.dataset.forumRoot, initialView: appEl.dataset.initialView,
      initialThread: appEl.dataset.initialThread, initialUser: appEl.dataset.initialUser,
      passwordMinLength: Number(appEl.dataset.passwordMinLength),
    });
    appEl.replaceChildren();
  } catch (error) {
    appEl.firstElementChild.textContent = error.message;
    throw error;
  }
} else {
  const [{ createThreadHubStore }, { BORDEAUX_DATASET }] = await Promise.all([
    import('../../shared/engine.js'), import('./data.js'),
  ]);
  demoDataset = BORDEAUX_DATASET;
  if (new URLSearchParams(location.search).get('demo') === '1') {
    ({ mountDemoSwitcher } = await import('../../shared/state-switcher.js'));
  }
  store = createThreadHubStore({ conceptName: 'ThreadHub', conceptSlug: 'obsidian-bordeaux', data: demoDataset });
}
const overlays = createOverlayController(store, { rootContainer: appEl, conceptSlug: 'obsidian-bordeaux' });

let globalHeaderEl = null;
let activeShell = null;
let leftRailEl = null;
let rightRailEl = null;
let centerColEl = null;
let centerInnerEl = null;
let leftReopenBtn = null;
let rightReopenBtn = null;
let drawerDialog = null;
let drawerScroller = null;
let communityDrawerDialog = null;
let communityDrawerScroller = null;
let mobileDockEl = null;
let lastRenderedViewSignature = '';
let lastDockScrollY = window.scrollY;
let commentsRefreshSpinning = false;

function requireAuthOrRun(actionFn) {
  if (store.getCurrentUser()) {
    actionFn();
    return;
  }
  store.setPendingAuthAction(actionFn);
  overlays.openAuthModal('login');
}

function buildSegmentedSwitch(key, options, activeValue, onSelect) {
  const wrap = el('div', { className: 'segmented-switch', role: 'group', 'aria-label': key });
  const thumb = el('span', { className: 'segmented-thumb', 'aria-hidden': 'true' });
  wrap.appendChild(thumb);

  const buttons = options.map((opt) => {
    const isActive = opt.id === activeValue;
    const btn = el(
      'button',
      {
        type: 'button',
        className: `segmented-btn ${isActive ? 'is-active' : ''}`,
        'aria-pressed': String(isActive),
        onClick: (e) => {
          e.stopPropagation();
          onSelect(opt.id);
        },
      },
      opt.label
    );
    wrap.appendChild(btn);
    return btn;
  });

  requestAnimationFrame(() => {
    const activeBtn = buttons.find((b) => b.classList.contains('is-active'));
    if (activeBtn && wrap.isConnected) {
      thumb.style.width = `${activeBtn.offsetWidth}px`;
      thumb.style.transform = `translate3d(${activeBtn.offsetLeft}px, 0, 0)`;
    }
  });

  return wrap;
}

function buildVoteControl(score, userVote, onVote, { compact = false } = {}) {
  const upBtn = el(
    'button',
    {
      type: 'button',
      className: `vote-btn vote-btn--up ${userVote === 1 ? 'is-voted' : ''}`,
      'aria-label': userVote === 1 ? 'Remove upvote' : 'Upvote',
      'aria-pressed': String(userVote === 1),
      dataset: { navStop: 'true' },
      onClick: async (e) => {
        e.stopPropagation();
        upBtn.disabled = downBtn.disabled = true;
        const res = await onVote(1, upBtn);
        upBtn.disabled = downBtn.disabled = false;
        if (res?.requiresAuth) {
          overlays.showGuestTooltip(upBtn, 'Log in to upvote discussions and replies.', () => onVote(1, upBtn));
        }
      },
    },
    svgIcon(ICONS.upArrow, { size: compact ? 13 : 14 })
  );

  const downBtn = el(
    'button',
    {
      type: 'button',
      className: `vote-btn vote-btn--down ${userVote === -1 ? 'is-voted' : ''}`,
      'aria-label': userVote === -1 ? 'Remove downvote' : 'Downvote',
      'aria-pressed': String(userVote === -1),
      dataset: { navStop: 'true' },
      onClick: async (e) => {
        e.stopPropagation();
        upBtn.disabled = downBtn.disabled = true;
        const res = await onVote(-1, downBtn);
        upBtn.disabled = downBtn.disabled = false;
        if (res?.requiresAuth) {
          overlays.showGuestTooltip(downBtn, 'Log in to vote on discussions and replies.', () => onVote(-1, downBtn));
        }
      },
    },
    svgIcon(ICONS.downArrow, { size: compact ? 13 : 14 })
  );

  return el('div', { className: `vote-pill ${compact ? 'vote-pill--compact' : ''}`, dataset: { navStop: 'true' } }, [
    upBtn,
    el('span', { className: `vote-score ${userVote !== 0 ? 'is-active' : ''}` }, formatCompactCount(score)),
    downBtn,
  ]);
}

function positionLeftRailPill(navGroup) {
  if (!navGroup) return;
  const pill = navGroup.querySelector('.rail-active-pill');
  const active = navGroup.querySelector('.rail-item.is-active');
  if (!pill || !active) {
    if (pill) pill.style.opacity = '0';
    return;
  }
  pill.style.opacity = '1';
  pill.style.height = `${active.offsetHeight}px`;
  pill.style.transform = `translate3d(0, ${active.offsetTop}px, 0)`;
}

// =========================================================
// Persistent Global Top Header (Always Visible Across All 4 Sidebar States)
// =========================================================
function renderGlobalHeader(snap) {
  globalHeaderEl.innerHTML = '';
  const currentUser = store.getCurrentUser();
  const themeIcon =
    snap.theme === 'light'
      ? ICONS.sun
      : snap.theme === 'system'
      ? ICONS.monitor
      : ICONS.moon;

  const brandLink = el(
    'a',
    {
      href: store.getCategoryHref('all'),
      className: 'gh-brand-link',
      'aria-label': 'ThreadHub Home',
      onClick: (e) => {
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
        e.preventDefault();
        store.setCategoryFilter('all');
      },
    },
    [
      createAnimatedEmblem({ size: 31 }),
      createAnimatedWordmark({ label: 'ThreadHub', variant: 'sans', className: 'gh-wordmark' }),
    ]
  );

  const leftCluster = el('div', { className: 'gh-left' }, [
    el(
      'button',
      {
        type: 'button',
        className: 'mobile-menu-btn',
        'aria-label': 'Open navigation menu',
        onClick: openNavDrawer,
      },
      svgIcon(ICONS.menu, { size: 18 })
    ),
    brandLink,
  ]);

  const searchTrigger = el(
    'button',
    {
      type: 'button',
      className: 'gh-search-btn',
      'aria-label': 'Search discussions, members, or categories',
      onClick: () => overlays.openCommandPalette(snap.searchQuery || ''),
    },
    [
      svgIcon(ICONS.search, { size: 15 }),
      el('span', { className: 'gh-search-placeholder' }, 'Search discussions, @members, #tags...'),
      el('kbd', { className: 'gh-search-kbd' }, 'Ctrl K'),
    ]
  );

  const themeBtn = el(
    'button',
    {
      type: 'button',
      className: 'gh-theme-btn',
      'aria-label': `Theme: ${snap.theme}`,
      dataset: { popoverTrigger: 'true', tooltip: 'Theme' },
      onClick: () => overlays.openThemePopover(themeBtn),
    },
    [svgIcon(themeIcon, { size: 15 }), el('span', { className: 'gh-btn-label' }, 'Theme')]
  );

  const communityDrawerBtn = el(
    'button',
    {
      type: 'button',
      className: 'mobile-community-btn',
      'aria-label': 'Open community panel',
      dataset: { tooltip: 'Community' },
      onClick: openCommunityDrawer,
    },
    svgIcon(ICONS.sidebarRight, { size: 16 })
  );

  const unreadNotifCount = currentUser ? store.getUnreadNotificationCount() : 0;

  const notifBtn = el(
    'button',
    {
      type: 'button',
      className: `gh-notif-btn ${unreadNotifCount > 0 ? 'has-unread' : ''}`,
      'aria-label':
        unreadNotifCount > 0
          ? `Notifications (${unreadNotifCount} unread)`
          : 'Notifications',
      dataset: { popoverTrigger: 'true', tooltip: 'Notifications' },
      onClick: () => overlays.openNotificationsPanel(notifBtn),
    },
    [
      svgIcon(ICONS.bell, { size: 16 }),
      unreadNotifCount > 0
        ? el(
            'span',
            { className: 'gh-notif-badge tabular-nums', 'aria-hidden': 'true' },
            unreadNotifCount > 9 ? '9+' : String(unreadNotifCount)
          )
        : null,
    ]
  );

  const createPostBtn = el(
    'button',
    {
      type: 'button',
      className: 'gh-create-btn th-accent-btn-sm',
      onClick: () => requireAuthOrRun(() => overlays.openNewThreadModal()),
    },
    [svgIcon(ICONS.plus, { size: 15 }), el('span', { className: 'gh-create-label' }, 'Create Post')]
  );

  const authControls = !currentUser
    ? [
        el(
          'button',
          {
            type: 'button',
            className: 'gh-login-btn',
            onClick: () => overlays.openAuthModal('login'),
          },
          'Log in'
        ),
        el(
          'button',
          {
            type: 'button',
            className: 'gh-signup-btn',
            onClick: () => overlays.openAuthModal('signup'),
          },
          'Sign Up'
        ),
      ]
    : [
        el(
          'button',
          {
            type: 'button',
            className: 'gh-account-btn',
            dataset: { popoverTrigger: 'true' },
            'aria-label': `Account menu for ${currentUser.displayName}`,
            onClick: () => overlays.openAccountMenu(authControls[0]),
          },
          [
            createMemberAvatar(currentUser, { className: 'gh-account-av', size: 26 }),
            el('span', { className: 'gh-account-name' }, currentUser.displayName),
            svgIcon(ICONS.chevronDown, { size: 14, className: 'gh-account-chev' }),
          ]
        ),
      ];

  const rightCluster = el('div', { className: 'gh-right' }, [
    communityDrawerBtn,
    notifBtn,
    themeBtn,
    createPostBtn,
    ...authControls,
  ]);

  globalHeaderEl.append(leftCluster, searchTrigger, rightCluster);
}

// =========================================================
// Left Navigation Rail & Mobile Drawer
// =========================================================
function buildNavGroupsHtml(snap, stats, currentUser, { isDrawer = false } = {}) {
  const categories = store.getCategories().filter((c) => c.id !== 'all');

  const makeNavButton = ({ label, iconPaths, count = null, active = false, href = null, onClick }) => {
    const tag = href ? 'a' : 'button';
    const attrs = {
      className: `rail-item ${active ? 'is-active' : ''}`,
      onClick: (e) => {
        if (href && (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0)) return;
        e.preventDefault();
        if (isDrawer) closeNavDrawer();
        onClick();
      },
    };
    if (tag === 'a') attrs.href = href;
    else attrs.type = 'button';

    return el(tag, attrs, [
      el('span', { className: 'rail-item-icon' }, svgIcon(iconPaths, { size: 16 })),
      el('span', { className: 'rail-item-text' }, label),
      count !== null ? el('span', { className: 'rail-item-count' }, String(count)) : null,
    ]);
  };

  // Primary Views (Everything, Featured, Solved, Saved, My Posts, My Profile, optional Admin Moderation)
  const primaryGroup = el('div', { className: 'rail-nav-group' }, [
    el('span', { className: 'rail-active-pill', 'aria-hidden': 'true' }),
    makeNavButton({
      label: 'Everything',
      iconPaths: getCategoryIcon('all'),
      count: stats.categoryCounts.all ?? 0,
      active: snap.view === 'feed' && snap.categoryFilter === 'all' && !snap.tagFilter,
      href: store.getCategoryHref('all'),
      onClick: () => store.setCategoryFilter('all'),
    }),
    makeNavButton({
      label: 'Featured',
      iconPaths: ICONS.sparkles,
      count: stats.featuredThreads,
      active: snap.view === 'featured',
      href: store.getViewHref('featured'),
      onClick: () => store.setView('featured'),
    }),
    makeNavButton({
      label: 'Solved',
      iconPaths: ICONS.checkCircle,
      count: stats.solvedThreads,
      active: snap.view === 'solved',
      href: store.getViewHref('solved'),
      onClick: () => store.setView('solved'),
    }),
    makeNavButton({
      label: 'Saved',
      iconPaths: ICONS.bookmark,
      active: snap.view === 'saved',
      href: currentUser ? store.getViewHref('saved') : null,
      onClick: () => requireAuthOrRun(() => store.setView('saved')),
    }),
    makeNavButton({
      label: 'My Posts',
      iconPaths: ICONS.edit,
      active: snap.view === 'my-posts',
      href: currentUser ? store.getViewHref('my-posts') : null,
      onClick: () => requireAuthOrRun(() => store.setView('my-posts')),
    }),
    makeNavButton({
      label: 'My Profile',
      iconPaths: ICONS.user,
      active:
        snap.view === 'profile' &&
        Boolean(currentUser && snap.viewedProfileUserId === currentUser.id),
      href: currentUser ? store.getProfileHref(currentUser.id) : null,
      onClick: () =>
        requireAuthOrRun(() => {
          const cu = store.getCurrentUser();
          if (cu) store.openProfile(cu.id);
        }),
    }),
    snap.role === 'admin'
      ? makeNavButton({
          label: 'Moderation',
          iconPaths: ICONS.shield,
          active: snap.view === 'moderation',
          href: store.getViewHref('moderation'),
          onClick: () => store.setView('moderation'),
        })
      : null,
  ]);

  // 7 Categories
  const catGroup = el('div', { className: 'rail-nav-group' }, [
    el('span', { className: 'rail-active-pill', 'aria-hidden': 'true' }),
    ...categories.map((cat) =>
      makeNavButton({
        label: cat.name,
        iconPaths: getCategoryIcon(cat.id),
        count: stats.categoryCounts[cat.id] ?? 0,
        active: snap.view === 'feed' && snap.categoryFilter === cat.id && !snap.tagFilter,
        href: store.getCategoryHref(cat.id),
        onClick: () => store.setCategoryFilter(cat.id),
      })
    ),
  ]);

  // Lower Handbook link
  const lowerGroup = el('div', { className: 'rail-nav-group' }, [
    el('span', { className: 'rail-active-pill', 'aria-hidden': 'true' }),
    makeNavButton({
      label: 'Rules & FAQ',
      iconPaths: ICONS.book,
      active: snap.view === 'rules',
      href: store.getViewHref('rules'),
      onClick: () => store.setView('rules'),
    }),
  ]);

  requestAnimationFrame(() => {
    positionLeftRailPill(primaryGroup);
    positionLeftRailPill(catGroup);
    positionLeftRailPill(lowerGroup);
  });

  return { primaryGroup, catGroup, lowerGroup };
}

function renderLeftRail(snap) {
  leftRailEl.innerHTML = '';
  const stats = store.getCommunityStats();
  const currentUser = store.getCurrentUser();
  const { primaryGroup, catGroup, lowerGroup } = buildNavGroupsHtml(snap, stats, currentUser, {
    isDrawer: false,
  });

  const topEdge = el('div', { className: 'rail-edge-head' }, [
    el('span', { className: 'rail-section-label' }, 'EXPLORE'),
    el(
      'button',
      {
        type: 'button',
        className: 'rail-collapse-btn',
        'aria-label': 'Collapse left navigation',
        dataset: { tooltip: 'Collapse navigation' },
        onClick: () => store.toggleLeftSidebar(true),
      },
      svgIcon(ICONS.sidebarLeft, { size: 15 })
    ),
  ]);

  const scrollArea = el('div', { className: 'rail-scroll-area' }, [
    primaryGroup,
    el('div', { className: 'rail-section-label rail-section-label--spaced' }, 'COMMUNITIES'),
    catGroup,
  ]);

  const footer = el('div', { className: 'rail-lower-group' }, [lowerGroup]);

  leftRailEl.append(topEdge, scrollArea, footer);
}

// =========================================================
// Mobile / Tablet Navigation Drawer (< 1024px)
// =========================================================
function ensureDrawer() {
  if (drawerDialog) return;
  drawerDialog = el('dialog', { className: 'nav-drawer', 'aria-label': 'Navigation menu' });
  drawerScroller = el('div', { className: 'nav-drawer-scroller' });
  const sheet = el('div', { className: 'nav-drawer-sheet' });
  drawerScroller.appendChild(sheet);
  drawerDialog.appendChild(drawerScroller);
  document.body.appendChild(drawerDialog);

  drawerDialog.addEventListener('click', (e) => {
    if (e.target === drawerDialog || e.target === drawerScroller) {
      closeNavDrawer();
    }
  });
  drawerDialog.addEventListener('cancel', (e) => {
    e.preventDefault();
    closeNavDrawer();
  });
}

function openNavDrawer() {
  ensureDrawer();
  renderDrawerContent(store.getState());
  if (!drawerDialog.open) drawerDialog.showModal();
}

function closeNavDrawer() {
  if (drawerDialog?.open) drawerDialog.close();
}

function renderDrawerContent(snap) {
  ensureDrawer();
  const sheet = drawerScroller.querySelector('.nav-drawer-sheet');
  sheet.innerHTML = '';
  const stats = store.getCommunityStats();
  const currentUser = store.getCurrentUser();
  const { primaryGroup, catGroup, lowerGroup } = buildNavGroupsHtml(snap, stats, currentUser, {
    isDrawer: true,
  });

  sheet.append(
    el('div', { className: 'drawer-top-head' }, [
      el('div', { className: 'drawer-brand' }, [
        createAnimatedEmblem({ size: 24 }),
        createAnimatedWordmark({ label: 'ThreadHub', variant: 'sans', className: 'gh-wordmark' }),
      ]),
      el(
        'button',
        {
          type: 'button',
          className: 'th-icon-close',
          'aria-label': 'Close navigation drawer',
          onClick: closeNavDrawer,
        },
        svgIcon(ICONS.close, { size: 18 })
      ),
    ]),
    el('div', { className: 'rail-section-label' }, 'EXPLORE'),
    primaryGroup,
    el('div', { className: 'rail-section-label rail-section-label--spaced' }, 'COMMUNITIES'),
    catGroup,
    el('div', { className: 'drawer-foot-wrap' }, [lowerGroup])
  );
}

// =========================================================
// Center Feed View (Content-First, Zero Oversized Hero)
// =========================================================
function buildFeedCard(thread, snap) {
  const author = store.getUserById(thread.userId);
  const cat = store.getCategory(thread.categoryId);
  const replyCount = store.getReplyCount(thread.id);
  const userVote = store.getUserVote('thread', thread.id);
  const saved = store.isSaved(thread.id);
  const currentUser = store.getCurrentUser();
  const canModify = Boolean(currentUser && currentUser.id === thread.userId);
  const href = store.getThreadHref(thread.id);

  const excerptEl = el('div', { className: 'feed-excerpt' });
  renderFormattedText(excerptEl, thread.content, { excerptOnly: true });

  const mediaBox = thread.mediaPath
    ? el('div', { className: 'feed-thumb' }, [
        el('img', {
          src: thread.mediaPath,
          alt: thread.mediaAlt || thread.title,
          width: thread.mediaKind === 'gif' ? 320 : 280,
          height: thread.mediaKind === 'gif' ? 190 : 186,
        }),
        thread.mediaKind === 'gif' ? el('span', { className: 'thumb-gif-pill' }, 'GIF') : null,
      ])
    : null;

  const saveBtn = el(
    'button',
    {
      type: 'button',
      className: `card-action-btn ${saved ? 'is-saved' : ''}`,
      'aria-label': saved ? 'Remove saved thread' : 'Save thread',
      'aria-pressed': String(saved),
      dataset: { navStop: 'true' },
      onClick: async (e) => {
        e.stopPropagation();
        saveBtn.disabled = true;
        const res = await store.toggleSave(thread.id);
        saveBtn.disabled = false;
        if (res?.requiresAuth) {
          overlays.showGuestTooltip(saveBtn, 'Log in to save discussions.', () => store.toggleSave(thread.id));
        }
      },
    },
    [svgIcon(ICONS.bookmark, { size: 14 }), el('span', {}, saved ? 'Saved' : 'Save')]
  );

  const extraAdminItems =
    snap.role === 'admin'
      ? [
          {
            label: thread.isFeatured ? 'Unfeature post' : 'Feature post',
            icon: ICONS.sparkles,
            onClick: () => store.toggleThreadFeatured(thread.id),
          },
          {
            label: 'Remove (Moderation)',
            icon: ICONS.trash,
            danger: true,
            onClick: () => overlays.openConfirmDialog({
              title: 'Remove discussion?', message: 'This discussion and its replies will be removed.',
              confirmLabel: 'Remove discussion', onConfirm: () => store.removeThreadModeration(thread.id),
            }),
          },
        ]
      : [];

  const moreBtn = el(
    'button',
    {
      type: 'button',
      className: 'card-action-icon-btn',
      'aria-label': 'Thread actions',
      'aria-haspopup': 'menu',
      'aria-expanded': 'false',
      dataset: { popoverTrigger: 'true', navStop: 'true' },
      onClick: (e) => {
        e.stopPropagation();
        overlays.showMoreMenu(moreBtn, {
          canModify,
          permalink: new URL(href, location.href).href,
          extraItems: extraAdminItems,
          onEdit: () => overlays.openNewThreadModal(thread),
          onDelete: () =>
            overlays.openConfirmDialog({
              title: 'Delete discussion?',
              message: 'This discussion will be removed from the public feed.',
              confirmLabel: 'Delete thread',
              onConfirm: () => store.deleteThread(thread.id),
            }),
        });
      },
    },
    svgIcon(ICONS.more, { size: 15 })
  );

  const tagsRow = (thread.tags || []).length
    ? el(
        'div',
        { className: 'feed-tags-row' },
        thread.tags.slice(0, 3).map((tag) =>
          el(
            'button',
            {
              type: 'button',
              className: `tag-chip ${snap.tagFilter === tag ? 'is-active' : ''}`,
              dataset: { navStop: 'true' },
              onClick: (e) => {
                e.stopPropagation();
                store.setTagFilter(snap.tagFilter === tag ? null : tag);
              },
            },
            `#${tag}`
          )
        )
      )
    : null;

  const card = el('article', { className: 'feed-card' }, [
    el('div', { className: 'feed-card-layout' }, [
      el('div', { className: 'feed-card-main' }, [
        el('div', { className: 'feed-card-top' }, [
          createMemberLink(store, author, {
            showAvatar: true,
            showDisplayName: true,
            showHandle: true,
            avatarSize: 22,
          }),
          el('span', { className: 'meta-dot', 'aria-hidden': 'true' }, '·'),
          el(
            'a',
            {
              href: store.getCategoryHref(cat.id),
              className: 'cat-chip-link',
              dataset: { navStop: 'true' },
              onClick: (e) => {
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
                e.preventDefault();
                e.stopPropagation();
                store.setCategoryFilter(cat.id);
              },
            },
            cat.name
          ),
          thread.isFeatured ? el('span', { className: 'featured-mini-badge' }, 'Featured') : null,
          thread.isSolved
            ? el('span', { className: 'solved-badge' }, [svgIcon(ICONS.checkCircle, { size: 11 }), el('span', {}, 'Solved')])
            : null,
          el('span', { className: 'meta-time' }, formatRelativeTime(thread.createdAt)),
        ]),
        el('h2', { className: 'feed-title' }, [
          el(
            'a',
            {
              href,
              className: 'th-card-primary-link',
              onClick: (e) => {
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
                e.preventDefault();
                store.selectThread(thread.id);
              },
            },
            thread.title
          ),
        ]),
        excerptEl,
        tagsRow,
        el('div', { className: 'card-actions-bar' }, [
          buildVoteControl(thread.score, userVote, (dir) => store.vote('thread', thread.id, dir)),
          el('span', { className: 'card-stat-pill' }, [
            svgIcon(ICONS.reply, { size: 14 }),
            el('span', {}, pluralize(replyCount, 'reply', 'replies')),
          ]),
          el('span', { className: 'card-views' }, `${formatCompactCount(thread.views)} views`),
          saveBtn,
          moreBtn,
        ]),
      ]),
      mediaBox,
    ]),
  ]);

  attachCardNavigation(card, { href, onOpen: () => store.selectThread(thread.id) });
  return card;
}

function buildMobileCategoryStrip(snap) {
  const cats = store.getCategories();
  return el(
    'div',
    { className: 'mobile-cat-strip', role: 'navigation', 'aria-label': 'Categories' },
    cats.map((cat) => {
      const isAct = snap.view === 'feed' && snap.categoryFilter === cat.id && !snap.tagFilter;
      return el(
        'button',
        {
          type: 'button',
          className: `mobile-cat-chip ${isAct ? 'is-active' : ''}`,
          'aria-pressed': String(isAct),
          onClick: () => store.setCategoryFilter(cat.id),
        },
        [el('span', { className: 'mobile-cat-hash', 'aria-hidden': 'true' }, '#'), el('span', {}, cat.name)]
      );
    })
  );
}

function renderFeedView(snap) {
  const { items, totalCount, page, totalPages } = store.getPaginatedThreads();
  const cat = store.getCategory(snap.categoryFilter);
  const currentUser = store.getCurrentUser();
  const myPosts = production && snap.view === 'my-posts';
  const saved = production && snap.view === 'saved';
  const ownReplies = myPosts ? store.getMyReplies() : [];

  let headline = cat.name;
  let subline = cat.shortDesc;
  if (snap.view === 'featured') {
    headline = 'Featured Discussions';
    subline = 'Highlighted builds, guides, and standout community conversations.';
  } else if (snap.view === 'solved') {
    headline = 'Solved Questions';
    subline = 'Threads with confirmed answers and solutions from members.';
  } else if (snap.view === 'saved') {
    headline = 'Saved Threads';
    subline = 'Discussions you bookmarked for later reading.';
  } else if (snap.view === 'my-posts') {
    headline = 'My Posts';
    subline = myPosts ? 'Your discussions and replies.' : currentUser ? `Started by ${currentUser.displayName} (@${currentUser.handle}).` : '';
  }
  if (!production) {
    subline = `${subline ? `${subline} · ` : ''}Static preview. Accounts and activity are simulated.`;
  } else if (snap.view === 'feed' && snap.categoryFilter === 'all') {
    subline = `${subline ? `${subline} · ` : ''}Includes fictional demo discussions.`;
  }

  const filterChips = [];
  if (snap.tagFilter) {
    filterChips.push(
      el(
        'button',
        {
          type: 'button',
          className: 'active-filter-chip',
          onClick: () => store.setTagFilter(null),
        },
        [`#${snap.tagFilter}`, el('span', { 'aria-hidden': 'true' }, '×')]
      )
    );
  }
  if (snap.searchQuery) {
    filterChips.push(
      el(
        'button',
        {
          type: 'button',
          className: 'active-filter-chip',
          onClick: () => store.setSearchQuery(''),
        },
        [`"${snap.searchQuery}"`, el('span', { 'aria-hidden': 'true' }, '×')]
      )
    );
  }

  const mobileCategoryStrip =
    snap.view === 'feed' || snap.view === 'featured' || snap.view === 'solved'
      ? buildMobileCategoryStrip(snap)
      : null;

  const introHeader = el('section', { className: 'feed-header-bar' }, [
    el('div', { className: 'feed-header-copy' }, [
      el('div', { className: 'feed-title-line' }, [
        el('h1', { className: 'feed-h1', id: 'main-heading' }, headline),
        el('span', { className: 'feed-count-badge' }, String(totalCount)),
        ...filterChips,
      ]),
      el('p', { className: 'feed-sub' }, subline),
    ]),
    myPosts || saved ? null : el('div', { className: 'feed-sort-controls' }, [
      buildSegmentedSwitch(
        'Sort discussions',
        [
          { id: 'recent', label: 'Recent' },
          { id: 'top', label: 'Top' },
          { id: 'discussed', label: 'Discussed' },
        ],
        snap.feedSort,
        (sort) => store.setFeedSort(sort)
      ),
    ]),
  ]);

  const container = el('div', { className: 'feed-stack' }, [mobileCategoryStrip, introHeader]);

  if (items.length) {
    const listWrap = el('div', { className: 'feed-list' });
    items.forEach((t) => listWrap.appendChild(buildFeedCard(t, snap)));
    container.appendChild(listWrap);
  } else if ((myPosts && !ownReplies.length) || saved) {
    container.appendChild(el('div', { className: 'empty-feed-panel' }, [
      el('h2', { className: 'empty-feed-h2' }, saved ? 'No saved discussions yet' : 'No posts yet'),
      el('p', { className: 'empty-feed-p' }, saved ? 'Save a discussion to find it here.' : 'Your discussions and replies will appear here.'),
    ]));
  } else if (!myPosts) {
    container.appendChild(
      el('div', { className: 'empty-feed-panel' }, [
        el('h2', { className: 'empty-feed-h2' }, 'No matching discussions here yet'),
        el(
          'p',
          { className: 'empty-feed-p' },
          snap.searchQuery || snap.tagFilter
            ? 'Clear your active filter to return to the full stream.'
            : 'Start the first discussion in this space.'
        ),
        el(
          'button',
          {
            type: 'button',
            className: 'th-accent-btn',
            onClick: () => {
              if (snap.searchQuery || snap.tagFilter) {
                store.setSearchQuery('');
                store.setTagFilter(null);
              } else {
                requireAuthOrRun(() => overlays.openNewThreadModal());
              }
            },
          },
          snap.searchQuery || snap.tagFilter ? 'Reset Filters' : 'Create Post'
        ),
      ])
    );
  }

  if (myPosts && (ownReplies.length || (items.length && page === 1))) {
    container.append(el('section', { className: 'feed-list', 'aria-label': 'My replies' }, [
      el('h2', { className: 'empty-feed-h2' }, 'My replies'),
      ...ownReplies.map((reply) => el('a', {
        className: 'rc-thread-item',
        href: new URL(store.getThreadHref(reply.threadId) + '#comment-' + reply.id, location.href).href,
      }, [
        el('strong', {}, reply.threadTitle),
        el('div', { className: 'feed-excerpt' }, reply.content || 'Media reply'),
      ])),
      !ownReplies.length ? el('p', { className: 'empty-feed-p' }, 'Your replies will appear here.') : null,
    ]));
  }
  if (totalPages > 1) {
    const pageButtons = [];
    for (let p = 1; p <= totalPages; p++) {
      pageButtons.push(
        el(
          'button',
          {
            type: 'button',
            className: `page-num-btn ${p === page ? 'is-active' : ''}`,
            'aria-current': p === page ? 'page' : undefined,
            onClick: () => store.setPage(p),
          },
          String(p)
        )
      );
    }

    container.appendChild(
      el('nav', { className: 'feed-pagination', 'aria-label': myPosts ? 'My posts pages' : 'Discussion pages' }, [
        el(
          'button',
          {
            type: 'button',
            className: 'th-ghost-btn-sm',
            disabled: page <= 1,
            onClick: () => store.setPage(page - 1),
          },
          '← Previous'
        ),
        el('div', { className: 'page-nums' }, pageButtons),
        el(
          'button',
          {
            type: 'button',
            className: 'th-ghost-btn-sm',
            disabled: page >= totalPages,
            onClick: () => store.setPage(page + 1),
          },
          'Next →'
        ),
      ])
    );
  }

  return container;
}

// =========================================================
// Thread Detail & Chikari Nested Comment Tree
// =========================================================
function highlightAncestorChain(replyId, active) {
  let curEl = document.getElementById(`comment-${replyId}`);
  while (curEl) {
    curEl.classList.toggle('is-ancestor-lit', active);
    const parentId = curEl.dataset.parentReplyId;
    curEl = parentId ? document.getElementById(`comment-${parentId}`) : null;
  }
}

function renderCommentNode(node, snap, thread, depth = 0, { hasNextSibling = false } = {}) {
  const isCollapsed = snap.collapsedBranches.has(node.id);
  const currentUser = store.getCurrentUser();
  const author = store.getUserById(node.userId);
  const parentAuthor = node.parentId
    ? (() => {
        const pr = store.getAllRepliesForThread(thread.id).find((x) => x.id === node.parentId);
        return pr && !pr.isDeletedPlaceholder ? store.getUserById(pr.userId) : null;
      })()
    : null;
  const userVote = store.getUserVote('reply', node.id);
  const canModify = Boolean(currentUser && node.userId === currentUser.id && !node.isDeletedPlaceholder);
  const isEditing =
    snap.activeComposer?.mode === 'edit-reply' && snap.activeComposer?.targetId === node.id;
  const isReplyingHere =
    snap.activeComposer?.mode === 'reply' && snap.activeComposer?.parentReplyId === node.id;

  const visualDepth = Math.min(depth, 4);

  const nodeEl = el('div', {
    id: `comment-${node.id}`,
    className: `comment-node depth-${visualDepth} ${snap.highlightedReplyId === node.id ? 'is-highlighted' : ''} ${
      isCollapsed ? 'is-collapsed' : ''
    } ${node.isDeletedPlaceholder ? 'is-deleted' : ''}`,
    dataset: {
      replyId: node.id,
      parentReplyId: node.parentId || '',
      depth: String(visualDepth),
    },
  });

  if (depth > 0) {
    nodeEl.appendChild(el('span', { className: 'ob-branch-elbow', 'aria-hidden': 'true' }));
  }

  const hasChildren = node.children.length > 0;

  const avatarNode = node.isDeletedPlaceholder
    ? el('span', { className: 'deleted-av', 'aria-hidden': 'true' }, '—')
    : el(
        'a',
        {
          href: store.getProfileHref(author?.id),
          className: 'comment-avatar-link',
          dataset: { hoverUser: author?.id },
          'aria-label': `View ${author?.displayName || 'member'} profile`,
          onClick: (e) => {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
            e.preventDefault();
            if (author) store.openProfile(author.id);
          },
        },
        [
          createMemberAvatar(author, { className: 'comment-avatar', size: 32 }),
        ]
      );

  const headRow = el('div', { className: 'comment-head' }, [
    avatarNode,
    el('div', { className: 'comment-head-meta' }, [
      node.isDeletedPlaceholder
        ? el('span', { className: 'deleted-author-label' }, '[deleted comment]')
        : createMemberLink(store, author, { showAvatar: false, showDisplayName: true, showHandle: true }),
      node.userId === thread.userId ? el('span', { className: 'op-tag' }, 'OP') : null,
      parentAuthor
        ? el(
            'button',
            {
              type: 'button',
              className: 'parent-ref-btn',
              dataset: { tooltip: `Jump to @${parentAuthor.handle}` },
              onMouseEnter: () => highlightAncestorChain(node.parentId, true),
              onMouseLeave: () => highlightAncestorChain(node.parentId, false),
              onClick: () => store.jumpToReply(node.parentId),
            },
            [svgIcon(ICONS.arrowUpLeft, { size: 12 }), el('span', {}, `to @${parentAuthor.handle}`)]
          )
        : null,
      el('span', { className: 'meta-time' }, formatRelativeTime(node.createdAt)),
      node.updatedAt
        ? el('span', { className: 'edited-stamp' }, `edited`)
        : null,
    ]),
    hasChildren
      ? el(
          'button',
          {
            type: 'button',
            className: 'collapse-branch-pill',
            'aria-expanded': String(!isCollapsed),
            onClick: () => store.toggleCollapsedBranch(node.id),
          },
          isCollapsed ? `Expand (${pluralize(node.descendantCount, 'reply', 'replies')})` : 'Collapse'
        )
      : null,
  ]);

  const cardWrap = el('div', { className: 'comment-card-surface' }, [headRow]);

  if (isCollapsed) {
    cardWrap.appendChild(
      el(
        'button',
        {
          type: 'button',
          className: 'collapsed-summary-btn',
          onClick: () => store.toggleCollapsedBranch(node.id),
        },
        `Branch folded — click to reveal ${pluralize(node.descendantCount + 1, 'comment', 'comments')}`
      )
    );
  } else if (isEditing) {
    cardWrap.appendChild(
      overlays.buildInlineComposer({
        draftKey: `edit-reply:${node.id}`,
        submitLabel: 'Save edit',
        replyingToLabel: 'Editing your reply',
        initialText: node.content,
        initialMedia: node.mediaPath
          ? {
              url: node.mediaPath,
              kind: node.mediaKind || 'image',
              alt: node.mediaAlt || '',
              attribution: node.mediaAttribution || null,
            }
          : null,
        onCancel: () => store.closeComposer(),
        onSubmit: (payload) => store.updateReply(node.id, payload),
      })
    );
  } else {
    if (node.isDeletedPlaceholder) {
      cardWrap.appendChild(
        el(
          'p',
          { className: 'deleted-placeholder-copy' },
          'This comment was removed by its author; nested replies below remain intact.'
        )
      );
    } else {
      const bodyEl = el('div', { className: 'comment-body' });
      renderFormattedText(bodyEl, node.content, {
        getUserByHandle: store.getUserByHandle,
        getProfileHref: store.getProfileHref,
        onMentionClick: (_, u) => store.openProfile(u.id),
      });
      cardWrap.appendChild(bodyEl);

      if (node.mediaPath) {
        cardWrap.appendChild(
          el(
            'button',
            {
              type: 'button',
              className: 'comment-media-btn',
              onClick: () =>
                overlays.openLightbox({
                  src: node.mediaPath,
                  alt: node.mediaAlt || 'Reply attachment',
                  attribution: node.mediaAttribution || '',
                }),
            },
            [
              el('img', {
                src: node.mediaPath,
                alt: node.mediaAlt || 'Reply media',
                width: 320,
                height: 190,
                className: 'comment-media-img',
              }),
              node.mediaAttribution
                ? el('span', { className: 'media-attr-tag' }, node.mediaAttribution)
                : null,
            ]
          )
        );
      }

      const permalinkHref = new URL(store.getThreadHref(thread.id) + '#comment-' + node.id, location.href).href;
      const replyBtn = el(
        'button',
        {
          type: 'button',
          className: 'comment-act-btn',
          onClick: () => {
            if (!currentUser) {
              overlays.showGuestTooltip(replyBtn, 'Log in to reply.', () => store.openInlineComposer('reply', thread.id, node.id));
              return;
            }
            store.openInlineComposer('reply', thread.id, node.id);
          },
        },
        [svgIcon(ICONS.reply, { size: 13 }), el('span', {}, 'Reply')]
      );

      const moreBtn = el(
        'button',
        {
          type: 'button',
          className: 'comment-act-btn comment-more-btn',
          'aria-label': 'More reply actions',
          'aria-haspopup': 'menu',
          'aria-expanded': 'false',
          dataset: { popoverTrigger: 'true' },
          onClick: () => {
            overlays.showMoreMenu(moreBtn, {
              canModify,
              permalink: permalinkHref,
              extraItems: [
                {
                  label: 'Copy text',
                  icon: ICONS.copy,
                  onClick: async () => store.showToast(await copyText(node.content) ? 'Reply text copied' : 'Could not copy reply text'),
                },
                ...(production && snap.role === 'admin' && !canModify ? [{
                  label: 'Remove reply (Moderation)', icon: ICONS.trash, danger: true,
                  onClick: () => overlays.openConfirmDialog({
                    title: 'Remove reply?', message: 'Nested replies will be preserved.',
                    confirmLabel: 'Remove reply', onConfirm: () => store.removeReplyModeration(node.id),
                  }),
                }] : []),
              ],
              onEdit: () => store.openInlineComposer('edit-reply', node.id, null),
              onDelete: () =>
                overlays.openConfirmDialog({
                  title: 'Delete reply?',
                  message: hasChildren
                    ? 'Nested replies beneath this comment will be preserved with a structural placeholder.'
                    : 'This reply will be removed permanently from the thread.',
                  confirmLabel: 'Delete reply',
                  onConfirm: () => store.deleteReply(node.id),
                }),
            });
          },
        },
        svgIcon(ICONS.more, { size: 14 })
      );

      cardWrap.appendChild(
        el('div', { className: 'comment-actions-row' }, [
          buildVoteControl(node.score, userVote, (dir) => store.vote('reply', node.id, dir), { compact: true }),
          replyBtn,
          node.parentId
            ? el(
                'button',
                {
                  type: 'button',
                  className: 'comment-act-btn comment-secondary-actions',
                  onClick: () => store.jumpToReply(node.parentId),
                },
                'Parent'
              )
            : null,
          moreBtn,
        ])
      );
    }

    if (isReplyingHere) {
      cardWrap.appendChild(
        el(
          'div',
          { className: 'inline-reply-slot' },
          overlays.buildInlineComposer({
            draftKey: `reply:${node.id}`,
            submitLabel: 'Post reply',
            replyingToLabel: author ? `Replying to @${author.handle}` : 'Replying to branch',
            placeholder: `Reply to @${author?.handle || 'member'}... (Ctrl+V pastes image)`,
            onCancel: () => store.closeComposer(),
            onSubmit: (payload) =>
              store.createReply({
                threadId: thread.id,
                parentId: node.id,
                ...payload,
              }),
          })
        )
      );
    }
  }

  nodeEl.appendChild(cardWrap);

  if (!isCollapsed && node.children.length > 0) {
    const parentKey = `${thread.id}:${node.id}`;
    const expandedAll = snap.expandedMoreBranches.has(parentKey);
    const visibleKids = expandedAll ? node.children : node.children.slice(0, 3);
    const hiddenCount = node.children.length - visibleKids.length;

    const kidsWrap = el('div', {
      className: 'ob-comment-children',
      dataset: { depth: String(Math.min(depth + 1, 4)) },
    });
    visibleKids.forEach((child, idx) => {
      kidsWrap.appendChild(
        renderCommentNode(child, snap, thread, depth + 1, {
          hasNextSibling: idx < visibleKids.length - 1 || hiddenCount > 0,
        })
      );
    });

    if (hiddenCount > 0) {
      kidsWrap.appendChild(
        el(
          'button',
          {
            type: 'button',
            className: 'show-more-btn',
            onClick: () => store.expandMoreBranch(parentKey),
          },
          `Show ${pluralize(hiddenCount, 'more reply', 'more replies')} →`
        )
      );
    }
    nodeEl.appendChild(kidsWrap);
  }

  return nodeEl;
}

function renderThreadView(snap) {
  const thread = production ? store.getActiveThread() :
    store.getVisibleThreads().find((x) => x.id === snap.selectedThreadId) ||
    demoDataset.threads.find((x) => x.id === snap.selectedThreadId);

  if (!thread) {
    return el('div', { className: 'empty-feed-panel' }, [
      el('h2', { className: 'empty-feed-h2' }, 'Discussion unavailable'),
      el('button', { type: 'button', className: 'th-accent-btn', onClick: () => store.setView('feed') }, 'Return to Feed'),
    ]);
  }

  const author = store.getUserById(thread.userId);
  const cat = store.getCategory(thread.categoryId);
  const currentUser = store.getCurrentUser();
  const canModify = Boolean(currentUser && currentUser.id === thread.userId);
  const userVote = store.getUserVote('thread', thread.id);
  const saved = store.isSaved(thread.id);
  const replyCount = store.getReplyCount(thread.id);
  const opStats = author ? store.getUserStats(author.id) : null;

  const opBodyEl = el('div', { className: 'op-prose' });
  renderFormattedText(opBodyEl, thread.content, {
    getUserByHandle: store.getUserByHandle,
    getProfileHref: store.getProfileHref,
    onMentionClick: (_, u) => store.openProfile(u.id),
  });

  const opMedia = thread.mediaPath
    ? el(
        'button',
        {
          type: 'button',
          className: 'op-media-trigger',
          onClick: () =>
            overlays.openLightbox({
              src: thread.mediaPath,
              alt: thread.mediaAlt || thread.title,
              attribution: thread.mediaAttribution || '',
            }),
        },
        [
          el('img', {
            src: thread.mediaPath,
            alt: thread.mediaAlt || thread.title,
            width: thread.mediaKind === 'gif' ? 320 : 960,
            height: thread.mediaKind === 'gif' ? 190 : 540,
            className: 'op-media-img',
          }),
          thread.mediaAttribution ? el('span', { className: 'media-attr-tag' }, thread.mediaAttribution) : null,
        ]
      )
    : null;

  const saveBtn = el(
    'button',
    {
      type: 'button',
      className: `card-action-btn ${saved ? 'is-saved' : ''}`,
      'aria-pressed': String(saved),
      onClick: async () => {
        saveBtn.disabled = true;
        const res = await store.toggleSave(thread.id);
        saveBtn.disabled = false;
        if (res?.requiresAuth) overlays.showGuestTooltip(saveBtn, 'Log in to save discussions.', () => store.toggleSave(thread.id));
      },
    },
    [svgIcon(ICONS.bookmark, { size: 15 }), el('span', {}, saved ? 'Saved' : 'Save')]
  );

  const extraAdminItems =
    snap.role === 'admin'
      ? [
          {
            label: thread.isFeatured ? 'Unfeature thread' : 'Feature thread',
            icon: ICONS.sparkles,
            onClick: () => store.toggleThreadFeatured(thread.id),
          },
          {
            label: 'Remove (Moderation)',
            icon: ICONS.trash,
            danger: true,
            onClick: () => overlays.openConfirmDialog({
              title: 'Remove discussion?', message: 'This discussion and its replies will be removed.',
              confirmLabel: 'Remove discussion', onConfirm: () => store.removeThreadModeration(thread.id),
            }),
          },
        ]
      : [];

  const opMoreBtn = el(
    'button',
    {
      type: 'button',
      className: 'card-action-btn',
      'aria-label': 'Discussion actions',
      'aria-haspopup': 'menu',
      'aria-expanded': 'false',
      dataset: { popoverTrigger: 'true' },
      onClick: () => {
        overlays.showMoreMenu(opMoreBtn, {
          canModify,
          permalink: new URL(store.getThreadHref(thread.id), location.href).href,
          extraItems: extraAdminItems,
          onEdit: () => overlays.openNewThreadModal(thread),
          onDelete: () =>
            overlays.openConfirmDialog({
              title: 'Delete discussion?',
              message: 'This discussion and its stream card will be deleted.',
              confirmLabel: 'Delete discussion',
              onConfirm: () => store.deleteThread(thread.id),
            }),
        });
      },
    },
    [svgIcon(ICONS.more, { size: 15 }), el('span', {}, 'More')]
  );

  const opCard = el('article', { className: 'op-card' }, [
    el('div', { className: 'op-top-badges' }, [
      el(
        'button',
        {
          type: 'button',
          className: 'top-back-btn',
          onClick: () => store.returnToFeed(),
        },
        [svgIcon(ICONS.back, { size: 15 }), el('span', {}, 'Back')]
      ),
      el(
        'a',
        {
          href: store.getCategoryHref(cat.id),
          className: 'cat-chip-link',
          onClick: (e) => {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
            e.preventDefault();
            store.setCategoryFilter(cat.id);
          },
        },
        cat.name
      ),
      thread.isFeatured ? el('span', { className: 'featured-mini-badge' }, 'Featured') : null,
      thread.isSolved
        ? el('span', { className: 'solved-badge' }, [svgIcon(ICONS.checkCircle, { size: 13 }), el('span', {}, 'Solved')])
        : null,
    ]),
    el('h1', { className: 'op-title', id: 'main-heading' }, thread.title),
    el('div', { className: 'op-author-bar' }, [
      createMemberLink(store, author, { showAvatar: true, showDisplayName: true, showHandle: true, avatarSize: 36 }),
      opStats ? el('span', { className: 'op-xp-pill' }, `${opStats.xp} XP`) : null,
      el('span', { className: 'meta-dot', 'aria-hidden': 'true' }, '·'),
      el('span', { className: 'meta-time' }, formatRelativeTime(thread.createdAt)),
      thread.updatedAt ? el('span', { className: 'edited-stamp' }, `edited ${formatRelativeTime(thread.updatedAt)}`) : null,
      el('span', { className: 'meta-views-right' }, `${formatCompactCount(thread.views)} views`),
    ]),
    opBodyEl,
    opMedia,
    (thread.tags || []).length
      ? el(
          'div',
          { className: 'op-tags-row' },
          thread.tags.map((tag) =>
            el(
              'button',
              {
                type: 'button',
                className: 'tag-chip',
                onClick: () => store.setTagFilter(tag),
              },
              `#${tag}`
            )
          )
        )
      : null,
    el('div', { className: 'op-actions-bar' }, [
      buildVoteControl(thread.score, userVote, (dir) => store.vote('thread', thread.id, dir)),
      saveBtn,
      canModify
        ? el(
            'button',
            {
              type: 'button',
              className: `card-action-btn ${thread.isSolved ? 'is-solved-active' : ''}`,
              onClick: () => store.markThreadSolved(thread.id, !thread.isSolved),
            },
            [svgIcon(ICONS.checkCircle, { size: 15 }), el('span', {}, thread.isSolved ? 'Solved ✓' : 'Mark Solved')]
          )
        : null,
      opMoreBtn,
    ]),
  ]);

  const refreshBtn = el(
    'button',
    {
      type: 'button',
      className: `comments-refresh-btn ${commentsRefreshSpinning ? 'is-spinning' : ''}`,
      dataset: { tooltip: 'Refresh replies' },
      onClick: () => {
        commentsRefreshSpinning = true;
        refreshBtn.classList.add('is-spinning');
        store.refreshComments(thread.id);
        setTimeout(() => {
          commentsRefreshSpinning = false;
          refreshBtn.classList.remove('is-spinning');
        }, 420);
      },
    },
    [svgIcon(ICONS.refresh, { size: 14 }), el('span', {}, 'Refresh')]
  );

  const topComposerSlot = el('div', { className: 'top-composer-slot' });
  if (!currentUser) {
    topComposerSlot.appendChild(
      el(
        'button',
        {
          type: 'button',
          className: 'guest-composer-banner',
          onClick: () => overlays.openAuthModal('login'),
        },
        [
          el('span', {}, 'Log in to join the conversation (+20 XP per reply).'),
          el('span', { className: 'th-accent-btn-sm' }, 'Log in'),
        ]
      )
    );
  } else {
    topComposerSlot.appendChild(
      overlays.buildInlineComposer({
        draftKey: `thread:${thread.id}`,
        submitLabel: 'Post reply',
        replyingToLabel: author ? `Replying to @${author.handle}'s thread` : 'Replying to thread',
        placeholder: 'Write a reply...',
        onSubmit: (payload) => store.createReply({ threadId: thread.id, parentId: null, ...payload }),
      })
    );
  }

  const commentTreeEl = el('div', { className: 'thread-tree' });
  const roots = store.getCommentTree(thread.id, snap.commentSort);

  if (!roots.length) {
    commentTreeEl.appendChild(
      el('div', { className: 'empty-comments' }, 'No replies yet. Open the conversation with the first response.')
    );
  } else {
    const rootKey = `${thread.id}:root`;
    const expandedAll = snap.expandedMoreBranches.has(rootKey);
    const visibleRoots = expandedAll ? roots : roots.slice(0, 5);
    const hiddenRootsCount = roots.length - visibleRoots.length;

    visibleRoots.forEach((node, idx) => {
      commentTreeEl.appendChild(
        renderCommentNode(node, snap, thread, 0, {
          hasNextSibling: idx < visibleRoots.length - 1 || hiddenRootsCount > 0,
        })
      );
    });

    if (hiddenRootsCount > 0) {
      commentTreeEl.appendChild(
        el(
          'button',
          {
            type: 'button',
            className: 'show-more-btn',
            onClick: () => store.expandMoreBranch(rootKey),
          },
          `Show ${pluralize(hiddenRootsCount, 'more top-level reply', 'more top-level replies')} →`
        )
      );
    }
  }

  const commentsSection = el('section', { className: 'comments-section', 'aria-label': 'Replies' }, [
    el('div', { className: 'comments-header' }, [
      el('h2', { className: 'comments-heading' }, [
        el('span', {}, 'Replies'),
        el('span', { className: 'comments-count-pill' }, String(replyCount)),
      ]),
      el('div', { className: 'comments-header-tools' }, [
        refreshBtn,
        buildSegmentedSwitch(
          'Sort comments',
          [
            { id: 'top', label: 'Top' },
            { id: 'new', label: 'New' },
            { id: 'old', label: 'Oldest' },
          ],
          snap.commentSort,
          (sMode) => store.setCommentSort(sMode)
        ),
      ]),
    ]),
    topComposerSlot,
    commentTreeEl,
  ]);

  return el('div', { className: 'thread-detail-wrap' }, [opCard, commentsSection]);
}

// =========================================================
// Right Sidebar & Mobile Community Drawer
// =========================================================
function ensureCommunityDrawer() {
  if (communityDrawerDialog) return;
  communityDrawerDialog = el('dialog', {
    className: 'community-drawer',
    'aria-label': 'Community overview',
  });
  communityDrawerScroller = el('div', { className: 'community-drawer-scroller' });
  const sheet = el('div', { className: 'community-drawer-sheet' });
  communityDrawerScroller.appendChild(sheet);
  communityDrawerDialog.appendChild(communityDrawerScroller);
  document.body.appendChild(communityDrawerDialog);

  communityDrawerDialog.addEventListener('click', (e) => {
    if (e.target === communityDrawerDialog || e.target === communityDrawerScroller) {
      closeCommunityDrawer();
    }
  });
  communityDrawerDialog.addEventListener('cancel', (e) => {
    e.preventDefault();
    closeCommunityDrawer();
  });
}

function openCommunityDrawer() {
  ensureCommunityDrawer();
  renderCommunityDrawerContent(store.getState());
  if (!communityDrawerDialog.open) communityDrawerDialog.showModal();
}

function closeCommunityDrawer() {
  if (communityDrawerDialog?.open) communityDrawerDialog.close();
}

function populateCommunityCards(targetEl, snap, { onNavigate } = {}) {
  const cStats = store.getCommunityStats();
  const wrapClick = (fn) => () => {
    onNavigate?.();
    fn();
  };

  if (snap.view === 'thread') {
    const thread = production ? store.getActiveThread() :
      store.getVisibleThreads().find((x) => x.id === snap.selectedThreadId) ||
      demoDataset.threads.find((x) => x.id === snap.selectedThreadId);

    if (thread) {
      const author = store.getUserById(thread.userId);
      const authorStats = author ? store.getUserStats(author.id) : null;
      const contributors = store.getThreadContributors(thread.id);
      const related = store.getRelatedThreads?.() ?? demoDataset.threads
        .filter((x) => !x.isDeleted && x.categoryId === thread.categoryId && x.id !== thread.id)
        .slice(0, 3);

      if (author && authorStats) {
        targetEl.appendChild(
          el('section', { className: 'right-card' }, [
            el('div', { className: 'right-card-eyebrow' }, 'ABOUT THE AUTHOR'),
            el('div', { className: 'rc-author-head' }, [
              createMemberLink(store, author, {
                showAvatar: true,
                showDisplayName: true,
                showHandle: true,
                avatarSize: 38,
              }),
            ]),
            el('p', { className: 'rc-author-bio' }, author.bio),
            el('div', { className: 'rc-stat-strip' }, [
              el('span', {}, `${authorStats.xp} XP`),
              el('span', {}, pluralize(authorStats.threadCount, 'thread', 'threads')),
              el('span', {}, `Score +${authorStats.netScore}`),
            ]),
          ])
        );
      }

      targetEl.appendChild(
        el('section', { className: 'right-card' }, [
          el('div', { className: 'right-card-eyebrow' }, `PARTICIPANTS (${contributors.length})`),
          el(
            'div',
            { className: 'rc-contrib-list' },
            contributors.map(({ user, replyTotal, isOp }) =>
              el('div', { className: 'rc-contrib-row' }, [
                createMemberLink(store, user, {
                  showAvatar: true,
                  showDisplayName: true,
                  showHandle: true,
                  avatarSize: 24,
                }),
                el('span', { className: 'rc-contrib-badge' }, isOp ? 'OP' : pluralize(replyTotal, 'reply', 'replies')),
              ])
            )
          ),
        ])
      );

      if (related.length) {
        targetEl.appendChild(
          el('section', { className: 'right-card' }, [
            el('div', { className: 'right-card-eyebrow' }, `MORE IN ${store.getCategory(thread.categoryId).name.toUpperCase()}`),
            el(
              'div',
              { className: 'rc-thread-links' },
              related.map((rt) =>
                el(
                  'a',
                  {
                    href: store.getThreadHref(rt.id),
                    className: 'rc-thread-item',
                    onClick: (e) => {
                      if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
                      e.preventDefault();
                      wrapClick(() => store.selectThread(rt.id))();
                    },
                  },
                  [
                    el('div', { className: 'rc-thread-item-title' }, rt.title),
                    el(
                      'div',
                      { className: 'rc-thread-item-meta' },
                      `${pluralize(store.getReplyCount(rt.id), 'reply', 'replies')} · ${formatCompactCount(rt.views)} views`
                    ),
                  ]
                )
              )
            ),
          ])
        );
      }
      return;
    }
  }

  if (snap.view === 'profile') {
    const allUsers = (store.getTopContributors?.() ?? store.getUsers())
      .map((u) => ({ user: u, stats: store.getUserStats(u.id) }))
      .sort((a, b) => b.stats.xp - a.stats.xp)
      .slice(0, 10);

    targetEl.append(
      el('section', { className: 'right-card' }, [
        el('div', { className: 'right-card-eyebrow' }, 'REPUTATION LEDGER'),
        el('div', { className: 'rc-xp-rule-row' }, [el('strong', {}, '+50 XP'), el('span', {}, 'Per eligible discussion')]),
        el('div', { className: 'rc-xp-rule-row' }, [el('strong', {}, '+20 XP'), el('span', {}, 'Per eligible reply')]),
      ]),
      el('section', { className: 'right-card' }, [
        el('div', { className: 'right-card-eyebrow' }, `TOP MEMBERS (${cStats.memberCount})`),
        el(
          'div',
          { className: 'rc-contrib-list' },
          allUsers.map(({ user, stats }) =>
            el('div', { className: `rc-contrib-row ${snap.viewedProfileUserId === user.id ? 'is-viewing' : ''}` }, [
              createMemberLink(store, user, {
                showAvatar: true,
                showDisplayName: true,
                showHandle: false,
                avatarSize: 24,
              }),
              el('span', { className: 'rc-contrib-badge' }, `${stats.xp} XP`),
            ])
          )
        ),
      ])
    );
    return;
  }

  // Feed Order: 1. Active Discussions, 2. Top Contributors, 3. Community Pulse
  const activeList = store.getActiveDiscussions?.() ?? demoDataset.threads
    .filter((t) => !t.isDeleted && (snap.categoryFilter === 'all' || t.categoryId === snap.categoryFilter))
    .sort((a, b) => store.getReplyCount(b.id) + b.score * 0.1 - (store.getReplyCount(a.id) + a.score * 0.1))
    .slice(0, 4);

  const topContributors = (store.getTopContributors?.() ?? store.getUsers())
    .map((u) => ({ user: u, stats: store.getUserStats(u.id) }))
    .sort((a, b) => b.stats.xp - a.stats.xp)
    .slice(0, 5);

  targetEl.append(
    el('section', { className: 'right-card' }, [
      el('div', { className: 'right-card-eyebrow' }, 'ACTIVE DISCUSSIONS'),
      el(
        'div',
        { className: 'rc-thread-links' },
        activeList.map((t) =>
          el(
            'a',
            {
              href: store.getThreadHref(t.id),
              className: 'rc-thread-item',
              onClick: (e) => {
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
                e.preventDefault();
                wrapClick(() => store.selectThread(t.id))();
              },
            },
            [
              el('div', { className: 'rc-thread-item-title' }, t.title),
              el(
                'div',
                { className: 'rc-thread-item-meta' },
                `${store.getCategory(t.categoryId).name} · ${pluralize(store.getReplyCount(t.id), 'reply', 'replies')} · ${formatCompactCount(t.views)} views`
              ),
            ]
          )
        )
      ),
    ]),
    el('section', { className: 'right-card' }, [
      el('div', { className: 'right-card-eyebrow' }, 'TOP CONTRIBUTORS'),
      el(
        'div',
        { className: 'rc-contrib-list' },
        topContributors.map(({ user, stats }) =>
          el('div', { className: 'rc-contrib-row' }, [
            createMemberLink(store, user, {
              showAvatar: true,
              showDisplayName: true,
              showHandle: true,
              avatarSize: 24,
            }),
            el('span', { className: 'rc-contrib-badge' }, `${stats.xp} XP`),
          ])
        )
      ),
    ]),
    el('section', { className: 'right-card right-card--pulse' }, [
      el('div', { className: 'right-card-eyebrow' }, 'COMMUNITY PULSE'),
      el('div', { className: 'rc-pulse-row' }, [
        el('div', { className: 'rc-pulse-stat' }, [el('strong', {}, String(cStats.memberCount)), el('span', {}, 'Members')]),
        el('div', { className: 'rc-pulse-stat' }, [el('strong', {}, String(cStats.totalThreads)), el('span', {}, 'Threads')]),
        el('div', { className: 'rc-pulse-stat' }, [el('strong', {}, String(cStats.totalReplies)), el('span', {}, 'Replies')]),
        el('div', { className: 'rc-pulse-stat' }, [el('strong', {}, formatCompactCount(cStats.totalViews)), el('span', {}, 'Views')]),
      ]),
    ])
  );
}

function renderCommunityDrawerContent(snap) {
  ensureCommunityDrawer();
  const sheet = communityDrawerScroller.querySelector('.community-drawer-sheet');
  sheet.innerHTML = '';
  sheet.appendChild(
    el('div', { className: 'drawer-top-head' }, [
      el('span', { className: 'right-rail-eyebrow' }, 'COMMUNITY OVERVIEW'),
      el(
        'button',
        {
          type: 'button',
          className: 'th-icon-close',
          'aria-label': 'Close community panel',
          onClick: closeCommunityDrawer,
        },
        svgIcon(ICONS.close, { size: 18 })
      ),
    ])
  );
  populateCommunityCards(sheet, snap, { onNavigate: closeCommunityDrawer });
}

function renderRightRail(snap) {
  rightRailEl.innerHTML = '';

  const header = el('div', { className: 'right-rail-top' }, [
    el('span', { className: 'right-rail-eyebrow' }, 'COMMUNITY'),
    el(
      'button',
      {
        type: 'button',
        className: 'rail-collapse-btn',
        'aria-label': 'Collapse right sidebar',
        dataset: { tooltip: 'Collapse sidebar' },
        onClick: () => store.toggleRightSidebar(true),
      },
      svgIcon(ICONS.sidebarRight, { size: 15 })
    ),
  ]);

  rightRailEl.appendChild(header);
  populateCommunityCards(rightRailEl, snap);
}

// =========================================================
// Scroll-Tucking Mobile Bottom Navigation (< 768px)
// =========================================================
function renderMobileDock(snap) {
  mobileDockEl.innerHTML = '';
  const currentUser = store.getCurrentUser();

  const mkDockBtn = (label, iconPaths, active, onClick, { guestLocked = false } = {}) =>
    el(
      'button',
      {
        type: 'button',
        className: `mobile-dock-btn ${active ? 'is-active' : ''} ${guestLocked ? 'is-guest-gated' : ''}`,
        onClick,
      },
      [svgIcon(iconPaths, { size: 18 }), el('span', {}, label)]
    );

  const isHomeActive = snap.view === 'feed' || snap.view === 'featured' || snap.view === 'solved';

  mobileDockEl.append(
    mkDockBtn('Home', getCategoryIcon('all'), isHomeActive, () => store.setView('feed')),
    mkDockBtn('Search', ICONS.search, false, () => overlays.openCommandPalette()),
    mkDockBtn('Post', ICONS.plus, false, () => requireAuthOrRun(() => overlays.openNewThreadModal()), {
      guestLocked: !currentUser,
    }),
    mkDockBtn(
      'Saved',
      ICONS.bookmark,
      snap.view === 'saved',
      () => requireAuthOrRun(() => store.setView('saved')),
      { guestLocked: !currentUser }
    ),
    mkDockBtn(
      'Profile',
      ICONS.user,
      snap.view === 'profile' && Boolean(currentUser && snap.viewedProfileUserId === currentUser.id),
      () =>
        requireAuthOrRun(() => {
          const cu = store.getCurrentUser();
          if (cu) store.openProfile(cu.id);
        }),
      { guestLocked: !currentUser }
    )
  );
}

// =========================================================
// Shell Mounting & Master Render Cycle
// =========================================================
function ensureShell() {
  if (activeShell) return;

  globalHeaderEl = el('header', { className: 'global-header', 'aria-label': 'Global navigation' });
  leftRailEl = el('aside', { className: 'left-rail', 'aria-label': 'Primary navigation sidebar' });
  centerInnerEl = el('div', { className: 'center-inner' });
  centerColEl = el('main', { id: 'main-feed', className: 'center-col' }, [centerInnerEl]);
  rightRailEl = el('aside', { className: 'right-rail', 'aria-label': 'Context sidebar' });
  mobileDockEl = el('nav', { className: 'mobile-dock', 'aria-label': 'Mobile quick navigation' });

  leftReopenBtn = el(
    'button',
    {
      type: 'button',
      className: 'edge-reopen-btn edge-reopen-btn--left',
      'aria-label': 'Reopen left navigation',
      dataset: { tooltip: 'Show navigation' },
      onClick: () => store.toggleLeftSidebar(false),
    },
    svgIcon(ICONS.chevronRight, { size: 15 })
  );

  rightReopenBtn = el(
    'button',
    {
      type: 'button',
      className: 'edge-reopen-btn edge-reopen-btn--right',
      'aria-label': 'Reopen right sidebar',
      dataset: { tooltip: 'Show community panel' },
      onClick: () => store.toggleRightSidebar(false),
    },
    svgIcon(ICONS.sidebarRight, { size: 15 })
  );

  activeShell = el('div', { className: 'app-shell' }, [
    leftRailEl,
    centerColEl,
    rightRailEl,
    leftReopenBtn,
    rightReopenBtn,
  ]);

  appEl.append(globalHeaderEl, activeShell, mobileDockEl);
  if (mountDemoSwitcher) {
    appEl.append(mountDemoSwitcher(store, {
      activeSlug: 'obsidian-bordeaux',
      onOpenAuth: (tab) => overlays.openAuthModal(tab),
    }));
  }

  window.addEventListener(
    'scroll',
    () => {
      if (window.innerWidth > 767) return;
      const cur = window.scrollY;
      if (cur > lastDockScrollY + 18 && cur > 140) {
        mobileDockEl.classList.add('is-tucked');
      } else if (cur < lastDockScrollY - 12 || cur < 80) {
        mobileDockEl.classList.remove('is-tucked');
      }
      lastDockScrollY = cur;
    },
    { passive: true }
  );
}

const toastHost = el('div', { className: 'ob-toast', 'aria-live': 'polite', hidden: true });
appEl.appendChild(toastHost);

function applyResolvedTheme() {
  const resolved = store.getResolvedTheme();
  document.documentElement.dataset.theme = resolved;
}

if (window.matchMedia) {
  const mq = window.matchMedia('(prefers-color-scheme: light)');
  const onSystemThemeChange = () => {
    if (store.getState().theme === 'system') applyResolvedTheme();
  };
  if (typeof mq.addEventListener === 'function') mq.addEventListener('change', onSystemThemeChange);
  else if (typeof mq.addListener === 'function') mq.addListener(onSystemThemeChange);
}

function render(snap) {
  ensureShell();
  applyResolvedTheme();
  const leftClosed = Boolean(snap.leftSidebarCollapsed);
  const rightClosed = Boolean(snap.rightSidebarCollapsed);

  activeShell.classList.toggle('is-left-collapsed', leftClosed);
  activeShell.classList.toggle('is-right-collapsed', rightClosed);

  leftRailEl.inert = leftClosed;
  leftRailEl.setAttribute('aria-hidden', String(leftClosed));
  rightRailEl.inert = rightClosed;
  rightRailEl.setAttribute('aria-hidden', String(rightClosed));

  leftReopenBtn.hidden = !leftClosed;
  rightReopenBtn.hidden = !rightClosed;

  renderGlobalHeader(snap);
  renderLeftRail(snap);
  renderRightRail(snap);
  renderMobileDock(snap);
  if (drawerDialog?.open) {
    renderDrawerContent(snap);
  }
  if (communityDrawerDialog?.open) {
    renderCommunityDrawerContent(snap);
  }

  centerInnerEl.innerHTML = '';
  const viewBody = el('div', { className: 'center-view-body' });
  if (snap.loading || snap.error) {
    viewBody.appendChild(el('div', { className: 'empty-feed-panel', role: 'status' }, [
      el('p', {}, snap.error || 'Loading discussions…'),
      snap.error ? el('button', { type: 'button', className: 'th-accent-btn', onClick: () => store.setView('feed') }, 'Return to Feed') : null,
    ]));
  } else if (snap.view === 'thread') {
    viewBody.appendChild(renderThreadView(snap));
  } else if (snap.view === 'profile') {
    viewBody.appendChild(buildMemberProfileView(store));
  } else if (snap.view === 'rules') {
    viewBody.appendChild(buildRulesHandbookView(store));
  } else if (snap.view === 'moderation') {
    viewBody.appendChild(buildModerationView(store));
  } else {
    viewBody.appendChild(renderFeedView(snap));
  }

  const nextSig = `${snap.view}:${snap.selectedThreadId}:${snap.viewedProfileUserId}:${snap.categoryFilter}`;
  if (nextSig !== lastRenderedViewSignature) {
    viewBody.classList.add('is-entering');
    lastRenderedViewSignature = nextSig;
  }
  centerInnerEl.appendChild(viewBody);

  if (snap.toastMessage) {
    toastHost.textContent = snap.toastMessage;
    toastHost.hidden = false;
  } else {
    toastHost.hidden = true;
  }
}

store.subscribe(render);
if (production && appEl.dataset.authMode) {
  const returnTo = appEl.dataset.returnTo;
  overlays.openAuthModal({
    tab: appEl.dataset.authMode, resetToken,
    onAuthenticated: returnTo ? () => location.assign(returnTo) : undefined,
  });
  resetToken = undefined;
}
