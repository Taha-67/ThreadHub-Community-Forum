// Shared ThreadHub DOM Helpers, Typography Formatters, Brand Wordmark/Emblem,
// Clickable Card Controller, and Member Link Builders.

export async function copyText(text) {
  if (navigator.clipboard?.writeText) {
    try {
      await navigator.clipboard.writeText(text);
      return true;
    } catch {}
  }
  const active = document.activeElement;
  const field = document.createElement('textarea');
  field.value = text;
  field.setAttribute('readonly', '');
  field.style.cssText = 'position:fixed;left:-9999px;top:0';
  (active?.closest('dialog[open]') ?? document.body).append(field);
  try {
    field.select();
    return document.execCommand('copy');
  } catch {
    return false;
  } finally {
    field.remove();
    active?.focus({ preventScroll: true });
  }
}

export function el(tag, attrs = {}, children = []) {
  const node = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs || {})) {
    if (v === undefined || v === null || v === false) continue;
    if (k === 'className') {
      node.className = v;
    } else if (k === 'style' && typeof v === 'object') {
      Object.assign(node.style, v);
    } else if (k.startsWith('on') && typeof v === 'function') {
      node.addEventListener(k.slice(2).toLowerCase(), v);
    } else if (k === 'dataset' && typeof v === 'object') {
      for (const [dk, dv] of Object.entries(v)) {
        if (dv !== undefined && dv !== null) node.dataset[dk] = String(dv);
      }
    } else if (v === true) {
      node.setAttribute(k, '');
    } else {
      node.setAttribute(k, String(v));
    }
  }
  const arr = Array.isArray(children) ? children : [children];
  for (const c of arr) {
    if (c === null || c === undefined || c === false) continue;
    if (typeof c === 'string' || typeof c === 'number') {
      node.appendChild(document.createTextNode(String(c)));
    } else if (c instanceof Node) {
      node.appendChild(c);
    }
  }
  return node;
}

export function svgIcon(paths, opts = {}) {
  const { size = 18, viewBox = '0 0 24 24', className = '', strokeWidth = 1.8 } = opts;
  const ns = 'http://www.w3.org/2000/svg';
  const svg = document.createElementNS(ns, 'svg');
  svg.setAttribute('width', String(size));
  svg.setAttribute('height', String(size));
  svg.setAttribute('viewBox', viewBox);
  svg.setAttribute('fill', 'none');
  svg.setAttribute('stroke', 'currentColor');
  svg.setAttribute('stroke-width', String(strokeWidth));
  svg.setAttribute('stroke-linecap', 'round');
  svg.setAttribute('stroke-linejoin', 'round');
  svg.setAttribute('aria-hidden', 'true');
  if (className) svg.setAttribute('class', className);
  const pathList = Array.isArray(paths) ? paths : [paths];
  for (const d of pathList) {
    if (typeof d === 'string') {
      const p = document.createElementNS(ns, 'path');
      p.setAttribute('d', d);
      svg.appendChild(p);
    } else if (d && typeof d === 'object') {
      const shape = document.createElementNS(ns, d.tag || 'path');
      for (const [ak, av] of Object.entries(d)) {
        if (ak !== 'tag') shape.setAttribute(ak, String(av));
      }
      svg.appendChild(shape);
    }
  }
  return svg;
}

export function pluralize(count, singular, plural = `${singular}s`) {
  const n = Number(count) || 0;
  return `${n} ${n === 1 ? singular : plural}`;
}

// Selected Continuous Thread logo (Option 08) preserving exact vector geometry
// with theme-compatible contrasting colors and crisp stroke scaling at small sizes.
export function createAnimatedEmblem({ size = 28, className = '' } = {}) {
  const ns = 'http://www.w3.org/2000/svg';
  const svg = document.createElementNS(ns, 'svg');
  const w = Number(size) || 28;
  const h = Math.round((w * 84) / 108);
  svg.setAttribute('width', String(w));
  svg.setAttribute('height', String(h));
  svg.setAttribute('viewBox', '36 13 108 84');
  svg.setAttribute('fill', 'none');
  svg.setAttribute('stroke-width', w <= 30 ? '8.8' : '8');
  svg.setAttribute('stroke-linecap', 'round');
  svg.setAttribute('stroke-linejoin', 'round');
  svg.setAttribute('aria-hidden', 'true');
  svg.setAttribute('class', `th-emblem ${className}`.trim());

  svg.innerHTML = `
    <path class="th-emblem-thread-main" d="M48 25H105Q124 25 124 44V50H79Q61 50 61 68V85" stroke="var(--th-logo-primary, #e8dee2)"/>
    <path class="th-emblem-thread-branch" d="M86 50V66Q86 84 104 84H132 M86 66H111" stroke="var(--th-logo-accent, #b63a5d)"/>
  `;
  return svg;
}

