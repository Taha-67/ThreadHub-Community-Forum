# ThreadHub Frontend Prototype — Obsidian Bordeaux

This directory preserves the **Obsidian Bordeaux** interactive frontend prototype as a milestone in the main ThreadHub repository.

## Previewing Locally

Serve `frontend/prototype` with any static HTTP server (ES modules require HTTP rather than `file://`):

```bash
cd frontend/prototype
python -m http.server 4174
```

Then open:

- **Main Prototype:** `http://localhost:4174/concepts/obsidian-bordeaux/index.html`
- **Direct Nested Thread (#101):** `http://localhost:4174/concepts/obsidian-bordeaux/index.html?view=thread&thread=101`
- **Community Handbook & FAQ:** `http://localhost:4174/concepts/obsidian-bordeaux/index.html?view=rules`

## Directory Structure

- `concepts/obsidian-bordeaux/` — Selected flagship UI (`index.html`, `app.js`, `styles.css`, `data.js`, `overlays.js`)
- `shared/` — Shared reactive store (`engine.js`), dataset (`mock-data.js`, `data-threads-a.js`, `data-threads-b.js`, `data-replies.js`), views (`views-kit.js`), overlays (`overlay-kit.js`), helpers (`ui-helpers.js`), demo role switcher (`state-switcher.js`), and base styles (`base.css`)
- `shared/assets/` — Optimized avatar portraits (`avatars/*.jpg`) and category media (`media/*.jpg`, `media-optics-sketch.jpg`, `media-reading-desk.jpg`)

## Simulated Functionality (Prototype Scope)

- **Authentication & Recovery:** Sign-in, 12-character minimum registration, and password reset (`TH-9482`) run locally in memory. No real emails are sent and no backend database is modified.
- **Dataset & Reputation:** Contains 20 fictional profiles, 112 discussions, 118 active replies, two deleted-parent records, and seven categories. The static engine calculates XP from the demo posts. See the [community dataset and sources](../../docs/COMMUNITY_DEMO.md).
- **GIF Picker:** Uses 730 local animations. [Sources and licenses](shared/ASSET_LICENSING.md).
- **Typography:** Inter, Space Grotesk and JetBrains Mono.
