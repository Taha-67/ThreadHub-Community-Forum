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
- **Dataset & Reputation:** Contains 112 demonstration discussions across 7 categories (`General`, `Gaming`, `Anime`, `Web Novels`, `Fitness`, `Comics`, `Tech & Setup`) and 95 nested replies. XP (`+50 XP` per thread, `+20 XP` per reply) is calculated client-side; server-side anti-abuse enforcement is deferred to the PHP/MySQL backend.
- **GIF Picker:** Uses local animated SVG loops with an offline fallback toggle.
- **Assets:** All local images are project-generated or repository assets; typography uses Google Fonts (`Instrument Serif`, `Plus Jakarta Sans`, `JetBrains Mono`).