export function createAnimatedWordmark({ label = 'ThreadHub', variant = 'serif', className = '' } = {}) {
  return el('span', { className: `th-wordmark th-wordmark--${variant} ${className}`.trim() }, label);
}

// Inline markdown formatter supporting @member profile links, *italics*, `code`, and URL-safe text
function renderInlineRuns(parent, text, opts = {}) {
  const {
    onMentionClick = null,
    getUserByHandle = null,
    getProfileHref = null,
    excerptOnly = false,
  } = opts;

  const tokenRegex = /(?<![\w@.-])@[A-Za-z0-9_-]{3,50}(?![\w-])|`[^`\n]{1,120}`|\*[^*\n]{1,120}\*/g;
  let lastIndex = 0;
  let match;

  while ((match = tokenRegex.exec(text)) !== null) {
    if (match.index > lastIndex) {
      parent.appendChild(document.createTextNode(text.slice(lastIndex, match.index)));
    }
    const token = match[0];
    if (token.startsWith('@')) {
      const handle = token.slice(1);
      const user = typeof getUserByHandle === 'function' ? getUserByHandle(handle) : null;
      if (user && !excerptOnly) {
        const href = typeof getProfileHref === 'function' ? getProfileHref(user.id) : `?view=profile&user=${encodeURIComponent(handle)}`;
        const a = el(
          'a',
          {
            href,
            className: 'mention-token',
            dataset: { hoverUser: user.id, navStop: 'true', memberHandle: handle },
            onClick: (e) => {
              if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
              if (onMentionClick) {
                e.preventDefault();
                e.stopPropagation();
                document.dispatchEvent(new CustomEvent('th-navigate'));
                onMentionClick(handle, user);
              }
            },
          },
          token
        );
        parent.appendChild(a);
      } else {
        parent.appendChild(el('span', { className: 'mention-token mention-token--static' }, token));
      }
    } else if (token.startsWith('`')) {
      const codeStr = token.slice(1, -1);
      parent.appendChild(el('code', { className: 'inline-code' }, codeStr));
    } else if (token.startsWith('*')) {
      parent.appendChild(el('em', {}, token.slice(1, -1)));
    }
    lastIndex = match.index + token.length;
  }

  if (lastIndex < text.length) {
    parent.appendChild(document.createTextNode(text.slice(lastIndex)));
  }
}

