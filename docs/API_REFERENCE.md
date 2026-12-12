# ThreadHub API and frontend integration

This guide documents the application routes and data contracts shared by the PHP services and frontend. For database setup and hosting, see the [backend guide](BACKEND.md). For assignment requirements, see the [academic SRS](../SRS/SRS_ThreadHub_v1.docx).

The integrated application boots through `views/forum.php`. The existing Obsidian Bordeaux modules render both the PHP application and the static prototype. `public/forum-store.js` owns browser state and maps PHP API responses to the approved presentation components. Apache serves an allowlisted subset of shared modules and packaged media through `/ui/`. The static dataset and prototype engine stay in the static preview.

---

## 1. Template Mounting & Helpers

Each page controller in `public/*.php` computes `$data` and calls `View::render('pages/<name>', $data)`.

- **When `views/pages/<name>.php` exists:** PHP extracts `$data` (`EXTR_SKIP`) and includes that template with `Content-Type: text/html; charset=utf-8` and security headers (`X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(), microphone=(), geolocation=()`).
- **Sensitive token pages (`forgot-password.php`, `reset-password.php`):** emit `Referrer-Policy: no-referrer`, `Cache-Control: no-store, no-cache, must-revalidate, max-age=0`, and `Pragma: no-cache` via `Response::sendNoCacheNoReferrerHeaders()`.
- **When `views/pages/<name>.php` does not exist yet (or request sends `Accept: application/json` / `X-Requested-With: XMLHttpRequest`):** the controller returns JSON `{ ok, status, page, data }`.
- **Schema compatibility (`503`):** `Database::pdo()` and web boot verify `schema_meta.schema_version === '2.0.0'`, throwing `IncompatibleSchemaException` (`503`) without exposing credentials or stack traces if uninitialized or mismatched.

### Available global helpers (`src/helpers.php`)

