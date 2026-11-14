# Claude Code Prompt — Training Video Hub (Proof of Concept)

*Paste this into Claude Code. It is deliberately scoped to a thin spike. Read the "Out of scope" section as hard constraints, not suggestions.*

---

## Objective

Build a **proof of concept** for a hub-and-spoke WordPress training-video system, as **two separate plugins**. The POC exists to prove one loop works end-to-end:

> A hub site holds videos and clients (each client has an API key and a set of assigned videos). A companion plugin on a separate client site authenticates with its key, pulls *only that client's* assigned videos, and renders them inside wp-admin.

Prioritize a working spine over completeness. Use standard, idiomatic WordPress patterns. Do not build anything in the "Out of scope" list, even if it seems helpful.

## Plugin 1 — Training Video Hub (`training-video-hub`)

Lives on my site. Manages the catalog and the clients, and exposes the data over a REST endpoint.

**Custom post type `tvh_video`** (label: "Training Videos"):
- Title (native).
- Meta `tvh_provider` — string, for the POC just `loom` (a select with a single option is fine).
- Meta `tvh_embed_url` — the full embed URL (e.g. a Loom `https://www.loom.com/embed/{id}` URL).
- Description — use the post excerpt or a simple textarea meta `tvh_description`.
- A minimal meta box on the edit screen for the two/three meta fields. Default editor is fine; no custom admin UI beyond the meta box.

**Custom post type `tvh_client`** (label: "Clients"):
- Title = client name (native).
- Meta `tvh_api_key` — auto-generated random key on first save if empty (e.g. `wp_generate_password(32, false)`); shown read-only on the edit screen so I can copy it.
- Meta `tvh_assigned_videos` — array of `tvh_video` post IDs. For the POC a simple multi-select or a comma-separated text field of IDs is acceptable.

**REST endpoint** — register with `register_rest_route`:
- Route: `GET /wp-json/tvh/v1/videos`
- Auth: read the key from request header `X-TVH-Key` (also accept `?key=` for easy testing).
- Behavior: find the `tvh_client` whose `tvh_api_key` meta matches (meta query). If none, return `401`. Otherwise return a JSON array of that client's assigned videos, each: `{ "id", "title", "description", "provider", "embed_url" }`.
- Permission callback returns `true` (the key check happens inside the handler); no other auth.

## Plugin 2 — Training Video Hub Companion (`tvh-companion`)

Lives on a client site. Pulls and renders.

- **Settings page** (under Settings): two fields stored as options — `tvh_companion_hub_url` and `tvh_companion_api_key`. Use a nonce on save and sanitize inputs.
- **Admin page "Training Videos"** (top-level menu item): on load, call `{hub_url}/wp-json/tvh/v1/videos` with the key in the `X-TVH-Key` header using `wp_remote_get`.
  - Cache the successful JSON response in a transient (`tvh_companion_videos`, ~1 hour). If the request fails, fall back to the cached value if present; otherwise show a clear "couldn't reach hub" message.
  - Render each video as a titled section with its description and an `<iframe>` whose `src` is `embed_url` (responsive 16:9 wrapper is fine).

## Provider scope

Implement **Loom only** for the POC (store and render the embed URL directly as an iframe). Keep the `provider` field in the data model but don't branch on it yet.

## Out of scope — do NOT build

Collections / taxonomies; per-client video curation beyond the simple assigned-IDs list; domain tracking or visibility; domain allowlist / iframe sanitization hardening; hub-side oEmbed resolution; multiple providers; auto-update / plugin-update-checker / GitHub releases; custom React/Vue admin UI; user-role gating beyond WordPress defaults; phase-2 WordPress.tv core videos; analytics, playlists, progress tracking; per-site keys. These are intentionally deferred.

## Deliverables

- Two installable plugin folders, each with a proper header and text domain.
- A short `README.md` with: how to install both, how to create a video and a client on the hub, where to copy the client's API key, and how to wire up the companion to test the two-site round trip.
- Basic sanitization/escaping on the few inputs and nonce on the settings form. Nothing beyond that.

## Done when

1. On the hub I can create a `tvh_video` (Loom embed URL) and a `tvh_client` that auto-generates a key, then assign the video to the client.
2. `GET /wp-json/tvh/v1/videos` with that key returns JSON of only that client's videos; a wrong/missing key returns 401.
3. On a separate install, entering the hub URL + key and visiting "Training Videos" renders the assigned Loom video as a playable embed, served from the live pull and cached in a transient.

Keep it minimal and readable — this is a spike to validate the spine, not the product.
