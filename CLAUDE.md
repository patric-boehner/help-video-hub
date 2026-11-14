# CLAUDE.md — Help Video Hub

Guidance for Claude Code working in this repo. This file covers **how** to build.
For **what** we're building and **why**, read the design docs (below) — don't duplicate
their content here.

## Skills — use them (not training memory)

WordPress and the web platform move faster than any model's training data. Before writing
or reviewing code, consult the relevant skills available in this environment and follow
their guidance over recalled patterns:

- **`wp-plugin-development`** — architecture, hooks, activation/uninstall, Settings API,
  data storage, cron, and plugin security guardrails. Use for any hub/companion PHP work.
- **`wp-rest-api`** — registering routes, permission callbacks, schema/validation,
  authentication. Use for the hub endpoint.
- **`wordpress-router`** — to classify the repo and route to the right WP workflow/skill
  when unsure which applies.
- Other WP skills as the work calls for them: `wp-wpcli-and-ops`, `wp-performance`,
  `wp-playground` (disposable test installs), `wp-phpstan`, `wp-block-*` /
  `wp-interactivity-api` (only if/when we add blocks — not for the procedural POC).
- **`modern-web-guidance`** — **MANDATORY first step for any HTML/CSS/client-side JS.**
  Within it, always consult:
  - **`modern-web-guidance:guides:accessibility:accessibility`** for accessible markup,
    focus, and screen-reader patterns (we require WCAG AA+).
  - **`modern-web-guidance:guides:security:security`** for web security practices on
    anything rendered to a browser (iframes, embeds, output).

If a skill's guidance conflicts with this file, prefer the skill for technical specifics
and tell the user.

## Project docs (source of truth for scope & architecture)

- [development-notes.md](development-notes.md) — the owner's plugin-development
  philosophy and standards. **This is the authority on coding style.** When this
  CLAUDE.md and that doc seem to disagree, that doc wins; tell the user.
- [training-video-hub-design-brief.md](training-video-hub-design-brief.md) — the full
  hub-and-spoke product vision (catalog, collections, by-reference assignment, keys,
  domain visibility, auto-updates). Read before any architecture decision.
- [training-video-hub-poc-prompt.md](training-video-hub-poc-prompt.md) — the thin
  proof-of-concept spike scope and its hard "out of scope" list.

Read these before proposing or building anything. Do not invent scope they don't cover —
ask instead.

## What this is

A hub-and-spoke WordPress training-video system across **two plugins**: a **hub** that
catalogs and assigns videos, and a **companion** that pulls a client's assigned list and
renders it in wp-admin. The hub distributes; it does not host video files.

## Core truth (evaluate every decision against this)

**Manage once on the hub, propagate everywhere — so that distributing and updating client
training videos is effortless and stays under our control.** Every feature, UI choice, and
tradeoff should make that loop simpler and more reliable. If something complicates the
manage-once / appears-everywhere flow, fights WordPress to do it, or adds control we don't
need, it's probably wrong — reconsider or ask. When in doubt, this is the north star.

## Naming & prefix

- **Prefix everything with `hvh_`** (Help Video Hub) — functions, hooks, options,
  meta keys, transients, text domain. Never use unprefixed/generic names.
- Examples: `hvh_register_video_cpt()`, `hvh_enqueue_admin_assets()`, option
  `hvh_hub_url`, meta `hvh_embed_url`, transient `hvh_companion_videos`, REST namespace
  `hvh/v1`, request header `X-HVH-Key`.
- Text domain: `help-video-hub` (hub) / matching domain for the companion.

## Core conventions (from development-notes.md — follow exactly)

**Work with WordPress, not against it.** Use core features, hooks, the template
hierarchy, and conventions as intended. If WordPress already solves it, use that —
don't reinvent it. Native constructs over custom tables (CPTs, taxonomies, post meta,
options, transients).

**Procedural PHP, not OOP.** Plain functions hooked to actions/filters. No classes for
plugin logic. Each function does one thing; keep them ~20–30 lines.