export function renderFormattedText(container, text, opts = {}) {
  container.innerHTML = '';
  const raw = String(text || '');
  const { excerptOnly = false } = opts;

  if (excerptOnly) {
    // Strip fenced ``` code blocks cleanly into a brief readable indicator so feed excerpts never leak raw backticks
    const normalized = raw
      .replace(/```[a-z0-9_-]*\n[\s\S]*?```/gi, ' [code snippet] ')
      .replace(/`([^`\n]+)`/g, '$1')
      .replace(/\*([^*\n]+)\*/g, '$1')
      .replace(/\s+/g, ' ')
      .trim();
    container.appendChild(document.createTextNode(normalized));
    return container;
  }

  // Split by fenced code blocks ```lang ... ```
  const fenceRegex = /```([a-z0-9_-]*)\n([\s\S]*?)```/gi;
  let lastIdx = 0;
  let m;

  const appendProseSegment = (segment) => {
    const paragraphs = segment.split(/\n{2,}/);
    paragraphs.forEach((para) => {
      const clean = para.trim();
      if (!clean) return;
      const p = el('p');
      const lines = clean.split('\n');
      lines.forEach((ln, li) => {
        if (li > 0) p.appendChild(document.createElement('br'));
        renderInlineRuns(p, ln, opts);
      });
      container.appendChild(p);
    });
  };

  while ((m = fenceRegex.exec(raw)) !== null) {
    if (m.index > lastIdx) {
      appendProseSegment(raw.slice(lastIdx, m.index));
    }
    const lang = (m[1] || 'code').toUpperCase();
    const codeBody = m[2].replace(/\n$/, '');
    const preWrap = el('div', { className: 'th-code-block' }, [
      el('div', { className: 'th-code-head' }, [
        el('span', { className: 'th-code-lang' }, lang),
      ]),
      el('pre', { className: 'th-code-pre' }, el('code', {}, codeBody)),
    ]);
    container.appendChild(preWrap);
    lastIdx = m.index + m[0].length;
  }

  if (lastIdx < raw.length) {
    appendProseSegment(raw.slice(lastIdx));
  }

  return container;
}

export function createMemberAvatar(user, { className, size }) {
  const makeFallback = () => {
    const name = (user?.displayName || user?.handle || '?').trim();
    const initials = name.split(/\s+/u).slice(0, 2).map((part) => Array.from(part)[0]).join('');
    return el('span', {
      className: `${className} th-avatar-fallback`,
      'aria-hidden': 'true',
      style: { width: `${size}px`, height: `${size}px`, fontSize: `${Math.round(size * 0.38)}px` },
    }, initials || '?');
  };

  if (!user?.avatar) return makeFallback();

  const image = el('img', { className, alt: '', width: size, height: size });
  image.addEventListener('error', () => image.replaceWith(makeFallback()), { once: true });
  image.src = user.avatar;
  return image;
}

export function readableHandleColor(hex) {
  return `color-mix(in srgb, ${hex} var(--th-handle-weight, 100%), #191214)`;
}

// Accessible, hovercard-enabled clickable member link
export function createMemberLink(store, user, opts = {}) {
  if (!user) return el('span', { className: 'th-muted-author' }, 'Removed member');
  const {
    className = '',
    showAvatar = false,
    showDisplayName = true,
    showHandle = false,
    avatarSize = 26,
    labelPrefix = '',
  } = opts;

  const href = store.getProfileHref(user.id);
  const colorHex = store.getUserColorHex(user);
  const link = el('a', {
    href,
    className: `th-member-link ${className}`.trim(),
    dataset: { hoverUser: user.id, navStop: 'true' },
    'aria-label': `View profile of ${user.displayName} (@${user.handle})`,
    onClick: (e) => {
      if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
      e.preventDefault();
      e.stopPropagation();
      document.dispatchEvent(new CustomEvent('th-navigate'));
      store.openProfile(user.id);
    },
  });

  if (labelPrefix) {
    link.appendChild(el('span', { className: 'th-member-prefix' }, labelPrefix));
  }
  if (showAvatar) {
    link.appendChild(createMemberAvatar(user, { className: 'th-member-avatar', size: avatarSize }));
  }
  if (showDisplayName) {
    link.appendChild(el('span', { className: 'th-member-name' }, user.displayName));
  }
  if (showHandle) {
    link.appendChild(
      el(
        'span',
        {
          className: 'th-member-handle',
          style: { color: readableHandleColor(colorHex) },
        },
        `@${user.handle}`
      )
    );
  }
  return link;
}

// Whole-card navigation controller preserving text selection and independent child controls
export function attachCardNavigation(cardEl, { href, onOpen }) {
  if (!cardEl || !onOpen) return;
  let downX = 0;
  let downY = 0;

  cardEl.classList.add('th-navigable-card');

  const isInteractiveTarget = (target) => {
    if (!target || !(target instanceof Element)) return false;
    return Boolean(
      target.closest('a, button, input, textarea, select, label, summary, [role="button"], [data-nav-stop="true"]')
    );
  };

  cardEl.addEventListener('pointerdown', (e) => {
    downX = e.clientX;
    downY = e.clientY;
  });

  cardEl.addEventListener('click', (e) => {
    if (isInteractiveTarget(e.target)) return;
    const dist = Math.hypot(e.clientX - downX, e.clientY - downY);
    if (dist > 5) return; // Dragging / text selection gesture
    const sel = window.getSelection()?.toString()?.trim();
    if (sel && sel.length > 0) return; // Preserve deliberate text selection!

    if ((e.metaKey || e.ctrlKey || e.shiftKey) && href) {
      window.open(href, '_blank', 'noopener');
      return;
    }
    e.preventDefault();
    onOpen();
  });

  cardEl.addEventListener('auxclick', (e) => {
    if (e.button === 1 && !isInteractiveTarget(e.target) && href) {
      e.preventDefault();
      window.open(href, '_blank', 'noopener');
    }
  });
}

// Anchored floating popover positioning (with optional mobile bottom-sheet mode)
export function showAnchoredPopover(popoverEl, triggerEl, opts = {}) {
  const { align = 'right', offset = 6, maxWidth = 340, mobileSheet = false } = opts;
  if (!popoverEl || !triggerEl) return;

  popoverEl.hidden = false;
  popoverEl.dataset.open = 'true';
  popoverEl.style.position = 'fixed';
  popoverEl.style.zIndex = '1600';

  if (mobileSheet && window.innerWidth <= 767) {
    popoverEl.classList.add('is-mobile-sheet');
    popoverEl.style.maxWidth = '100%';
    popoverEl.style.left = '0px';
    popoverEl.style.right = '0px';
    popoverEl.style.top = 'auto';
    const docked = triggerEl.closest('.th-inline-composer.is-mobile-docked');
    if (docked) {
      const dr = docked.getBoundingClientRect();
      const sheetBottom = Math.max(0, window.innerHeight - dr.top);
      popoverEl.style.bottom = `${Math.round(sheetBottom)}px`;
      popoverEl.style.maxHeight = `${Math.max(210, Math.round(dr.top - 14))}px`;
    } else {
      const kb = window.visualViewport
        ? Math.max(0, window.innerHeight - window.visualViewport.height - window.visualViewport.offsetTop)
        : 0;
      popoverEl.style.bottom = `${Math.round(kb)}px`;
      popoverEl.style.maxHeight = '';
    }
    return;
  }

  popoverEl.classList.remove('is-mobile-sheet');
  popoverEl.style.right = '';
  popoverEl.style.bottom = '';
  popoverEl.style.maxWidth = `${maxWidth}px`;

  const rect = triggerEl.getBoundingClientRect();
  const popRect = popoverEl.getBoundingClientRect();
  const vw = window.innerWidth;
  const vh = window.innerHeight;

  let left = align === 'left' ? rect.left : rect.right - popRect.width;
  if (left + popRect.width > vw - 12) left = vw - popRect.width - 12;
  if (left < 12) left = 12;

  let top = rect.bottom + offset;
  if (top + popRect.height > vh - 12) {
    const aboveTop = rect.top - popRect.height - offset;
    if (aboveTop >= 12) top = aboveTop;
    else top = Math.max(12, vh - popRect.height - 12);
  }

  popoverEl.style.left = `${Math.round(left)}px`;
  popoverEl.style.top = `${Math.round(top)}px`;
}

export function hideAnchoredPopover(popoverEl) {
  if (!popoverEl) return;
  delete popoverEl.dataset.open;
  popoverEl.classList.remove('is-mobile-sheet');
  popoverEl.style.left = '';
  popoverEl.style.right = '';
  popoverEl.style.top = '';
  popoverEl.style.bottom = '';
  popoverEl.style.maxHeight = '';
  popoverEl.hidden = true;
}

export function enhanceModalLightDismiss(dialog, onClose) {
  if (!dialog) return;
  dialog.addEventListener('click', (e) => {
    if (e.target === dialog) {
      if (onClose) onClose();
      else dialog.close();
    }
  });
  dialog.addEventListener('cancel', (e) => {
    const innerPop = dialog.querySelector('.th-picker-popover[data-open="true"], .th-menu-popover[data-open="true"], .th-guest-popover[data-open="true"]');
    if (innerPop) {
      e.preventDefault();
      dialog.dispatchEvent(new CustomEvent('th-close-inner-popovers', { bubbles: true }));
      return;
    }
    if (onClose) {
      e.preventDefault();
      onClose();
    }
  });
}

export function isImeComposing(event) {
  return Boolean(event?.isComposing || event?.keyCode === 229);
}

export function readClipboardOrFileImage(file) {
  return new Promise((resolve, reject) => {
    if (!file) {
      reject(new Error('No file provided'));
      return;
    }
    if (!['image/jpeg', 'image/png', 'image/webp', 'image/gif'].includes(file.type)) {
      reject(new Error('Choose a JPEG, PNG, WebP, or GIF image.'));
      return;
    }
    const maxBytes = 5 * 1024 * 1024;
    if (file.size > maxBytes) {
      reject(new Error('Image exceeds the 5 MB upload limit.'));
      return;
    }
    const reader = new FileReader();
    reader.onload = () => resolve(String(reader.result || ''));
    reader.onerror = () => reject(new Error('Could not read the selected image file.'));
    reader.readAsDataURL(file);
  });
}

export function newPasswordError(value, minimum) {
  if (!value) return 'Enter a new password.';
  if (value.includes('\0')) return 'Password contains invalid characters.';
  const length = Array.from(value).length;
  if (length < minimum) return `Password must be at least ${minimum} characters long.`;
  if (length > 128) return 'Password must not exceed 128 characters.';
  return '';
}
