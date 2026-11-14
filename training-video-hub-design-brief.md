# Training Video Hub — Design Brief

*Living draft. Decisions here are provisional and meant to seed a future Claude Code prompt, not to be built yet.*

## Purpose

Replace the WP101 plugin with a self-controlled system for managing and distributing client training videos. WP101 has stagnated under its current owner (broken video selection, broken custom-video organization, stale content) and the annual cost no longer justifies it.

The goal: a central place to upload, organize, and assign training videos that then appear in each client's WordPress admin — fully under my control, manage-once / propagate-everywhere.

## Architecture

A **hub** WordPress site (mine) where videos are catalogued, organized, and assigned. A lightweight **companion plugin** on each client site that pulls *its* assigned list from the hub, caches it, and renders the videos in the client's admin.

- The hub *manages and distributes*. It does **not** host video files.
- Video hosting lives elsewhere (Loom now, possibly Bunny Stream later). Each catalog entry stores a provider + an embed reference, not the file — so the hosting choice is a per-video field, not an architecture decision.

## Scope boundaries (v1)

- **Care-plan clients only** for now (a known, bounded set of sites I already manage via WP Umbrella). Extending to non-care-plan clients later only changes who gets a key — not the design.
- **Scale:** ~77 custom videos + ~30–60 core training videos (≈110–140 catalog entries total); ~40 client domains across the care-plan clients. Comfortably small — see storage model.
- Not building immediately. This is design thinking ahead of need.

## Data & storage model

**Native WordPress constructs — zero custom tables.** At this scale (~140 videos, ~40 clients), custom tables earn nothing and cost hand-written CRUD, admin UI, schema, and migrations. Everything maps to native:

- **Video** → `hvh_video` custom post type. One post per video, referenced by ID everywhere else (stored once).
- **Category** → `hvh_category` taxonomy. Display grouping in the client admin ("Getting started," "Pages & posts," "Media"). Free term-management UI.
- **Collection** → `hvh_collection` taxonomy term. Makes the reference model fall out: tag videos into "Core onboarding," assign a client that term, query its videos.
- **Client** → `hvh_client` custom post type. Stores (as post meta): the API key, the assignment (collection term IDs + per-client excluded video IDs + extra video IDs), and the list of domains seen using the key.

**CPT does not lock UI to the block editor.** Storage and UI are orthogonal. Register with `editor` support stripped (or use `use_block_editor_for_post_type`), then put any UI on top — custom meta-box forms, or fully bespoke admin pages (`add_menu_page`, `WP_List_Table`, or a small React/Vue app on the REST endpoints the CPT already exposes). The CPT just hands you the data layer, REST API, `WP_Query`, meta, and capabilities for free.

**Assignment — by reference, not by copy.** A client is *subscribed* to one or more collections rather than handed a duplicate. Updating a collection once updates every client referencing it — the whole reason for a hub. Cloning lists into each client would defeat it (a stale core video would mean editing N clients instead of one).

So a client = (referenced collection(s)) − (per-client excluded videos) + (per-client custom extras, e.g. their Looms). Assigning a collection brings in all its videos, but you can flip off one or two for a specific client. A "custom" video is just a `hvh_video` that lives only in one client's extras; a video can be referenced by any number of clients.

**Store the deltas, not the resolved set.** The client record holds collection IDs + excluded video IDs + extra video IDs (all small meta arrays). The endpoint resolves the list at request time: union of the assigned collections' videos, minus exclusions, plus extras. This is what preserves manage-once — add a 7th video to Core onboarding and every client with that collection on gets it automatically, unless they've specifically excluded it. Still no custom table.

**Categories vs collections** are different jobs that both feel like "grouping": categories = display structure in the client admin; collections = who-sees-what assignment.

**Clone** is for *authoring* — "make a new collection like this one, then I'll tweak it" — an intended fork, not an assignment mechanism.

## Access, keys & multi-domain

**One key per client, not domain-bound.** Whoever holds the key gets that client's list, from any domain. The key identifies the client, not the install.

