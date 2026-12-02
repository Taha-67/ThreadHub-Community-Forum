# ThreadHub SRS verification

The [Software Requirements Specification](../SRS/SRS_ThreadHub_v1.docx) is the authoritative academic specification. Its 20 functional and eight non-functional requirements agree with the 12-page reference PDF and are mapped below. The evidence records checks on the local PHP app, isolated MariaDB databases, and Chrome. GitHub Pages serves the browser-only preview.

## Functional requirements

| ID | Requirement | Implementation | Verification and limits |
| --- | --- | --- | --- |
| FR-01 | Register with unique username and email and a hashed password | `AuthService`, `Validator`, `users` unique keys | Unit and v2 checks passed for validation, email normalization and uniqueness. The HTTP suite registered isolated members. |
| FR-02 | Sign in with username or email and regenerate the session | `AuthService`, `Session`, `api/auth.php` | HTTP suite passed both identities, invalid credentials and separate sessions. A controlled user signed in through the Chrome form. |
| FR-03 | Invalidate the session on protected logout | `Session`, `api/auth.php`, `forum-store.js` | HTTP suite denied protected access after logout. In Chrome a stale tab cleared the Saved view and private notifications on session change. |
| FR-04 | Browse threads with author, category, time and activity metadata | `ThreadService`, `api/threads.php`, shared feed | Chrome displayed the development feed with the metadata, seven categories and the community panels. |
| FR-05 | Search, filter, sort and paginate | `ThreadService`, `SearchService`, feed store | v2 and HTTP checks passed for combined filters, search and pagination. Chrome verified all seven categories, Ctrl+K and a category search restored by Back. |
| FR-06 | Create and validate a discussion with optional media | `ThreadService`, `MediaService`, thread composer | HTTP suite checked creation, editing, tags and guest denial. Media types and 5 MiB maximum were checked in unit or service tests. |
| FR-07 | Show full discussions and count one view per browser session | `ThreadService::getThread`, `Session` | HTTP verified counts across independent cookie jars. Unit coverage includes reselecting a discussion after 501 distinct views. |
| FR-08 | Author edits and confirmed deletion | `ThreadService`, shared action menu | HTTP exercised owner edits and deletion, rejected another member's writes, and verified authorized administrator deletion as a later extension. |
| FR-09 | Let the thread author mark a discussion solved or unsolved | `ThreadService::setSolved`, `api/solve.php` | v2 and HTTP checks exercised saved state and owner access. |
| FR-10 | Create top-level and nested replies with text or media | `ReplyService`, inline and mobile composers | HTTP covered nested replies, cross-thread rejection, media and persistence. Chrome verified a draft lives through picker dismissal. |
| FR-11 | Show nested conversation and collapsed reply branches | `ReplyService`, shared thread view and curved connectors | v2 checked deep trees, visual depth limits and parent context. In Chrome, a mobile branch collapsed with a count and restored its descendants when reopened. |
| FR-12 | Manage replies and preserve descendants of a removed parent | `ReplyService`, reply actions | v2 and HTTP checks passed for editing, soft deletion, leaf deletion and preservation of descendants. |
| FR-13 | Reply controls, order, parent references and permalinks | Shared reply view, `ReplyService`, `forum-store.js` | Chrome opened and highlighted a reply from My Posts and Notifications. v2 checked branch order and parent data. Clipboard actions were outside the final regression run. |
| FR-14 | Maintain one vote per user and target | `VoteSaveService`, composite vote keys | HTTP switched +1 to −1 and removed votes. Read-only comparison of the development score counters found zero mismatches. |
| FR-15 | Save and unsave discussions and keep the list private | `VoteSaveService`, `api/save.php` | HTTP verified persistence in a separate session and guest denial. Chrome verified clearing the private view after logout. |
| FR-16 | Show public profiles and authorize profile editing | `ProfileService`, profile endpoint and studio | HTTP persisted display name, bio and approved handle color. v2 checked username changes and password verification. Chrome rendered public profiles and avatar fallbacks. |
| FR-17 | List the member's threads and replies with management links | `api/my-posts.php`, shared feed store | Chrome verified two pages from one thread and 21 replies, and opened a reply from page two without repeating the thread. |
| FR-18 | Provide compact attachment, GIF, emoji and avatar controls | `MediaService`, shared composer and profile studio | Unit and HTTP tests covered media type and upload validation plus stored and bundled media. Chrome verified emoji cursor insertion, GIF search, favorite state and lazy batch size. Physical keyboards remain outside the local test evidence. |
| FR-19 | Provide useful feedback and preserve recoverable input | PHP validation, JSON response handling and shared UI | Isolated HTTP verified validation and authorization errors. Chrome verified session feedback, empty inbox feedback and reply draft preservation. |
| FR-20 | Provide responsive, accessible navigation and forms | Obsidian Bordeaux UI and shared overlays | Chrome checked login, signup, and recovery at nine viewport sizes. Earlier checks covered mobile drawers, keyboard search, notification focus, and a nested reply deep link. |