**No frameworks. Vanilla everything.**
- CSS: plain CSS in separate files (no preprocessors, no Tailwind/Bootstrap, no
  CSS-in-JS). Use CSS custom properties for repeated values; no hardcoded colors/spacing.
- JS: vanilla, in separate files, enqueued (never inline). No jQuery. React only if it's
  a native WordPress component that can't reasonably be done in vanilla JS.

**Hook everything properly.** Don't execute at file scope — register on the right action
with clearly named, prefixed callbacks. Use priorities only when order matters. Filter
WordPress defaults only when they conflict with the design system or accessibility;
otherwise let WordPress handle it.

**WordPress Coding Standards** for naming, formatting, and inline docs.

## Security (non-negotiable)

- **Sanitize input** (`sanitize_text_field()`, `esc_url_raw()`, etc.).
- **Escape output** at the point of output, every time (`esc_html()`, `esc_attr()`,
  `esc_url()`).
- **Nonces** on every custom form / state-changing request.
- **Check capabilities** before any admin action.
- Cross-site trust direction: the **companion pulls** from the hub; the hub never
  authenticates into client sites. The hub endpoint is token-gated (per-client key),
  not Application Passwords.
- When rendering embeds on a client, only allow iframes pointing at known video-host
  domains (allowlist) — see the design brief.

**Handle the site/API key connection and storage appropriately.** The per-client key is
the credential that gates the whole sync — treat it with care end to end:
- On the hub: generate it with a strong source (e.g. `wp_generate_password()` without
  special chars), look it up server-side, never expose other clients' keys, and make
  rotation/regeneration possible.
- In transit: HTTPS only; pass the key in the request header (`X-HVH-Key`), not in URLs
  or logs (query-string keys are only acceptable for local POC testing, never in
  production paths).
- On the companion: store the hub URL + key as plugin options, sanitize on save, and
  never echo the stored key back into page output. Guard the settings form with a nonce
  and a capability check.
- Fail safe: a bad/missing key returns `401` and reveals nothing about valid keys or
  other clients.

## Accessibility (WCAG AA minimum, AAA preferred)

Semantic HTML, full keyboard access, visible focus states, screen-reader context where
visual-only cues exist, alt text, sufficient color contrast. Text must be easy to read.

## Admin UI

**Start by following WordPress as closely as possible.** The initial admin design should
lean on what WordPress already provides — standard admin menu/submenu pages, the Settings
API, `WP_List_Table`, meta boxes, core admin **CSS classes** (`wrap`, `notice`,
`button button-primary`, `form-table`, etc.) and existing admin components. Do **not**
reinvent layout, styling, or controls that core already ships. Custom CSS/JS is a later,
deliberate layer for genuine gaps — not the starting point. Make it look and feel like
native wp-admin first; refine only where there's a real need.

- Admin notices go **after** the `<h1>`, kept inside the page header wrapper so
  WordPress's JS doesn't relocate them. Clean notice query params out of the URL after
  display. (Full pattern, incl. grid placement, is in development-notes.md.)
- Give editors sensible defaults and a clear path — no blank screens or empty results
  that leave them guessing. Expose few options, not every setting.

## Performance

- Conditional asset loading — only enqueue what a given screen needs; editor assets
  separate from front-end.
- Load JS in the footer where possible; keep it minimal.
- Companion caches the hub response in a transient and, on failure, serves a durable
  backup (stale-on-failure) so the client admin still works if the hub is briefly down.
  On transient expiry it does a synchronous blocking refetch; the backup is served only
  if that refetch fails (there is no background revalidation).
- Simple, shallow CSS selectors; let browsers cache separate CSS/JS files.

## Comments

Explain **why**, not what. Document each function's purpose briefly; comment non-obvious
logic only.

## Guardrails for Claude

- Respect the POC's "out of scope" list as **hard constraints** when working on the POC.
- Don't add frameworks, classes, build tooling, or extra settings without being asked.
- When a decision isn't covered by the docs, ask rather than assume.
- Build it like you'll maintain it in two years — clear, simple, explainable.
