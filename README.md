# Help Video Hub — Proof of Concept

A hub-and-spoke system for distributing client training videos, built as **two
plugins**. This POC proves one loop end to end:

> The **hub** holds videos and clients (each client has an API key and a set of
> assigned videos). The **companion** on a client site authenticates with its key,
> pulls *only that client's* assigned videos, and renders them inside wp-admin.

This is a deliberately thin spike. See `training-video-hub-poc-prompt.md` for the exact
scope and the "out of scope" list, and `training-video-hub-design-brief.md` for the
full product vision.

## The two plugins

| Plugin | Folder | Where it runs |
| --- | --- | --- |
| **Help Video Hub** | `help-video-hub` | Your hub site |
| **Help Video Hub Companion** | `help-video-hub-companion` | Each client site |

## Install

1. Copy `help-video-hub/` into `wp-content/plugins/` on the **hub** site and activate
   **Help Video Hub**.
2. Copy `help-video-hub-companion/` into `wp-content/plugins/` on the **client** site
   and activate **Help Video Hub Companion**.

(For a single-machine test, two local WordPress installs work fine — one as hub, one as
client.)

## On the hub: create a video and a client

1. **Help Videos → Add New Help Video.**
   - Title the video.
   - **Provider:** Loom (the only provider in the POC).
   - **Video URL:** paste the Loom **share link** (e.g. `https://www.loom.com/share/{id}`).
     On save the hub resolves it through oEmbed to a clean embed plus a thumbnail and
     duration, shown back to you as confirmation. A direct embed URL also works.
   - Optionally add a description.
   - In the sidebar, put the video in a **Category** (its display group on the client,
     e.g. "Getting started") and one or more **Collections** (how clients subscribe to
     it). Use the **Order** field under *Page Attributes* to sequence videos within a
     category. **Publish.**
