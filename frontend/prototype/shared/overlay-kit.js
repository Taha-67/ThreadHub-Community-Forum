// Shared ThreadHub Overlay Kit
// Manages Guest Tooltip, More Actions Popover, GIF Picker (with attribution + offline fallback),
// Emoji Picker, Signature Auth & Recovery Showcase Dialog, Ctrl+K Command Palette,
// Contextual Member Profile Hovercards, New Thread / Inline Composers (Ctrl+V paste), Confirm Dialog, and Lightbox.

import { GIF_CATALOG, GIF_CATEGORIES } from './gif-catalog.js';
import {
  el,
  svgIcon,
  showAnchoredPopover,
  hideAnchoredPopover,
  enhanceModalLightDismiss,
  isImeComposing,
  createAnimatedWordmark,
  createAnimatedEmblem,
  createMemberAvatar,
  readableHandleColor,
  readClipboardOrFileImage,
  newPasswordError,
  copyText,
} from './ui-helpers.js';
import { formatRelativeTime } from './presentation.js';
import { observeLivingThread } from './living-thread.js';

export const ICONS = {
  upArrow: 'M12 19V5M5 12l7-7 7 7',
  downArrow: 'M12 5v14M19 12l-7 7-7-7',
  reply: ['M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z'],
  bookmark: 'M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z',
  copy: [
    { tag: 'rect', x: '8', y: '8', width: '12', height: '12', rx: '2' },
    'M16 4H6a2 2 0 0 0-2 2v10',
  ],
  more: [
    { tag: 'circle', cx: '12', cy: '12', r: '1.3' },
    { tag: 'circle', cx: '19', cy: '12', r: '1.3' },
    { tag: 'circle', cx: '5', cy: '12', r: '1.3' },
  ],
  search: [{ tag: 'circle', cx: '11', cy: '11', r: '8' }, 'm21 21-4.3-4.3'],
  plus: 'M12 5v14M5 12h14',
  image: [
    { tag: 'rect', width: '18', height: '18', x: '3', y: '3', rx: '2', ry: '2' },
    { tag: 'circle', cx: '9', cy: '9', r: '2' },
    'm21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21',
  ],
  gif: [
    { tag: 'rect', width: '20', height: '14', x: '2', y: '5', rx: '3' },
    'M8.5 10H6.2v4h2.3v-1.8h-1M12 10v4M15.2 14v-4h2.5M15.2 12h1.8',
  ],
  smile: [
    { tag: 'circle', cx: '12', cy: '12', r: '10' },
    'M8 14s1.5 2 4 2 4-2 4-2',
    'M9 9h.01M15 9h.01',
  ],
  check: 'M20 6 9 17l-5-5',
  checkCircle: [{ tag: 'circle', cx: '12', cy: '12', r: '10' }, 'm9 12 2 2 4-4'],
  close: 'M18 6 6 18M6 6l12 12',
  chevronDown: 'm6 9 6 6 6-6',
  chevronRight: 'm9 18 6-6-6-6',
  arrowUpLeft: 'M9 14 4 9l5-5M4 9h10.5a5.5 5.5 0 0 1 5.5 5.5v0a5.5 5.5 0 0 1-5.5 5.5H11',
  link: [
    'M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71',
    'M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71',
  ],
  edit: ['M12 20h9', 'M16.5 3.5a2.12 2.12 0 1 1 3 3L7 19l-4 1 1-4Z'],
  trash: ['M3 6h18', 'M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6', 'M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2'],
  menu: 'M4 6h16M4 12h16M4 18h16',
  back: 'M19 12H5m7-7-7 7 7 7',
  user: ['M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2', { tag: 'circle', cx: '12', cy: '7', r: '4' }],
  sparkles: [
    'm12 3-1.9 5.8a2 2 0 0 1-1.3 1.3L3 12l5.8 1.9a2 2 0 0 1 1.3 1.3L12 21l1.9-5.8a2 2 0 0 1 1.3-1.3L21 12l-5.8-1.9a2 2 0 0 1-1.3-1.3L12 3Z',
  ],
  refresh: [
    'M3 12a9 9 0 0 1 15-6.7L21 8',
    'M21 3v5h-5',
    'M21 12a9 9 0 0 1-15 6.7L3 16',
    'M3 21v-5h5',
  ],
  sidebarLeft: [
    { tag: 'rect', width: '18', height: '18', x: '3', y: '3', rx: '2' },
    'M9 3v18',
  ],
  sidebarRight: [
    { tag: 'rect', width: '18', height: '18', x: '3', y: '3', rx: '2' },
    'M15 3v18',
  ],
  command: [
    'M18 3a3 3 0 0 0-3 3v12a3 3 0 0 0 3 3 3 3 0 0 0 3-3 3 3 0 0 0-3-3H6a3 3 0 0 0-3 3 3 3 0 0 0 3 3 3 3 0 0 0 3-3V6a3 3 0 0 0-3-3 3 3 0 0 0-3 3 3 3 0 0 0 3 3h12a3 3 0 0 0 3-3 3 3 0 0 0-3-3z',
  ],
  book: ['M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20'],
  eye: ['M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z', { tag: 'circle', cx: '12', cy: '12', r: '3' }],
  eyeOff: ['M9.88 9.88a3 3 0 1 0 4.24 4.24', 'M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68', 'M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61', 'm2 2 20 20'],
  hash: 'M4 9h16M4 15h16M10 3 8 21M16 3l-2 18',
  sun: [{ tag: 'circle', cx: '12', cy: '12', r: '4' }, 'M12 2v2M12 20v2m-7.07-15.07 1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2m-15.66 6.36 1.41-1.41M17.66 6.34l1.41-1.41'],
  moon: 'M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z',
  monitor: [{ tag: 'rect', width: '20', height: '14', x: '2', y: '3', rx: '2' }, 'M8 21h8M12 17v4'],
  shield: 'M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z',
  logout: ['M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4', 'm16 17 5-5-5-5', 'M21 12H9'],
  clock: [{ tag: 'circle', cx: '12', cy: '12', r: '10' }, 'M12 6v6l4 2'],
  leaf: ['M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z', 'M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12'],
  coffee: ['M17 8h1a4 4 0 1 1 0 8h-1', 'M3 8h14v9a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4Z', 'M6 2v2M10 2v2M14 2v2'],
  compass: [{ tag: 'circle', cx: '12', cy: '12', r: '10' }, 'm16.24 7.76-2.12 6.36-6.36 2.12 2.12-6.36 6.36-2.12z'],
  bulb: ['M15 14c.2-1 .7-1.7 1.5-2.5 1-.9 1.5-2.2 1.5-3.5A6 6 0 0 0 6 8c0 1 .2 2.2 1.5 3.5.7.7 1.3 1.5 1.5 2.5', 'M9 18h6', 'M10 22h4'],
  flag: ['M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z', 'M4 22v-7'],
  bell: ['M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9', 'M10.3 21a1.94 1.94 0 0 0 3.4 0'],
  atSign: [{ tag: 'circle', cx: '12', cy: '12', r: '4' }, 'M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-4 8'],
  award: [{ tag: 'circle', cx: '12', cy: '8', r: '6' }, 'M15.477 12.89 17 22l-5-3-5 3 1.523-9.11'],
};

function evaluatePasswordStrength(pw, minimum) {
  const s = String(pw || '');
  const len = Array.from(s).length;
  const hasLower = /[a-z]/.test(s);
  const hasUpper = /[A-Z]/.test(s);
  const hasNum = /\d/.test(s);
  const hasSym = /[^a-zA-Z0-9\s]/.test(s);
  const variety = [hasLower, hasUpper, hasNum, hasSym].filter(Boolean).length;

  if (!len) return { score: 0, label: `Enter password (${minimum}+ characters)` };
  const error = newPasswordError(s, minimum);
  if (error) return { score: 1, label: error };
  if (len >= 16 && variety >= 3) return { score: 4, label: 'Strong passphrase' };
  if (len >= 14 || variety >= 3) return { score: 3, label: 'Good strength' };
  return { score: 2, label: 'Meets the minimum length' };
}

