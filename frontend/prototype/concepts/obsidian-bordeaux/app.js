// Obsidian Bordeaux — Selected ThreadHub Flagship Prototype
// Three-column OLED obsidian + wine-red craft experience with collapsible sidebars,
// full-card navigation & scroll restoration, connected member profiles + hovercards,
// 7 community spaces, nested Chikari reply trees, Ctrl+K command palette, and signature auth.

import {
  createThreadHubStore,
  formatCompactCount,
  formatRelativeTime,
} from '../../shared/engine.js';
import {
  attachCardNavigation,
  createAnimatedEmblem,
  createAnimatedWordmark,
  createMemberLink,
  el,
  pluralize,
  renderFormattedText,
  svgIcon,
} from '../../shared/ui-helpers.js';
import { mountDemoSwitcher } from '../../shared/state-switcher.js';
import { buildMemberProfileView, buildRulesHandbookView } from '../../shared/views-kit.js';
import { BORDEAUX_DATASET } from './data.js';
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
      return [
        'M6.5 6.5v11',
        'M17.5 6.5v11',
        'M3.5 8.5v7',
        'M20.5 8.5v7',
        'M6.5 12h11',
      ];
    case 'comics':
      return [
        { tag: 'rect', width: '18', height: '18', x: '3', y: '3', rx: '2' },
        'M3 11h18',
        'M12 3v18',
      ];
    case 'tech-setup':
      return [
        'M4 17l6-6-6-6',
        'M12 19h8',
      ];
    default:
      return ICONS.reply;
  }
}

const store = createThreadHubStore({
  conceptName: 'Obsidian Bordeaux',
  conceptSlug: 'obsidian-bordeaux',
  data: BORDEAUX_DATASET,
});

const appEl = document.getElementById('app');
const overlays = createOverlayController(store, { rootContainer: appEl, conceptSlug: 'obsidian-bordeaux' });

