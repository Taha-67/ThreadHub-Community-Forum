<picture>
  <source media="(max-width: 600px)" srcset="docs/readme/feed-header-mobile.svg">
  <img src="docs/readme/feed-header.svg" width="880" alt="ThreadHub, a community discussion forum">
</picture>

ThreadHub is a full-stack forum built with PHP, PDO, and MariaDB. Start a discussion, follow replies as they branch, and keep track of the conversations you want to return to.

<a href="https://threadhub.alwaysdata.net/">
  <picture>
    <source media="(max-width: 600px)" srcset="docs/readme/pinned-mobile.svg">
    <img src="docs/readme/pinned.svg" width="880" alt="Pinned discussion. Open the live ThreadHub forum backed by PHP and MariaDB.">
  </picture>
</a>

[Live forum](https://threadhub.alwaysdata.net/) · [Static preview](https://taha-67.github.io/ThreadHub-Community-Forum/) · [Local setup](docs/FRONTEND_HANDOFF.md#database-import) · [v2.0.0 release](https://github.com/Taha-67/ThreadHub-Community-Forum/releases/tag/v2.0.0)

## Explore the forum

Browse categories and search discussions, then sign in to post, vote, save a thread, or manage your profile. The live forum stores activity in MariaDB. The GitHub Pages preview uses simulated activity.

<a href="docs/BACKEND_INTEGRATION.md">
  <picture>
    <source media="(max-width: 600px)" srcset="docs/readme/interface-mobile.svg">
    <img src="docs/readme/interface.svg" width="880" alt="Interface and Functionality. Screens from the PHP discussion feed, mobile Light theme replies, sign-in, member profile, and notification panel. Open the integration guide.">
  </picture>
</a>

[Desktop feed](docs/readme/desktop-feed.webp) · [Mobile replies](docs/readme/mobile-replies.webp) · [Demo content and sources](docs/COMMUNITY_DEMO.md) · [Asset licenses](frontend/prototype/shared/ASSET_LICENSING.md)

## Run it locally

<a href="docs/FRONTEND_HANDOFF.md#database-import">
  <picture>
    <source media="(max-width: 600px)" srcset="docs/readme/development-mobile.svg">
    <img src="docs/readme/development.svg" width="880" alt="Installation and Development. Install Composer dependencies, initialize the database, and optionally seed the demonstration. Open the setup instructions.">
  </picture>
</a>

[Setup and database](docs/FRONTEND_HANDOFF.md#database-import) · [Run the tests](docs/FRONTEND_HANDOFF.md#verification) · [Apache deployment](docs/BACKEND.md#11-deploy-on-apache-and-php) · [API contracts](docs/BACKEND_INTEGRATION.md)

## Academic specification

ThreadHub was built for Project 06, Forum or Discussion Board. The verification matrix traces the implementation to all 20 functional and eight non-functional requirements.

[Requirements document](SRS/SRS_ThreadHub_v1.docx) · [Verification matrix](docs/SRS_VERIFICATION.md)

## Licensing

All rights reserved for ThreadHub’s original work. Third-party dependencies and assets retain their respective licenses and attribution. See the [asset licenses and credits](frontend/prototype/shared/ASSET_LICENSING.md) and the dependency license entries in [composer.lock](composer.lock).
