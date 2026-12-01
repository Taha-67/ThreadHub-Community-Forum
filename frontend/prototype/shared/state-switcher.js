// Floating Demo Switcher Panel (bottom-right) for prototype evaluation
// Switches Auth role (Guest / Member / Thread Owner) + navigates across all 4 concepts & hub index.

import { el } from './ui-helpers.js';

export const CONCEPT_DIRECTORY = [
  { slug: 'obsidian-bordeaux', name: '01 · Obsidian Bordeaux', href: '../obsidian-bordeaux/index.html' },
  { slug: 'atelier-noir', name: '02 · Atelier Noir', href: '../atelier-noir/index.html' },
  { slug: 'velvet-console', name: '03 · Velvet Console', href: '../velvet-console/index.html' },
  { slug: 'monolith-crimson', name: '04 · Monolith Crimson', href: '../monolith-crimson/index.html' },
];

export function mountDemoSwitcher(store, { activeSlug, currentSlug, onOpenAuth = null } = {}) {
  const resolvedSlug = activeSlug || currentSlug;
  const root = el('aside', {
    className: 'demo-switcher',
    'aria-label': 'Prototype evaluation controls',
  });

  let expanded = false;

  const panel = el('div', { className: 'demo-switcher-panel', hidden: true });
  const toggleBtn = el(
    'button',
    {
      type: 'button',
      className: 'demo-switcher-fab',
      'aria-expanded': 'false',
      onClick: () => {
        expanded = !expanded;
        panel.hidden = !expanded;
        toggleBtn.setAttribute('aria-expanded', String(expanded));
      },
    },
    [
      el('span', { className: 'demo-dot' }),
      el('span', { className: 'demo-fab-label' }, 'Demo State'),
    ]
  );

  function renderPanel() {
    const s = store.getState();
    const user = store.getCurrentUser();
    panel.innerHTML = '';

    const header = el('div', { className: 'demo-panel-head' }, [
      el('div', {}, [
        el('div', { className: 'demo-panel-eyebrow' }, 'THREADHUB SUITE'),
        el('div', { className: 'demo-panel-title' }, s.conceptName),
      ]),
      el(
        'button',
        {
          type: 'button',
          className: 'demo-close-btn',
          'aria-label': 'Close demo state switcher',
          onClick: () => {
            expanded = false;
            panel.hidden = true;
            toggleBtn.setAttribute('aria-expanded', 'false');
          },
        },
        '×'
      ),
    ]);

    const roleGroup = el('div', { className: 'demo-group' }, [
      el('div', { className: 'demo-label' }, 'Dev Review States'),
      el(
        'div',
        { className: 'demo-role-pills' },
        [
          { id: 'guest', label: 'Guest' },
          { id: 'member', label: 'Member (@riley)' },
          { id: 'owner', label: 'Owner (@alex)' },
          { id: 'admin', label: 'Admin (@mira)' },
        ].map((r) =>
          el(
            'button',
            {
              type: 'button',
              className: `demo-pill ${s.role === r.id ? 'is-active' : ''}`,
              'aria-pressed': String(s.role === r.id),
              onClick: () => store.setRole(r.id),
            },
            r.label
          )
        )
      ),
      user
        ? el('div', { className: 'demo-note' }, `Dev persona: ${user.displayName} (@${user.handle})${s.role === 'admin' ? ' · Admin' : ''}`)
        : el('div', { className: 'demo-note' }, 'Browsing as logged-out Guest.'),
    ]);

    const actionList = [];
    if (onOpenAuth) {
      actionList.push(
        el(
          'button',
          {
            type: 'button',
            className: 'demo-inline-btn',
            onClick: () => {
              expanded = false;
              panel.hidden = true;
              toggleBtn.setAttribute('aria-expanded', 'false');
              onOpenAuth('login');
            },
          },
          'Open Auth Showcase'
        )
      );
    }
    actionList.push(
      el(
        'button',
        {
          type: 'button',
          className: 'demo-inline-btn',
          onClick: () => {
            store.setView('rules');
            expanded = false;
            panel.hidden = true;
            toggleBtn.setAttribute('aria-expanded', 'false');
          },
        },
        'Rules & FAQ'
      )
    );

    const actionsGroup = el('div', { className: 'demo-group demo-group--row' }, actionList);

    const links = el('div', { className: 'demo-group' }, [
      el('div', { className: 'demo-label' }, 'Switch Concept'),
      el(
        'div',
        { className: 'demo-concept-links' },
        [
          ...CONCEPT_DIRECTORY.map((c) =>
            el(
              'a',
              {
                href: c.href,
                className: `demo-concept-link ${c.slug === resolvedSlug ? 'is-current' : ''}`,
              },
              c.name
            )
          ),
          el('a', { href: '../../index.html', className: 'demo-concept-link demo-hub-link' }, '← Prototype Directory'),
        ]
      ),
    ]);

    panel.append(header, roleGroup, actionsGroup, links);
    const labelNode = toggleBtn.querySelector('.demo-fab-label');
    if (labelNode) {
      labelNode.textContent = user ? `@${user.handle}` : 'Guest Demo';
    }
  }

  renderPanel();
  store.subscribe(renderPanel);
  root.append(panel, toggleBtn);
  return root;
}

export const mountStateSwitcher = (store, opts = {}) => {
  const node = mountDemoSwitcher(store, opts);
  if (typeof document !== 'undefined' && !opts.noAppend && !node.isConnected) {
    document.body.appendChild(node);
  }
  return node;
};
