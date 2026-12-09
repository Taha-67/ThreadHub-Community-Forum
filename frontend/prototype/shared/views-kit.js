// Shared Concept-Agnostic Flagship Views for ThreadHub
// 1. Complete Member Profile View (XP 50/thread + 20/reply, badges, live color/avatar customization studio, sorted activity)
// 2. Community Handbook View (Rules, Code of Conduct, Categories, Voting/XP Integrity, Media Rules, Accessible FAQ Accordion)

import { USERNAME_COLOR_PRESETS, formatRelativeTime, formatJoinedDate } from './presentation.js';
import {
  el,
  svgIcon,
  pluralize,
  createMemberAvatar,
  readableHandleColor,
  createMemberLink,
  renderFormattedText,
  attachCardNavigation,
  readClipboardOrFileImage,
  newPasswordError,
} from './ui-helpers.js';

const V_ICONS = {
  award: ['M12 15a6 6 0 1 0 0-12 6 6 0 0 0 0 12Z', 'M8.21 13.89 7 23l5-3 5 3-1.21-9.12'],
  branch: ['M6 3v12', { tag: 'circle', cx: '18', cy: '6', r: '3' }, { tag: 'circle', cx: '6', cy: '18', r: '3' }, 'M18 9a9 9 0 0 1-9 9'],
  spark: 'M12 3l1.9 5.3L19 10.2l-5.1 1.9L12 17.4l-1.9-5.3L5 10.2l5.1-1.9Z',
  compass: [{ tag: 'circle', cx: '12', cy: '12', r: '10' }, 'm16.24 7.76-2.12 6.36-6.36 2.12 2.12-6.36Z'],
  flame: 'M12 2c.5 3.6-2 5.4-2 8.2A3 3 0 0 0 16 10c0 1.4-.7 2.5-1.4 3.4 1.5-.7 2.4-2.2 2.4-4 2.5 2 3 5.2 2 8a7 7 0 1 1-14 0c0-3.2 2.1-5.8 4-7.6 1-1 2.2-2.2 3-4.8Z',
  edit: ['M12 20h9', 'M16.5 3.5a2.12 2.12 0 1 1 3 3L7 19l-4 1 1-4Z'],
  upload: ['M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4', 'M17 8l-5-5-5 5', 'M12 3v12'],
  chevron: 'm6 9 6 6 6-6',
  book: ['M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20'],
  shield: 'M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z',
  check: 'M20 6 9 17l-5-5',
  back: ['M19 12H5', 'm12 19-7-7 7-7'],
};

function getBadgeIconPath(badgeId) {
  switch (badgeId) {
    case 'catalyst':
      return V_ICONS.flame;
    case 'scribe':
      return V_ICONS.branch;
    case 'signal':
      return V_ICONS.spark;
    case 'founder':
      return V_ICONS.shield;
    case 'solver':
      return V_ICONS.check;
    case 'explorer':
      return V_ICONS.compass;
    default:
      return V_ICONS.award;
  }
}

const FAQ_ITEMS = [
  {
    q: 'How is ThreadHub Reputation XP calculated?',
    a: 'Members earn 50 XP for each eligible discussion thread created and 20 XP for each eligible reply contributed. Deleted items or empty placeholders do not contribute XP. In the full production backend, automated server-side rate limits, duplicate-content filters, and vote-ring checks validate eligibility before committing ledger awards.',
  },
  {
    q: 'Can I customize my display name and username tint without breaking mentions?',
    a: 'Yes. Your unique @username handle stays stable so @mentions and profile links remain permanent, while your Display Name, Bio, Avatar, and accessible Username Color Preset can be changed live from your Profile Studio at any time. All color presets are tested for strong readability on obsidian and OLED-black surfaces.',
  },
  {
    q: 'Why can collapsed or deleted parent replies still show nested children?',
    a: 'Removing a mid-thread comment leaves a neutral "[deleted comment]" structural placeholder whenever child replies depend on it, preserving conversation context instead of vanishing an entire branch of answers from the community.',
  },
  {
    q: 'How do spoiler etiquette and category boundaries work?',
    a: 'Discussions belong in the primary space matching their core subject—for example Anime vs Comics vs Web Novels, or Gaming hardware vs Tech & Setup workstations. Avoid dropping unwarned late-chapter plot reveals inside thread titles or opening sentences so feed readers are never blindsided.',
  },
  {
    q: 'What features in this prototype are simulated locally?',
    a: 'This concept suite runs entirely in-browser without writing to a server database: account sign-up, 12-character password recovery resets, reputation ledger updates, external GIF lookups (including offline fallback state), and demo dataset counters reset if you reload or clear session state. Moderation actions are intentionally not promised beyond owner edit/delete controls.',
  },
];

