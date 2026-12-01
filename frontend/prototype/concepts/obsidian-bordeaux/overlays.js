// Obsidian Bordeaux — Unified Overlay Controller
// Delegates to shared/overlay-kit.js for Ctrl+K Command Palette, Signature Auth & Recovery Showcase,
// Member Hovercards, Upgraded Composers (Ctrl+V clipboard paste, GIF, Emoji), Confirm Dialog, and Lightbox.

import { createOverlayManager, ICONS } from '../../shared/overlay-kit.js';

export { ICONS };

export function createOverlayController(store, opts = {}) {
  return createOverlayManager(store, {
    ...opts,
    conceptSlug: opts.conceptSlug || 'obsidian-bordeaux',
  });
}