## Non-functional requirements

| ID | Requirement | Implementation | Verification and limits |
| --- | --- | --- | --- |
| NFR-01 | Parameterized database access, escaping, CSRF, authorization and secure sessions | PDO services, `Request`, `Response`, `Session`, safe DOM helpers | Unit, v2 and local PHP and Apache HTTP checks covered hostile input, missing CSRF, guest and cross-owner writes and role boundaries. A production-configured local response retained Secure, HttpOnly and SameSite attributes. |
| NFR-02 | Hash passwords, require 12 characters and throttle login | `PasswordHasher`, `Validator`, `RateLimiter` | Unit and v2 passed password length, long passphrase and throttle checks. Mailpit recovery passed expiration, replay rejection and independent session revocation checks. |
| NFR-03 | Safely validate and store permitted media | `MediaService`, `media.php`, asset allowlist | Unit and HTTP checks passed size, format, truncated GIF, traversal and stored media checks. A valid animation retained the same bytes. Concurrent text edits preserved the last committed attachment. |
| NFR-04 | Readable contrast, labelled forms and keyboard usability | Shared auth, typography, themes and controls | The 20 Light handle colors measured at least 4.94:1 against four sampled Light surfaces. Chrome verified reduced motion, Ctrl+K, Enter and Escape focus behavior. Full WCAG conformance and physical-device keyboard behavior were outside the verification scope. |
| NFR-05 | Feed performance and 20 discussions per page | Indexed schema, `ThreadService` and mounted feed | The clean-checkout suite measured a 7.53 ms median across five service queries over 1,000 temporary threads. The earlier local audit recorded a 40.38 ms median for five HTTP feed reads and about 502 ms to render the first cards on one Chrome reload. |
| NFR-06 | Relational integrity and correct parent, vote and deletion behavior | Baseline schema, migration, reply and vote transactions | v2 tests covered nested relationships and deletion. The development database had zero invalid parent links, score discrepancies or reply count discrepancies. |
| NFR-07 | Maintainable configuration and graceful GIF fallback | Environment config, CLI setup, shared presentation and asset manifest | The clean checkout initialized and seeded using repository files. The approved local GIF variation searches 730 bundled animations through catalog IDs and preserves attribution. The SRS treats external GIF search as optional. |
| NFR-08 | Desktop and mobile compatibility from 360 px | Responsive CSS and viewport-aware overlays | Chrome emulation covered the requested authentication viewports from 360×640 to 1920×1080, with representative feed, discussion and overlay checks. Safari, Firefox and physical devices were outside local verification. |

## Later additions

- **Recovery and session lifecycle.** The HTTP suite passed through an isolated Apache instance with Mailpit. It verified generic responses, the fragment-based recovery URL, reset, old-password and replay rejection, separate session revocation, and absence of the token in the checked app and Apache logs.
- **Notifications and moderation.** The HTTP suite checked recipient isolation, mention and upvote delivery, deduplication, administrator promotion and moderated deletion. Chrome verified All and Unread filters, individual and bulk marking, deep links and closure after logout.
- **Themes and layout.** The browser loads member preferences from PHP. The HTTP suite checked separate session persistence. Chrome checked independent desktop controls, mobile drawers and Light display contrast.
- **Demo import.** A clean checkout imported the bundled dataset into an isolated schema. A dry run rolled back and a repeated import used its receipt. The dataset contains 20 disabled fixture profiles, 112 discussions across seven categories, 118 active replies, and two deleted-parent records. The [development refresh](COMMUNITY_DEMO.md#refreshing-an-existing-local-import) preserved independent activity in an isolated test and retained the existing development account and interactions.

## Repeat the checks

- [Run the unit, isolated v2 database, and HTTP suites](FRONTEND_HANDOFF.md#verification).
- The [production forum](https://threadhub.alwaysdata.net/) was exercised over HTTPS on PHP 8.3 and MariaDB 11.8. MariaDB 10.11 was exercised locally. MySQL 8.0 remains unverified.
- The production password recovery test received a real message in the alwaysdata inbox. The HTTPS link changed the test account's password, invalidated its old session, and rejected token reuse.