export function buildMemberProfileView(store, { showBackButton = true, showEyebrowBadge = true } = {}) {
  const s = store.getState();
  const currentUser = store.getCurrentUser();
  const targetUser =
    store.getUserById(s.viewedProfileUserId) ||
    currentUser ||
    store.getUsers()[0];

  const isOwnProfile = Boolean(currentUser && targetUser && currentUser.id === targetUser.id);
  const stats = store.getUserStats(targetUser.id);
  const colorHex = store.getUserColorHex(targetUser);

  const root = el('section', { className: 'th-profile-view', 'aria-label': `Member profile for ${targetUser.displayName}` });

  // Top breadcrumb / back bar (suppressed when outer shell header already owns navigation)
  if (showBackButton || showEyebrowBadge) {
    const topBar = el('div', { className: 'th-view-crumb' }, [
      showBackButton
        ? el(
            'button',
            {
              type: 'button',
              className: 'th-ghost-btn',
              onClick: () => store.returnToFeed(),
            },
            [svgIcon(V_ICONS.back, { size: 15 }), el('span', {}, 'Back to discussions')]
          )
        : null,
      showEyebrowBadge ? el('span', { className: 'th-demo-pill-note' }, 'Member Profile') : null,
    ]);
    root.appendChild(topBar);
  }

  // Hero identity panel
  let studioOpen = Boolean(s.profileStudioAutoOpen && isOwnProfile);
  const studioContainer = el('div', { className: 'th-profile-studio-wrap', hidden: !studioOpen });

  const editToggleBtn = isOwnProfile
    ? el(
        'button',
        {
          type: 'button',
          className: 'th-accent-btn',
          'aria-expanded': String(studioOpen),
          onClick: () => {
            studioOpen = !studioOpen;
            studioContainer.hidden = !studioOpen;
            editToggleBtn.setAttribute('aria-expanded', String(studioOpen));
            editToggleBtn.textContent = studioOpen ? 'Close Customization Studio' : 'Customize Profile';
          },
        },
        studioOpen ? 'Close Customization Studio' : 'Customize Profile'
      )
    : el(
        'button',
        {
          type: 'button',
          className: 'th-ghost-btn',
          onClick: () => {
            store.setSearchQuery(`@${targetUser.handle}`);
            store.setView('feed', { categoryFilter: 'all' });
          },
        },
        `Filter feed by @${targetUser.handle}`
      );

  const hero = el('header', { className: 'th-profile-hero' }, [
    el('div', { className: 'th-profile-hero-bg', 'aria-hidden': 'true' }),
    el('div', { className: 'th-profile-identity' }, [
      el('div', { className: 'th-profile-avatar-ring', style: { borderColor: colorHex } }, [
        createMemberAvatar(targetUser, { className: 'th-profile-avatar', size: 82 }),
      ]),
      el('div', { className: 'th-profile-meta' }, [
        el('div', { className: 'th-profile-name-row' }, [
          el('h1', { className: 'th-profile-display-name' }, targetUser.displayName),
          el('span', { className: 'th-tier-chip' }, stats.tierLabel),
        ]),
        el('div', { className: 'th-profile-handle-row' }, [
          el('span', { className: 'th-profile-handle', style: { color: readableHandleColor(colorHex) } }, `@${targetUser.handle}`),
          el('span', { className: 'th-profile-dot', 'aria-hidden': 'true' }, '·'),
          el('span', { className: 'th-profile-joined' }, `Joined ${formatJoinedDate(targetUser.joinedAt)}`),
          targetUser.specialty
            ? el('span', { className: 'th-profile-specialty' }, targetUser.specialty)
            : null,
        ]),
        el('p', { className: 'th-profile-bio' }, targetUser.bio || 'No community bio added yet.'),
      ]),
      el('div', { className: 'th-profile-actions' }, [editToggleBtn]),
    ]),
  ]);
  root.appendChild(hero);

  // Owner Profile Customization Studio (Live Preview + Paste/Upload Avatar + Color Presets)
  if (isOwnProfile) {
    const colors = store.getUsernameColors?.() ?? USERNAME_COLOR_PRESETS;
    let draftDisplayName = targetUser.displayName;
    let draftSpecialty = targetUser.specialty || '';
    let draftBio = targetUser.bio || '';
    let draftColorId = targetUser.nameColorId || 'default';
    let draftAvatar = targetUser.avatar;
    let studioError = '';

    const previewCard = el('div', { className: 'th-live-preview-card' });
    const statusLine = el('div', { className: 'th-form-error', role: 'status', hidden: true });

    const renderLivePreview = () => {
      removeAvatarBtn.hidden = !draftAvatar;
      const chosenHex =
        (colors.find((p) => p.id === draftColorId) || colors[0]).hex;
      previewCard.innerHTML = '';
      previewCard.append(
        el('div', { className: 'th-preview-label' }, 'LIVE FEED PREVIEW'),
        el('div', { className: 'th-preview-sample' }, [
          createMemberAvatar({ avatar: draftAvatar, displayName: draftDisplayName || targetUser.displayName }, {
            className: 'th-preview-av', size: 38,
          }),
          el('div', { className: 'th-preview-text' }, [
            el('div', { className: 'th-preview-author-line' }, [
              el('strong', { className: 'th-preview-dn' }, draftDisplayName || targetUser.displayName),
              el('span', { className: 'th-preview-handle', style: { color: readableHandleColor(chosenHex) } }, `@${targetUser.handle}`),
              el('span', { className: 'th-preview-xp' }, `${stats.xp} XP`),
            ]),
            el('div', { className: 'th-preview-bio-snippet' }, draftBio || 'Writing thoughtful threads on ThreadHub.'),
          ]),
        ])
      );
    };

    const fileInput = el('input', {
      type: 'file',
      accept: 'image/jpeg,image/png,image/webp,image/gif',
      className: 'visually-hidden',
      onChange: async (e) => {
        const f = e.target.files?.[0];
        e.target.value = '';
        if (!f) return;
        try {
          draftAvatar = await readClipboardOrFileImage(f);
          studioError = '';
          statusLine.hidden = true;
          renderLivePreview();
        } catch (err) {
          studioError = err.message;
          statusLine.textContent = studioError;
          statusLine.hidden = false;
        }
      },
    });

    const uploadBtn = el(
      'button',
      {
        type: 'button',
        className: 'th-ghost-btn',
        onClick: () => fileInput.click(),
      },
      [svgIcon(V_ICONS.upload, { size: 15 }), el('span', {}, 'Upload photo')]
    );

    const removeAvatarBtn = el('button', {
      type: 'button', className: 'th-ghost-btn',
      onClick: () => {
        draftAvatar = null;
        studioError = '';
        statusLine.hidden = true;
        renderLivePreview();
      },
    }, 'Remove photo');

    const pasteZone = el(
      'div',
      {
        className: 'th-paste-zone',
        tabindex: '0',
        role: 'region',
        'aria-label': 'Focus here and press Ctrl+V to paste a profile image from clipboard',
        onPaste: async (e) => {
          const items = [...(e.clipboardData?.items || [])];
          const imgItem = items.find((i) => i.type.startsWith('image/'));
          if (!imgItem) return;
          e.preventDefault();
          const blob = imgItem.getAsFile();
          try {
            draftAvatar = await readClipboardOrFileImage(blob);
            studioError = '';
            statusLine.hidden = true;
            renderLivePreview();
            store.showToast('Avatar pasted from clipboard');
          } catch (err) {
            statusLine.textContent = err.message;
            statusLine.hidden = false;
          }
        },
      },
      'Click here & press Ctrl+V to paste avatar image from clipboard (JPEG/PNG/WebP, max 5 MB)'
    );

    const dnInput = el('input', {
      type: 'text',
      className: 'th-input',
      value: draftDisplayName,
      maxLength: 40,
      'aria-label': 'Display Name',
      onInput: (e) => {
        draftDisplayName = e.target.value;
        renderLivePreview();
      },
    });

    const specInput = el('input', {
      type: 'text',
      className: 'th-input',
      value: draftSpecialty,
      maxLength: 42,
      placeholder: 'e.g. Hardware & Acoustics',
      'aria-label': 'Focus / Specialty',
      onInput: (e) => {
        draftSpecialty = e.target.value;
      },
    });

    const bioInput = el('textarea', {
      className: 'th-textarea',
      rows: 3,
      maxLength: 220,
      'aria-label': 'Community Bio',
      onInput: (e) => {
        draftBio = e.target.value;
        renderLivePreview();
      },
    });
    bioInput.value = draftBio;

    const swatchRow = el('div', { className: 'th-color-swatches', role: 'radiogroup', 'aria-label': 'Accessible username color presets' });
    const renderSwatches = () => {
      swatchRow.innerHTML = '';
      colors.forEach((preset) => {
        const active = draftColorId === preset.id;
        swatchRow.appendChild(
          el(
            'button',
            {
              type: 'button',
              role: 'radio',
              'aria-checked': String(active),
              className: `th-color-swatch ${active ? 'is-selected' : ''}`,
              title: `${preset.name} — ${preset.note}`,
              onClick: () => {
                draftColorId = preset.id;
                renderSwatches();
                renderLivePreview();
              },
            },
            [
              el('span', { className: 'th-swatch-dot', style: { backgroundColor: preset.hex } }),
              el('span', { className: 'th-swatch-name' }, preset.name),
            ]
          )
        );
      });
    };
    renderSwatches();
    renderLivePreview();

    const studioPanel = el('div', { className: 'th-profile-studio' }, [
      el('div', { className: 'th-studio-grid' }, [
        el('div', { className: 'th-studio-fields' }, [
          el('div', { className: 'th-studio-title' }, 'Profile Customization Studio'),
          el('p', { className: 'th-studio-sub' }, `Edit your public profile for @${targetUser.handle}.`),
          el('div', { className: 'th-field-row' }, [
            el('label', { className: 'th-field-label' }, ['Display Name', dnInput]),
            !store.isProduction ? el('label', { className: 'th-field-label' }, ['Specialty Focus', specInput]) : null,
          ]),
          el('label', { className: 'th-field-label' }, ['Community Bio', bioInput]),
          el('div', { className: 'th-field-label' }, [el('span', {}, 'Accessible Username Tint'), swatchRow]),
          el('div', { className: 'th-avatar-upload-row' }, [fileInput, uploadBtn, removeAvatarBtn, pasteZone]),
          statusLine,
          el('div', { className: 'th-studio-actions' }, [
            el(
              'button',
              {
                type: 'button',
                className: 'th-accent-btn',
                onClick: async (event) => {
                  if (!draftDisplayName.trim()) {
                    statusLine.textContent = 'Display name cannot be blank.';
                    statusLine.hidden = false;
                    return;
                  }
                  const button = event.currentTarget;
                  button.disabled = true;
                  const result = await store.updateProfile({
                    displayName: draftDisplayName,
                    bio: draftBio,
                    specialty: draftSpecialty,
                    nameColorId: draftColorId,
                    avatar: draftAvatar === targetUser.avatar ? undefined : draftAvatar,
                  });
                  button.disabled = false;
                  if (result?.error) {
                    statusLine.textContent = result.error;
                    statusLine.hidden = false;
                  }
                },
              },
              'Save Appearance'
            ),
            el(
              'button',
              {
                type: 'button',
                className: 'th-ghost-btn',
                onClick: () => {
                  studioOpen = false;
                  studioContainer.hidden = true;
                  editToggleBtn.setAttribute('aria-expanded', 'false');
                  editToggleBtn.textContent = 'Customize Profile';
                },
              },
              'Cancel'
            ),
          ]),
        ]),
        el('div', { className: 'th-studio-preview-col' }, [previewCard]),
      ]),
    ]);

    studioPanel.addEventListener('paste', async (e) => {
      if (e.target === bioInput || e.target === dnInput || e.target === specInput) return;
      const items = [...(e.clipboardData?.items || [])];
      const imgItem = items.find((i) => i.type.startsWith('image/'));
      if (!imgItem) return;
      e.preventDefault();
      try {
        draftAvatar = await readClipboardOrFileImage(imgItem.getAsFile());
        renderLivePreview();
        store.showToast('Avatar pasted from clipboard');
      } catch (err) {
        statusLine.textContent = err.message;
        statusLine.hidden = false;
      }
    });

    studioContainer.appendChild(studioPanel);
    if (store.changeUsername) {
      const username = el('input', { className: 'th-input', type: 'text', value: targetUser.handle, autocomplete: 'username', required: true });
      const password = el('input', { className: 'th-input', type: 'password', autocomplete: 'current-password', required: true });
      const status = el('p', { className: 'th-form-error', role: 'status', hidden: true });
      const save = el('button', { className: 'th-accent-btn', type: 'submit' }, 'Change username');
      studioContainer.append(el('form', {
        className: 'th-profile-studio',
        onSubmit: async (event) => {
          event.preventDefault();
          if (save.disabled) return;
          status.hidden = true;
          save.disabled = true;
          const result = await store.changeUsername(username.value, password.value);
          save.disabled = false;
          if (!result.ok) {
            status.textContent = result.error;
            status.hidden = false;
          }
        },
      }, [
        el('div', { className: 'th-studio-title' }, 'Change username'),
        el('label', { className: 'th-field-label' }, ['Username', username]),
        el('label', { className: 'th-field-label' }, ['Current password', password]),
        status, save,
      ]));
    }
    if (store.changePassword) {
      const minimum = store.passwordMinLength;
      const current = el('input', { className: 'th-input', type: 'password', autocomplete: 'current-password', required: true });
      const password = el('input', { className: 'th-input', type: 'password', autocomplete: 'new-password', required: true });
      const confirmation = el('input', { className: 'th-input', type: 'password', autocomplete: 'new-password', required: true });
      const status = el('p', { className: 'th-form-error', role: 'status', hidden: true });
      const save = el('button', { className: 'th-accent-btn', type: 'submit' }, 'Change password');
      studioContainer.append(el('form', {
        className: 'th-profile-studio',
        onSubmit: async (event) => {
          event.preventDefault();
          if (save.disabled) return;
          const error = newPasswordError(password.value, minimum)
            || (password.value !== confirmation.value ? 'Passwords do not match.' : '');
          status.textContent = error;
          status.hidden = !error;
          if (error) return;
          save.disabled = true;
          const result = await store.changePassword(current.value, password.value, confirmation.value);
          save.disabled = false;
          if (!result.ok) {
            status.textContent = result.error;
            status.hidden = false;
          }
        },
      }, [
        el('div', { className: 'th-studio-title' }, 'Change password'),
        el('label', { className: 'th-field-label' }, ['Current password', current]),
        el('label', { className: 'th-field-label' }, [`New password (${minimum}+ chars)`, password]),
        el('label', { className: 'th-field-label' }, ['Confirm new password', confirmation]),
        status, save,
      ]));
    }
    root.appendChild(studioContainer);
  }

  // Stats + Reputation XP Breakdown row + Tier Milestone Meter
  const xpTiers = [250, 500, 750, 1000, 1500, 2000];
  const nextMilestone = xpTiers.find((t) => t > stats.xp) || stats.xp + 250;
  const prevMilestone = [...xpTiers].reverse().find((t) => t <= stats.xp) || 0;
  const milestoneSpan = Math.max(1, nextMilestone - prevMilestone);
  const progressPct = Math.min(100, Math.round(((stats.xp - prevMilestone) / milestoneSpan) * 100));

  const statsGrid = el('div', { className: 'th-profile-stats-grid' }, [
    el('div', { className: 'th-stat-box th-stat-box--xp' }, [
      el('div', { className: 'th-stat-eyebrow' }, 'Reputation XP'),
      el('div', { className: 'th-stat-num' }, `${stats.xp.toLocaleString()} XP`),
      el('div', { className: 'th-xp-meter-track', title: `${progressPct}% toward ${nextMilestone.toLocaleString()} XP` }, [
        el('span', { className: 'th-xp-meter-fill', style: { width: `${progressPct}%` } }),
      ]),
      el(
        'div',
        { className: 'th-stat-sub' },
        store.isProduction ? `${nextMilestone - stats.xp} XP to next milestone`
          : `${stats.threadCount} × 50 XP + ${stats.replyCount} × 20 XP · ${nextMilestone - stats.xp} XP to next milestone`
      ),
      el(
        'div',
        { className: 'th-stat-integrity' },
        'Production releases validate eligibility with rate limits and anomaly filtering.'
      ),
    ]),
    el('div', { className: 'th-stat-box' }, [
      el('div', { className: 'th-stat-eyebrow' }, 'Discussions'),
      el('div', { className: 'th-stat-num' }, String(stats.threadCount)),
      el('div', { className: 'th-stat-sub' }, `${stats.solvedAuthored} marked Solved`),
    ]),
    el('div', { className: 'th-stat-box' }, [
      el('div', { className: 'th-stat-eyebrow' }, 'Replies'),
      el('div', { className: 'th-stat-num' }, String(stats.replyCount)),
      Number.isInteger(stats.categoriesUsed) ? el('div', { className: 'th-stat-sub' }, `Across ${stats.categoriesUsed} categories`) : null,
    ]),
    el('div', { className: 'th-stat-box' }, [
      el('div', { className: 'th-stat-eyebrow' }, 'Net Standing'),
      el('div', { className: 'th-stat-num' }, `${stats.netScore >= 0 ? '+' : ''}${stats.netScore}`),
      el('div', { className: 'th-stat-sub' }, 'Threads and replies combined'),
    ]),
  ]);
  root.appendChild(statsGrid);

  // Badges Strip
  const badgesSection = el('section', { className: 'th-profile-badges-section' }, [
    el('h2', { className: 'th-section-h2' }, 'Earned Community Badges'),
    stats.badges.length
      ? el(
          'div',
          { className: 'th-badges-grid' },
          stats.badges.map((b) =>
            el('div', { className: 'th-badge-card' }, [
              el('span', { className: 'th-badge-icon' }, svgIcon(getBadgeIconPath(b.id), { size: 16 })),
              el('div', { className: 'th-badge-copy' }, [
                el('div', { className: 'th-badge-title' }, b.label),
                el('div', { className: 'th-badge-desc' }, b.description),
              ]),
            ])
          )
        )
      : el('p', { className: 'th-muted-copy' }, 'Contribute threads and replies across spaces to earn badges.'),
  ]);
  root.appendChild(badgesSection);

  // Activity History (Filter All / Threads / Replies + New / Top / Oldest)
  const activity = store.getUserActivity(targetUser.id, {
    type: s.profileFilterType,
    sort: s.profileSort,
  });

  const filterBar = el('div', { className: 'th-activity-bar' }, [
    el(
      'div',
      { className: 'th-pill-group', role: 'group', 'aria-label': 'Filter activity type' },
      [
        { id: 'all', label: 'All Activity' },
        { id: 'threads', label: 'Threads' },
        { id: 'replies', label: 'Replies' },
      ].map((tab) =>
        el(
          'button',
          {
            type: 'button',
            className: `th-tab-pill ${s.profileFilterType === tab.id ? 'is-active' : ''}`,
            'aria-pressed': String(s.profileFilterType === tab.id),
            onClick: () => store.setProfileFilterType(tab.id),
          },
          tab.label
        )
      )
    ),
    el(
      'div',
      { className: 'th-pill-group', role: 'group', 'aria-label': 'Sort activity' },
      [
        { id: 'recent', label: 'New' },
        { id: 'top', label: 'Top' },
        { id: 'oldest', label: 'Oldest' },
      ].map((sort) =>
        el(
          'button',
          {
            type: 'button',
            className: `th-tab-pill ${s.profileSort === sort.id ? 'is-active' : ''}`,
            'aria-pressed': String(s.profileSort === sort.id),
            onClick: () => store.setProfileSort(sort.id),
          },
          sort.label
        )
      )
    ),
  ]);

  const activityList = el('div', { className: 'th-activity-list' });
  if (!activity.length) {
    activityList.appendChild(
      el('div', { className: 'th-empty-block' }, 'No matching discussions or replies in this view yet.')
    );
  } else {
    activity.forEach((item) => {
      const cat = store.getCategory(item.categoryId);
      const href = store.getThreadHref(item.threadId);
      const openItem = () => {
        store.selectThread(item.threadId);
        if (item.kind === 'reply' && item.replyId) {
          setTimeout(() => store.jumpToReply(item.replyId), 40);
        }
      };

      const excerptEl = el('div', { className: 'th-activity-excerpt' });
      renderFormattedText(excerptEl, item.excerpt, { excerptOnly: true });

      const itemEl = el('article', { className: 'th-activity-item' }, [
        el('div', { className: 'th-activity-top' }, [
          el('span', { className: `th-kind-tag th-kind-tag--${item.kind}` }, item.kind === 'thread' ? 'Thread · +50 XP' : 'Reply · +20 XP'),
          el(
            'a',
            {
              href: store.getCategoryHref(cat.id),
              className: 'th-cat-pill-link',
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
          el('span', { className: 'th-activity-time' }, formatRelativeTime(item.createdAt)),
        ]),
        el('h3', { className: 'th-activity-title' }, [
          el(
            'a',
            {
              href,
              className: 'th-card-primary-link',
              onClick: (e) => {
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
                e.preventDefault();
                openItem();
              },
            },
            item.kind === 'thread' ? item.title : `Replied in "${item.threadTitle}"`
          ),
        ]),
        excerptEl,
        el('div', { className: 'th-activity-foot' }, [
          el('span', {}, `Score ${item.score >= 0 ? '+' : ''}${item.score}`),
          item.kind === 'thread' ? el('span', {}, pluralize(item.replyCount, 'reply', 'replies')) : null,
          item.isSolved ? el('span', { className: 'th-solved-mini' }, 'Solved') : null,
        ]),
      ]);

      attachCardNavigation(itemEl, { href, onOpen: openItem });
      activityList.appendChild(itemEl);
    });
  }

  root.append(
    el('section', { className: 'th-profile-history' }, [
      el('div', { className: 'th-history-head' }, [
        el('h2', { className: 'th-section-h2' }, `Contribution History (${activity.length})`),
        filterBar,
      ]),
      activityList,
    ])
  );

  return root;
}

export function buildRulesHandbookView(store, { showBackButton = true, showEyebrowBadge = true } = {}) {
  const root = el('section', { className: 'th-handbook-view', 'aria-label': 'Rules, Code of Conduct and FAQ' });

  const backBar =
    showBackButton || showEyebrowBadge
      ? el('div', { className: 'th-view-crumb' }, [
          showBackButton
            ? el(
                'button',
                {
                  type: 'button',
                  className: 'th-ghost-btn',
                  onClick: () => store.returnToFeed(),
                },
                [svgIcon(V_ICONS.back, { size: 15 }), el('span', {}, 'Back to discussions')]
              )
            : null,
          showEyebrowBadge ? el('span', { className: 'th-demo-pill-note' }, 'Community Handbook') : null,
        ])
      : null;

  const header = el('header', { className: 'th-handbook-hero' }, [
    el('div', { className: 'th-handbook-eyebrow' }, [
      svgIcon(V_ICONS.book, { size: 15 }),
      el('span', {}, 'Guidelines & architecture'),
    ]),
    el('h1', { className: 'th-handbook-title' }, 'Community Handbook, Etiquette & FAQ'),
    el(
      'p',
      { className: 'th-handbook-lead' },
      'ThreadHub is designed for focused, readable, multi-branch conversations across hobbies, media, craft, and technical setups.'
    ),
    !store.isProduction ? el(
      'div',
      { className: 'th-handbook-disclaimer' },
      'Dataset Notice: Discussions, replies, votes, and member profiles in this prototype are original demonstration content crafted to mirror authentic forum rhythms — never real private user logs.'
    ) : null,
  ]);

  const guidelines = [
    {
      title: '1. Etiquette & Substantive Replies',
      body: 'Argue ideas with curiosity rather than heat. Share what you tested, observed, or felt instead of leaving drive-by hostility. When recommending gear, routines, manga, or serial chapters, include why it fits the original question.',
    },
    {
      title: '2. Spoiler Consideration Across Media Spaces',
      body: 'Inside Anime, Comics, Web Novels, and Gaming discussions, keep late-chapter deaths, twists, or finale spoilers out of thread titles and opening hook sentences so readers browsing the feed can opt in intentionally.',
    },
    {
      title: '3. Media, File Limits & Attribution',
      body: 'Composers accept JPEG, PNG, WebP, and GIF images up to 5 MB via upload or clipboard paste. The GIF picker includes a searchable local library. Credit external diagrams and photographs.',
    },
    {
      title: '4. Reputation XP, Badges & Honest Anti-Abuse Boundaries',
      body: 'Eligible original discussions earn 50 XP and eligible replies earn 20 XP. Edits do not award additional XP.',
    },
  ];

  const guidelineGrid = el(
    'div',
    { className: 'th-handbook-grid' },
    guidelines.map((g) =>
      el('article', { className: 'th-handbook-card' }, [
        el('h2', { className: 'th-handbook-card-title' }, g.title),
        el('p', { className: 'th-handbook-card-body' }, g.body),
      ])
    )
  );

  // Seven primary categories quick-jump directory
  const categoryGuide = el('section', { className: 'th-handbook-section' }, [
    el('h2', { className: 'th-section-h2' }, 'Seven Primary Spaces'),
    el(
      'div',
      { className: 'th-cat-guide-grid' },
      store.getCategories().filter((c) => c.id !== 'all').map((cat) =>
        el(
          'a',
          {
            href: store.getCategoryHref(cat.id),
            className: 'th-cat-guide-card',
            onClick: (e) => {
              if (e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
              e.preventDefault();
              store.setCategoryFilter(cat.id);
            },
          },
          [
            el('div', { className: 'th-cat-guide-name' }, cat.name),
            el('div', { className: 'th-cat-guide-desc' }, cat.shortDesc),
          ]
        )
      )
    ),
  ]);

  // Accessible Expandable FAQ Accordion (button inside h3 + hidden="until-found" per Modern Web Guidance)
  const faqSection = el('section', { className: 'th-handbook-section' }, [
    el('h2', { className: 'th-section-h2' }, 'Frequently Asked Questions'),
    el(
      'div',
      { className: 'th-faq-list' },
      FAQ_ITEMS.filter((item) => !store.isProduction || !item.q.includes('prototype')).map((item, idx) => {
        const panelId = `th-faq-panel-${idx}`;
        const isInitiallyOpen = idx === 0;
        const ansPanel = el('div', { id: panelId, className: 'th-faq-panel' }, [
          el('p', {}, item.a),
        ]);
        if (!isInitiallyOpen) {
          ansPanel.setAttribute('hidden', 'until-found');
        }
        const btn = el(
          'button',
          {
            type: 'button',
            className: 'th-faq-trigger',
            'aria-expanded': String(isInitiallyOpen),
            onClick: () => {
              const isOpen = btn.getAttribute('aria-expanded') === 'true';
              btn.setAttribute('aria-expanded', String(!isOpen));
              if (isOpen) {
                ansPanel.setAttribute('hidden', 'until-found');
              } else {
                ansPanel.removeAttribute('hidden');
              }
            },
          },
          [
            el('span', { className: 'th-faq-q' }, item.q),
            el('span', { className: 'th-faq-chev' }, svgIcon(V_ICONS.chevron, { size: 16 })),
          ]
        );
        ansPanel.addEventListener('beforematch', () => {
          btn.setAttribute('aria-expanded', 'true');
          ansPanel.removeAttribute('hidden');
        });
        return el('div', { className: 'th-faq-item' }, [
          el('h3', { className: 'th-faq-heading' }, btn),
          ansPanel,
        ]);
      })
    ),
  ]);

  root.append(backBar, header, guidelineGrid, categoryGuide, faqSection);
  return root;
}


export function buildModerationView(store) {
  const s = store.getState();
  const root = el('section', { className: 'th-handbook-view', 'aria-label': 'Moderation Queue' });

  if (s.role !== 'admin') {
    root.appendChild(
      el('div', { className: 'th-handbook-hero' }, [
        el('h1', { className: 'th-handbook-title' }, 'Administrator Access Required'),
        el('p', { className: 'th-handbook-lead' }, store.isProduction ? 'Administrator access is required.' : 'Switch to Admin Demo inside Dev Review controls to inspect moderation tools.'),
      ])
    );
    return root;
  }

  const allThreads = store.getVisibleThreads ? store.getVisibleThreads() : [];
  const header = el('header', { className: 'th-handbook-hero' }, [
    el('div', { className: 'th-handbook-eyebrow' }, [
      svgIcon(V_ICONS.shield, { size: 15 }),
      el('span', {}, 'SIMULATED MODERATION QUEUE · DEV REVIEW ONLY'),
    ]),
    el('h1', { className: 'th-handbook-title' }, 'Community Stewardship & Featuring'),
    el(
      'p',
      { className: 'th-handbook-lead' },
      'Administrator review state for curating Featured discussions and removing policy-violating posts. Production role enforcement, audit trails, and server authorization belong to the PHP/MySQL backend.'
    ),
  ]);

  const list = el('div', { className: 'th-activity-list' });
  allThreads.slice(0, 12).forEach((t) => {
    const author = store.getUserById(t.userId);
    const cat = store.getCategory(t.categoryId);
    list.appendChild(
      el('div', { className: 'th-activity-item' }, [
        el('div', { className: 'th-activity-top' }, [
          el('span', { className: 'th-cat-pill-link' }, cat.name),
          t.isFeatured ? el('span', { className: 'th-kind-tag th-kind-tag--thread' }, 'Featured') : null,
          el('span', { className: 'th-activity-time' }, `@${author?.handle || 'member'} · ${formatRelativeTime(t.createdAt)}`),
        ]),
        el('div', { className: 'th-activity-title' }, t.title),
        el('div', { className: 'th-activity-foot' }, [
          el(
            'button',
            {
              type: 'button',
              className: 'th-ghost-btn-sm',
              onClick: () => store.toggleThreadFeatured(t.id),
            },
            t.isFeatured ? 'Unfeature' : 'Feature Discussion'
          ),
          el(
            'button',
            {
              type: 'button',
              className: 'th-ghost-btn-sm',
              onClick: () => store.selectThread(t.id),
            },
            'Inspect'
          ),
          el(
            'button',
            {
              type: 'button',
              className: 'th-danger-btn',
              style: { padding: '5px 10px', fontSize: '12px' },
              onClick: () => store.removeThreadModeration(t.id),
            },
            'Remove Post'
          ),
        ]),
      ])
    );
  });

  root.append(header, list);
  return root;
}