export function createOverlayManager(store, { rootContainer, conceptSlug = 'threadhub' } = {}) {
  const layer = el('div', { className: 'th-overlay-layer' });
  (rootContainer || document.body).appendChild(layer);

  const activePopovers = new Set();
  const popoverCleanups = new WeakMap();
  const hoverMedia = window.matchMedia('(hover: hover) and (pointer: fine)');
  const isFineDesktop = () => hoverMedia.matches && window.innerWidth > 767;
  let activePopoverAnchor = null;
  let activePopoverKind = '';
  let lastFocusedComposerKey = null;
  const pendingReplies = new Set();

  function destroyPopover(p) {
    const cleanups = popoverCleanups.get(p);
    if (Array.isArray(cleanups)) {
      cleanups.forEach((fn) => {
        try {
          fn();
        } catch {}
      });
    }
    popoverCleanups.delete(p);
    hideAnchoredPopover(p);
    p.remove();
    activePopovers.delete(p);
    if (activePopovers.size === 0) {
      activePopoverAnchor = null;
      activePopoverKind = '';
    }
  }

  function closeAllPopovers(except = null) {
    activePopovers.forEach((p) => {
      if (p !== except) destroyPopover(p);
    });
  }

  document.addEventListener('pointerdown', (e) => {
    for (const p of activePopovers) {
      if (!p.contains(e.target) && !e.target.closest('[data-popover-trigger="true"]')) {
        destroyPopover(p);
      }
    }
  });

  document.addEventListener('th-close-inner-popovers', () => {
    closeAllPopovers();
  });

  document.addEventListener('th-navigate', () => {
    closeHovercard();
    closeAllPopovers();
  });

  let lastOverlayRouteSig = null;
  store.subscribe((s) => {
    const nextSig = `${s.view}:${s.selectedThreadId || ''}:${s.viewedProfileUserId || ''}:${s.categoryFilter}:${s.currentUser?.id ?? ''}:${s.role}`;
    if (lastOverlayRouteSig !== null && nextSig !== lastOverlayRouteSig) {
      closeHovercard();
      closeAllPopovers();
    }
    lastOverlayRouteSig = nextSig;
    if (activePopoverKind === 'actions') {
      queueMicrotask(() => {
        if (activePopoverKind === 'actions' && !activePopoverAnchor?.isConnected) closeAllPopovers();
      });
    }
  });

  document.addEventListener(
    'keydown',
    (e) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        openCommandPalette();
        return;
      }
      if (e.key === 'Escape' && activePopovers.size) {
        e.preventDefault();
        e.stopPropagation();
        const trigger = activePopoverAnchor;
        closeAllPopovers();
        if (trigger?.isConnected) trigger.focus();
      }
    },
    true
  );

  // =========================================================
  // 0. Contextual Member Profile Hovercard (popover="hint" / tooltip)
  // =========================================================
  const hoverCard = el('div', {
    id: `th-hovercard-${conceptSlug}`,
    className: 'th-member-hovercard',
    role: 'tooltip',
    hidden: true,
  });
  try {
    hoverCard.setAttribute('popover', 'hint');
  } catch {
    // Graceful fallback if popover="hint" not natively supported
  }
  layer.appendChild(hoverCard);

  let hoverShowTimer = null;
  let hoverHideTimer = null;
  let currentHoverTrigger = null;
  let currentHoverUserId = null;

  function renderHovercardContent(userId) {
    const user = store.getUserById(userId);
    if (!user) return false;
    const stats = store.getUserStats(user.id);
    const colorHex = store.getUserColorHex(user);
    hoverCard.innerHTML = '';

    hoverCard.append(
      el('div', { className: 'th-hc-head' }, [
        createMemberAvatar(user, { className: 'th-hc-avatar', size: 44 }),
        el('div', { className: 'th-hc-names' }, [
          el('div', { className: 'th-hc-dn' }, user.displayName),
          el('div', { className: 'th-hc-handle', style: { color: readableHandleColor(colorHex) } }, `@${user.handle}`),
        ]),
        el('span', { className: 'th-hc-xp' }, `${stats.xp} XP`),
      ]),
      user.bio ? el('p', { className: 'th-hc-bio' }, user.bio) : null,
      el('div', { className: 'th-hc-metrics' }, [
        el('span', {}, `${stats.threadCount} threads`),
        el('span', {}, `${stats.replyCount} replies`),
        el('span', {}, `Score ${stats.netScore >= 0 ? '+' : ''}${stats.netScore}`),
      ]),
      stats.badges.length
        ? el(
            'div',
            { className: 'th-hc-badges' },
            stats.badges.slice(0, 2).map((b) => el('span', { className: 'th-hc-badge' }, b.label))
          )
        : null,
      el('div', { className: 'th-hc-hint' }, 'Click handle or avatar to open full profile')
    );
    return true;
  }

  function showHovercardFor(triggerEl, userId) {
    if (!triggerEl || !renderHovercardContent(userId)) return;
    currentHoverTrigger = triggerEl;
    currentHoverUserId = userId;
    store.refreshProfile?.(userId).then(() => {
      if (currentHoverTrigger === triggerEl && currentHoverUserId === userId) renderHovercardContent(userId);
    });
    triggerEl.setAttribute('aria-describedby', hoverCard.id);

    hoverCard.hidden = false;
    hoverCard.style.position = 'fixed';
    hoverCard.style.zIndex = '1750';
    if (typeof hoverCard.showPopover === 'function') {
      try {
        hoverCard.showPopover();
      } catch {
        // Already open or fallback mode
      }
    }

    const rect = triggerEl.getBoundingClientRect();
    const hcRect = hoverCard.getBoundingClientRect();
    const vw = window.innerWidth;
    const vh = window.innerHeight;
    let left = rect.left;
    if (left + hcRect.width > vw - 14) left = vw - hcRect.width - 14;
    if (left < 14) left = 14;
    let top = rect.bottom + 8;
    if (top + hcRect.height > vh - 14) {
      top = Math.max(14, rect.top - hcRect.height - 8);
    }
    hoverCard.style.left = `${Math.round(left)}px`;
    hoverCard.style.top = `${Math.round(top)}px`;
    hoverCard.dataset.open = 'true';
  }

  function closeHovercard() {
    if (hoverShowTimer) clearTimeout(hoverShowTimer);
    if (hoverHideTimer) clearTimeout(hoverHideTimer);
    if (currentHoverTrigger) {
      currentHoverTrigger.removeAttribute('aria-describedby');
    }
    currentHoverTrigger = null;
    currentHoverUserId = null;
    delete hoverCard.dataset.open;
    hoverCard.hidden = true;
    if (typeof hoverCard.hidePopover === 'function') {
      try {
        hoverCard.hidePopover();
      } catch {
        // Safe ignore
      }
    }
  }

  function scheduleCloseHovercard() {
    if (hoverHideTimer) clearTimeout(hoverHideTimer);
    hoverHideTimer = setTimeout(closeHovercard, 140);
  }

  document.addEventListener('mouseover', (e) => {
    if (!hoverMedia.matches) return;
    const trigger = e.target.closest?.('[data-hover-user]');
    if (!trigger) return;
    const uid = trigger.dataset.hoverUser;
    if (!uid) return;
    if (hoverHideTimer) clearTimeout(hoverHideTimer);
    if (currentHoverUserId && currentHoverUserId !== uid) {
      // Immediate warm-state swap when moving cleanly across member names
      showHovercardFor(trigger, uid);
      return;
    }
    if (currentHoverUserId === uid) return;
    if (hoverShowTimer) clearTimeout(hoverShowTimer);
    hoverShowTimer = setTimeout(() => {
      showHovercardFor(trigger, uid);
    }, 220);
  });

  document.addEventListener('mouseout', (e) => {
    const trigger = e.target.closest?.('[data-hover-user]');
    if (!trigger) return;
    const rel = e.relatedTarget;
    if (rel && (trigger.contains(rel) || hoverCard.contains(rel))) return;
    if (hoverShowTimer) clearTimeout(hoverShowTimer);
    scheduleCloseHovercard();
  });

  hoverCard.addEventListener('mouseenter', () => {
    if (hoverHideTimer) clearTimeout(hoverHideTimer);
  });
  hoverCard.addEventListener('mouseleave', () => {
    scheduleCloseHovercard();
  });

  // =========================================================
  // 1. Contextual Guest Sign-In Tooltip
  // =========================================================
  let guestToast = null;
  let guestTimer = null;

  function showGuestTooltip(anchorEl, message = 'Sign in to vote, save, and reply.', resume = null) {
    closeAllPopovers();
    if (guestToast) guestToast.remove();
    if (guestTimer) clearTimeout(guestTimer);

    guestToast = el('div', { className: 'th-guest-popover', role: 'dialog', 'aria-label': 'Sign in prompt' }, [
      el('div', { className: 'th-guest-msg' }, message),
      el('div', { className: 'th-guest-actions' }, [
        el(
          'button',
          {
            type: 'button',
            className: 'th-accent-btn-sm',
            onClick: () => {
              guestToast?.remove();
              if (resume) store.setPendingAuthAction(resume);
              openAuthModal('login');
            },
          },
          'Sign in'
        ),
        !store.isProduction ? el(
          'button',
          {
            type: 'button',
            className: 'th-ghost-btn-sm',
            onClick: () => {
              store.setRole('member');
              guestToast?.remove();
              store.showToast('Signed in as @riley (Demo Member)');
            },
          },
          'Quick Member'
        ) : null,
      ]),
    ]);

    layer.appendChild(guestToast);
    activePopovers.add(guestToast);
    showAnchoredPopover(guestToast, anchorEl, { align: 'left', maxWidth: 300 });

    guestTimer = setTimeout(() => {
      if (guestToast) {
        hideAnchoredPopover(guestToast);
        guestToast.remove();
        activePopovers.delete(guestToast);
      }
    }, 4500);
  }

  // =========================================================
  // 2. Three-Dot More Actions Menu
  // =========================================================
  function showMoreMenu(anchorEl, opts = {}) {
    const { canModify = false, permalink = '', onEdit, onDelete, extraItems = [], items = [] } = opts;
    const wasOpen = activePopoverAnchor === anchorEl && activePopoverKind === 'actions';
    closeAllPopovers();
    if (wasOpen) return;
    const menu = el('div', { className: 'th-menu-popover th-context-menu', role: 'menu',
      'aria-label': anchorEl.getAttribute('aria-label') || 'Actions' });

    const addItem = (label, iconPaths, onClick, { danger = false } = {}) => {
      menu.appendChild(
        el(
          'button',
          {
            type: 'button',
            role: 'menuitem',
            tabindex: '-1',
            className: `th-menu-item ${danger ? 'is-danger' : ''}`,
            onClick: (e) => {
              e.stopPropagation();
              closeAllPopovers();
              anchorEl.focus({ preventScroll: true });
              onClick?.();
            },
          },
          [svgIcon(iconPaths || ICONS.sparkles, { size: 15 }), el('span', {}, label)]
        )
      );
    };

    if (Array.isArray(items) && items.length) {
      items.forEach((item) =>
        addItem(item.label, item.icon, item.onSelect || item.onClick, { danger: item.danger })
      );
    } else {
      if (permalink) {
        addItem('Copy direct link', ICONS.link, async () => {
          store.showToast(await copyText(permalink) ? 'Permalink copied to clipboard' : 'Could not copy the permalink');
        });
      }

      extraItems.forEach((item) => addItem(item.label, item.icon || ICONS.sparkles, item.onClick, item));

      if (canModify) {
        addItem('Edit', ICONS.edit, onEdit);
        addItem('Delete', ICONS.trash, onDelete, { danger: true });
      }
    }

    if (!menu.childElementCount) return;
    const actions = Array.from(menu.children);
    menu.addEventListener('keydown', (event) => {
      const current = actions.indexOf(document.activeElement);
      if (event.key === 'Tab') {
        closeAllPopovers();
        anchorEl.focus({ preventScroll: true });
        return;
      }
      const next = { ArrowDown: (current + 1) % actions.length,
        ArrowUp: (current + actions.length - 1) % actions.length, Home: 0, End: actions.length - 1 }[event.key];
      if (next === undefined) return;
      event.preventDefault();
      actions[next].focus();
    });

    const position = () => {
      if (!anchorEl.isConnected) {
        destroyPopover(menu);
        return;
      }
      showAnchoredPopover(menu, anchorEl, { align: 'right', maxWidth: 225 });
    };
    getPopoverMountHost(anchorEl).appendChild(menu);
    activePopovers.add(menu);
    activePopoverAnchor = anchorEl;
    activePopoverKind = 'actions';
    anchorEl.setAttribute('aria-expanded', 'true');
    window.addEventListener('scroll', position, true);
    window.addEventListener('resize', position);
    popoverCleanups.set(menu, [() => {
      anchorEl.setAttribute('aria-expanded', 'false');
      window.removeEventListener('scroll', position, true);
      window.removeEventListener('resize', position);
    }]);
    position();
    actions[0].focus({ preventScroll: true });
  }

  function getPopoverMountHost(anchorEl) {
    return anchorEl?.closest?.('dialog[open]') || layer;
  }

  // =========================================================
  // 3. GIF Picker Popover (search + attribution + simulated offline fallback)
  // =========================================================
  const SKIN_TONE_SWATCHES = ['✋', '✋🏻', '✋🏼', '✋🏽', '✋🏾', '✋🏿'];
  let emojiMartPromise = null;
  function loadEmojiMartData() {
    if (!emojiMartPromise) {
      emojiMartPromise = fetch(new URL('./data/emoji-mart-native.json', import.meta.url).href)
        .then((r) => (r.ok ? r.json() : Promise.reject(new Error('Emoji dataset unavailable'))))
        .catch(() => null);
    }
    return emojiMartPromise;
  }

  function readJsonPref(key, fallback) {
    try {
      const raw = localStorage.getItem(key);
      return raw ? JSON.parse(raw) : fallback;
    } catch {
      return fallback;
    }
  }

  function writeJsonPref(key, val) {
    try {
      localStorage.setItem(key, JSON.stringify(val));
    } catch {
      // Ignore storage errors
    }
  }

  function recordRecentItem(key, id, max = 21) {
    const list = readJsonPref(key, []).filter((x) => x !== id);
    list.unshift(id);
    writeJsonPref(key, list.slice(0, max));
  }

  function attachPickerViewportAndBack(pop, anchorEl, opts = {}) {
    const cleanups = [];
    const reposition = () => {
      if (pop.isConnected) showAnchoredPopover(pop, anchorEl, opts);
    };
    window.visualViewport?.addEventListener('resize', reposition);
    window.visualViewport?.addEventListener('scroll', reposition);
    window.addEventListener('resize', reposition);
    cleanups.push(() => {
      window.visualViewport?.removeEventListener('resize', reposition);
      window.visualViewport?.removeEventListener('scroll', reposition);
      window.removeEventListener('resize', reposition);
    });

    if (opts.mobileSheet && window.innerWidth <= 767) {
      try {
        if (!history.state?.thPickerSheet) {
          history.pushState({ ...(history.state || {}), thPickerSheet: true }, '');
        }
        const onPop = () => {
          if (activePopovers.has(pop)) destroyPopover(pop);
        };
        window.addEventListener('popstate', onPop, { once: true });
        cleanups.push(() => window.removeEventListener('popstate', onPop));
      } catch {}
    }

    popoverCleanups.set(pop, cleanups);
    return cleanups;
  }

  function openGifPicker(anchorEl, onSelectGif) {
    if (activePopoverAnchor === anchorEl && activePopoverKind === 'gif' && activePopovers.size) {
      closeAllPopovers();
      return;
    }
    closeAllPopovers();
    activePopoverAnchor = anchorEl;
    activePopoverKind = 'gif';

    const pop = el('div', { className: 'th-picker-popover th-gif-popover', role: 'dialog', 'aria-label': 'Choose a GIF' });

    const allGifs = GIF_CATALOG.map((gif) => ({
      ...gif, url: new URL('./assets/gifs/' + gif.url.split('/').pop(), import.meta.url).href,
    }));
    let query = '';
    let activeCat = 'All';
    let favSet = new Set(readJsonPref('threadhub:fav-gifs', []));
    let observer = null;

    const gifUploadInput = el('input', {
      type: 'file',
      accept: 'image/gif,image/webp,image/png,image/jpeg',
      className: 'visually-hidden',
      onChange: async (e) => {
        const f = e.target.files?.[0];
        if (!f) return;
        try {
          const url = await readClipboardOrFileImage(f);
          onSelectGif({ url, alt: f.name || 'Custom GIF', kind: f.type === 'image/gif' ? 'gif' : 'image', attribution: 'Custom Upload' });
          closeAllPopovers();
        } catch (err) {
          store.showToast(err.message || 'GIF exceeds 5 MB limit');
        }
      },
    });

    const uploadBtn = el(
      'button',
      {
        type: 'button',
        className: 'th-offline-toggle',
        title: 'Upload custom GIF (≤5 MB)',
        onClick: () => gifUploadInput.click(),
      },
      '+ Upload'
    );

    const closeBtn = el(
      'button',
      {
        type: 'button',
        className: 'th-icon-close th-picker-close',
        'aria-label': 'Close GIF picker',
        onClick: () => closeAllPopovers(),
      },
      svgIcon(ICONS.close, { size: 16 })
    );

    const renderBody = () => {
      observer?.disconnect();
      const bodyEl = pop.querySelector('.th-picker-body');
      bodyEl.innerHTML = '';

      const q = query.trim().toLowerCase();
      const recentIds = readJsonPref('threadhub:recent-gifs', []);
      let pool = allGifs;
      if (activeCat === '★ Favorites') {
        pool = allGifs.filter((g) => favSet.has(g.id));
      } else if (activeCat === '🕒 Recent') {
        const byId = new Map(allGifs.map((g) => [g.id, g]));
        pool = recentIds.map((id) => byId.get(id)).filter(Boolean);
      } else if (activeCat !== 'All') {
        pool = allGifs.filter((g) => g.category === activeCat);
      }

      const filtered = q
        ? pool.filter(
            (g) =>
              g.title.toLowerCase().includes(q) ||
              g.category.toLowerCase().includes(q) ||
              g.tags.some((t) => t.includes(q))
          )
        : pool;

      if (!filtered.length) {
        bodyEl.appendChild(
          el(
            'div',
            { className: 'th-picker-empty' },
            activeCat === '★ Favorites'
              ? 'No favorite GIFs yet — tap ★ on any GIF to save it.'
              : activeCat === '🕒 Recent'
              ? 'No recently used GIFs yet.'
              : 'No GIFs matched that search.'
          )
        );
        return;
      }

      const grid = el('div', { className: 'th-gif-grid' });
      const BATCH_SIZE = 24;
      let rendered = 0;

      const sentinel = el('button', { type: 'button', className: 'th-gif-load-more' }, 'Load more GIFs');

      const appendBatch = () => {
        const slice = filtered.slice(rendered, rendered + BATCH_SIZE);
        slice.forEach((gif) => {
          const isFav = favSet.has(gif.id);
          const tile = el('div', { className: 'th-gif-tile-wrap' }, [
            el(
              'button',
              {
                type: 'button',
                className: 'th-gif-tile',
                title: `${gif.title} — ${gif.attribution}`,
                onClick: () => {
                  recordRecentItem('threadhub:recent-gifs', gif.id, 18);
                  onSelectGif({
                    url: gif.url,
                    alt: `${gif.title} GIF`,
                    kind: 'gif',
                    attribution: gif.attribution,
                  });
                  closeAllPopovers();
                },
              },
              [
                el('img', {
                  src: gif.url,
                  alt: gif.title,
                  width: gif.width || 160,
                  height: gif.height || 120,
                  loading: 'lazy',
                  decoding: 'async',
                }),
                el('span', { className: 'th-gif-caption' }, gif.title),
              ]
            ),
            el(
              'button',
              {
                type: 'button',
                className: `th-gif-fav-btn ${isFav ? 'is-fav' : ''}`,
                'aria-label': isFav ? `Remove ${gif.title} from favorites` : `Favorite ${gif.title}`,
                'aria-pressed': String(isFav),
                onClick: (e) => {
                  e.stopPropagation();
                  if (favSet.has(gif.id)) favSet.delete(gif.id);
                  else favSet.add(gif.id);
                  writeJsonPref('threadhub:fav-gifs', [...favSet]);
                  e.currentTarget.classList.toggle('is-fav', favSet.has(gif.id));
                  e.currentTarget.setAttribute('aria-pressed', String(favSet.has(gif.id)));
                  e.currentTarget.textContent = favSet.has(gif.id) ? '★' : '☆';
                  if (activeCat === '★ Favorites') renderBody();
                },
              },
              favSet.has(gif.id) ? '★' : '☆'
            ),
          ]);
          grid.appendChild(tile);
        });
        rendered += slice.length;
        grid.appendChild(sentinel);
        sentinel.hidden = rendered >= filtered.length;
      };

      sentinel.addEventListener('click', appendBatch);
      appendBatch();
      bodyEl.appendChild(grid);

      grid.addEventListener(
        'scroll',
        () => {
          if (rendered < filtered.length && grid.scrollTop + grid.clientHeight >= grid.scrollHeight - 90) {
            appendBatch();
          }
        },
        { passive: true }
      );

      if ('IntersectionObserver' in window) {
        observer = new IntersectionObserver(
          (entries) => {
            if (entries.some((e) => e.isIntersecting) && rendered < filtered.length) {
              appendBatch();
            }
          },
          { root: grid, rootMargin: '80px' }
        );
        observer.observe(sentinel);
      }
    };

    const searchInput = el('input', {
      type: 'search',
      className: 'th-picker-search',
      placeholder: `Search ${allGifs.length} animated GIFs...`,
      'aria-label': 'Search GIFs',
      onInput: (e) => {
        query = e.target.value;
        renderBody();
      },
    });

    const gifChips = el(
      'div',
      { className: 'th-picker-chips th-picker-chips--scroll', role: 'group', 'aria-label': 'GIF categories' },
      ['All', '★ Favorites', '🕒 Recent', ...GIF_CATEGORIES].map((cat) =>
        el(
          'button',
          {
            type: 'button',
            className: `th-picker-chip ${activeCat === cat ? 'is-active' : ''}`,
            onClick: (e) => {
              activeCat = cat;
              gifChips.querySelectorAll('.th-picker-chip').forEach((c) => c.classList.remove('is-active'));
              e.currentTarget.classList.add('is-active');
              renderBody();
            },
          },
          cat === 'All' ? `All (${allGifs.length})` : cat
        )
      )
    );

    pop.append(
      el('div', { className: 'th-picker-head' }, [gifUploadInput, searchInput, uploadBtn, closeBtn]),
      gifChips,
      el('div', { className: 'th-picker-body' }),
      el('div', { className: 'th-picker-foot' }, `${allGifs.length} verified GIFs (Noto Apache-2.0 & Wikimedia CC) · Upload ≤5 MB`)
    );

    getPopoverMountHost(anchorEl).appendChild(pop);
    activePopovers.add(pop);
    const cleanups = attachPickerViewportAndBack(pop, anchorEl, { align: 'left', maxWidth: 404, mobileSheet: true });
    cleanups.push(() => observer?.disconnect());
    renderBody();
    showAnchoredPopover(pop, anchorEl, { align: 'left', maxWidth: 404, mobileSheet: true });
    if (isFineDesktop()) searchInput.focus();
  }

  // =========================================================
  // 4. Emoji Picker Popover (Emoji Mart + Separated Smileys/People + Icon Nav + Compact Skin Tones)
  // =========================================================
  function openEmojiPicker(anchorEl, onPickEmoji) {
    if (activePopoverAnchor === anchorEl && activePopoverKind === 'emoji' && activePopovers.size) {
      closeAllPopovers();
      return;
    }
    closeAllPopovers();
    activePopoverAnchor = anchorEl;
    activePopoverKind = 'emoji';

    const pop = el('div', { className: 'th-picker-popover th-emoji-popover', role: 'dialog', 'aria-label': 'Insert emoji' });

    let query = '';
    let activeCat = 'smileys';
    let skinTone = Number(readJsonPref('threadhub:emoji-skin', 0)) || 0;
    let toneTrayOpen = false;
    let emojiData = null;
    let observer = null;

    const EMOJI_CAT_DEFS = [
      { id: 'recent', label: 'Recent', icon: ICONS.clock },
      { id: 'smileys', label: 'Smileys & Emotion', icon: ICONS.smile },
      { id: 'people', label: 'People & Body', icon: ICONS.user },
      { id: 'nature', label: 'Animals & Nature', icon: ICONS.leaf },
      { id: 'foods', label: 'Food & Drink', icon: ICONS.coffee },
      { id: 'activity', label: 'Activities', icon: ICONS.sparkles },
      { id: 'places', label: 'Travel & Places', icon: ICONS.compass },
      { id: 'objects', label: 'Objects', icon: ICONS.bulb },
      { id: 'symbols', label: 'Symbols', icon: ICONS.hash },
      { id: 'flags', label: 'Flags', icon: ICONS.flag },
    ];

    const searchInput = el('input', {
      type: 'search',
      className: 'th-picker-search',
      placeholder: 'Search emojis (smile, wave, dog, flag...)',
      'aria-label': 'Search emojis',
      onInput: (e) => {
        query = e.target.value;
        renderBody();
      },
    });

    const toneTray = el('div', { className: 'th-skin-tone-row', role: 'group', 'aria-label': 'Choose skin tone', hidden: true });
    const toneTrigger = el(
      'button',
      {
        type: 'button',
        className: 'th-tone-trigger-btn',
        'aria-label': 'Skin tone preference',
        'aria-expanded': 'false',
        title: 'Skin tone',
        onClick: () => {
          toneTrayOpen = !toneTrayOpen;
          toneTray.hidden = !toneTrayOpen;
          toneTrigger.setAttribute('aria-expanded', String(toneTrayOpen));
        },
      },
      SKIN_TONE_SWATCHES[skinTone] || SKIN_TONE_SWATCHES[0]
    );

    const closeBtn = el(
      'button',
      {
        type: 'button',
        className: 'th-icon-close th-picker-close',
        'aria-label': 'Close emoji picker',
        onClick: () => closeAllPopovers(),
      },
      svgIcon(ICONS.close, { size: 16 })
    );

    const renderToneButtons = () => {
      toneTray.innerHTML = '';
      SKIN_TONE_SWATCHES.forEach((glyph, idx) => {
        toneTray.appendChild(
          el(
            'button',
            {
              type: 'button',
              className: `th-skin-tone-btn ${skinTone === idx ? 'is-active' : ''}`,
              title: idx === 0 ? 'Default tone' : `Skin tone ${idx}`,
              'aria-pressed': String(skinTone === idx),
              onClick: () => {
                skinTone = idx;
                writeJsonPref('threadhub:emoji-skin', idx);
                toneTrigger.textContent = SKIN_TONE_SWATCHES[idx] || SKIN_TONE_SWATCHES[0];
                toneTrayOpen = false;
                toneTray.hidden = true;
                toneTrigger.setAttribute('aria-expanded', 'false');
                renderToneButtons();
                renderBody();
              },
            },
            glyph
          )
        );
      });
    };
    renderToneButtons();

    const catRow = el('div', { className: 'th-emoji-cat-bar', role: 'tablist', 'aria-label': 'Emoji categories' });
    const bodyEl = el('div', { className: 'th-emoji-scroll' });
    let loadMoreOnScroll;
    bodyEl.addEventListener('scroll', () => loadMoreOnScroll?.(), { passive: true });

    const pickChar = (char) => {
      recordRecentItem('threadhub:recent-emojis', char, 21);
      onPickEmoji(char);
      closeAllPopovers();
    };

    const renderCats = () => {
      catRow.innerHTML = '';
      EMOJI_CAT_DEFS.forEach((c) => {
        const isAct = activeCat === c.id && !query.trim();
        catRow.appendChild(
          el(
            'button',
            {
              type: 'button',
              role: 'tab',
              'aria-selected': String(isAct),
              'aria-label': c.label,
              title: c.label,
              className: `th-emoji-cat-btn ${isAct ? 'is-active' : ''}`,
              onClick: () => {
                activeCat = c.id;
                query = '';
                searchInput.value = '';
                renderCats();
                renderBody();
              },
            },
            svgIcon(c.icon, { size: 16 })
          )
        );
      });
    };

    const resolveEmojiIdsForCategory = (catId) => {
      if (!emojiData) return [];
      const peopleCat = emojiData.categories.find((c) => c.id === 'people');
      const fullPeople = peopleCat?.emojis || [];
      const waveIdx = Math.max(0, fullPeople.indexOf('wave'));
      if (catId === 'smileys') return fullPeople.slice(0, waveIdx);
      if (catId === 'people') return fullPeople.slice(waveIdx);
      return emojiData.categories.find((c) => c.id === catId)?.emojis || [];
    };

    const renderBody = () => {
      observer?.disconnect();
      loadMoreOnScroll = null;
      bodyEl.innerHTML = '';
      bodyEl.scrollTop = 0;
      const q = query.trim().toLowerCase();

      if (!emojiData) {
        bodyEl.appendChild(el('div', { className: 'th-picker-empty' }, 'Loading Emoji Mart Unicode library...'));
        return;
      }

      const resolveSkin = (entry) => {
        if (!entry?.skins?.length) return '';
        if (entry.skins.length > 1) {
          return (entry.skins[skinTone] || entry.skins[0])?.native || '';
        }
        return entry.skins[0]?.native || '';
      };

      let list = [];
      if (q) {
        for (const entry of Object.values(emojiData.emojis)) {
          if (
            entry.name.toLowerCase().includes(q) ||
            entry.id.toLowerCase().includes(q) ||
            (entry.keywords && entry.keywords.some((k) => k.toLowerCase().includes(q)))
          ) {
            list.push({ char: resolveSkin(entry), title: entry.name });
          }
        }
      } else if (activeCat === 'recent') {
        const recents = readJsonPref('threadhub:recent-emojis', []);
        list = recents.map((char) => ({ char, title: char }));
      } else {
        const ids = resolveEmojiIdsForCategory(activeCat);
        list = ids
          .map((id) => emojiData.emojis[id])
          .filter(Boolean)
          .map((entry) => ({ char: resolveSkin(entry), title: entry.name }));
      }

      if (!list.length) {
        bodyEl.appendChild(
          el(
            'div',
            { className: 'th-picker-empty' },
            activeCat === 'recent' && !q ? 'No recently used emojis yet.' : 'No emojis matched that search.'
          )
        );
        return;
      }

      const activeDef = EMOJI_CAT_DEFS.find((d) => d.id === activeCat);
      if (!q && activeDef) {
        bodyEl.appendChild(el('div', { className: 'th-emoji-group-label' }, activeDef.label));
      }

      const grid = el('div', { className: 'th-emoji-grid' });
      const BATCH = 84;
      let idx = 0;
      const sentinel = el('button', { type: 'button', className: 'th-gif-load-more' }, 'More emojis');

      const appendBatch = () => {
        const slice = list.slice(idx, idx + BATCH);
        slice.forEach((item) => {
          if (!item.char) return;
          grid.appendChild(
            el(
              'button',
              {
                type: 'button',
                className: 'th-emoji-btn',
                title: item.title,
                'aria-label': `Insert ${item.title}`,
                onClick: () => pickChar(item.char),
              },
              item.char
            )
          );
        });
        idx += slice.length;
        grid.appendChild(sentinel);
        sentinel.hidden = idx >= list.length;
      };

      sentinel.addEventListener('click', appendBatch);
      appendBatch();
      bodyEl.appendChild(grid);

      loadMoreOnScroll = () => {
        if (idx < list.length && bodyEl.scrollTop + bodyEl.clientHeight >= bodyEl.scrollHeight - 80) {
          appendBatch();
        }
      };
      if ('IntersectionObserver' in window) {
        observer = new IntersectionObserver(
          (entries) => {
            if (entries.some((e) => e.isIntersecting) && idx < list.length) appendBatch();
          },
          { root: bodyEl, rootMargin: '60px' }
        );
        observer.observe(sentinel);
      }
    };

    pop.append(
      el('div', { className: 'th-picker-head' }, [searchInput, toneTrigger, closeBtn]),
      toneTray,
      catRow,
      bodyEl,
      el('div', { className: 'th-picker-foot' }, 'Unicode 15.0 via Emoji Mart (MIT)')
    );
    getPopoverMountHost(anchorEl).appendChild(pop);
    activePopovers.add(pop);
    const cleanups = attachPickerViewportAndBack(pop, anchorEl, { align: 'left', maxWidth: 368, mobileSheet: true });
    cleanups.push(() => observer?.disconnect());
    renderCats();
    renderBody();
    showAnchoredPopover(pop, anchorEl, { align: 'left', maxWidth: 368, mobileSheet: true });
    if (isFineDesktop()) searchInput.focus();

    loadEmojiMartData().then((data) => {
      if (data && pop.isConnected) {
        emojiData = data;
        renderCats();
        renderBody();
      }
    });
  }

  // =========================================================
  // 5. Global Search Command Palette (Ctrl+K / Linear + Raycast craft)
  // =========================================================
  function openCommandPalette(initialQuery = '') {
    closeAllPopovers();
    closeHovercard();
    const existing = layer.querySelector('.th-cmd-dialog');
    if (existing) existing.remove();

    const dialog = el('dialog', { className: 'th-dialog th-cmd-dialog', 'aria-label': 'Global Command Search' });
    let query = initialQuery;
    let activeIdx = 0;
    let flatActions = [];

    const input = el('input', {
      type: 'search',
      className: 'th-cmd-input',
      value: query,
      placeholder: 'Search discussions, @members, #categories, or jump...',
      'aria-label': 'Search discussions, members, categories, or commands',
    });

    const listEl = el('div', { className: 'th-cmd-results', role: 'listbox' });

    const closeModal = () => {
      dialog.close();
      dialog.remove();
    };

    let searchVersion = 0;
    let searchTimer;
    let searchResults = null;
    const renderList = async (reuse = false) => {
      const version = ++searchVersion;
      const res = reuse && searchResults ? searchResults : await store.searchGlobal(query);
      if (version !== searchVersion || !dialog.open) return;
      searchResults = res;
      listEl.innerHTML = '';
      flatActions = [];
      const qLower = query.trim().toLowerCase();

      const addSection = (title, items) => {
        if (!items.length) return;
        listEl.appendChild(el('div', { className: 'th-cmd-group-label' }, title));
        items.forEach((item) => {
          const idx = flatActions.length;
          flatActions.push(item);
          const row = el(
            'button',
            {
              type: 'button',
              role: 'option',
              'aria-selected': String(idx === activeIdx),
              className: `th-cmd-row ${idx === activeIdx ? 'is-active' : ''}`,
              onMouseEnter: () => {
                activeIdx = idx;
                listEl.querySelectorAll('.th-cmd-row').forEach((n, ni) => {
                  n.classList.toggle('is-active', ni === idx);
                  n.setAttribute('aria-selected', String(ni === idx));
                });
              },
              onClick: () => {
                closeModal();
                item.run();
              },
            },
            [
              item.leading,
              el('div', { className: 'th-cmd-row-copy' }, [
                el('div', { className: 'th-cmd-row-title' }, item.label),
                item.sub ? el('div', { className: 'th-cmd-row-sub' }, item.sub) : null,
              ]),
              item.badge ? el('span', { className: 'th-cmd-row-badge' }, item.badge) : null,
            ]
          );
          listEl.appendChild(row);
        });
      };

      // Discussions
      addSection(
        'Discussions',
        res.threads.map((t) => {
          const author = store.getUserById(t.userId);
          const cat = store.getCategory(t.categoryId);
          const replyCnt = store.isProduction ? t.replyCount : store.getReplyCount(t.id);
          return {
            leading: el('span', { className: 'th-cmd-icon' }, svgIcon(ICONS.reply, { size: 15 })),
            label: t.title,
            sub: `${cat.name} · @${author?.handle || t.authorHandle || 'member'} · ${formatRelativeTime(t.createdAt)}`,
            badge: t.isSolved ? 'Solved' : `${replyCnt} ${replyCnt === 1 ? 'reply' : 'replies'}`,
            run: () => store.selectThread(t.id),
          };
        })
      );

      // Members (@)
      addSection(
        'Members',
        res.members.map((u) => {
          const colorHex = store.getUserColorHex(u);
          return {
            leading: createMemberAvatar(u, { className: 'th-cmd-av', size: 24 }),
            label: `${u.displayName}`,
            sub: `${u.specialty || 'Community Member'}`,
            badge: el('span', { style: { color: readableHandleColor(colorHex) } }, `@${u.handle}`),
            run: () => store.openProfile(u.id),
          };
        })
      );

      // Categories (#)
      addSection(
        'Categories',
        res.categories.map((c) => ({
          leading: el('span', { className: 'th-cmd-icon' }, svgIcon(ICONS.hash, { size: 15 })),
          label: c.name,
          sub: c.shortDesc,
          badge: `#${c.slug}`,
          run: () => store.setCategoryFilter(c.id),
        }))
      );

      // Quick Actions
      const quickCommands = [
        {
          match: ['featured', 'solved', 'best'],
          leading: el('span', { className: 'th-cmd-icon' }, svgIcon(ICONS.sparkles, { size: 15 })),
          label: 'View Featured & Solved Threads',
          sub: 'Jump straight to showcased and answered topics',
          badge: 'View',
          run: () => store.setView('featured'),
        },
        {
          match: ['rules', 'faq', 'handbook', 'code', 'conduct'],
          leading: el('span', { className: 'th-cmd-icon' }, svgIcon(ICONS.book, { size: 15 })),
          label: 'Open Community Handbook (Rules & FAQ)',
          sub: 'Guidelines, XP 50/20 rules, and FAQ',
          badge: 'Guide',
          run: () => store.setView('rules'),
        },
        {
          match: ['new', 'create', 'post', 'thread', 'compose'],
          leading: el('span', { className: 'th-cmd-icon' }, svgIcon(ICONS.plus, { size: 15 })),
          label: 'Start a New Discussion',
          sub: store.getCurrentUser() ? 'Open composer dialog' : 'Sign in to compose',
          badge: 'Compose',
          run: () => openNewThreadModal(),
        },
        {
          match: ['auth', 'login', 'sign in', 'register', 'password'],
          leading: el('span', { className: 'th-cmd-icon' }, svgIcon(ICONS.user, { size: 15 })),
          label: 'Open Signature Auth Showcase',
          sub: 'Sign in, register (12-char password), or reset access',
          badge: 'Auth',
          run: () => openAuthModal('login'),
        },
        {
          match: ['left', 'right', 'sidebar', 'collapse'],
          leading: el('span', { className: 'th-cmd-icon' }, svgIcon(ICONS.sidebarLeft, { size: 15 })),
          label: 'Toggle Left Navigation Rail',
          sub: store.getState().leftSidebarCollapsed ? 'Reopen left rail' : 'Collapse left rail',
          badge: 'Layout',
          run: () => store.toggleLeftSidebar(),
        },
      ].filter((cmd) => !qLower || cmd.match.some((k) => k.includes(qLower)) || cmd.label.toLowerCase().includes(qLower));

      addSection('Commands', quickCommands);

      if (!flatActions.length) {
        listEl.appendChild(
          el('div', { className: 'th-cmd-empty' }, 'No matching discussions, @members, or #categories found.')
        );
      } else {
        activeIdx = Math.min(activeIdx, flatActions.length - 1);
      }
    };

    input.addEventListener('input', (e) => {
      query = e.target.value;
      activeIdx = 0;
      clearTimeout(searchTimer);
      searchVersion++;
      flatActions = [];
      searchTimer = setTimeout(renderList, store.isProduction ? 140 : 0);
    });

    input.addEventListener('keydown', (e) => {
      if (isImeComposing(e)) return;
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        if (flatActions.length) {
          activeIdx = (activeIdx + 1) % flatActions.length;
          renderList(true).then(() => listEl.querySelector('.th-cmd-row.is-active')?.scrollIntoView({ block: 'nearest' }));
        }
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        if (flatActions.length) {
          activeIdx = (activeIdx - 1 + flatActions.length) % flatActions.length;
          renderList(true).then(() => listEl.querySelector('.th-cmd-row.is-active')?.scrollIntoView({ block: 'nearest' }));
        }
      } else if (e.key === 'Enter') {
        e.preventDefault();
        const chosen = flatActions[activeIdx];
        if (chosen) {
          closeModal();
          chosen.run();
        }
      }
    });

    dialog.append(
      el('div', { className: 'th-cmd-shell' }, [
        el('div', { className: 'th-cmd-top' }, [
          svgIcon(ICONS.search, { size: 17, className: 'th-cmd-search-icon' }),
          input,
          el(
            'button',
            {
              type: 'button',
              className: 'th-icon-close',
              'aria-label': 'Close search',
              onClick: closeModal,
            },
            svgIcon(ICONS.close, { size: 17 })
          ),
        ]),
        el('div', { className: 'th-cmd-tips' }, [
          el('button', { type: 'button', className: 'th-cmd-chip', onClick: () => { input.value = '@'; query = '@'; activeIdx = 0; renderList(); input.focus(); } }, '@members'),
          el('button', { type: 'button', className: 'th-cmd-chip', onClick: () => { input.value = '#'; query = '#'; activeIdx = 0; renderList(); input.focus(); } }, '#categories'),
          el('button', { type: 'button', className: 'th-cmd-chip', onClick: () => { input.value = 'burgundy'; query = 'burgundy'; activeIdx = 0; renderList(); input.focus(); } }, 'burgundy'),
          el('button', { type: 'button', className: 'th-cmd-chip', onClick: () => { input.value = 'oled'; query = 'oled'; activeIdx = 0; renderList(); input.focus(); } }, 'oled'),
        ]),
        listEl,
        el('div', { className: 'th-cmd-foot' }, [
          el('span', {}, 'ThreadHub Instant Navigation'),
          el('span', { className: 'th-cmd-kbd-legend' }, '↑↓ Navigate · ↵ Open · Esc Close'),
        ]),
      ])
    );

    layer.appendChild(dialog);
    enhanceModalLightDismiss(dialog, closeModal);
    renderList();
    dialog.showModal();
    input.focus();
  }

  // =========================================================
  // 6. Signature Approved Full-Viewport Auth & Living Thread Backdrop
  // =========================================================
  function openAuthModal(initialArg = 'login') {
    const rawTab = typeof initialArg === 'object' && initialArg !== null ? initialArg.tab : initialArg;
    const initialTab = rawTab === 'register' ? 'signup' : rawTab;
    closeAllPopovers();
    closeHovercard();
    const existing = layer.querySelector('.th-auth-showcase-dialog');
    if (existing?.open) existing.close();
    existing?.remove();

    const dialog = el('dialog', { className: 'th-dialog th-auth-showcase-dialog', 'aria-label': 'ThreadHub Authentication' });
    let activeTab = ['login', 'signup', 'forgot', 'reset'].includes(initialTab) ? initialTab : 'login';
    const live = Boolean(store.isProduction);
    const minimum = store.passwordMinLength || 12;
    const resetToken = typeof initialArg === 'object' ? initialArg?.resetToken : null;
    const onAuthenticated = typeof initialArg === 'object' ? initialArg?.onAuthenticated : null;
    let showPassword = false;
    let resetIdentifier = '';
    let resetCodeIssued = '';
    let isSubmitting = false;
    let draftIdent = '';
    let draftName = '';
    let draftHandle = '';
    let draftEmail = '';
    let toastTimer = null;

    // Living Thread full-viewport branching SVG background (desktop + portrait mobile views)
    const sceneEl = el('div', { className: 'th-auth-scene', 'aria-hidden': 'true' });
    let stopLivingThread;

    const onVisibilityChange = () => {
      dialog.classList.toggle('is-paused', document.hidden);
    };
    document.addEventListener('visibilitychange', onVisibilityChange);
    onVisibilityChange();

    // Floating Glass Feedback Toast inside auth dialog
    const toastTitleEl = el('strong', { className: 'th-auth-toast-title' });
    const toastMsgEl = el('p', { className: 'th-auth-toast-msg' });
    const toastCloseBtn = el(
      'button',
      {
        type: 'button',
        className: 'th-auth-toast-close',
        'aria-label': 'Dismiss feedback notification',
        onClick: () => {
          clearTimeout(toastTimer);
          glassToast.hidden = true;
        },
      },
      '×'
    );
    const glassToast = el(
      'div',
      {
        className: 'th-auth-glass-toast',
        role: 'status',
        'aria-live': 'polite',
        hidden: true,
      },
      [toastTitleEl, toastMsgEl, toastCloseBtn]
    );
    glassToast.addEventListener('mouseenter', () => clearTimeout(toastTimer));
    glassToast.addEventListener('mouseleave', () => {
      if (!glassToast.hidden) {
        toastTimer = setTimeout(() => {
          glassToast.hidden = true;
        }, 4200);
      }
    });

    const showAuthToast = (title, message, tone = 'info') => {
      toastTitleEl.textContent = title;
      toastMsgEl.textContent = message;
      glassToast.dataset.tone = tone;
      glassToast.hidden = false;
      clearTimeout(toastTimer);
      toastTimer = setTimeout(() => {
        glassToast.hidden = true;
      }, 6500);
    };

    const cleanup = () => {
      clearTimeout(toastTimer);
      document.removeEventListener('visibilitychange', onVisibilityChange);
      stopLivingThread?.();
    };
    dialog.addEventListener('close', cleanup, { once: true });
    const closeModal = () => {
      cleanup();
      dialog.close();
      dialog.remove();
    };

    const topCloseBtn = el(
      'button',
      {
        type: 'button',
        className: 'th-icon-close th-auth-close-top',
        'aria-label': 'Close authentication modal',
        onClick: closeModal,
      },
      svgIcon(ICONS.close, { size: 18 })
    );

    // Compact Left Intro (exact approved copy & borderless radial glass fade)
    const introSection = el('section', { className: 'th-auth-intro', 'aria-labelledby': 'th-auth-headline' }, [
      el('div', { className: 'th-auth-brand' }, [
        createAnimatedEmblem({ size: 55, className: 'th-auth-logo-mark' }),
        createAnimatedWordmark({ label: 'ThreadHub', variant: 'sans', className: 'th-auth-wm' }),
      ]),
      el('h1', { id: 'th-auth-headline', className: 'th-auth-hero' }, [
        el('span', {}, 'Where ideas connect.'),
        el('span', { className: 'th-auth-hero-accent' }, 'Conversations grow.'),
      ]),
      el('p', { className: 'th-auth-hero-sub' }, 'Explore your interests. Share your perspective.'),
    ]);

    const panelWrap = el('section', { className: 'th-auth-panel', 'aria-label': 'Account access' });
    panelWrap.addEventListener('focusin', (e) => {
      if (window.innerWidth <= 850 && e.target && typeof e.target.scrollIntoView === 'function') {
        setTimeout(() => e.target.scrollIntoView({ block: 'center', behavior: 'smooth' }), 180);
      }
    });

    const renderPanel = () => {
      panelWrap.innerHTML = '';
      const isRecover = activeTab === 'forgot' || activeTab === 'reset';

      const topTabs = el(
        'div',
        { className: 'th-auth-tabs', role: 'tablist', 'aria-label': 'Account access mode', hidden: isRecover },
        [
          { id: 'login', label: 'Log in' },
          { id: 'signup', label: 'Sign up' },
        ].map((tab) => {
          const isAct = activeTab === tab.id;
          return el(
            'button',
            {
              type: 'button',
              role: 'tab',
              'aria-selected': String(isAct),
              className: `th-auth-tab ${isAct ? 'is-active' : ''}`,
              onClick: () => {
                activeTab = tab.id;
                glassToast.hidden = true;
                renderPanel();
              },
            },
            tab.label
          );
        })
      );

      const backBtn = el(
        'button',
        {
          type: 'button',
          className: 'th-auth-text-btn th-auth-back',
          hidden: !isRecover,
          onClick: () => {
            activeTab = 'login';
            glassToast.hidden = true;
            renderPanel();
          },
        },
        '← Back to login'
      );

      const formBody = el('div', { className: 'th-auth-form-stage is-swapping' });

      const buildPasswordField = ({ labelText, placeholder, onInputCb, showStrength = false, initialVal = '' }) => {
        const pwInput = el('input', {
          type: showPassword ? 'text' : 'password',
          className: 'th-input th-input--pw',
          placeholder,
          value: initialVal,
          autocomplete: activeTab === 'login' ? 'current-password' : 'new-password',
        });

        const eyeBtn = el(
          'button',
          {
            type: 'button',
            className: 'th-pw-eye',
            'aria-pressed': String(showPassword),
            'aria-label': showPassword ? 'Hide password' : 'Show password',
            onClick: () => {
              showPassword = !showPassword;
              pwInput.type = showPassword ? 'text' : 'password';
              eyeBtn.innerHTML = '';
              eyeBtn.appendChild(svgIcon(showPassword ? ICONS.eyeOff : ICONS.eye, { size: 17 }));
              eyeBtn.setAttribute('aria-pressed', String(showPassword));
              eyeBtn.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
            },
          },
          svgIcon(showPassword ? ICONS.eyeOff : ICONS.eye, { size: 17 })
        );

        const meter = showStrength
          ? el('div', { className: 'th-pw-meter' }, [
              el('div', { className: 'th-pw-bars' }, [
                el('span', { className: 'th-pw-bar' }),
                el('span', { className: 'th-pw-bar' }),
                el('span', { className: 'th-pw-bar' }),
                el('span', { className: 'th-pw-bar' }),
              ]),
              el('div', { className: 'th-pw-label' }),
            ])
          : null;

        const updateMeter = (val) => {
          if (!meter) return;
          const st = evaluatePasswordStrength(val, minimum);
          meter.dataset.score = String(st.score);
          meter.querySelector('.th-pw-label').textContent = st.label;
        };

        pwInput.addEventListener('input', (e) => {
          onInputCb?.(e.target.value);
          updateMeter(e.target.value);
        });
        updateMeter(initialVal);

        return {
          wrap: el('div', { className: 'th-field-stack' }, [
            el('label', { className: 'th-field-label' }, [
              el('span', {}, labelText),
              el('div', { className: 'th-pw-wrap' }, [pwInput, eyeBtn]),
            ]),
            meter,
          ]),
          input: pwInput,
        };
      };

      if (activeTab === 'login') {
        let identVal = draftIdent;
        let pwVal = '';
        const identInput = el('input', {
          type: 'text',
          className: 'th-input',
          value: identVal,
          autocomplete: 'username',
          placeholder: 'Enter username or email',
          onInput: (e) => {
            identVal = e.target.value;
            draftIdent = identVal;
          },
        });
        const pwField = buildPasswordField({
          labelText: 'Password',
          placeholder: 'Enter your password',
          initialVal: '',
          onInputCb: (v) => { pwVal = v; },
        });

        const submitBtn = el(
          'button',
          {
            type: 'submit',
            className: 'th-auth-submit',
          },
          isSubmitting ? 'Signing in...' : 'Log in'
        );

        const form = el(
          'form',
          {
            className: 'th-auth-form',
            novalidate: true,
            onSubmit: async (e) => {
              e.preventDefault();
              identVal = identInput.value;
              pwVal = pwField.input.value;
              if (!identVal.trim()) {
                showAuthToast('Username required', 'Enter your username or email to sign in.', 'error');
                identInput.focus();
                return;
              }
              if (pwVal.length < 1) {
                showAuthToast('Password required', 'Enter your password to continue.', 'error');
                pwField.input.focus();
                return;
              }
              isSubmitting = true;
              submitBtn.textContent = 'Signing in...';
              submitBtn.disabled = true;
              const result = live ? await store.login({ identifier: identVal, password: pwVal })
                : store.loginDemo({ identifier: identVal });
              isSubmitting = false;
              submitBtn.textContent = 'Log in';
              submitBtn.disabled = false;
              if (live && !result.ok) {
                showAuthToast('Sign-in failed', result.error, 'error');
                return;
              }
              closeModal();
              store.consumePendingAuthAction();
              onAuthenticated?.();
            },
          },
          [
            el('h2', { className: 'th-auth-h3' }, 'Welcome back.'),
            el('label', { className: 'th-field-label' }, ['Username or email', identInput]),
            pwField.wrap,
            el(
              'button',
              {
                type: 'button',
                className: 'th-auth-text-btn th-auth-forgot',
                onClick: () => {
                  activeTab = 'forgot';
                  glassToast.hidden = true;
                  renderPanel();
                },
              },
              'Forgot password?'
            ),
            submitBtn,
            el(
              'button',
              {
                type: 'button',
                className: 'th-auth-text-btn th-auth-guest-btn',
                onClick: () => {
                  if (!live) store.setRole('guest');
                  store.showToast('Continuing as Guest (Read-only preview)');
                  closeModal();
                },
              },
              'Continue as Guest'
            ),
          ]
        );

        formBody.appendChild(form);
      } else if (activeTab === 'signup') {
        let dnVal = draftName;
        let handleVal = draftHandle;
        let emailVal = draftEmail;
        let pwVal = '';

        const dnInput = el('input', {
          type: 'text',
          className: 'th-input',
          value: dnVal,
          autocomplete: 'name',
          placeholder: 'Display name',
          onInput: (e) => {
            dnVal = e.target.value;
            draftName = dnVal;
          },
        });
        const handleInput = el('input', {
          type: 'text',
          className: 'th-input',
          value: handleVal,
          autocomplete: 'username',
          placeholder: 'Choose a @handle',
          onInput: (e) => {
            handleVal = e.target.value;
            draftHandle = handleVal;
          },
        });
        const emailInput = el('input', {
          type: 'email',
          className: 'th-input',
          value: emailVal,
          autocomplete: 'email',
          placeholder: 'Enter your email',
          onInput: (e) => {
            emailVal = e.target.value;
            draftEmail = emailVal;
          },
        });
        const pwField = buildPasswordField({
          labelText: `Password (${minimum}+ chars)`,
          placeholder: `At least ${minimum} characters`,
          showStrength: true,
          onInputCb: (v) => { pwVal = v; },
        });

        const submitBtn = el('button', { type: 'submit', className: 'th-auth-submit' }, 'Create account');

        const form = el(
          'form',
          {
            className: 'th-auth-form',
            novalidate: true,
            onSubmit: async (e) => {
              e.preventDefault();
              handleVal = handleInput.value;
              dnVal = dnInput.value;
              emailVal = emailInput.value;
              pwVal = pwField.input.value;
              if (!handleVal.trim() && !dnVal.trim()) {
                showAuthToast('Username required', 'Choose a display name and username.', 'error');
                handleInput.focus();
                return;
              }
              const passwordError = newPasswordError(pwVal, minimum);
              if (passwordError) {
                showAuthToast('Password check', passwordError, 'error');
                pwField.input.focus();
                return;
              }
              submitBtn.textContent = 'Creating account...';
              submitBtn.disabled = true;
              const details = { handle: handleVal, displayName: dnVal || handleVal, email: emailVal, password: pwVal };
              const res = live ? await store.register(details) : store.registerDemoAccount(details);
              submitBtn.disabled = false;
              submitBtn.textContent = 'Create account';
              if (!res.ok) {
                showAuthToast('Registration error', res.error, 'error');
                return;
              }
              closeModal();
              store.consumePendingAuthAction();
              onAuthenticated?.();
            },
          },
          [
            el('h2', { className: 'th-auth-h3' }, 'Join the conversation.'),
            el('div', { className: 'th-field-row' }, [
              el('label', { className: 'th-field-label' }, ['Display Name', dnInput]),
              el('label', { className: 'th-field-label' }, ['Username', handleInput]),
            ]),
            el('label', { className: 'th-field-label' }, ['Email address', emailInput]),
            pwField.wrap,
            submitBtn,
            el(
              'button',
              {
                type: 'button',
                className: 'th-auth-text-btn th-auth-guest-btn',
                onClick: () => {
                  if (!live) store.setRole('guest');
                  store.showToast('Continuing as Guest (Read-only preview)');
                  closeModal();
                },
              },
              'Continue as Guest'
            ),
          ]
        );
        formBody.appendChild(form);
      } else if (activeTab === 'forgot') {
        const idInput = el('input', {
          type: live ? 'email' : 'text',
          className: 'th-input',
          value: resetIdentifier,
          placeholder: live ? 'Enter your email address' : 'Enter your registered email or @username',
          onInput: (e) => { resetIdentifier = e.target.value; },
        });
        const submit = el('button', { type: 'submit', className: 'th-auth-submit' }, 'Request recovery');
        const form = el(
          'form',
          {
            className: 'th-auth-form',
            novalidate: true,
            onSubmit: async (e) => {
              e.preventDefault();
              if (submit.disabled) return;
              submit.disabled = true;
              resetIdentifier = idInput.value;
              const res = await store.requestPasswordReset(resetIdentifier);
              submit.disabled = false;
              if (!res.ok) {
                showAuthToast('Recovery check', res.error, 'error');
                idInput.focus();
                return;
              }
              if (live) {
                showAuthToast('Recovery requested', res.message);
                return;
              }
              resetCodeIssued = res.simulatedCode;
              activeTab = 'reset';
              renderPanel();
              showAuthToast('Simulated reset ready', `Local token ${res.simulatedCode} generated in browser memory. No email was sent.`);
            },
          },
          [
            el('h2', { className: 'th-auth-h3' }, 'Recover your account.'),
            el(
              'p',
              { className: 'th-auth-sub' },
              live ? 'Enter your email address to request a password reset link.'
                : 'Enter your registered email address or username. Local prototype only — no email leaves your browser.'
            ),
            el('label', { className: 'th-field-label' }, [live ? 'Email address' : 'Email address or username', idInput]),
            submit,
          ]
        );
        formBody.appendChild(form);
      } else {
        let codeVal = live ? resetToken : resetCodeIssued;
        const codeInput = el('input', {
          type: 'text',
          className: 'th-input',
          value: codeVal ?? '',
          onInput: (e) => { codeVal = e.target.value; },
        });
        const pwField = buildPasswordField({
          labelText: `New Password (${minimum}+ chars)`,
          placeholder: `At least ${minimum} characters`,
          showStrength: true,
        });

        const submit = el('button', { type: 'submit', className: 'th-auth-submit' }, 'Set new password');
        const form = el(
          'form',
          {
            className: 'th-auth-form',
            novalidate: true,
            onSubmit: async (e) => {
              e.preventDefault();
              if (submit.disabled) return;
              const passwordError = newPasswordError(pwField.input.value, minimum);
              if (passwordError) {
                showAuthToast('Password check', passwordError, 'error');
                pwField.input.focus();
                return;
              }
              submit.disabled = true;
              const res = await store.completePasswordReset({
                handleOrEmail: resetIdentifier,
                code: codeVal,
                newPassword: pwField.input.value,
              });
              submit.disabled = false;
              if (!res.ok) {
                showAuthToast('Reset validation', res.error, 'error');
                return;
              }
              activeTab = 'login';
              renderPanel();
              showAuthToast('Password updated', live ? res.message : 'Simulated password reset completed in browser memory. Log in anytime.');
            },
          },
          [
            el('h2', { className: 'th-auth-h3' }, 'Set new password.'),
            !live ? el(
              'div',
              { className: 'th-sim-code-banner' },
              `Simulated reset code: ${resetCodeIssued} (prototype local reset — no real email delivered)`
            ) : null,
            !live ? el('label', { className: 'th-field-label' }, ['Reset Token', codeInput]) : null,
            pwField.wrap,
            submit,
          ]
        );
        formBody.appendChild(form);
      }

      panelWrap.append(topTabs, backBtn, formBody);
    };

    const protoFooter = !live ? el(
      'p',
      { className: 'th-auth-proto-note th-auth-proto-footer' },
      'Local prototype session — accounts and resets run in browser memory.'
    ) : null;
    const panelCol = el('div', { className: 'th-auth-panel-col' }, [panelWrap, protoFooter]);
    const shell = el('main', { className: 'th-auth-shell' }, [introSection, panelCol]);
    const scrollStage = el('div', { className: 'th-auth-scroll-stage' }, [shell]);
    dialog.append(sceneEl, topCloseBtn, scrollStage, glassToast);
    layer.appendChild(dialog);
    enhanceModalLightDismiss(dialog, closeModal);
    renderPanel();
    dialog.showModal();
    stopLivingThread = observeLivingThread(sceneEl, scrollStage, shell, introSection, panelWrap);
  }

  // =========================================================
  // 6b. Community Notifications Popover / Mobile Sheet
  // =========================================================
  function openNotificationsPanel(anchorEl) {
    if (activePopoverAnchor === anchorEl && activePopoverKind === 'notifications' && activePopovers.size) {
      closeAllPopovers();
      return;
    }
    closeAllPopovers();
    activePopoverAnchor = anchorEl;
    activePopoverKind = 'notifications';

    const pop = el('div', {
      className: 'th-picker-popover th-notif-popover',
      role: 'dialog',
      'aria-label': 'Community notifications',
    });

    let activeFilter = 'all'; // 'all' | 'unread'
    let guestPreviewUnlocked = false;

    const closeBtn = el(
      'button',
      {
        type: 'button',
        className: 'th-icon-close th-picker-close',
        'aria-label': 'Close notifications',
        onClick: () => closeAllPopovers(),
      },
      svgIcon(ICONS.close, { size: 16 })
    );

    const markAllBtn = el(
      'button',
      {
        type: 'button',
        className: 'th-notif-mark-all',
        onClick: async () => {
          await store.markAllNotificationsRead();
          renderBody();
        },
      },
      'Mark all read'
    );

    const filters = ['all', 'unread'].map((id) => el('button', {
      type: 'button',
      className: 'th-picker-chip',
      dataset: { notificationFilter: id },
      onClick: () => {
        activeFilter = id;
        renderBody();
      },
    }));
    const filterRow = el('div', { className: 'th-notif-filters', role: 'group', 'aria-label': 'Notification filter' }, filters);
    const listEl = el('div', { className: 'th-notif-list', role: 'list' });

    const typeIcon = (type) => {
      if (type === 'mention') return ICONS.atSign;
      if (type === 'upvote') return ICONS.upArrow;
      if (type === 'badge') return ICONS.award;
      return ICONS.reply;
    };

    const renderBody = () => {
      const cu = store.getCurrentUser();
      const unreadCount = store.getUnreadNotificationCount();
      markAllBtn.disabled = (!cu && !guestPreviewUnlocked) || unreadCount === 0;

      filterRow.hidden = !cu && !guestPreviewUnlocked;
      filters.forEach((button) => {
        const id = button.dataset.notificationFilter;
        const active = activeFilter === id;
        button.textContent = id === 'all' ? 'All' : unreadCount ? `Unread (${unreadCount})` : 'Unread';
        button.classList.toggle('is-active', active);
        button.setAttribute('aria-pressed', String(active));
      });

      listEl.innerHTML = '';
      if (!cu && !guestPreviewUnlocked) {
        listEl.appendChild(
          el('div', { className: 'th-notif-empty' }, [
            el('p', { className: 'th-notif-empty-title' }, 'Log in to track your community activity'),
            el('p', { className: 'th-notif-empty-sub' }, 'Replies, @mentions, upvotes, and badge milestones appear here.'),
            el('div', { className: 'th-notif-guest-btns' }, [
              el(
                'button',
                {
                  type: 'button',
                  className: 'th-accent-btn-sm',
                  onClick: () => {
                    closeAllPopovers();
                    openAuthModal('login');
                  },
                },
                'Log in'
              ),
              !store.isProduction ? el(
                'button',
                {
                  type: 'button',
                  className: 'th-ghost-btn-sm',
                  onClick: () => {
                    guestPreviewUnlocked = true;
                    renderBody();
                  },
                },
                'Preview simulated alerts'
              ) : null,
            ]),
          ])
        );
        return;
      }

      const items = store.getNotifications(activeFilter);
      if (!items.length) {
        listEl.appendChild(
          el('div', { className: 'th-notif-empty' }, [
            el('p', { className: 'th-notif-empty-title' }, activeFilter === 'unread' ? 'All caught up' : 'No notifications yet'),
            el(
              'p',
              { className: 'th-notif-empty-sub' },
              activeFilter === 'unread' ? 'Every notification has been marked as read.' : 'Community alerts will show here.'
            ),
          ])
        );
        return;
      }

      items.forEach((n) => {
        const actor = n.actorId ? store.getUserById(n.actorId) : null;
        const navBtn = el(
          'button',
          {
            type: 'button',
            className: 'th-notif-item-main',
            onClick: () => {
              closeAllPopovers();
              store.openNotificationTarget(n);
            },
          },
          [
            el('div', { className: `th-notif-icon-badge is-${n.type}` }, [
              actor?.avatar
                ? createMemberAvatar(actor, { className: 'th-notif-av', size: 32 })
                : svgIcon(typeIcon(n.type), { size: 15 }),
              el('span', { className: 'th-notif-type-dot', 'aria-hidden': 'true' }, svgIcon(typeIcon(n.type), { size: 10 })),
            ]),
            el('div', { className: 'th-notif-copy' }, [
              el('div', { className: 'th-notif-item-title' }, n.title),
              el('div', { className: 'th-notif-item-excerpt' }, n.excerpt),
              el('div', { className: 'th-notif-item-time' }, formatRelativeTime(n.createdAt)),
            ]),
          ]
        );

        const readBtn = !n.isRead
          ? el(
              'button',
              {
                type: 'button',
                className: 'th-notif-read-btn',
                'aria-label': `Mark notification as read`,
                title: 'Mark read',
                onClick: async (e) => {
                  e.stopPropagation();
                  await store.markNotificationRead(n.id);
                  renderBody();
                },
              },
              el('span', { className: 'th-notif-unread-dot' })
            )
          : el('span', { className: 'th-notif-read-spacer', 'aria-hidden': 'true' });

        listEl.appendChild(
          el('div', { className: `th-notif-row ${n.isRead ? 'is-read' : 'is-unread'}`, role: 'listitem' }, [
            navBtn,
            readBtn,
          ])
        );
      });
    };

    pop.addEventListener('keydown', (e) => {
      const items = [...listEl.querySelectorAll('.th-notif-item-main')];
      if (!items.length) return;
      const curIdx = items.indexOf(document.activeElement);
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        items[(curIdx + 1) % items.length]?.focus();
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        items[(curIdx - 1 + items.length) % items.length]?.focus();
      }
    });

    pop.append(
      el('div', { className: 'th-notif-head' }, [
        el('div', { className: 'th-notif-title-wrap' }, [
          el('strong', { className: 'th-notif-heading' }, 'Notifications'),
          !store.isProduction ? el('span', { className: 'th-notif-sim-pill' }, 'Simulated') : null,
        ]),
        el('div', { className: 'th-notif-head-actions' }, [markAllBtn, closeBtn]),
      ]),
      filterRow,
      listEl
    );

    getPopoverMountHost(anchorEl).appendChild(pop);
    activePopovers.add(pop);
    attachPickerViewportAndBack(pop, anchorEl, { align: 'right', maxWidth: 386, mobileSheet: true });
    renderBody();
    store.refreshNotifications?.().then(() => { if (pop.isConnected) renderBody(); });
    showAnchoredPopover(pop, anchorEl, { align: 'right', maxWidth: 386, mobileSheet: true });
  }

  // =========================================================
  // 7. New Thread Composer Modal (Title, Category, Tags, Ctrl+V Paste, GIF, Loading Feedback)
  // =========================================================
  function openNewThreadModal(editThread = null) {
    closeAllPopovers();
    closeHovercard();
    if (!store.getCurrentUser()) {
      store.setPendingAuthAction(() => openNewThreadModal(editThread));
      openAuthModal('login');
      return;
    }

    const existing = layer.querySelector('.th-compose-dialog');
    if (existing) existing.remove();

    const dialog = el('dialog', { className: 'th-dialog th-compose-dialog', 'aria-label': editThread ? 'Edit discussion' : 'New discussion' });
    const draftKey = editThread ? `edit-thread:${editThread.id}` : 'new-thread';
    const savedDraft = store.getDraft(draftKey);
    const s = store.getState();

    const defaultCat = savedDraft?.category || editThread?.categoryId || (s.categoryFilter !== 'all' ? s.categoryFilter : 'general');
    const categoriesList = store.getCategories().filter((c) => c.id !== 'all');

    let attachment = savedDraft ? savedDraft.media : editThread?.mediaPath
      ? {
          url: editThread.mediaPath,
          kind: editThread.mediaKind || 'image',
          alt: editThread.mediaAlt || '',
          attribution: editThread.mediaAttribution || null,
        }
      : null;

    const titleInput = el('input', {
      type: 'text',
      className: 'th-input',
      value: savedDraft?.title ?? editThread?.title ?? '',
      placeholder: 'Clear, specific title summarizing your question, build, or topic...',
      maxLength: 160,
    });

    const catSelect = el(
      'select',
      { className: 'th-select', 'aria-label': 'Discussion category' },
      categoriesList.map((c) =>
        el('option', { value: c.id, selected: c.id === defaultCat }, c.name)
      )
    );

    const tagsInput = el('input', {
      type: 'text',
      className: 'th-input',
      value: savedDraft?.tags ?? editThread?.tags?.join(', ') ?? '',
      placeholder: 'Optional tags (comma-separated, e.g. question, hardware)',
    });

    const bodyArea = el('textarea', {
      className: 'th-textarea th-compose-body-area',
      rows: 6,
      placeholder: 'Write with specifics. Press Ctrl+V anytime to paste an image directly from your clipboard...',
    });
    bodyArea.value = savedDraft?.text ?? editThread?.content ?? '';

    const mediaPreviewEl = el('div', { className: 'th-media-preview', hidden: !attachment });
    const errBox = el('div', { className: 'th-form-error', hidden: true });
    const draftBadge = el('span', { className: 'th-draft-status' }, savedDraft ? 'Draft restored' : 'Draft auto-saved');

    const saveDraftNow = () => {
      store.setDraft(draftKey, {
        title: titleInput.value,
        category: catSelect.value,
        text: bodyArea.value,
        tags: tagsInput.value,
        media: attachment,
      });
      draftBadge.textContent = 'Draft saved locally';
    };

    const renderMediaPreview = () => {
      mediaPreviewEl.innerHTML = '';
      if (!attachment) {
        mediaPreviewEl.hidden = true;
        return;
      }
      mediaPreviewEl.hidden = false;
      mediaPreviewEl.append(
        el('img', {
          src: attachment.url,
          alt: attachment.alt || 'Attached media',
          width: 320,
          height: 190,
        }),
        el('div', { className: 'th-media-preview-bar' }, [
          el('span', { className: 'th-media-badge' }, attachment.attribution || (attachment.kind === 'gif' ? 'GIF' : 'Image')),
          el(
            'button',
            {
              type: 'button',
              className: 'th-ghost-btn-sm',
              onClick: () => {
                attachment = null;
                renderMediaPreview();
                saveDraftNow();
              },
            },
            'Remove'
          ),
        ])
      );
    };
    renderMediaPreview();

    const fileInput = el('input', {
      type: 'file',
      accept: 'image/jpeg,image/png,image/webp,image/gif',
      className: 'visually-hidden',
      onChange: async (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        try {
          const dataUrl = await readClipboardOrFileImage(file);
          attachment = { url: dataUrl, kind: file.type === 'image/gif' ? 'gif' : 'image', alt: file.name };
          errBox.hidden = true;
          renderMediaPreview();
          saveDraftNow();
        } catch (err) {
          errBox.textContent = err.message;
          errBox.hidden = false;
        }
      },
    });

    // Ctrl+V clipboard paste support on textarea & dialog!
    const handlePaste = async (e) => {
      const items = [...(e.clipboardData?.items || [])];
      const imgItem = items.find((item) => item.type.startsWith('image/'));
      if (!imgItem) return;
      e.preventDefault();
      try {
        const file = imgItem.getAsFile();
        const dataUrl = await readClipboardOrFileImage(file);
        attachment = { url: dataUrl, kind: 'image', alt: 'Pasted clipboard image' };
        errBox.hidden = true;
        renderMediaPreview();
        saveDraftNow();
        store.showToast('Clipboard image attached');
      } catch (err) {
        errBox.textContent = err.message;
        errBox.hidden = false;
      }
    };
    bodyArea.addEventListener('paste', handlePaste);
    dialog.addEventListener('paste', (e) => {
      if (e.target !== bodyArea) handlePaste(e);
    });

    titleInput.addEventListener('input', () => {
      errBox.hidden = true;
      saveDraftNow();
    });
    tagsInput.addEventListener('input', saveDraftNow);
    catSelect.addEventListener('change', saveDraftNow);
    bodyArea.addEventListener('input', () => {
      errBox.hidden = true;
      saveDraftNow();
    });

    const closeModal = () => {
      closeAllPopovers();
      dialog.close();
      dialog.remove();
    };

    const submitBtn = el('button', { type: 'submit', className: 'th-accent-btn' }, editThread ? 'Save Changes' : 'Publish Discussion');

    const imgBtn = el(
      'button',
      {
        type: 'button',
        className: 'th-tool-icon-btn',
        'aria-label': 'Attach image',
        title: 'Attach image',
        onClick: () => fileInput.click(),
      },
      svgIcon(ICONS.plus, { size: 19 })
    );

    const gifBtn = el(
      'button',
      {
        type: 'button',
        className: 'th-tool-icon-btn',
        'aria-label': 'Insert GIF',
        title: 'Insert GIF',
        dataset: { popoverTrigger: 'true' },
        onClick: () => {
          openGifPicker(gifBtn, (picked) => {
            attachment = picked;
            renderMediaPreview();
            saveDraftNow();
          });
        },
      },
      svgIcon(ICONS.gif, { size: 21 })
    );

    const emojiBtn = el(
      'button',
      {
        type: 'button',
        className: 'th-tool-icon-btn',
        'aria-label': 'Insert emoji',
        title: 'Insert emoji',
        dataset: { popoverTrigger: 'true' },
        onClick: () => {
          openEmojiPicker(emojiBtn, (em) => {
            const start = bodyArea.selectionStart ?? bodyArea.value.length;
            const end = bodyArea.selectionEnd ?? start;
            bodyArea.value = `${bodyArea.value.slice(0, start)}${em}${bodyArea.value.slice(end)}`;
            const nextPos = start + em.length;
            try { bodyArea.setSelectionRange(nextPos, nextPos); } catch {}
            if (isFineDesktop()) bodyArea.focus();
            saveDraftNow();
          });
        },
      },
      svgIcon(ICONS.smile, { size: 20 })
    );

    const form = el(
      'form',
      {
        className: 'th-compose-form',
        onSubmit: async (e) => {
          e.preventDefault();
          errBox.hidden = true;
          const cleanTitle = titleInput.value.trim();
          const cleanBody = bodyArea.value.trim();
          if (cleanTitle.length < 3 || cleanBody.length < 3) {
            errBox.textContent = 'Title and discussion body must each be at least 3 characters.';
            errBox.hidden = false;
            return;
          }
          const parsedTags = tagsInput.value
            .split(',')
            .map((t) => t.trim().toLowerCase().replace(/^#/, ''))
            .filter(Boolean)
            .slice(0, 5);

          submitBtn.disabled = true;
          submitBtn.textContent = editThread ? 'Saving...' : 'Publishing...';

            const payload = {
              title: cleanTitle,
              categoryId: catSelect.value,
              content: cleanBody,
              tags: parsedTags,
              mediaPath: attachment?.url || null,
              mediaKind: attachment?.kind || null,
              mediaAlt: attachment?.alt || null,
              mediaAttribution: attachment?.attribution || null,
            };
            const res = await (editThread
              ? store.updateThread(editThread.id, payload)
              : store.createThread(payload));
            submitBtn.disabled = false;
            submitBtn.textContent = editThread ? 'Save Changes' : 'Publish Discussion';
            if (!res.ok) {
              errBox.textContent = res.error || 'Could not publish discussion.';
              errBox.hidden = false;
              return;
            }
            store.setDraft(draftKey, null);
            closeModal();
        },
      },
      [
        el('div', { className: 'th-dialog-head' }, [
          el('div', {}, [
            el('h2', { className: 'th-dialog-title' }, editThread ? 'Edit Discussion' : 'New Discussion'),
            el('div', { className: 'th-dialog-subtitle' }, 'Supports JPEG/PNG/WebP/GIF uploads, GIF loops, emoji & Ctrl+V clipboard paste.'),
          ]),
          el(
            'button',
            { type: 'button', className: 'th-icon-close', 'aria-label': 'Close composer', onClick: closeModal },
            svgIcon(ICONS.close, { size: 18 })
          ),
        ]),
        el('div', { className: 'th-field-row' }, [
          el('label', { className: 'th-field-label th-field-label--grow' }, ['Title', titleInput]),
          el('label', { className: 'th-field-label' }, ['Category', catSelect]),
        ]),
        el('label', { className: 'th-field-label' }, ['Tags', tagsInput]),
        el('label', { className: 'th-field-label' }, ['Discussion Body', bodyArea]),
        mediaPreviewEl,
        errBox,
        el('div', { className: 'th-compose-toolbar' }, [
          el('div', { className: 'th-tool-group' }, [fileInput, imgBtn, gifBtn, emojiBtn]),
          el('div', { className: 'th-compose-submit-group' }, [
            draftBadge,
            el('button', { type: 'button', className: 'th-ghost-btn', onClick: closeModal }, 'Cancel'),
            submitBtn,
          ]),
        ]),
      ]
    );

    dialog.appendChild(form);
    layer.appendChild(dialog);
    enhanceModalLightDismiss(dialog, closeModal);
    dialog.showModal();
    titleInput.focus();
  }

  // =========================================================
  // 8. Confirmation & Lightbox Modals
  // =========================================================
  function openConfirmDialog({ title, message, confirmLabel = 'Confirm', danger = true, onConfirm }) {
    const existing = layer.querySelector('.th-confirm-dialog');
    if (existing) existing.remove();
    const dialog = el('dialog', { className: 'th-dialog th-confirm-dialog', 'aria-label': title });
    const closeModal = () => {
      dialog.close();
      dialog.remove();
    };
    dialog.appendChild(
      el('div', { className: 'th-confirm-box' }, [
        el('h3', { className: 'th-dialog-title' }, title),
        el('p', { className: 'th-confirm-msg' }, message),
        el('div', { className: 'th-confirm-actions' }, [
          el('button', { type: 'button', className: 'th-ghost-btn', onClick: closeModal }, 'Cancel'),
          el(
            'button',
            {
              type: 'button',
              className: danger ? 'th-danger-btn' : 'th-accent-btn',
              onClick: () => {
                closeModal();
                onConfirm?.();
              },
            },
            confirmLabel
          ),
        ]),
      ])
    );
    layer.appendChild(dialog);
    enhanceModalLightDismiss(dialog, closeModal);
    dialog.showModal();
  }

  function openLightbox({ src, alt = '', attribution = '' }) {
    const existing = layer.querySelector('.th-lightbox-dialog');
    if (existing) existing.remove();
    const dialog = el('dialog', { className: 'th-dialog th-lightbox-dialog', 'aria-label': 'Media viewer' });
    const closeModal = () => {
      dialog.close();
      dialog.remove();
    };
    dialog.appendChild(
      el('div', { className: 'th-lightbox-frame' }, [
        el(
          'button',
          { type: 'button', className: 'th-lightbox-close', 'aria-label': 'Close image viewer', onClick: closeModal },
          svgIcon(ICONS.close, { size: 20 })
        ),
        el('img', { src, alt, className: 'th-lightbox-img' }),
        attribution || alt
          ? el('div', { className: 'th-lightbox-cap' }, [alt, attribution ? ` · ${attribution}` : ''].filter(Boolean).join(''))
          : null,
      ])
    );
    layer.appendChild(dialog);
    enhanceModalLightDismiss(dialog, closeModal);
    dialog.showModal();
  }

  // =========================================================
  // 9. Compact Single-Line -> Expanding Reply Composer + Mobile Keyboard Dock
  // =========================================================
  function buildInlineComposer(opts = {}) {
    const {
      editReply = null,
      threadId = null,
      parentId = null,
      draftKey = editReply ? `edit-reply:${editReply.id}` : parentId ? `reply:${parentId}` : `thread:${threadId || store.getState().selectedThreadId}`,
      placeholder = 'Write a reply...',
      submitLabel = editReply ? 'Save reply' : 'Post reply',
      replyingToLabel = '',
      initialText = editReply?.content || '',
      initialMedia = editReply?.mediaPath ? { url: editReply.mediaPath, kind: editReply.mediaKind || 'image', alt: editReply.mediaAlt || '', attribution: editReply.mediaAttribution || null } : null,
      onCancel = editReply || parentId ? () => store.closeComposer() : null,
      onSubmit = (payload) =>
        editReply
          ? store.updateReply(editReply.id, payload)
          : store.createReply({ threadId: threadId || store.getState().selectedThreadId, parentId: parentId ?? null, ...payload }),
    } = opts;
    const saved = store.getDraft(draftKey);
    let media = saved ? saved.media : initialMedia;
    const isTargetedMobileDock = Boolean(parentId || editReply || onCancel);

    const textarea = el('textarea', {
      className: 'composer-textarea th-inline-textarea',
      placeholder,
      rows: 1,
      'aria-label': replyingToLabel || placeholder,
    });
    textarea.value = saved?.text ?? initialText;
    textarea.readOnly = pendingReplies.has(draftKey);

    const mediaPreviewEl = el('div', { className: 'th-media-preview th-media-preview--inline', hidden: !media });
    const errLine = el('div', { className: 'th-form-error', role: 'status', hidden: true });

    const autoSize = () => {
      textarea.style.height = 'auto';
      textarea.style.height = `${Math.min(Math.max(textarea.scrollHeight, 24), 160)}px`;
    };

    const syncDraft = () => {
      store.setDraft(draftKey, { text: textarea.value, media });
      autoSize();
    };

    const renderPreview = () => {
      mediaPreviewEl.innerHTML = '';
      if (!media) {
        mediaPreviewEl.hidden = true;
        return;
      }
      mediaPreviewEl.hidden = false;
      mediaPreviewEl.append(
        el('img', { src: media.url, alt: media.alt || 'Reply attachment', width: 320, height: 190 }),
        el('div', { className: 'th-media-preview-bar' }, [
          el('span', { className: 'th-media-badge' }, media.attribution || (media.kind === 'gif' ? 'GIF' : 'Image')),
          el(
            'button',
            {
              type: 'button',
              className: 'th-ghost-btn-sm',
              onClick: () => {
                media = null;
                renderPreview();
                syncDraft();
              },
            },
            'Remove'
          ),
        ])
      );
    };
    renderPreview();

    const fileInput = el('input', {
      type: 'file',
      accept: 'image/jpeg,image/png,image/webp,image/gif',
      className: 'visually-hidden',
      onChange: async (e) => {
        const f = e.target.files?.[0];
        if (!f) return;
        try {
          const url = await readClipboardOrFileImage(f);
          media = { url, kind: f.type === 'image/gif' ? 'gif' : 'image', alt: f.name };
          errLine.hidden = true;
          setExpanded(true);
          renderPreview();
          syncDraft();
        } catch (err) {
          errLine.textContent = err.message;
          errLine.hidden = false;
        }
      },
    });

    textarea.addEventListener('paste', async (e) => {
      const items = [...(e.clipboardData?.items || [])];
      const imgItem = items.find((item) => item.type.startsWith('image/'));
      if (!imgItem) return;
      e.preventDefault();
      try {
        const url = await readClipboardOrFileImage(imgItem.getAsFile());
        media = { url, kind: 'image', alt: 'Pasted clipboard image' };
        errLine.hidden = true;
        setExpanded(true);
        renderPreview();
        syncDraft();
        store.showToast('Clipboard image attached');
      } catch (err) {
        errLine.textContent = err.message;
        errLine.hidden = false;
      }
    });

    textarea.addEventListener('input', syncDraft);

    const imgBtn = el(
      'button',
      {
        type: 'button',
        className: 'th-tool-icon-btn',
        'aria-label': 'Attach image',
        title: 'Attach image',
        onClick: () => fileInput.click(),
      },
      svgIcon(ICONS.plus, { size: 19 })
    );
    const gifBtn = el(
      'button',
      {
        type: 'button',
        className: 'th-tool-icon-btn',
        'aria-label': 'Insert GIF',
        title: 'Insert GIF',
        dataset: { popoverTrigger: 'true' },
        onClick: () => {
          setExpanded(true);
          openGifPicker(gifBtn, (picked) => {
            media = picked;
            renderPreview();
            syncDraft();
          });
        },
      },
      svgIcon(ICONS.gif, { size: 21 })
    );
    const emojiBtn = el(
      'button',
      {
        type: 'button',
        className: 'th-tool-icon-btn',
        'aria-label': 'Insert emoji',
        title: 'Insert emoji',
        dataset: { popoverTrigger: 'true' },
        onClick: () => {
          setExpanded(true);
          openEmojiPicker(emojiBtn, (em) => {
            const start = textarea.selectionStart ?? textarea.value.length;
            const end = textarea.selectionEnd ?? start;
            textarea.value = `${textarea.value.slice(0, start)}${em}${textarea.value.slice(end)}`;
            const nextPos = start + em.length;
            try { textarea.setSelectionRange(nextPos, nextPos); } catch {}
            if (isFineDesktop()) textarea.focus();
            syncDraft();
          });
        },
      },
      svgIcon(ICONS.smile, { size: 20 })
    );

    const submitBtn = el(
      'button',
      {
        type: 'button',
        className: 'th-composer-send-btn',
        'aria-label': submitLabel,
        title: submitLabel,
      },
      svgIcon(ICONS.upArrow, { size: 17 })
    );

    const triggerSubmit = async () => {
      if (pendingReplies.has(draftKey)) return;
      errLine.hidden = true;
      const clean = textarea.value.trim();
      if (!clean && !media) {
        errLine.textContent = 'Write a reply or attach an image before posting.';
        errLine.hidden = false;
        setExpanded(true);
        textarea.focus();
        return;
      }
      pendingReplies.add(draftKey);
      submitBtn.disabled = true;
      textarea.readOnly = true;
      let result;
      try {
        result = await onSubmit({
          draftKey,
          content: clean,
          mediaPath: media?.url || null,
          mediaKind: media?.kind || null,
          mediaAlt: media?.alt || null,
          mediaAttribution: media?.attribution || null,
        });
      } catch {
        result = { ok: false, error: 'Unable to submit this reply. Try again.' };
      } finally {
        pendingReplies.delete(draftKey);
      }
      const current = document.querySelector(`[data-reply-draft="${CSS.escape(draftKey)}"]`);
      const currentTextarea = current?.querySelector('textarea') ?? textarea;
      const currentSubmit = current?.querySelector('.th-inline-actions button') ?? submitBtn;
      currentTextarea.readOnly = false;
      currentSubmit.disabled = false;
      if (result?.ok) {
          textarea.value = '';
          media = null;
          lastFocusedComposerKey = null;
          store.setDraft(draftKey, null);
          renderPreview();
          autoSize();
          if (!isTargetedMobileDock) setExpanded(false);
      } else {
        const currentError = current?.querySelector('.th-form-error') ?? errLine;
        currentError.textContent = result?.error || 'Unable to submit this reply. Try again.';
        currentError.hidden = false;
        }
    };

    submitBtn.disabled = pendingReplies.has(draftKey);
    submitBtn.addEventListener('click', triggerSubmit);
    textarea.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter' || e.shiftKey || e.altKey || isImeComposing(e)) return;
      if (editReply && !(e.ctrlKey || e.metaKey)) return;
      e.preventDefault();
      if (!e.repeat) void triggerSubmit();
    });

    const startsExpanded = Boolean(isTargetedMobileDock || textarea.value.trim() || media);

    const cancelAction = onCancel
      ? el(
          'button',
          {
            type: 'button',
            className: 'th-composer-cancel-btn',
            onClick: () => {
              lastFocusedComposerKey = null;
              document.body.classList.remove('has-active-reply-dock');
              onCancel();
            },
          },
          'Cancel'
        )
      : null;

    const targetBar = replyingToLabel
      ? el('div', { className: 'th-composer-target-bar' }, [
          el('span', { className: 'th-composer-target-text' }, replyingToLabel),
          cancelAction,
        ])
      : null;

    const composerEl = el(
      'div',
      {
        className: `th-inline-composer ${startsExpanded ? 'is-expanded' : 'is-compact'} ${
          isTargetedMobileDock ? 'is-mobile-docked' : ''
        }`,
        dataset: { replyDraft: draftKey },
        onDragover: (e) => {
          if (e.dataTransfer?.types?.includes('Files')) {
            e.preventDefault();
            e.currentTarget.classList.add('is-dragover');
          }
        },
        onDragleave: (e) => {
          e.currentTarget.classList.remove('is-dragover');
        },
        onDrop: async (e) => {
          e.currentTarget.classList.remove('is-dragover');
          const file = [...(e.dataTransfer?.files || [])].find((f) => f.type.startsWith('image/'));
          if (!file) return;
          e.preventDefault();
          try {
            const url = await readClipboardOrFileImage(file);
            media = { url, kind: file.type === 'image/gif' ? 'gif' : 'image', alt: file.name || 'Dropped image' };
            errLine.hidden = true;
            setExpanded(true);
            renderPreview();
            syncDraft();
            store.showToast('Image dropped into reply');
          } catch (err) {
            errLine.textContent = err.message;
            errLine.hidden = false;
          }
        },
      },
      [
        targetBar,
        el('div', { className: 'th-inline-input-row' }, [textarea]),
        mediaPreviewEl,
        errLine,
        el('div', { className: 'th-inline-composer-bar' }, [
          el('div', { className: 'th-tool-group' }, [
            fileInput,
            imgBtn,
            gifBtn,
            emojiBtn,
            el('span', { className: 'th-composer-spec-hint' }, 'Ctrl+V / Drop · ≤5 MB'),
          ]),
          el('div', { className: 'th-inline-actions' }, [submitBtn]),
        ]),
      ]
    );

    function setExpanded(expanded) {
      composerEl.classList.toggle('is-expanded', expanded);
      composerEl.classList.toggle('is-compact', !expanded);
    }

    textarea.addEventListener('focus', () => {
      setExpanded(true);
    });

    composerEl.addEventListener('focusout', (e) => {
      if (isTargetedMobileDock) return;
      requestAnimationFrame(() => {
        if (
          !composerEl.contains(document.activeElement) &&
          !textarea.value.trim() &&
          !media &&
          !activePopovers.size
        ) {
          setExpanded(false);
        }
      });
    });

    if (isTargetedMobileDock) {
      const updateDockViewport = () => {
        if (window.innerWidth > 767) {
          composerEl.style.bottom = '';
          document.body.classList.remove('has-active-reply-dock');
          return;
        }
        document.body.classList.add('has-active-reply-dock');
        if (window.visualViewport) {
          const kbOffset = Math.max(
            0,
            window.innerHeight - window.visualViewport.height - window.visualViewport.offsetTop
          );
          composerEl.style.bottom = `${kbOffset}px`;
        }
      };

      updateDockViewport();
      window.visualViewport?.addEventListener('resize', updateDockViewport);
      window.visualViewport?.addEventListener('scroll', updateDockViewport);
      window.addEventListener('resize', updateDockViewport);

      const obs = new MutationObserver(() => {
        if (!composerEl.isConnected) {
          document.body.classList.remove('has-active-reply-dock');
          window.visualViewport?.removeEventListener('resize', updateDockViewport);
          window.visualViewport?.removeEventListener('scroll', updateDockViewport);
          window.removeEventListener('resize', updateDockViewport);
          obs.disconnect();
        }
      });
      obs.observe(document.body, { childList: true, subtree: true });

      requestAnimationFrame(() => {
        autoSize();
        if (lastFocusedComposerKey !== draftKey) {
          lastFocusedComposerKey = draftKey;
          textarea.focus();
        }
      });
    } else {
      requestAnimationFrame(autoSize);
    }

    return composerEl;
  }

  // =========================================================
  // 10. Theme Selector & Authenticated Account Dropdown Popovers
  // =========================================================
  function openThemePopover(anchorEl) {
    closeAllPopovers();
    const s = store.getState();
    const pop = el('div', { className: 'th-menu-popover th-theme-popover', role: 'menu', 'aria-label': 'Select theme' });
    const themes = [
      { id: 'oled', label: 'OLED Black', icon: ICONS.moon },
      { id: 'dark', label: 'Restrained Dark', icon: ICONS.sparkles },
      { id: 'light', label: 'Light', icon: ICONS.sun },
      { id: 'system', label: 'System', icon: ICONS.monitor },
    ];
    themes.forEach((t) => {
      const isSelected = s.theme === t.id;
      pop.appendChild(
        el(
          'button',
          {
            type: 'button',
            role: 'menuitemradio',
            'aria-checked': String(isSelected),
            className: `th-menu-item ${isSelected ? 'is-active' : ''}`,
            onClick: async (e) => {
              e.stopPropagation();
              closeAllPopovers();
              const result = await store.setTheme(t.id);
              if (result?.ok !== false) store.showToast(`Theme switched to ${t.label}`);
            },
          },
          [
            svgIcon(t.icon, { size: 15 }),
            el('span', { className: 'th-menu-item-label' }, t.label),
            isSelected ? svgIcon(ICONS.check, { size: 14, className: 'th-menu-check' }) : null,
          ]
        )
      );
    });
    layer.appendChild(pop);
    activePopovers.add(pop);
    showAnchoredPopover(pop, anchorEl, { align: 'right', maxWidth: 220 });
  }

  function openAccountMenu(anchorEl) {
    closeAllPopovers();
    const user = store.getCurrentUser();
    if (!user) return;
    const s = store.getState();
    const menu = el('div', { className: 'th-menu-popover th-account-popover', role: 'menu', 'aria-label': 'Account menu' });

    const addItem = (label, iconPaths, onClick, { danger = false } = {}) => {
      menu.appendChild(
        el(
          'button',
          {
            type: 'button',
            role: 'menuitem',
            className: `th-menu-item ${danger ? 'is-danger' : ''}`,
            onClick: (e) => {
              e.stopPropagation();
              closeAllPopovers();
              onClick?.();
            },
          },
          [svgIcon(iconPaths, { size: 15 }), el('span', {}, label)]
        )
      );
    };

    addItem('My Profile', ICONS.user, () => store.openProfile(user.id));
    addItem('Edit Profile', ICONS.edit, () => store.openProfile(user.id, { openStudio: true }));
    addItem('My Posts', ICONS.reply, () => store.setView('my-posts'));
    addItem('Saved', ICONS.bookmark, () => store.setView('saved'));
    if (s.role === 'admin') {
      addItem('Moderation Queue', ICONS.shield, () => store.setView('moderation'));
    }
    menu.appendChild(el('div', { className: 'th-menu-divider', role: 'separator' }));
    addItem('Log Out', ICONS.logout, () => store.logout(), { danger: true });

    layer.appendChild(menu);
    activePopovers.add(menu);
    showAnchoredPopover(menu, anchorEl, { align: 'right', maxWidth: 230 });
  }

  let sharedToastEl = null;
  function syncToast(snap) {
    if (!sharedToastEl) {
      sharedToastEl = el('div', { className: 'th-shared-toast', 'aria-live': 'polite', hidden: true });
      layer.appendChild(sharedToastEl);
    }
    if (snap?.toastMessage) {
      sharedToastEl.textContent = snap.toastMessage;
      sharedToastEl.hidden = false;
    } else {
      sharedToastEl.hidden = true;
    }
  }

  return {
    showGuestTooltip,
    showMoreMenu,
    openGifPicker,
    openEmojiPicker,
    openCommandPalette,
    openAuthModal,
    openNewThreadModal,
    openConfirmDialog,
    openLightbox,
    buildInlineComposer,
    closeAllPopovers,
    closeHovercard,
    openThemePopover,
    openAccountMenu,
    openNotificationsPanel,
    syncToast,
  };
}
