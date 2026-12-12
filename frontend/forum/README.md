# ThreadHub forum frontend

This directory contains the Obsidian Bordeaux interface used by both the live PHP forum and the standalone GitHub Pages demo. For the PHP application and XAMPP setup, see [Local development](../../docs/LOCAL_DEVELOPMENT.md#local-development-in-xampp).

## Previewing Locally

Serve `frontend/forum` with any static HTTP server (ES modules require HTTP rather than `file://`):

```bash
cd frontend/forum
python -m http.server 4174
```

Then open:

- **Forum demo:** `http://localhost:4174/concepts/obsidian-bordeaux/index.html`
- **Direct Nested Thread (#101):** `http://localhost:4174/concepts/obsidian-bordeaux/index.html?view=thread&thread=101`
- **Community Handbook & FAQ:** `http://localhost:4174/concepts/obsidian-bordeaux/index.html?view=rules`

## Directory Structure

- `concepts/obsidian-bordeaux/` — Forum entry page, interface module, overlays, and theme styles.
- `shared/` — Shared views, helpers, and styles, alongside the standalone demo engine and fixtures.
- `shared/assets/` — Bundled avatars, discussion media, and GIFs. See [sources and licenses](shared/ASSET_LICENSING.md).

## Static demo behavior

The static demo simulates sign-in, registration, and password recovery in the browser. Use `TH-9482` to try a simulated reset. The demo sends no email and leaves the live database untouched. See the [demo dataset guide](../../docs/DEMO_DATASET.md) for fixture details and sources.