- This makes **live → staging seamless by design**: a clinician on staging wp-admin has a valid key, same videos appear. No special multi-domain handling, no domain whitelisting (which would fight this — staging URLs change, preview/local environments come and go).
- Since staging is usually a DB clone of live, the staging companion **inherits the working key automatically** — clone the site, zero reconfiguration.
- **No per-site keys.** Declined. The upgrade path exists if ever needed (WP101's account-key → per-site-public-key model proves it works), but it isn't needed here.

**Domain visibility (passive).** The companion reports its own site URL (`home_url()`) on each request; the hub records distinct domains + last-seen against the client. Gives the useful part of per-site tracking with none of the machinery.

- Store the *distinct domains seen* as a small meta array on the client — not a full request log (that's append-heavy and would justify a table; overbuild for now).
- **Caveat:** the reported URL is self-reported and spoofable, so treat the list as a signal for spotting *casual/accidental* misuse ("why is this key calling from a domain I don't recognize?"), not hardened evidence.

**Revoke = regenerate the key.** All-or-nothing per client (accepted tradeoff of the single-key model). The domain list tells you *when* to pull it.

**No separate login layer.** Videos render inside wp-admin, which already gates access to logged-in WordPress users — a second login buys little. Dropped.

## Hub UI / information architecture

Three distinct homes, matching the data model. Records never "live" inside a client page — they're shared, so they live in a central library that the client page only *references*.

- **All Videos (library)** — the `hvh_video` CPT list. Where records are created and edited (title, provider, embed URL, description) and grouped into collections. The source of truth.
- **Collections** — the videos' taxonomy, managed alongside the library (like Categories under Posts). Create/name collections and see membership here. The client page only consumes collections; it doesn't define them.
- **Clients → single client view** — one page per client (no global "edit everyone" screen with a dropdown). Shows the client's key, domains seen, and assignment. Assignment is mostly **collection toggles** (Core onboarding ✓) plus a short list of **per-client custom videos**. Each assigned collection expands to its member videos, each with its own toggle — so you can bring in a whole collection and still switch off one or two for that client. Lighter than a full catalog because most videos arrive via a couple of collection switches.

Menu shape ≈ **Help Videos** (All Videos · Collections) · **Clients** · **Settings** — just the two CPTs and the taxonomy. (The companion shows the same to clients under a **Help Videos** menu; the early mockups still read "Training Videos" — a label-only difference, the build uses "Help Videos".)

**Convenience:** an "Add a custom video for this client" button on the client page creates a library record *and* assigns it in one step (custom Looms are usually made for one client), without leaving the client's context. The record still lands in the library.

## Companion interaction

- Videos shown as a **grouped card gallery** (by category), not a flat list — friendly for non-technical clients, with a reassuring intro and search.
- Clicking a card opens a **modal/lightbox player** (the native wp-admin pattern — media library is already a modal): large player, title, provider badge, runtime, and the description beneath. Close returns to the gallery in place.
- The **description** is shown two ways from one field: a tight one-liner on the card, the fuller version in the modal. (If richer step-by-step instructions are ever wanted, that field graduates to a rich/block editor and the layout would shift to a detail view — explicitly deferred; not the first implementation.)

## Embedding

- Provider-agnostic. The provider field tells the renderer how to embed: oEmbed where the provider supports it, templated iframe where it doesn't.
- Core knows YouTube / Vimeo / WordPress.tv. Loom likely needs explicit registration (`wp_oembed_add_provider`). Bunny Stream may not expose oEmbed at all → iframe from stored ID. Confirm per provider as each is added.
- **Resolve embeds on the hub**, ship clean markup down. Then provider registration lives in one place, client sites never call out to video providers, and the companion just renders what it's handed — simpler and more reliable.
- **Domain allowlist on the companion**: only render iframes pointing at known video-host domains. Cheap (≈ a single check) and the one guardrail that keeps even a bad day on the hub from injecting arbitrary script into every client admin. Keep this even in the smallest build.
- **Thumbnails come free with oEmbed.** The same oEmbed response used to resolve the embed includes a `thumbnail_url` (Loom, Vimeo, WordPress.tv all return one; YouTube has a predictable `img.youtube.com/vi/{id}/…` pattern; Bunny exposes thumbnails on its CDN). The hub captures and stores that URL during resolution; the hub admin and companion hotlink it from the provider CDN — no image storage. Fallback when none is returned (or the image fails): a colored block derived deterministically from the video ID, so it's stable per video. Real thumbnail → else generated block, never a broken-image icon.

Thumbnail placement: real thumbnails in the library, the companion gallery, and a client's custom-video list. Inside the expanded collection rows on a client page, use **name + runtime only** (no thumbnail) — that list is a fine-tuning checklist where the title carries the decision and tightness matters.

## Transport & auth

- Companion **pulls** from the hub (hub never authenticates *into* client sites — safer trust direction).
- **Custom token-gated REST/JSON endpoint** on the hub, not native Application Passwords. Application Passwords grant a full user's capabilities with no way to scope down; a purpose-built endpoint returns only that client's assigned list and exposes exactly what I choose.
- One key per client (see Access section), looked up server-side to resolve that client's list. Companion stores only hub URL + key.
- Cache on the client (transient + stale-while-revalidate) so the client admin doesn't break if the hub is briefly down.
- **Blast radius is small**: the payload is read-only training-video metadata. A leaked key exposes one client's list of titles + embed URLs. Low sensitivity.

**Payload per video:** title, description, hub-resolved embed markup, category/collection grouping + sort order (so the companion renders tidy sections, not a flat list).

## Update distribution

- Use the Plugin Update Checker pattern: the companion tells WordPress to check an external source, so updates appear in the normal Updates screen and **WP Umbrella manages them like any other plugin**.
- **v1: GitHub public releases** as the update source — lowest effort, standard, and fine because a well-built companion has no secrets in code (the per-client key lives in the client DB, entered via settings).
- Fallback: self-host the update metadata + zip on the hub if I later want the code private / consolidated.
- This update channel is a code-delivery pipe onto every client site → HTTPS, locked to me only (GitHub repo permissions handle this).
- ~40 installs is exactly the scale where the auto-update channel pays off; hand-updating 40 sites would be miserable.
- First install of the companion is per-site (manual); after that, updates flow automatically through the normal Updates screen.

## Phase 2 (no new architecture)

Replace WP101's core training content with WordPress.org / WordPress.tv tutorial videos. These are just more catalog entries with embed URLs — embedding, not redistribution, so no licensing problem. The model absorbs this for free.

## Prior art — WP Help (the one close precedent)

The video-specific tools (WP101, Video User Manuals) are all SaaS content libraries. The free self-hosted video plugins (Easy Support Videos, Video Dashboard) are single-site only — configured by hand per client, no central management. The one self-hosted plugin that proves the hub-and-spoke architecture is **WP Help** by Mark Jaquith (a WordPress lead developer):

- Free / GPL, ~10K installs, CPT-powered, displays hierarchical docs inside wp-admin. Source on GitHub (`markjaquith/wp-help`).
- **Has the sync we want:** a destination install pulls documents from a source install and keeps them auto-updated — including additions, deletions, renames, re-parenting. It even rewrites internal admin links to be local on the destination.
- So a self-hosted source → subscriber content sync into wp-admin is a *solved, proven* pattern — by a core dev.

**Two gaps keep it from being a drop-in:**
1. Document-centric, not video-centric (no provider/embed model, no per-video curation UI).
2. Appears to mirror the *whole* source to each destination rather than per-client curation — confirm exact granularity in its code, but the description reads like full mirroring.

**Takeaway:** the genuinely novel part of this build is narrow. Spoke-side rendering is solved (crib from Easy Support Videos / Presto Player; Presto Player supports Bunny Stream natively). Hub→spoke sync is solved (WP Help's GPL code is a reference implementation to study, not reinvent). What's left to actually build is the **per-client curation / assignment layer** — exactly the thing WP101 charges for and nothing self-hosted offers.

## MVP cut vs. deferred

**In the smallest useful build:** catalog CPT, collections, assignment by reference + per-client extras, category display grouping, single-key token-gated endpoint, domain visibility list, cached companion render, domain allowlist, GitHub-releases updates.

**Deferred / cuttable:** clone-to-new-collection convenience, per-site keys, full request logging, watch tracking & analytics, playlists, progress state, SSO, direct upload with transcoding.

## Open questions

1. Per-provider oEmbed support (Loom, Bunny Stream especially).
2. Whether to ever extend beyond care-plan clients (changes nothing structural, but affects key issuance UX).

## Settled since first draft

- Native constructs, zero custom tables.
- CPT storage does not constrain admin UI.
- Reference (not copy) assignment confirmed; clients are not independently-editable copies.
- One key per client, not domain-bound; staging works for free; no per-site keys.
- Passive domain visibility + regenerate-to-revoke; no separate login layer.
