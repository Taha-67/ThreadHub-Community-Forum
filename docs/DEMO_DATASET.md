# ThreadHub demonstration community

The 20 fixture authors and their conversations are fictional. The integrated forum can also contain real member posts. The GitHub Pages preview uses local simulated activity. The seed keeps fixture logins and password recovery disabled.

The shared prototype modules `data-threads-a.js`, `data-threads-b.js`, `data-replies.js`, and `mock-data.js` supply the 112 discussions and 120 reply records across seven categories. Two records are deleted parents with visible descendants. The five thread votes, four reply votes, and eleven saves come from the fixture relationships. The export derives reputation events and badge awards from the posts and votes.

A fresh clone includes [community-demo.json](../database/datasets/community-demo.json). Import it with `php database/seed.php` after initialization. After editing the source fixtures, generate an export in the ignored `backups/` directory as shown below. Compare it with the bundled copy before replacing it. The exporter refuses to overwrite an existing file.

## Conversation research

The linked public threads informed the rhythm and subjects of the examples. The fictional conversations use original wording, participants and follow-ups. The sources reflect their contributors’ experiences and opinions.

| Category | Observed pattern and ThreadHub example | Source |
| --- | --- | --- |
| General | People compare a small weekend ritual with a weekday shortcut, then describe where the habit fits into their day. See the morning coffee discussion, 111. | [Morning rituals in r/CasualConversation](https://www.reddit.com/r/CasualConversation/comments/1k5uk44/what_is_your_little_morning_ritual_that_makes_the/) |
| Gaming | Handheld players compare per-game settings, then ask where a cap was applied or how a different game responds. See the Deck power-limit thread, 212. | [Frame-cap discussion in r/SteamDeck](https://www.reddit.com/r/SteamDeck/comments/18vw3uf/40fps_is_for_me/) |
| Anime | A completed-show recommendation turns into a clarification about what the ending leaves open and whether to watch a follow-up film. See 301. | [Complete series in r/Animesuggest](https://www.reddit.com/r/Animesuggest/comments/1ca33sd/) |
| Web Novels | Readers suggest finished series, explain how the early books feel, and distinguish a good ending from a preferred progression system. See 405. | [Finished series in r/ProgressionFantasy](https://www.reddit.com/r/ProgressionFantasy/comments/1tv8eez/whats_your_top_finished_series/) |
| Fitness | Lifters compare the experience of two machine setups and clarify what they record for each. See 501. | [Leg-curl variation in r/naturalbodybuilding](https://www.reddit.com/r/naturalbodybuilding/comments/1l5i0v0/can_lying_leg_curl_replace_seated_leg_curls/) |
| Comics | Recommendations get more useful when people say what makes a fight easy to follow or specify the commitment in issues or books. See 601 and 602. | [Action staging in r/manga](https://www.reddit.com/r/manga/comments/14aiw7k/), [noir recommendations in r/comicbooks](https://www.reddit.com/r/comicbooks/comments/1ouh06m/best_noir_neonoir_stories/) |
| Tech & Setup | Desk and keyboard discussions often turn on a practical detail that a photo misses. See the clearance and cable follow-up in 701. | [Working setups in r/MechanicalKeyboards](https://www.reddit.com/r/MechanicalKeyboards/comments/1cyxmwi/mechanical_keyboards_at_work/) |

Direct access to two initially selected threads in r/comicbooks and r/battlestations failed. The table cites the accessible threads used instead.

## Bundled media

| Attachment | Conversation and provenance |
| --- | --- |
| `coupe-lacquer.jpg` | Project workshop asset carried over from Obsidian Bordeaux. Shows the burgundy fender discussed in 101. |
| `gaming-rig.jpg` | Original generated project illustration of a gaming setup. Moved to the graphics-tuning discussion, 204. |
| `anime-desk.jpg` | Original generated project illustration of a pencil pose on animation paper. Moved to the action-cut discussion, 308. |
| `webnovel-night.jpg` | Original generated project illustration of the e-reader and notes described in 401. |
| `fitness-rack.jpg` | Original generated project illustration of a barbell rack. Moved from the machine-curl post to the early barbell-training thread, 512. |
| `comics-ink.jpg` | Original generated project illustration of inked panels and drawing tools. The post points out the staging shown in the image. |
| `desk-tactile.jpg` | Project keyboard setup asset carried over from Obsidian Bordeaux. Supports the desk arrangement in 701. |
| `media-reading-desk.jpg` | Preserved project setup illustration showing a screen and task lamp. Supports the text layout discussion, 704. |
| `gif_random_574.gif` | Bundled Noto Emoji Racing Car animation, Apache-2.0. Used as a reaction in the clearcoat thread. [Noto Emoji source](https://googlefonts.github.io/noto-emoji-animation/?icon=1f3ce_fe0f) |

The replaced simulated SVG attachments and the lens image have been detached from their discussions. The existing GIF and emoji catalogs retain their [source and license records](../frontend/forum/shared/ASSET_LICENSING.md).

## Refreshing an existing local import

Create the ignored `backups/` directory and save the exact JSON used for the prior import as `backups/community-previous.json`. Generate the updated export in the same directory. The refresh compares its recorded SHA-256 receipt and verifies the fixture authors and post identities. On a local development database, take a backup and run the commands below. In PowerShell, use `New-Item -ItemType Directory -Force backups` to create the directory. Review the dry-run result before repeating the refresh command with `--apply`.

The previous and current frontend folder prefixes identify the same bundled assets for import receipts. Other changes to the dataset still change its checksum.

```sh
mkdir -p backups
node database/prepare-community.mjs backups/community-updated.json
php database/refresh-community.php --db=threadhub_v2 --previous=backups/community-previous.json --dataset=backups/community-updated.json
```

The transaction stops on conflicting edits or occupied fixture IDs. Existing thread and reply IDs, live view counts, votes, saves, and unrelated accounts and posts are preserved. Keep local database backups outside Git.