2. **Clients → Add New Client.**
   - Title it with the client's name. **Publish.**
   - On save, an **API Key** is generated and shown **once** in the *Client Access* box —
     copy it immediately; it is never displayed again.
   - Check the **Assigned Collections** this client subscribes to — they get every video
     in those collections automatically. Optionally add individual **Extra Videos** on
     top (e.g. that client's own Looms). **Update.**

### Collections vs. categories

Two different jobs that both feel like grouping:

- **Collections** decide *who sees what*. A client subscribes to a collection and
  receives every video in it. Add a video to a collection once on the hub and every
  subscribed client picks it up — manage once, propagate everywhere.
- **Categories** decide *how videos are grouped for display* in the client admin
  ("Getting started", "Pages & posts", "Media"). The companion renders one section per
  category. A video shows under a single category (its first, alphabetically); anything
  uncategorized lands in an "Other" section.

A client's final list is **every video in its subscribed collections, plus its extra
videos**, de-duplicated.

### The key is a show-once secret

The hub stores only a **hash** of each key (plus a 4-character fingerprint for
verification) — never the plaintext. The full key is shown **once**, at the moment it's
generated; refreshing the page won't bring it back. After that the *Client Access* box
shows only the fingerprint (`••••wXyZ`).

- **Lost the key?** Tick **Regenerate key on update** and save — a new key is issued and
  shown once. The old key stops working immediately.
- **Revoke access** the same way: regenerating is the revoke path (all-or-nothing per
  client, by design).
- **Verify the right key is in place** without re-revealing it: match the fingerprint on
  the hub against the one the companion shows, and use **Test connection** on the
  companion (below).

## On the client: wire up the companion

1. **Settings → Help Video Hub.**
   - **Hub URL:** the hub site's base URL (e.g. `https://hub.example.com`).
   - **API Key:** paste the client's key from the hub.
   - **Save Changes.**
   - Click **Test connection** — it should report *Connected as “Client Name”* with the
     assigned-video count and the key fingerprint. Confirm the fingerprint matches the
     hub.
2. Open the top-level **Help Videos** menu. The companion calls the hub, caches the
   result for an hour, and shows a **two-pane player**: a category-grouped index on the
   left, one player on the right. Only the selected video's iframe loads, so a long list
   stays fast. Selecting a video swaps the player without a reload (and works without
   JavaScript — it just reloads to the chosen video).

## Test the round trip

- **Hub endpoint directly:**
  `GET https://hub.example.com/wp-json/hvh/v1/videos` with header `X-HVH-Key: <key>`
  (or `?key=<key>` for a quick browser test) returns a JSON array of *only* that
  client's videos. `GET …/hvh/v1/status` returns the client name + fingerprint. A wrong
  or missing key returns **401**.
- **Companion page:** the assigned Loom video appears and plays. Change the assignment
  on the hub; it updates on the client within an hour (or immediately if you delete the
  `hvh_companion_videos` transient).

## How it works (quick map)

**Hub** (`help-video-hub/`)
- `includes/cpt.php` — `hvh_video` and `hvh_client` post types (private, admin-only).
- `includes/taxonomies.php` — the `hvh_collection` taxonomy on videos (both the
  assignment primitive and the client-side display grouping), using WordPress's native
  term UI. Videos assigned directly to a client show under an "Additional Videos" section.
- `includes/oembed.php` — registers the Loom oEmbed provider and, on save, resolves each
  video URL to a cached embed src + thumbnail + title + duration (falls back to the raw
  URL if oEmbed fails).
- `includes/keys.php` — key generation, HMAC hashing + fingerprint, hashed lookup, and a
  one-time migration of legacy plaintext keys.
- `includes/domains.php` — records the distinct domains each key is used from (from the
  `X-HVH-Site` header) and shows them on the client screen.
- `includes/meta-boxes.php` — video fields (provider/URL/description, with resolved
  preview) and client fields (show-once key, regenerate, collections, extra videos).
- `includes/rest.php` — `GET /wp-json/hvh/v1/videos` and `/status`, authenticated by the
  client key. Resolves the client's collections + extras and returns them ordered by
  category, then admin order, then title.

**Companion** (`help-video-hub-companion/`)
- `includes/connection.php` — authenticated hub requests (sending `X-HVH-Site`), cached
  video pull (transient + durable backup), the connection test, and the iframe domain
  allowlist.
- `includes/settings.php` — Settings-API page (`hvh_hub_url`, `hvh_companion_api_key`),
  the key fingerprint, and **Test connection**.
- `includes/videos-page.php` — the two-pane player (category index + single player),
  server-selected via `?hvh_video=ID`.
- `assets/companion-player.js` — progressive enhancement: swaps the player without a
  reload, manages focus/`aria-current`, deep-links via the URL.
- `assets/companion.css` — the two-pane layout and responsive 16:9 embed.

## Notes & deferred items

- **Paste the Loom share link** on the hub — the hub resolves it to a clean embed +
  thumbnail. A direct embed URL still works (used as-is if oEmbed can't resolve it).
- **Iframe domain allowlist:** the companion only renders iframes whose host is on an
  allowlist (`loom.com`, `youtube*.com`, `vimeo.com`, `wordpress.tv`, …), extensible via
  the `hvh_companion_allowed_embed_hosts` filter. This is the guardrail that stops even a
  compromised hub from injecting an arbitrary frame.
- **Domain visibility is self-reported** (the companion sends its own `home_url()`), so
  treat the recorded domains as a casual-misuse hint, not hardened evidence.
- **Loom only (officially).** The `provider` field is stored but not branched on; other
  providers' URLs happen to resolve/render too.
- **Local SSL:** the companion relaxes SSL verification only when
  `wp_get_environment_type()` is `local` (for self-signed dev certs). Staging and
  production keep verification on.
- Each video shows under a single display category for predictability; multi-category
  display is intentionally not done yet.
- Still deferred: multiple first-class providers, GitHub-releases auto-updates, and
  analytics. See the design brief's MVP list.