- `e(mixed $value): string` — HTML-escape untrusted text (`htmlspecialchars` with `ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8). Escape **all** user-supplied fields on output (`title`, `content`, `username`, `display_name`, `bio`, `media_url`, `q`).
- `csrf_token(): string` — Current session CSRF token (for JS `X-CSRF-Token` header or hidden inputs).
- `csrf_field(): string` — Outputs `<input type="hidden" name="_csrf_token" value="...">`.
- `app_url(string $relativePath = '', array $query = []): string` — Portable base-path-aware URL builder (e.g., `app_url('thread.php', ['id' => 1])`).
- `media_url(?string $path, ?string $kind = null): ?string` — Resolves local storage paths to `media.php?file=...` or returns approved `https://` remote GIF URLs.

### Shared `$data` keys across all pages (`App::baseViewData()`)

| Key | Type | Notes |
| --- | --- | --- |
| `appName` | `string` | `'ThreadHub'` |
| `basePath` | `string` | Auto-detected web root prefix (empty or `/subdir`) |
| `currentUser` | `?array` | Authenticated self DTO (`id, username, display_name, email, avatar_path, avatar_url, bio, username_color, reputation_xp, session_version, created_at`) or `null` |
| `isAuthenticated` | `bool` | Whether a member is logged in |
| `csrfToken` | `string` | Session CSRF token |
| `flashes` | `list<{type, message}>` | One-time flash notifications (`success`, `error`) |
| `errors` | `array<string, string>` | Field-keyed validation errors preserved across PRG redirects |
| `old` | `array<string, mixed>` | Preserved non-sensitive draft input across PRG redirects (never contains passwords or reset tokens) |
| `categories` | `list<CategoryDTO>` | 7 categories ordered by `sort_order ASC, id ASC` (`id, name, slug, description, icon_key, accent_color, sort_order, thread_count`) |
| `communityStats` | `CommunityStatsDTO` | Global counts (`total_members, total_threads, total_active_replies, total_solved_threads, total_featured_threads, total_community_views, threads_last_7d`), `categories`, and `top_contributors` |
| `userPreferences` | `?UserPreferencesDTO` | `{ user_id, left_sidebar_collapsed, right_sidebar_collapsed, updated_at }` for authenticated user, or `null` for guest |
| `usernameColorPalette` | `array<string, mixed>` | Palette config from `src/Config/palette.php` (`default`, `username_colors`) |
| `replyVisualDepth` | `array{desktop: int, mobile: int}` | Visual nesting cap config (`desktop: 4`, `mobile: 2`) |

---

## 2. CSRF & Request Rules

- Every state-changing `POST` request (`public/*.php` forms and `public/api/*.php`) **must** include either:
  - Form/JSON field `_csrf_token` (or `csrf_token`), **or**
  - HTTP header `X-CSRF-Token: <csrfToken>`.
- Missing or invalid CSRF tokens return HTTP `403`.
- Multipart uploads (`create-thread`, `edit-thread`, `reply`, `profile`) require `enctype="multipart/form-data"`.
- Thread/reply endpoints accept uploaded files on either `media` or `media_file`, and thread endpoints also accept base64 `clipboard_media` data URIs (`data:image/(png|jpeg|jpg|webp|gif);base64,...`).

---

## 3. PHP Page Routes & Form Contracts

| Page | Methods | Query Params | POST Fields | View Template | Extra `$data` Keys / Behavior |
| --- | --- | --- | --- | --- | --- |
| `public/index.php` | `GET` | `q`, `category` (slug or id), `status` (`all` \| `solved` \| `unsolved`), `featured` (`0` \| `1`), `sort` (`latest` \| `newest` \| `top` \| `most_replied` \| `most_viewed` \| `oldest`), `page` | — | `pages/feed` | `feed: { items, pagination, filters }`, `categoryContext` (active category stats + top contributors, or `null`) |
| `public/thread.php` | `GET` | `id`, `reply_sort` (`top` \| `new` \| `oldest`), `highlight`, `edit_reply` | — | `pages/thread` | `thread`, `replies`, `threadContext`, `highlightReplyId`, `editReplyId`, `replyEditFeedback` |
| `public/create-thread.php` | `GET`, `POST` | — | `title`, `category_id`, `content`, `media` or `media_file` (file), `clipboard_media` (data URI), `gif_url` | `pages/create-thread` | `errors`, `old`; rate-limited (`thread_create`) |
| `public/edit-thread.php` | `GET`, `POST` | `id` | `id`, `title`, `category_id`, `content`, `media` or `media_file` (file), `clipboard_media` (data URI), `gif_url`, `remove_media` (`1`/`0`) | `pages/edit-thread` | `thread`, `errors`, `old` |
| `public/delete-thread.php` | `POST` | — | `thread_id` (or `id`), optional `return_to` | — (PRG / JSON) | Redirects to safe `return_to` or `index.php` |
| `public/toggle-solved.php` | `POST` | — | `thread_id` (or `id`), optional `is_solved` (`1`/`0`; omit to toggle), `return_to` | — (PRG / JSON) | Redirects back to `thread.php?id=...` |
| `public/reply.php` | `POST` | — | `action=create`: `thread_id`, optional `parent_id`, `content`, `media`/`media_file` (file), `gif_url`<br>`action=edit`: `reply_id`, `content`, `media`/`media_file`, `gif_url`, `remove_media`, optional `thread_id`<br>`action=delete`: `reply_id`, optional `return_to` | — (PRG / JSON) | Preserves draft in `reply_create` or `reply_edit_<id>` on error; redirects to `#reply-<id>` on success |
| `public/vote.php` | `POST` | — | `target_type` (`thread` \| `reply`), `target_id`, `value` (`1` \| `-1` \| `0`), optional `return_to` | — (PRG / JSON) | Sending same vote toggles off (`0`) |
| `public/save.php` | `POST` | — | `thread_id`, optional `saved` (`1`/`0`; omit to toggle), `return_to` | — (PRG / JSON) | Redirects back safely |
| `public/register.php` | `GET`, `POST` | — | `username`, optional `display_name`, `email`, `password` (min 12 chars), `password_confirm` | `pages/register` | Redirects to `login.php` on success |
| `public/login.php` | `GET`, `POST` | `redirect` | `identity` (username or email), `password`, optional `redirect` | `pages/login` | `redirect`, optional `retryAfter` (HTTP `429` when throttled) |
| `public/logout.php` | `POST` | — | `_csrf_token` only (`GET` returns `405`) | — (PRG / JSON) | Destroys session & redirects to `index.php` |
| `public/forgot-password.php` | `GET`, `POST` | — | `email` | `pages/forgot-password` | Sends `no-referrer` + `no-store` headers; anti-enumeration generic confirmation; rate-limited (`429`) |
| `public/reset-password.php` | `GET`, `POST` | `token` (captured into session and stripped via `303` redirect) | `password`, `password_confirm` (token read from session `pending_reset_token`) | `pages/reset-password` | `hasToken`, `tokenValid` (never exposes raw token to template); clears stale auth and redirects to `login.php` on success |
| `public/profile.php` | `GET`, `POST` | `u` (username) or `id` (`302` redirect to `?u=<username>` preserving `tab` & `page`), `tab` (`overview` \| `threads` \| `replies`), `page` | `action=update_profile` (default): `display_name`, `bio`, `username_color`, `avatar` (file), `remove_avatar` (`1`/`0`)<br>`action=change_username`: `new_username`, `current_password` | `pages/profile` | `profile`, `tab`, `threads`, `replies`, `reputationEvents`, `usernameChangeFeedback` |
| `public/my-posts.php` | `GET` | `tab` (`all` \| `threads` \| `replies`), `page` | — | `pages/my-posts` | `tab`, `threads`, `replies` |
| `public/saved.php` | `GET` | `page` | — | `pages/saved` | `saved: { items, pagination }` |
| `public/media.php` | `GET` | `file` (`media/<hex>.ext` or `avatars/<hex>.ext`) | — | Binary stream | Serves stored uploads with `nosniff` and `CSP: default-src 'none'` |

---

## 4. JSON API Endpoints (`public/api/*.php`)

The API returns JSON. Endpoints that accept `POST` read JSON, form-encoded or multipart input as applicable:
- Success: `{ "ok": true, "data": ... }`
- Error: `{ "ok": false, "error": "...", "errors": { "field": "message" } }` (with status `401`, `403`, `404`, `405`, `409`, `422`, `429`, `500`, or `503`).

| Endpoint | Method | Params / Body | Response `data` |
| --- | --- | --- | --- |
| `/api/auth.php` | `GET` | — | `{ authenticated, user, csrf_token }` |
| `/api/auth.php` | `POST` | `action=register \| login \| logout` + fields (register accepts optional `display_name`) | Register (`201`): `{ id, username, display_name, username_color, reputation_xp, session_version, created_at }`; Login/Logout: `{ authenticated, user, csrf_token }` |
| `/api/threads.php` | `GET` | Feed: `q, category, status, featured, sort, page` (via `ThreadService::getFeed()`)<br>Detail: `id, count_view=1\|0, include_replies=1\|0, reply_sort` | Feed: `{ feed, categories, communityStats, categoryContext }`<br>Detail: `{ thread, threadContext, replies? }` |
| `/api/threads.php` | `POST` | `action=create \| update \| delete \| solved` + fields (`media` / `media_file` / `clipboard_media` / `gif_url`) | Thread object (`201` on create) / `{ deleted_thread_id }` / `{ thread_id, is_solved }` |
| `/api/solve.php` | `POST` | `thread_id` (or `id`), optional `is_solved` (`true`/`false`/`1`/`0`; omit to toggle) | `{ thread_id, is_solved }` (owner + CSRF) |
| `/api/thread-delete.php` | `POST` | `thread_id` (or `id`) | `{ deleted_thread_id, redirect }` (owner + CSRF) |
| `/api/replies.php` | `GET` | `thread_id`, `sort` (`top` \| `new` \| `oldest`) | `{ thread_id, sort, total_nodes, active_count, visual_depth_desktop, visual_depth_mobile, tree, flat }` |
| `/api/replies.php` | `POST` | `action=create \| edit \| delete` + fields / `media` or `media_file` | Reply node (`201` on create) or `{ mode: 'soft_deleted'\|'hard_deleted', reply_id, thread_id }` |
| `/api/reply.php` | `POST` | `action=create \| edit \| delete` + fields / `media` or `media_file` | Reply node (`201` on create) or `{ mode, reply_id, thread_id }` (member + CSRF) |
| `/api/vote.php` | `POST` | `target_type` (`thread` \| `reply`), `target_id`, `value` (`1` \| `-1` \| `0`) | `{ target_type, target_id, user_vote, score }` |
| `/api/save.php` | `GET` | `page` | `{ items, pagination }` (authenticated user's saved threads) |
| `/api/save.php` | `POST` | `thread_id`, optional `saved` (`true`/`false`) | `{ thread_id, is_saved }` |
| `/api/profile.php` | `GET` | `u` or `id`, `tab` (`overview` \| `all` \| `threads` \| `replies`), `page` | `{ profile, threads?, replies?, reputation_events? }` |
| `/api/profile.php` | `POST` | `action=update_profile` (default): `display_name`, `bio`, `username_color`, `avatar` (file), `remove_avatar`<br>`action=change_username`: `new_username`, `current_password` | Updated public `profile` object |
| `/api/preferences.php` | `GET` | — (auth required) | `{ user_id, left_sidebar_collapsed, right_sidebar_collapsed, updated_at }` |
| `/api/preferences.php` | `POST` | Optional `left_sidebar_collapsed`, `right_sidebar_collapsed` (booleans; partial update) | Updated `UserPreferencesDTO` (auth + CSRF) |
| `/api/moderation.php` | `POST` | `action=feature` with `thread_id` and `is_featured`, `delete_thread` with `thread_id`, or `delete_reply` with `reply_id` | Administrator-only |
| `/api/notifications.php` | `GET / POST` | GET `filter=all\|unread`; POST `action=mark_read` with `notification_id` or `mark_all_read` | `{ items, unread_count }` for the current recipient |
| `/api/search-suggest.php` | `GET` | `q`, optional `limit` (`1..20`, default `8`; guest-safe, powered by `SearchService::suggest()`) | `{ query, mode, members, categories, threads }` |
| `/api/my-posts.php` | `GET` | `tab` (`all` \| `threads` \| `replies`), `page` | `{ tab, threads?, replies? }` |
| `/api/gifs.php` | `GET` | `q`, `limit` (`1..24`), `cursor` (auth required) | `{ enabled, available, provider, attribution, results, next_cursor, message }` |
| `/api/gif-search.php` | `GET` | `q`, `limit` (`1..24`), `cursor` (auth required) | `{ enabled, available, provider, attribution, results, next_cursor, message }` |

---

## 5. Thread, Reply, Profile, Search & Stats Data Contracts

The feed endpoint also accepts a `tag` filter and returns an `active` list for the community panel. Threads include a `tags` array. Member preferences accept the four `theme` values `oled`, `dark`, `light` and `system`. Hosted builds should retain the `/ui/` rewrite and keep server code, configuration and uploaded files outside the document root.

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
  "is_featured": false,
  "created_at": "2026-11-29 12:00:00",
  "updated_at": null,
  "is_edited": false,
  "score": 5,
  "vote_score": 5,
  "reply_count": 12,
  "user_vote": 1,
  "is_saved": false,
  "is_owner": false,
  "author": {
    "id": 1,
    "username": "alex",
    "display_name": "Alex Rivera",
    "username_color": "#D88C9A",
    "avatar_path": null,
    "avatar_url": null,
    "reputation_xp": 240
  },
  "category": {
    "id": 3,
    "name": "Anime",
    "slug": "anime",
    "icon_key": "clapperboard",
    "accent_color": "#C6A8F4"
  }
}
```

### Nested Reply Node (`replies.tree` & `replies.flat`)

- `tree`: recursive hierarchy where each node has `children: ReplyNode[]`.
- `flat`: pre-order DFS traversal in sorted branch order (includes `has_children: bool` without nested `children`).
- Visual depth caps: `visual_depth_desktop` (`min(depth, 4)`), `visual_depth_mobile` (`min(depth, 2)`), `is_visually_capped_desktop`, `is_visually_capped_mobile`, and `parent_context` (`{ id, username, display_name, is_deleted }`).
- Deleted parent placeholders (`deleted_at !== null`) keep `parent_id`, `depth`, `visual_depth_*`, `ancestor_ids`, `parent_context`, `children`, `descendant_count`, and `active_descendant_count`, while clearing `content`, `media_*`, `author: null`, `score: 0`, and disabling `can_edit`, `can_delete`, `can_vote`, `can_reply`.

```json
{
  "id": 3,
  "thread_id": 1,
  "parent_id": 2,
  "depth": 2,
  "visual_depth_desktop": 2,
  "visual_depth_mobile": 2,
  "is_visually_capped_desktop": false,
  "is_visually_capped_mobile": false,
  "ancestor_ids": [1, 2],
  "parent_context": {
    "id": 2,
    "username": "alex",
    "display_name": "Alex Rivera",
    "is_deleted": false
  },
  "parent_author_username": "alex",
  "is_deleted": false,
  "deleted_at": null,
  "content": "Yes. Make the reference clickable...",
  "media_path": null,
  "media_kind": null,
  "media_url": null,
  "author": {
    "id": 3,
    "username": "sam",
    "display_name": "Sam Chen",
    "username_color": "#90D4B0",
    "avatar_path": null,
    "avatar_url": null,
    "reputation_xp": 110
  },
  "score": 3,
  "vote_score": 3,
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

### Profile DTO

```json
{
  "id": 1,
  "username": "alex",
  "display_name": "Alex Rivera",
  "username_color": "#D88C9A",
  "avatar_path": null,
  "avatar_url": null,
  "bio": "...",
  "reputation_xp": 240,
  "badges": [
    {
      "id": 1,
      "slug": "first-thread",
      "name": "First Thread",
      "description": "Started your first discussion thread.",
      "icon_key": "sparkles",
      "accent_color": "#D88C9A",
      "sort_order": 1,
      "awarded_at": "2026-11-29 12:00:00"
    }
  ],
  "username_changed_at": null,
  "created_at": "2026-11-29 10:00:00",
  "is_own_profile": true,
  "stats": {
    "thread_count": 4,
    "solved_thread_count": 2,
    "reply_count": 11,
    "thread_score": 18,
    "reply_score": 9,
    "total_score": 27
  }
}
```

### Search Suggest DTO (`/api/search-suggest.php`)

- `mode`: `'empty' | 'members' | 'topics' | 'all'` (`@handle` -> `members`, `#topic` -> `topics`, text -> `all`).
- Returns `{ query, mode, members, categories, threads }`:
  - `members[]`: `{ id, username, display_name, username_color, avatar_path, avatar_url, reputation_xp }`
  - `categories[]`: `{ id, name, slug, description, icon_key, accent_color, sort_order, thread_count }`
  - `threads[]`: `{ id, title, is_solved, is_featured, vote_score, reply_count, created_at, category: { name, slug, accent_color }, author: { username, display_name, username_color } }`

### Context & Stats DTOs (`StatsService`)

- `communityStats`: `{ total_members, total_threads, total_active_replies, total_solved_threads, total_featured_threads, total_community_views, threads_last_7d, categories, top_contributors }`.
- `categoryContext`: `{ category, stats: { thread_count, solved_thread_count, featured_thread_count, active_reply_count, total_views, threads_last_7d }, top_contributors }`.
- `threadContext`: `{ thread, category, author: { ..., thread_count, reply_count, badges }, participants_count, related_threads }`.

---

## 6. Media, GIF Attribution & Emoji Notes

- **Local uploads:** field `media` or `media_file` (threads/replies), `clipboard_media` (base64 data URI on threads), or `avatar` (profile); JPEG, PNG, WebP, GIF (`image/gif` up to **5 MB** / `5242880` bytes).
- **One media item per thread/reply:** do not submit `media`/`media_file`, `clipboard_media`, and `gif_url` together.
- **Bundled GIF picker:** The shared UI searches 730 local GIFs and sends their identifiers as `catalog_gif`. The server only accepts identifiers that resolve to packaged GIF files. See the [catalog attributions](../frontend/prototype/shared/ASSET_LICENSING.md).
- **Optional external GIF search:** The provider endpoints are disabled by default. Optional keyed providers (`klipy`, `giphy`) can be enabled through server configuration. The approved shared picker uses the local library.
- **Remote GIFs:** submit `gif_url` selected from `/api/gif-search.php` (or `/api/gifs.php`; must be HTTPS and match `gif.allowed_hosts` in `config/app.php`).
- **GIF attribution & fallback:** when `data.attribution.required === true`, render `data.attribution.text` (e.g., `"Powered By KLIPY"` or `"Powered By GIPHY"`) in the GIF picker. When `data.enabled === false` or `data.available === false`, show `data.message` and keep local uploads and emoji functional.
- **Emoji:** insert Unicode emoji directly into text inputs/textareas; backend stores and returns UTF-8 (`utf8mb4`) unmodified.
