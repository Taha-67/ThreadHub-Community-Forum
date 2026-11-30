# ThreadHub Backend Integration Guide

This document defines the integration contracts between the PHP 8.3 / PDO backend (`src/`, `public/`) and the frontend presentation layer (`views/`, CSS/JS).

---

## 1. Template Mounting & Helpers

Each page controller in `public/*.php` computes `$data` and calls `View::render('pages/<name>', $data)`.

- **When `views/pages/<name>.php` exists:** PHP extracts `$data` (`EXTR_SKIP`) and includes that template with `Content-Type: text/html; charset=utf-8` and security headers (`X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`).
- **When `views/pages/<name>.php` does not exist yet (or request sends `Accept: application/json` / `X-Requested-With: XMLHttpRequest`):** the controller returns JSON `{ ok, status, page, data }`.

### Available global helpers (`src/helpers.php`)

- `e(mixed $value): string` — HTML-escape untrusted text (`htmlspecialchars` with `ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8). Escape **all** user-supplied fields on output (`title`, `content`, `username`, `bio`, `media_url`, `q`).
- `csrf_token(): string` — Current session CSRF token (for JS `X-CSRF-Token` header or hidden inputs).
- `csrf_field(): string` — Outputs `<input type="hidden" name="_csrf_token" value="...">`.
- `app_url(string $relativePath = '', array $query = []): string` — Portable base-path-aware URL builder (e.g., `app_url('thread.php', ['id' => 1])`).
- `media_url(?string $path, ?string $kind = null): ?string` — Resolves local storage paths to `media.php?file=...` or returns approved `https://` remote GIF URLs.

### Shared `$data` keys across all pages

| Key | Type | Notes |
| --- | --- | --- |
| `appName` | `string` | `'ThreadHub'` |
| `basePath` | `string` | Auto-detected web root prefix (empty or `/subdir`) |
| `currentUser` | `?array` | Authenticated self DTO (`id, username, email, avatar_path, avatar_url, bio, created_at`) or `null` |
| `isAuthenticated` | `bool` | Whether a member is logged in |
| `csrfToken` | `string` | Session CSRF token |
| `flashes` | `list<{type, message}>` | One-time flash notifications (`success`, `error`) |
| `errors` | `array<string, string>` | Field-keyed validation errors preserved across PRG redirects |
| `old` | `array<string, mixed>` | Preserved non-sensitive draft input across PRG redirects (never contains passwords) |
| `categories` | `list<{id, name, slug, thread_count}>` | All categories ordered by `id` |

---

## 2. CSRF & Request Rules

- Every state-changing `POST` request (`public/*.php` forms and `public/api/*.php`) **must** include either:
  - Form/JSON field `_csrf_token` (or `csrf_token`), **or**
  - HTTP header `X-CSRF-Token: <csrfToken>`.
- Missing or invalid CSRF tokens return HTTP `403`.
- Multipart uploads (`create-thread`, `edit-thread`, `reply`, `profile`) require `enctype="multipart/form-data"`.

---

## 3. PHP Page Routes & Form Contracts

| Page | Methods | Query Params | POST Fields | View Template | Extra `$data` Keys |
| --- | --- | --- | --- | --- | --- |
| `public/index.php` | `GET` | `q`, `category` (slug or id), `sort` (`newest` \| `oldest` \| `top` \| `most_viewed`), `page` | — | `pages/feed` | `feed: { items, pagination, filters }` |
| `public/thread.php` | `GET` | `id`, `reply_sort` (`top` \| `new` \| `oldest`), `highlight`, `edit_reply` | — | `pages/thread` | `thread`, `replies`, `highlightReplyId`, `editReplyId`, `replyEditFeedback` |
| `public/create-thread.php` | `GET`, `POST` | — | `title`, `category_id`, `content`, `media` (file), `gif_url` | `pages/create-thread` | `errors`, `old` |
| `public/edit-thread.php` | `GET`, `POST` | `id` | `id`, `title`, `category_id`, `content`, `media` (file), `gif_url`, `remove_media` (`1`/`0`) | `pages/edit-thread` | `thread`, `errors`, `old` |
| `public/delete-thread.php` | `POST` | — | `thread_id` (or `id`), optional `return_to` | — (PRG / JSON) | Redirects to safe `return_to` or `index.php` |
| `public/toggle-solved.php` | `POST` | — | `thread_id` (or `id`), optional `is_solved` (`1`/`0`; omit to toggle), `return_to` | — (PRG / JSON) | Redirects back to `thread.php?id=...` |
| `public/reply.php` | `POST` | — | `action=create`: `thread_id`, optional `parent_id`, `content`, `media` (file), `gif_url`<br>`action=edit`: `reply_id`, `content`, `media`, `gif_url`, `remove_media`, optional `thread_id`<br>`action=delete`: `reply_id`, optional `return_to` | — (PRG / JSON) | Preserves draft in `reply_create` or `reply_edit_<id>` on error; redirects to `#reply-<id>` on success |
| `public/vote.php` | `POST` | — | `target_type` (`thread` \| `reply`), `target_id`, `value` (`1` \| `-1` \| `0`), optional `return_to` | — (PRG / JSON) | Sending same vote toggles off (`0`) |
| `public/save.php` | `POST` | — | `thread_id`, optional `saved` (`1`/`0`; omit to toggle), `return_to` | — (PRG / JSON) | Redirects back safely |
| `public/register.php` | `GET`, `POST` | — | `username`, `email`, `password` (min 12 chars), `password_confirm` | `pages/register` | Redirects to `login.php` on success |
| `public/login.php` | `GET`, `POST` | `redirect` | `identity` (username or email), `password`, optional `redirect` | `pages/login` | `redirect`, optional `retryAfter` (HTTP `429` when throttled) |
| `public/logout.php` | `POST` | — | `_csrf_token` only (`GET` returns `405`) | — (PRG / JSON) | Destroys session & redirects to `index.php` |
| `public/profile.php` | `GET`, `POST` | `u` (username) or `id`, `tab` (`threads` \| `replies`), `page` | `bio`, `avatar` (file), `remove_avatar` (`1`/`0`) | `pages/profile` | `profile`, `tab`, `threads`, `replies` |
| `public/my-posts.php` | `GET` | `tab` (`all` \| `threads` \| `replies`), `page` | — | `pages/my-posts` | `tab`, `threads`, `replies` |
| `public/saved.php` | `GET` | `page` | — | `pages/saved` | `saved: { items, pagination }` |
| `public/media.php` | `GET` | `file` (`media/<hex>.ext` or `avatars/<hex>.ext`) | — | Binary stream | Serves stored uploads with `nosniff` and `CSP: default-src 'none'` |

---

## 4. JSON API Endpoints (`public/api/*.php`)

All `/api/*.php` endpoints accept `POST` as either `application/json`, `application/x-www-form-urlencoded`, or `multipart/form-data`, and always return JSON:
- Success: `{ "ok": true, "data": ... }`
- Error: `{ "ok": false, "error": "...", "errors": { "field": "message" } }` (with status `401`, `403`, `404`, `405`, `409`, `422`, `429`, or `500`).

| Endpoint | Method | Params / Body | Response `data` |
| --- | --- | --- | --- |
| `/api/auth.php` | `GET` | — | `{ authenticated, user, csrf_token }` |
| `/api/auth.php` | `POST` | `action=register \| login \| logout` + fields | Register (`201`): `{ id, username, created_at }`; Login/Logout: `{ authenticated, user, csrf_token }` |
| `/api/threads.php` | `GET` | Feed: `q, category, sort, page`<br>Detail: `id, count_view=1\|0, include_replies=1\|0, reply_sort` | `{ feed, categories }` or `{ thread, replies }` |
| `/api/threads.php` | `POST` | `action=create \| update \| delete \| solved` + fields | Thread object (`201` on create) / `{ deleted_thread_id }` / `{ thread_id, is_solved }` |
| `/api/replies.php` | `GET` | `thread_id`, `sort` (`top` \| `new` \| `oldest`) | `{ thread_id, sort, total_nodes, active_count, tree, flat }` |
| `/api/replies.php` | `POST` | `action=create \| edit \| delete` + fields / `media` | Reply node (`201` on create) or `{ mode: 'soft_deleted'\|'hard_deleted', reply_id, thread_id }` |
| `/api/vote.php` | `POST` | `target_type` (`thread` \| `reply`), `target_id`, `value` (`1` \| `-1` \| `0`) | `{ target_type, target_id, user_vote, score }` |
| `/api/save.php` | `GET` | `page` | `{ items, pagination }` (authenticated user's saved threads) |
| `/api/save.php` | `POST` | `thread_id`, optional `saved` (`true`/`false`) | `{ thread_id, is_saved }` |
| `/api/profile.php` | `GET` | `u` or `id`, `tab`, `page` | `{ profile, threads?, replies? }` |
| `/api/profile.php` | `POST` | `bio`, `avatar` (file), `remove_avatar` | Updated public `profile` object |
| `/api/my-posts.php` | `GET` | `tab` (`all` \| `threads` \| `replies`), `page` | `{ tab, threads?, replies? }` |
| `/api/gifs.php` | `GET` | `q`, `limit` (`1..24`), `cursor` (auth required) | `{ enabled, available, provider, attribution, results, next_cursor, message }` |

---

## 5. Thread & Nested Reply Data Contracts

### Thread DTO

```json
{
  "id": 1,
  "title": "How do you keep nested comments readable on mobile?",
  "content": "...",
  "media_path": null,
  "media_kind": null,
  "media_url": null,
  "views": 184,
  "is_solved": true,
  "created_at": "2026-11-29 12:00:00",
  "updated_at": null,
  "is_edited": false,
  "score": 5,
  "reply_count": 12,
  "user_vote": 1,
  "is_saved": false,
  "is_owner": false,
  "author": { "id": 1, "username": "alex", "avatar_path": null, "avatar_url": null },
  "category": { "id": 3, "name": "Programming", "slug": "programming" }
}
```

### Nested Reply Node (`replies.tree` & `replies.flat`)

- `tree`: recursive hierarchy where each node has `children: ReplyNode[]`.
- `flat`: pre-order DFS traversal in sorted branch order (includes `has_children: bool` without nested `children`).
- Deleted parent placeholders (`deleted_at !== null`) keep `parent_id`, `depth`, `ancestor_ids`, `children`, `descendant_count`, and `active_descendant_count`, while clearing `content`, `media_*`, `author: null`, `score: 0`, and disabling `can_edit`, `can_delete`, `can_vote`, `can_reply`.

```json
{
  "id": 3,
  "thread_id": 1,
  "parent_id": 2,
  "depth": 2,
  "ancestor_ids": [1, 2],
  "parent_author_username": "alex",
  "is_deleted": false,
  "deleted_at": null,
  "content": "Yes. Make the reference clickable...",
  "media_path": null,
  "media_kind": null,
  "media_url": null,
  "author": { "id": 3, "username": "sam", "avatar_path": null, "avatar_url": null },
  "score": 3,
  "user_vote": 0,
  "is_owner": false,
  "can_edit": false,
  "can_delete": false,
  "can_vote": true,
  "can_reply": true,
  "created_at": "2026-11-29 12:15:00",
  "updated_at": null,
  "is_edited": false,
  "direct_reply_count": 1,
  "descendant_count": 2,
  "active_descendant_count": 2,
  "permalink_fragment": "reply-3",
  "children": []
}
```

Frontend capabilities directly supported by these fields:
- **Visual indentation cap on mobile:** clamp CSS indent using `min(depth, 3)` while keeping true `parent_id` and `parent_author_username` for flattened references.
- **Branch collapsing:** collapse children client-side and display `descendant_count` (or `active_descendant_count`) on the expand toggle.
- **Ancestor highlighting & permalink navigation:** highlight `#reply-<id>` and use `ancestor_ids` to highlight/expand parent branches when `?highlight=<id>` or `#reply-<id>` is opened.
- **Copy link:** copy `app_url('thread.php', ['id' => thread_id, 'highlight' => id]) . '#' . permalink_fragment`.

---

## 6. Media, GIF Attribution & Emoji Notes

- **Local uploads:** field `media` (threads/replies) or `avatar` (profile); JPEG, PNG, WebP, GIF (`image/gif` up to **5 MB** / `5242880` bytes).
- **One media item per thread/reply:** do not submit both `media` and `gif_url` together.
- **External GIF search disabled by default (`provider: 'none'`):** keeps ThreadHub 100% API-key-free without unrated or unattributed remote media. Local GIF uploads and Unicode emoji remain active. Optional keyed providers (`klipy`, `giphy`) can be enabled in `config/local.php` (Tenor's external API was shut down on June 30, 2026; Wikimedia Commons is disabled by default because its search lacks a PG content-rating filter and its per-file CC licenses/authors cannot be persisted in the current 7-table schema).
- **Remote GIFs:** submit `gif_url` selected from `/api/gifs.php` (must be HTTPS and match `gif.allowed_hosts` in `config/app.php`).
- **GIF attribution & fallback:** when `data.attribution.required === true` on `/api/gifs.php`, render `data.attribution.text` (e.g., `"Powered By KLIPY"`, or `"Powered By GIPHY"`) in the GIF picker. When `data.enabled === false` or `data.available === false`, show `data.message` and keep local uploads and emoji functional.
- **Emoji:** insert Unicode emoji directly into text inputs/textareas; backend stores and returns UTF-8 (`utf8mb4`) unmodified.