let activeShell = null;
let leftRailEl = null;
let rightRailEl = null;
let centerColEl = null;
let centerInnerEl = null;
let drawerDialog = null;
let drawerScroller = null;
let mobileDockEl = null;
let lastRenderedViewSignature = '';
let lastDockScrollY = window.scrollY;
let commentsRefreshSpinning = false;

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
      onClick: (e) => {
        e.stopPropagation();
        const res = onVote(1, upBtn);
        if (res?.requiresAuth) {
          overlays.showGuestTooltip(upBtn, 'Sign in to upvote and boost community signals.');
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
      onClick: (e) => {
        e.stopPropagation();
        const res = onVote(-1, downBtn);
        if (res?.requiresAuth) {
          overlays.showGuestTooltip(downBtn, 'Sign in to vote on discussions and replies.');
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

function buildNavGroupsHtml(snap, stats, currentUser, { isDrawer = false } = {}) {
  const categories = store.getCategories();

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
      el('span', { className: 'rail-item-icon' }, svgIcon(iconPaths, { size: 17 })),
      el('span', { className: 'rail-item-text' }, label),
      count !== null ? el('span', { className: 'rail-item-count' }, String(count)) : null,
    ]);
  };

  // Spaces section
  const spacesGroup = el('div', { className: 'rail-nav-group' }, [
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

  // Library & Community section
  const libGroup = el('div', { className: 'rail-nav-group' }, [
    el('span', { className: 'rail-active-pill', 'aria-hidden': 'true' }),
    makeNavButton({
      label: 'Featured / Solved',
      iconPaths: ICONS.sparkles,
      count: stats.featuredOrSolvedCount,
      active: snap.view === 'featured',
      href: store.getViewHref('featured'),
      onClick: () => store.setView('featured'),
    }),
    makeNavButton({
      label: 'Saved',
      iconPaths: ICONS.bookmark,
      active: snap.view === 'saved',
      href: currentUser ? store.getViewHref('saved') : null,
      onClick: () => {
        if (!currentUser) {
          overlays.openAuthModal('login');
          return;
        }
        store.setView('saved');
      },
    }),
    makeNavButton({
      label: 'My Posts',
      iconPaths: ICONS.edit,
      active: snap.view === 'my-posts',
      href: currentUser ? store.getViewHref('my-posts') : null,
      onClick: () => {
        if (!currentUser) {
          overlays.openAuthModal('login');
          return;
        }
        store.setView('my-posts');
      },
    }),
    makeNavButton({
      label: 'My Profile',
      iconPaths: ICONS.user,
      active:
        snap.view === 'profile' &&
        Boolean(currentUser && snap.viewedProfileUserId === currentUser.id),
      href: currentUser ? store.getProfileHref(currentUser.id) : null,
      onClick: () => {
        if (!currentUser) {
          overlays.openAuthModal('login');
          return;
        }
        store.openProfile(currentUser.id);
      },
    }),
    makeNavButton({
      label: 'Rules & FAQ',
      iconPaths: ICONS.book,
      active: snap.view === 'rules',
      href: store.getViewHref('rules'),
      onClick: () => store.setView('rules'),
    }),
  ]);

  requestAnimationFrame(() => {
    positionLeftRailPill(spacesGroup);
    positionLeftRailPill(libGroup);
  });

  return { spacesGroup, libGroup };
}

function buildRailFooterCard(snap, currentUser, { isDrawer = false } = {}) {
  if (!currentUser) {
    return el('div', { className: 'rail-guest-card' }, [
      el('div', { className: 'rail-guest-title' }, 'Join ThreadHub'),
      el(
        'p',
        { className: 'rail-guest-copy' },
        'Vote, customize profile tint, earn +50 / +20 XP, and post nested replies.'
      ),
      el('div', { className: 'rail-guest-actions' }, [
        el(
          'button',
          {
            type: 'button',
            className: 'th-accent-btn-sm rail-guest-btn',
            onClick: () => {
              if (isDrawer) closeNavDrawer();
              overlays.openAuthModal('login');
            },
          },
          'Sign in / Register'
        ),
        el(
          'button',
          {
            type: 'button',
            className: 'th-ghost-btn-sm',
            onClick: () => {
              if (isDrawer) closeNavDrawer();
              store.setRole('member');
              store.showToast('Signed in as @riley (Demo Member)');
            },
          },
          '@riley'
        ),
      ]),
    ]);
  }

  const uStats = store.getUserStats(currentUser.id);
  const colorHex = store.getUserColorHex(currentUser);

  return el('div', { className: 'rail-member-card' }, [
    el(
      'a',
      {
        href: store.getProfileHref(currentUser.id),
        className: 'rail-member-profile-link',
        dataset: { hoverUser: currentUser.id },
        onClick: (e) => {
          if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
          e.preventDefault();
          if (isDrawer) closeNavDrawer();
          store.openProfile(currentUser.id);
        },
      },
      [
        el('img', {
          src: currentUser.avatar,
          alt: currentUser.displayName,
          className: 'rail-member-av',
          width: 36,
          height: 36,
        }),
        el('div', { className: 'rail-member-info' }, [
          el('div', { className: 'rail-member-dn' }, currentUser.displayName),
          el('div', { className: 'rail-member-sub' }, [
            el('span', { style: { color: colorHex } }, `@${currentUser.handle}`),
            el('span', {}, ` · ${uStats.xp} XP`),
          ]),
        ]),
      ]
    ),
    el(
      'button',
      {
        type: 'button',
        className: 'rail-signout-btn',
        title: 'Account menu or switch persona',
        'aria-label': 'Account options & sign out',
        dataset: { popoverTrigger: 'true' },
        onClick: (e) => {
          const btn = e.currentTarget;
          overlays.showMoreMenu(btn, {
            extraItems: [
              {
                label: 'Open my profile',
                icon: ICONS.user,
                onClick: () => {
                  if (isDrawer) closeNavDrawer();
                  store.openProfile(currentUser.id);
                },
              },
              {
                label: 'Switch account / Sign in',
                icon: ICONS.sparkles,
                onClick: () => {
                  if (isDrawer) closeNavDrawer();
                  overlays.openAuthModal('login');
                },
              },
              {
                label: 'Sign out to Guest',
                icon: ICONS.arrowUpLeft,
                danger: true,
                onClick: () => {
                  if (isDrawer) closeNavDrawer();
                  store.setRole('guest');
                  store.showToast('Signed out · viewing as Guest');
                },
              },
            ],
          });
        },
      },
      svgIcon(ICONS.more, { size: 16 })
    ),
  ]);
}

function renderLeftRail(snap) {
  leftRailEl.innerHTML = '';
  const stats = store.getCommunityStats();
  const currentUser = store.getCurrentUser();

  const brandHeader = el('div', { className: 'rail-brand-row' }, [
    el(
      'a',
      {
        href: store.getCategoryHref('all'),
        className: 'brand-home-link',
        'aria-label': 'ThreadHub Home',
        onClick: (e) => {
          if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
          e.preventDefault();
          store.setCategoryFilter('all');
        },
      },
      [
        createAnimatedEmblem({ size: 28 }),
        createAnimatedWordmark({ label: 'ThreadHub', variant: 'sans', className: 'ob-brand-wordmark' }),
      ]
    ),
    el(
      'button',
      {
        type: 'button',
        className: 'rail-collapse-btn',
        title: 'Collapse navigation sidebar',
        'aria-label': 'Collapse left navigation sidebar',
        onClick: () => store.toggleLeftSidebar(true),
      },
      svgIcon(ICONS.sidebarLeft, { size: 16 })
    ),
  ]);

  const composeBtn = el(
    'button',
    {
      type: 'button',
      className: 'rail-compose-btn th-accent-btn',
      onClick: () => {
        if (!currentUser) {
          overlays.openAuthModal('login');
        } else {
          overlays.openNewThreadModal();
        }
      },
    },
    [svgIcon(ICONS.plus, { size: 16 }), el('span', {}, 'New Discussion')]
  );

  const { spacesGroup, libGroup } = buildNavGroupsHtml(snap, stats, currentUser, { isDrawer: false });

  const scrollArea = el('div', { className: 'rail-scroll-area' }, [
    el('div', { className: 'rail-section-label' }, [
      el('span', {}, 'Spaces'),
      el('span', { className: 'rail-section-badge' }, '7'),
    ]),
    spacesGroup,
    el('div', { className: 'rail-section-label rail-section-label--spaced' }, 'Library'),
    libGroup,
  ]);

  const innerWrap = el('div', { className: 'left-rail-inner' }, [
    brandHeader,
    composeBtn,
    scrollArea,
    buildRailFooterCard(snap, currentUser, { isDrawer: false }),
  ]);

  leftRailEl.appendChild(innerWrap);
}

// =========================================================
// Mobile / Tablet Swipeable Navigation Drawer (< 1024px)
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
  if (!drawerDialog.open) {
    drawerDialog.showModal();
  }
}

function closeNavDrawer() {
  if (drawerDialog?.open) {
    drawerDialog.close();
  }
}

function renderDrawerContent(snap) {
  ensureDrawer();
  const sheet = drawerScroller.querySelector('.nav-drawer-sheet');
  sheet.innerHTML = '';
  const stats = store.getCommunityStats();
  const currentUser = store.getCurrentUser();
  const { spacesGroup, libGroup } = buildNavGroupsHtml(snap, stats, currentUser, { isDrawer: true });

  const drawerDemoStrip = el('div', { className: 'drawer-demo-strip' }, [
    el('span', { className: 'drawer-demo-label' }, 'Preview perspective'),
    el(
      'div',
      { className: 'drawer-demo-pills' },
      [
        { id: 'guest', label: 'Guest' },
        { id: 'member', label: '@riley' },
        { id: 'owner', label: '@alex' },
      ].map((r) =>
        el(
          'button',
          {
            type: 'button',
            className: `demo-pill ${snap.role === r.id ? 'is-active' : ''}`,
            'aria-pressed': String(snap.role === r.id),
            onClick: () => store.setRole(r.id),
          },
          r.label
        )
      )
    ),
  ]);

  sheet.append(
    el('div', { className: 'drawer-top-head' }, [
      el('div', { className: 'drawer-brand' }, [
        createAnimatedEmblem({ size: 26 }),
        createAnimatedWordmark({ label: 'ThreadHub', variant: 'sans', className: 'ob-brand-wordmark' }),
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
    el(
      'button',
      {
        type: 'button',
        className: 'rail-compose-btn th-accent-btn',
        onClick: () => {
          closeNavDrawer();
          if (!currentUser) overlays.openAuthModal('login');
          else overlays.openNewThreadModal();
        },
      },
      [svgIcon(ICONS.plus, { size: 16 }), el('span', {}, 'New Discussion')]
    ),
    el('div', { className: 'rail-section-label' }, 'Spaces'),
    spacesGroup,
    el('div', { className: 'rail-section-label rail-section-label--spaced' }, 'Library'),
    libGroup,
    el('div', { className: 'drawer-foot-wrap' }, [
      drawerDemoStrip,
      buildRailFooterCard(snap, currentUser, { isDrawer: true }),
    ])
  );
}

// =========================================================
// Flush Sticky Top Header Bar
// =========================================================
function renderTopBar(snap) {
  const currentUser = store.getCurrentUser();
  let pageHeading = 'Everything';
  let showBack = false;

  if (snap.view === 'thread') {
    const t = BORDEAUX_DATASET.threads.find((x) => x.id === snap.selectedThreadId) ||
      store.getVisibleThreads()[0];
    pageHeading = t ? store.getCategory(t.categoryId).name : 'Discussion';
    showBack = true;
  } else if (snap.view === 'profile') {
    const u = store.getUserById(snap.viewedProfileUserId) || currentUser || store.getUsers()[0];
    pageHeading = u ? `@${u.handle}` : 'Member Profile';
    showBack = true;
  } else if (snap.view === 'rules') {
    pageHeading = 'Handbook & FAQ';
    showBack = true;
  } else if (snap.view === 'featured') {
    pageHeading = 'Featured / Solved';
  } else if (snap.view === 'saved') {
    pageHeading = 'Saved Library';
  } else if (snap.view === 'my-posts') {
    pageHeading = 'My Discussions';
  } else {
    pageHeading = store.getCategory(snap.categoryFilter).name;
  }

  const leftCluster = el('div', { className: 'top-bar-left' }, [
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
    snap.leftSidebarCollapsed
      ? el(
          'button',
          {
            type: 'button',
            className: 'sidebar-reopen-btn sidebar-reopen-btn--left',
            'aria-label': 'Reopen navigation sidebar',
            title: 'Show left navigation rail',
            onClick: () => store.toggleLeftSidebar(false),
          },
          [svgIcon(ICONS.sidebarLeft, { size: 15 }), el('span', { className: 'reopen-label' }, 'Spaces')]
        )
      : null,
    showBack
      ? el(
          'button',
          {
            type: 'button',
            className: 'top-back-btn',
            onClick: () => store.returnToFeed(),
          },
          [svgIcon(ICONS.back, { size: 16 }), el('span', {}, 'Back')]
        )
      : null,
    el('div', { className: 'top-crumb-title', id: 'main-heading' }, pageHeading),
    snap.tagFilter
      ? el(
          'button',
          {
            type: 'button',
            className: 'top-filter-chip',
            title: 'Clear tag filter',
            onClick: () => store.setTagFilter(null),
          },
          [`#${snap.tagFilter}`, el('span', { 'aria-hidden': 'true' }, '×')]
        )
      : null,
    snap.searchQuery
      ? el(
          'button',
          {
            type: 'button',
            className: 'top-filter-chip',
            title: 'Clear search filter',
            onClick: () => store.setSearchQuery(''),
          },
          [`"${snap.searchQuery}"`, el('span', { 'aria-hidden': 'true' }, '×')]
        )
      : null,
  ]);

  const cmdTriggerBtn = el(
    'button',
    {
      type: 'button',
      className: 'top-cmd-btn',
      'aria-label': 'Open global search command palette',
      onClick: () => overlays.openCommandPalette(snap.searchQuery || ''),
    },
    [
      svgIcon(ICONS.search, { size: 15 }),
      el('span', { className: 'top-cmd-placeholder' }, 'Search threads, @user, #tag'),
      el('kbd', { className: 'top-cmd-kbd' }, 'Ctrl K'),
    ]
  );

  // Only show sign-in / compose shortcut inside header when left rail is collapsed or viewport is narrower
  const compactAuthBtn = !currentUser
    ? el(
        'button',
        {
          type: 'button',
          className: `top-compact-auth-btn ${snap.leftSidebarCollapsed ? 'is-visible-desktop' : ''}`,
          onClick: () => overlays.openAuthModal('login'),
        },
        'Sign in'
      )
    : el(
        'a',
        {
          href: store.getProfileHref(currentUser.id),
          className: `top-compact-avatar-link ${snap.leftSidebarCollapsed ? 'is-visible-desktop' : ''}`,
          dataset: { hoverUser: currentUser.id },
          'aria-label': `Open your profile (@${currentUser.handle})`,
          onClick: (e) => {
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
            e.preventDefault();
            store.openProfile(currentUser.id);
          },
        },
        [
          el('img', {
            src: currentUser.avatar,
            alt: currentUser.displayName,
            width: 30,
            height: 30,
            className: 'top-compact-av',
          }),
        ]
      );

  const rightToggleBtn = el(
    'button',
    {
      type: 'button',
      className: `sidebar-toggle-right-btn ${snap.rightSidebarCollapsed ? 'is-collapsed' : ''}`,
      title: snap.rightSidebarCollapsed ? 'Show context sidebar' : 'Collapse context sidebar',
      'aria-label': snap.rightSidebarCollapsed ? 'Reopen right context sidebar' : 'Collapse right context sidebar',
      onClick: () => store.toggleRightSidebar(),
    },
    [
      svgIcon(ICONS.sidebarRight, { size: 15 }),
      snap.rightSidebarCollapsed ? el('span', { className: 'reopen-label' }, 'Context') : null,
    ]
  );

  const rightCluster = el('div', { className: 'top-bar-right' }, [
    cmdTriggerBtn,
    compactAuthBtn,
    rightToggleBtn,
  ]);

  return el('header', { className: 'center-header' }, [leftCluster, rightCluster]);
}

// =========================================================
// Feed & Featured Views (Full-Card Navigation + Selection Safety)
// =========================================================
function buildSpotlightCard(thread, snap) {
  const author = store.getUserById(thread.userId);
  const cat = store.getCategory(thread.categoryId);
  const replyCount = store.getReplyCount(thread.id);
  const userVote = store.getUserVote('thread', thread.id);
  const saved = store.isSaved(thread.id);
  const href = store.getThreadHref(thread.id);

  const excerptEl = el('div', { className: 'spotlight-excerpt' });
  renderFormattedText(excerptEl, thread.content, { excerptOnly: true });

  const mediaBox = thread.mediaPath
    ? el('div', { className: 'spotlight-media-frame' }, [
        el('img', {
          src: thread.mediaPath,
          alt: thread.mediaAlt || thread.title,
          width: 640,
          height: 360,
        }),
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
      onClick: (e) => {
        e.stopPropagation();
        const res = store.toggleSave(thread.id);
        if (res?.requiresAuth) {
          overlays.showGuestTooltip(saveBtn, 'Sign in to save threads for offline reading.');
        }
      },
    },
    [svgIcon(ICONS.bookmark, { size: 15 }), el('span', {}, saved ? 'Saved' : 'Save')]
  );

  const card = el('article', { className: 'spotlight-card' }, [
    el('div', { className: 'spotlight-content' }, [
      el('div', { className: 'spotlight-badges' }, [
        el('span', { className: 'spotlight-badge' }, 'Featured'),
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
        thread.isSolved ? el('span', { className: 'solved-badge' }, [svgIcon(ICONS.checkCircle, { size: 12 }), el('span', {}, 'Solved')]) : null,
      ]),
      el('h2', { className: 'spotlight-title' }, [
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
      el('div', { className: 'spotlight-meta-row' }, [
        createMemberLink(store, author, { showAvatar: true, showDisplayName: true, showHandle: true, avatarSize: 24 }),
        el('span', { className: 'meta-dot', 'aria-hidden': 'true' }, '·'),
        el('span', { className: 'meta-time' }, formatRelativeTime(thread.createdAt)),
      ]),
      el('div', { className: 'card-actions-bar' }, [
        buildVoteControl(thread.score, userVote, (dir) => store.vote('thread', thread.id, dir)),
        el('span', { className: 'card-stat-pill' }, [
          svgIcon(ICONS.reply, { size: 14 }),
          el('span', {}, pluralize(replyCount, 'reply', 'replies')),
        ]),
        saveBtn,
      ]),
    ]),
    mediaBox,
  ]);

  attachCardNavigation(card, { href, onOpen: () => store.selectThread(thread.id) });
  return card;
}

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
      onClick: (e) => {
        e.stopPropagation();
        const res = store.toggleSave(thread.id);
        if (res?.requiresAuth) {
          overlays.showGuestTooltip(saveBtn, 'Sign in to save threads for later.');
        }
      },
    },
    [svgIcon(ICONS.bookmark, { size: 15 }), el('span', {}, saved ? 'Saved' : 'Save')]
  );

  const moreBtn = el(
    'button',
    {
      type: 'button',
      className: 'card-action-icon-btn',
      'aria-label': 'Thread actions',
      dataset: { popoverTrigger: 'true', navStop: 'true' },
      onClick: (e) => {
        e.stopPropagation();
        overlays.showMoreMenu(moreBtn, {
          canModify,
          permalink: `${window.location.origin}${window.location.pathname}${href}`,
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
          createMemberLink(store, author, { showAvatar: true, showDisplayName: true, showHandle: true, avatarSize: 22 }),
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
          thread.isSolved ? el('span', { className: 'solved-badge' }, [svgIcon(ICONS.checkCircle, { size: 12 }), el('span', {}, 'Solved')]) : null,
          el('span', { className: 'meta-time' }, formatRelativeTime(thread.createdAt)),
        ]),
        el('h3', { className: 'feed-title' }, [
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

function renderFeedView(snap) {
  const { items, totalCount, page, totalPages } = store.getPaginatedThreads();
  const cat = store.getCategory(snap.categoryFilter);
  const currentUser = store.getCurrentUser();

  let headline = cat.name;
  let subline = cat.shortDesc;
  if (snap.view === 'featured') {
    headline = 'Featured & Solved Picks';
    subline = 'High-signal guides, showcase builds, and community-resolved questions.';
  } else if (snap.view === 'saved') {
    headline = 'Saved Library';
    subline = 'Threads you bookmarked across community spaces.';
  } else if (snap.view === 'my-posts') {
    headline = 'Your Discussions';
    subline = currentUser ? `Authored by ${currentUser.displayName} (@${currentUser.handle}).` : '';
  }

  const introHeader = el('section', { className: 'feed-intro-bar' }, [
    el('div', { className: 'feed-intro-copy' }, [
      el('div', { className: 'feed-eyebrow-row' }, [
        el(
          'span',
          { className: 'feed-eyebrow' },
          `${totalCount} ${totalCount === 1 ? 'discussion' : 'discussions'}`
        ),
        el('span', { className: 'dataset-demo-tag' }, 'Simulated community'),
      ]),
      el('h1', { className: 'feed-hero-h1' }, headline),
      el('p', { className: 'feed-hero-sub' }, subline),
    ]),
    el('div', { className: 'feed-sort-controls' }, [
      snap.view === 'featured'
        ? buildSegmentedSwitch(
            'Featured filter',
            [
              { id: 'all', label: 'All' },
              { id: 'featured', label: 'Featured' },
              { id: 'solved', label: 'Solved' },
            ],
            snap.featuredFilter,
            (mode) => store.setFeaturedFilter(mode)
          )
        : null,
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

  const container = el('div', { className: 'feed-stack' }, [introHeader]);

  // Show featured spotlight on page 1 when unfiltered
  const showSpotlight =
    page === 1 &&
    !snap.searchQuery &&
    !snap.tagFilter &&
    (snap.view === 'feed' || snap.view === 'featured');

  let remainingItems = items;
  if (showSpotlight && items.length) {
    const spotlightItem = items.find((t) => t.isFeatured) || items[0];
    container.appendChild(buildSpotlightCard(spotlightItem, snap));
    remainingItems = items.filter((t) => t.id !== spotlightItem.id);
  }

  if (!items.length) {
    container.appendChild(
      el('div', { className: 'empty-feed-panel' }, [
        el('h2', { className: 'empty-feed-h2' }, 'No matching discussions here yet'),
        el(
          'p',
          { className: 'empty-feed-p' },
          snap.searchQuery || snap.tagFilter
            ? 'Clear your active query or tag filter to return to the full stream.'
            : 'Be the first member to start a conversation in this space.'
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
              } else if (!currentUser) {
                overlays.openAuthModal('login');
              } else {
                overlays.openNewThreadModal();
              }
            },
          },
          snap.searchQuery || snap.tagFilter ? 'Reset Filters' : 'Start a Discussion'
        ),
      ])
    );
  } else {
    const listWrap = el('div', { className: 'feed-list' });
    remainingItems.forEach((t) => listWrap.appendChild(buildFeedCard(t, snap)));
    container.appendChild(listWrap);
  }

  // Pagination footer (when > 1 page)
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
      el('nav', { className: 'feed-pagination', 'aria-label': 'Discussion pages' }, [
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

  const isMobileTight = window.innerWidth <= 639;
  const visualDepth = Math.min(depth, isMobileTight ? 3 : 3);
  const indentPx =
    visualDepth === 0 ? 0 : window.innerWidth <= 440 ? 14 : isMobileTight ? 20 : 40;

  const nodeEl = el('div', {
    id: `comment-${node.id}`,
    className: `comment-node depth-${visualDepth} ${snap.highlightedReplyId === node.id ? 'is-highlighted' : ''} ${
      isCollapsed ? 'is-collapsed' : ''
    } ${node.isDeletedPlaceholder ? 'is-deleted' : ''}`,
    dataset: {
      replyId: node.id,
      parentReplyId: node.parentId || '',
    },
    style: depth > 0 && depth <= 3 ? { marginInlineStart: `${indentPx}px` } : undefined,
  });

  if (depth > 0) {
    nodeEl.appendChild(el('span', { className: 'branch-elbow', 'aria-hidden': 'true' }));
  }

  // Spine line + pointer-events-none mask + collapse button
  const hasChildren = node.children.length > 0;
  if (hasChildren || hasNextSibling) {
    const toggleBtn = hasChildren
      ? el(
          'button',
          {
            type: 'button',
            className: 'spine-toggle hit-target',
            'aria-expanded': String(!isCollapsed),
            'aria-label': isCollapsed
              ? `Expand branch (${pluralize(node.descendantCount, 'reply', 'replies')})`
              : 'Collapse branch',
            onMouseEnter: () => highlightAncestorChain(node.id, true),
            onMouseLeave: () => highlightAncestorChain(node.id, false),
            onClick: () => store.toggleCollapsedBranch(node.id),
          },
          el('span', { className: 'spine-dot' })
        )
      : null;

    if (hasChildren) {
      nodeEl.append(el('span', { className: 'spine-mask', 'aria-hidden': 'true' }), toggleBtn);
    }
  }

  // Node Header (Avatar link + Author link + Jump to Parent + Timestamp + Edited)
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
          el('img', {
            src: author?.avatar,
            alt: author?.displayName || 'Member',
            className: 'comment-avatar',
            width: 32,
            height: 32,
          }),
        ]
      );

  const headRow = el('div', { className: 'comment-head' }, [
    avatarNode,
    el('div', { className: 'comment-head-meta' }, [
      node.isDeletedPlaceholder
        ? el('span', { className: 'deleted-author-label' }, '[deleted comment]')
        : createMemberLink(store, author, { showAvatar: false, showDisplayName: true, showHandle: true }),
      node.userId === thread.userId
        ? el('span', { className: 'op-tag' }, 'OP')
        : null,
      parentAuthor
        ? el(
            'button',
            {
              type: 'button',
              className: 'parent-ref-btn',
              title: `Jump to parent reply by @${parentAuthor.handle}`,
              onMouseEnter: () => highlightAncestorChain(node.parentId, true),
              onMouseLeave: () => highlightAncestorChain(node.parentId, false),
              onClick: () => store.jumpToReply(node.parentId),
            },
            [
              svgIcon(ICONS.arrowUpLeft, { size: 12 }),
              el('span', {}, `to @${parentAuthor.handle}`),
            ]
          )
        : null,
      el('span', { className: 'meta-time' }, formatRelativeTime(node.createdAt)),
      node.updatedAt
        ? el('span', { className: 'edited-stamp', title: `Edited ${formatRelativeTime(node.updatedAt)}` }, 'edited')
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
          isCollapsed
            ? `Expand (${pluralize(node.descendantCount, 'reply', 'replies')})`
            : 'Collapse'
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

      // Action bar
      const permalinkHref = `${window.location.origin}${window.location.pathname}${store.getThreadHref(thread.id)}#comment-${node.id}`;
      const replyBtn = el(
        'button',
        {
          type: 'button',
          className: 'comment-act-btn',
          onClick: () => {
            if (!currentUser) {
              overlays.showGuestTooltip(replyBtn, 'Sign in to reply to this branch (+20 XP).');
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
          className: 'comment-act-btn comment-secondary-actions',
          'aria-label': 'More reply actions',
          dataset: { popoverTrigger: 'true' },
          onClick: () => {
            overlays.showMoreMenu(moreBtn, {
              canModify,
              permalink: permalinkHref,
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

  // Render Nested Children (max 3 siblings before "Show more replies")
  if (!isCollapsed && node.children.length > 0) {
    const parentKey = `${thread.id}:${node.id}`;
    const expandedAll = snap.expandedMoreBranches.has(parentKey);
    const visibleKids = expandedAll ? node.children : node.children.slice(0, 3);
    const hiddenCount = node.children.length - visibleKids.length;

    const kidsWrap = el('div', { className: 'comment-children' });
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
            style: { marginInlineStart: `${window.innerWidth <= 440 ? 14 : isMobileTight ? 20 : 40}px` },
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
  const thread = store.getVisibleThreads().find((x) => x.id === snap.selectedThreadId) ||
    BORDEAUX_DATASET.threads.find((x) => x.id === snap.selectedThreadId) ||
    store.getVisibleThreads()[0];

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
          thread.mediaAttribution
            ? el('span', { className: 'media-attr-tag' }, thread.mediaAttribution)
            : null,
        ]
      )
    : null;

  const saveBtn = el(
    'button',
    {
      type: 'button',
      className: `card-action-btn ${saved ? 'is-saved' : ''}`,
      'aria-pressed': String(saved),
      onClick: () => {
        const res = store.toggleSave(thread.id);
        if (res?.requiresAuth) overlays.showGuestTooltip(saveBtn, 'Sign in to save threads.');
      },
    },
    [svgIcon(ICONS.bookmark, { size: 15 }), el('span', {}, saved ? 'Saved' : 'Save')]
  );

  const opMoreBtn = el(
    'button',
    {
      type: 'button',
      className: 'card-action-btn',
      dataset: { popoverTrigger: 'true' },
      onClick: () => {
        overlays.showMoreMenu(opMoreBtn, {
          canModify,
          permalink: `${window.location.origin}${window.location.pathname}${store.getThreadHref(thread.id)}`,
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
      thread.isFeatured ? el('span', { className: 'spotlight-badge' }, 'FEATURED') : null,
      thread.isSolved ? el('span', { className: 'solved-badge' }, [svgIcon(ICONS.checkCircle, { size: 13 }), el('span', {}, 'Solved')]) : null,
      el('span', { className: 'dataset-demo-tag' }, 'Demo Thread'),
    ]),
    el('h1', { className: 'op-title' }, thread.title),
    el('div', { className: 'op-author-bar' }, [
      createMemberLink(store, author, { showAvatar: true, showDisplayName: true, showHandle: true, avatarSize: 38 }),
      opStats ? el('span', { className: 'op-xp-pill' }, `${opStats.xp} XP`) : null,
      el('span', { className: 'meta-dot', 'aria-hidden': 'true' }, '·'),
      el('span', { className: 'meta-time' }, formatRelativeTime(thread.createdAt)),
      thread.updatedAt
        ? el('span', { className: 'edited-stamp' }, `edited ${formatRelativeTime(thread.updatedAt)}`)
        : null,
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

  // Comments Header + Refresh + Sort + Root Composer
  const refreshBtn = el(
    'button',
    {
      type: 'button',
      className: `comments-refresh-btn ${commentsRefreshSpinning ? 'is-spinning' : ''}`,
      title: 'Refresh comment tree',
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
          el('span', {}, 'Sign in or continue as demo Member to contribute a reply (+20 XP).'),
          el('span', { className: 'th-accent-btn-sm' }, 'Sign in / Join'),
        ]
      )
    );
  } else {
    topComposerSlot.appendChild(
      overlays.buildInlineComposer({
        draftKey: `thread:${thread.id}`,
        submitLabel: 'Post reply',
        replyingToLabel: author ? `Replying to @${author.handle}'s thread` : 'Replying to thread',
        placeholder: 'Add your thoughts, measurements, or constructive perspective... (Ctrl+V pastes image)',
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
        el('span', {}, 'Discussion Replies'),
        el('span', { className: 'comments-count-pill' }, pluralize(replyCount, 'reply', 'replies')),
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
// Adaptive Context-Sensitive Right Sidebar
// =========================================================
function renderRightRail(snap) {
  rightRailEl.innerHTML = '';
  const cStats = store.getCommunityStats();

  const header = el('div', { className: 'right-rail-top' }, [
    el('span', { className: 'right-rail-eyebrow' }, 'CONTEXT PANEL'),
    el(
      'button',
      {
        type: 'button',
        className: 'rail-collapse-btn',
        title: 'Collapse context sidebar',
        'aria-label': 'Collapse right context sidebar',
        onClick: () => store.toggleRightSidebar(true),
      },
      svgIcon(ICONS.sidebarRight, { size: 15 })
    ),
  ]);

  rightRailEl.appendChild(header);

  if (snap.view === 'thread') {
    const thread =
      store.getVisibleThreads().find((x) => x.id === snap.selectedThreadId) ||
      BORDEAUX_DATASET.threads.find((x) => x.id === snap.selectedThreadId);

    if (thread) {
      const author = store.getUserById(thread.userId);
      const authorStats = author ? store.getUserStats(author.id) : null;
      const contributors = store.getThreadContributors(thread.id);
      const related = BORDEAUX_DATASET.threads
        .filter((x) => !x.isDeleted && x.categoryId === thread.categoryId && x.id !== thread.id)
        .slice(0, 3);

      // About Author Module
      if (author && authorStats) {
        rightRailEl.appendChild(
          el('section', { className: 'right-card' }, [
            el('div', { className: 'right-card-eyebrow' }, 'ABOUT THE AUTHOR'),
            el('div', { className: 'rc-author-head' }, [
              createMemberLink(store, author, { showAvatar: true, showDisplayName: true, showHandle: true, avatarSize: 40 }),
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

      // Thread Contributors
      rightRailEl.appendChild(
        el('section', { className: 'right-card' }, [
          el('div', { className: 'right-card-eyebrow' }, `THREAD VOICES (${contributors.length})`),
          el(
            'div',
            { className: 'rc-contrib-list' },
            contributors.map(({ user, replyTotal, isOp }) =>
              el('div', { className: 'rc-contrib-row' }, [
                createMemberLink(store, user, { showAvatar: true, showDisplayName: true, showHandle: true, avatarSize: 26 }),
                el(
                  'span',
                  { className: 'rc-contrib-badge' },
                  isOp ? 'OP' : pluralize(replyTotal, 'reply', 'replies')
                ),
              ])
            )
          ),
        ])
      );

      // Related in Category
      if (related.length) {
        rightRailEl.appendChild(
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
                      store.selectThread(rt.id);
                    },
                  },
                  [
                    el('div', { className: 'rc-thread-item-title' }, rt.title),
                    el('div', { className: 'rc-thread-item-meta' }, `${pluralize(store.getReplyCount(rt.id), 'reply', 'replies')} · +${rt.score}`),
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
    // Quick Switch Member Directory + XP Rule Summary
    const allUsers = store
      .getUsers()
      .map((u) => ({ user: u, stats: store.getUserStats(u.id) }))
      .sort((a, b) => b.stats.xp - a.stats.xp);

    rightRailEl.append(
      el('section', { className: 'right-card' }, [
        el('div', { className: 'right-card-eyebrow' }, 'REPUTATION LEDGER'),
        el('div', { className: 'rc-xp-rule-row' }, [el('strong', {}, '+50 XP'), el('span', {}, 'Per eligible discussion created')]),
        el('div', { className: 'rc-xp-rule-row' }, [el('strong', {}, '+20 XP'), el('span', {}, 'Per eligible community reply')]),
        el('p', { className: 'rc-mini-note' }, 'Planned anti-abuse rate limiting and ledger reconciliation live on the backend API.'),
      ]),
      el('section', { className: 'right-card' }, [
        el('div', { className: 'right-card-eyebrow' }, 'COMMUNITY DIRECTORY (12)'),
        el(
          'div',
          { className: 'rc-contrib-list' },
          allUsers.map(({ user, stats }) =>
            el('div', { className: `rc-contrib-row ${snap.viewedProfileUserId === user.id ? 'is-viewing' : ''}` }, [
              createMemberLink(store, user, { showAvatar: true, showDisplayName: true, showHandle: false, avatarSize: 24 }),
              el('span', { className: 'rc-contrib-badge' }, `${stats.xp} XP`),
            ])
          )
        ),
      ])
    );
    return;
  }

  // Feed / Featured / Rules / Saved Default Adaptive Context
  const trending = BORDEAUX_DATASET.threads
    .filter((t) => !t.isDeleted && (snap.categoryFilter === 'all' || t.categoryId === snap.categoryFilter))
    .sort((a, b) => b.score - a.score)
    .slice(0, 4);

  const topContributors = store
    .getUsers()
    .map((u) => ({ user: u, stats: store.getUserStats(u.id) }))
    .sort((a, b) => b.stats.xp - a.stats.xp)
    .slice(0, 5);

  rightRailEl.append(
    el('section', { className: 'right-card right-card--stats' }, [
      el('div', { className: 'right-card-eyebrow' }, 'COMMUNITY PULSE'),
      el('div', { className: 'rc-pulse-grid' }, [
        el('div', { className: 'rc-pulse-cell' }, [el('strong', {}, String(cStats.totalThreads)), el('span', {}, 'Threads')]),
        el('div', { className: 'rc-pulse-cell' }, [el('strong', {}, String(cStats.totalReplies)), el('span', {}, 'Replies')]),
        el('div', { className: 'rc-pulse-cell' }, [el('strong', {}, String(cStats.solvedThreads)), el('span', {}, 'Solved')]),
        el('div', { className: 'rc-pulse-cell' }, [el('strong', {}, String(cStats.memberCount)), el('span', {}, 'Members')]),
      ]),
      el('div', { className: 'rc-demo-note' }, 'Demonstration dataset · 7 active categories'),
    ]),
    el('section', { className: 'right-card' }, [
      el('div', { className: 'right-card-eyebrow' }, 'ACTIVE DISCUSSIONS'),
      el(
        'div',
        { className: 'rc-thread-links' },
        trending.map((t) =>
          el(
            'a',
            {
              href: store.getThreadHref(t.id),
              className: 'rc-thread-item',
              onClick: (e) => {
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
                e.preventDefault();
                store.selectThread(t.id);
              },
            },
            [
              el('div', { className: 'rc-thread-item-title' }, t.title),
              el(
                'div',
                { className: 'rc-thread-item-meta' },
                `${store.getCategory(t.categoryId).name} · ${pluralize(store.getReplyCount(t.id), 'reply', 'replies')}`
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
            createMemberLink(store, user, { showAvatar: true, showDisplayName: true, showHandle: true, avatarSize: 26 }),
            el('span', { className: 'rc-contrib-badge' }, `${stats.xp} XP`),
          ])
        )
      ),
    ])
  );
}

// =========================================================
// Scroll-Tucking Mobile Dock (< 768px)
// =========================================================
function renderMobileDock(snap) {
  mobileDockEl.innerHTML = '';
  const currentUser = store.getCurrentUser();

  const mkDockBtn = (label, iconPaths, active, onClick) =>
    el(
      'button',
      {
        type: 'button',
        className: `mobile-dock-btn ${active ? 'is-active' : ''}`,
        onClick,
      },
      [svgIcon(iconPaths, { size: 17 }), el('span', {}, label)]
    );

  mobileDockEl.append(
    mkDockBtn('Spaces', getCategoryIcon('all'), snap.view === 'feed', () => store.setView('feed')),
    mkDockBtn('Search', ICONS.search, false, () => overlays.openCommandPalette()),
    mkDockBtn('Post', ICONS.plus, false, () =>
      currentUser ? overlays.openNewThreadModal() : overlays.openAuthModal('login')
    ),
    mkDockBtn('Rules', ICONS.book, snap.view === 'rules', () => store.setView('rules')),
    mkDockBtn(
      currentUser ? 'Profile' : 'Sign in',
      ICONS.user,
      snap.view === 'profile',
      () => (currentUser ? store.openProfile(currentUser.id) : overlays.openAuthModal('login'))
    )
  );
}

// =========================================================
// Shell Mounting & Master Render Cycle
// =========================================================
function ensureShell() {
  if (activeShell) return;

  leftRailEl = el('aside', { className: 'left-rail', 'aria-label': 'Primary navigation sidebar' });
  centerInnerEl = el('div', { className: 'center-inner' });
  centerColEl = el('main', { id: 'main-feed', className: 'center-col' }, [centerInnerEl]);
  rightRailEl = el('aside', { className: 'right-rail', 'aria-label': 'Context sidebar' });
  mobileDockEl = el('nav', { className: 'mobile-dock', 'aria-label': 'Mobile quick navigation' });

  activeShell = el('div', { className: 'app-shell' }, [leftRailEl, centerColEl, rightRailEl]);
  appEl.append(
    activeShell,
    mobileDockEl,
    mountDemoSwitcher(store, {
      activeSlug: 'obsidian-bordeaux',
      onOpenAuth: (tab) => overlays.openAuthModal(tab),
    })
  );

  // Mobile dock gentle hide-on-scroll-down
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

function render(snap) {
  ensureShell();
  activeShell.classList.toggle('is-left-collapsed', Boolean(snap.leftSidebarCollapsed));
  activeShell.classList.toggle('is-right-collapsed', Boolean(snap.rightSidebarCollapsed));
  leftRailEl.setAttribute('aria-hidden', String(Boolean(snap.leftSidebarCollapsed)));
  rightRailEl.setAttribute('aria-hidden', String(Boolean(snap.rightSidebarCollapsed)));

  renderLeftRail(snap);
  renderRightRail(snap);
  renderMobileDock(snap);
  if (drawerDialog?.open) {
    renderDrawerContent(snap);
  }

  centerInnerEl.innerHTML = '';
  centerInnerEl.appendChild(renderTopBar(snap));

  const viewBody = el('div', { className: 'center-view-body' });
  if (snap.view === 'thread') {
    viewBody.appendChild(renderThreadView(snap));
  } else if (snap.view === 'profile') {
    viewBody.appendChild(buildMemberProfileView(store));
  } else if (snap.view === 'rules') {
    viewBody.appendChild(buildRulesHandbookView(store));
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
