# AGENTS.md

Instructions for AI coding agents working in **figma-wp-blueprint** projects.
Codex reads this file directly. Claude Code reads `CLAUDE.md`, which imports it,
so there is a single source of truth.

Do not add AI attribution to commits or pull requests, including AI
`Co-Authored-By` trailers or generated-by signatures. Preserve genuine human
attribution. See
[Commit and PR attribution](blueprint/context/ai-interaction.md#commit-and-pr-attribution)
for optional tool settings.

## What this is

**figma-wp-blueprint** turns a Figma design into a pixel-perfect custom WordPress
theme:

- **Design:** Figma URLs, read through the Figma REST API by a local helper
  script (no MCP server needed)
- **Theme:** classic PHP theme, no page builder
- **Fields:** `stack.fields` in `blueprint/config.json`: `acf-pro` (Flexible
  Content page builder, options page, CPT fields), `scf` (the same with the free
  Secure Custom Fields plugin), or `native` (the same editing
  model from a small field engine inside the theme, no plugin)
- **Content types:** Custom Post Types and taxonomies registered in the theme
- **Styling:** `stack.styling`: `css` (pure CSS with custom properties) or
  `tailwind` (Tailwind CSS v4), both from tokens extracted from Figma
- **Behavior:** vanilla JavaScript, no jQuery
- **Local environment:** LocalWP

It is built on the AI Blueprint workflow layer: one feature at a time, behind
review gates, with every spec archived under `blueprint/history/`.

The Git repository root is the theme folder inside the LocalWP site
(`app/public/wp-content/themes/<theme-slug>/`). Run
`npx figma-wp-blueprint init` in that folder to add the workflow files
(`AGENTS.md`, `CLAUDE.md`, `.claude/`, `.agents/`, `blueprint/`), then run
`/onboard`. Exclude them from the production theme upload (see Commands).

## Proportional engineering

Build for established requirements, not hypothetical scale, threats, or future
flexibility. Reuse existing code, WordPress core APIs, ACF features, and native
browser features before adding machinery.

- Unknown scale or extensibility defaults to the smaller reversible design. Do
  not infer enterprise, multi-tenant, hostile-user, or compliance requirements.
- Derive trust and data-integrity boundaries from actual reachability: forms,
  AJAX and REST handlers, user input, capabilities, nonces, destructive
  operations, payments, secrets, and sensitive data.
- Ask only when an unknown materially changes behavior, content structure,
  persisted data, a real security boundary, or cost. Otherwise choose the
  simplest WordPress-native implementation.
- Add a plugin, library, abstraction, or configuration surface only for a current
  requirement.
- Simplicity never removes escaping, sanitizing, nonces, accessibility, explicit
  security requirements, or project rules.

## Read these when relevant

- `blueprint/config.json` - deterministic project workflow settings
- `blueprint/context/project-overview.md` - the project's source of truth
- `blueprint/context/coding-standards.md` - read before changing code
- `blueprint/context/ai-interaction.md` - read when running the workflow
- `blueprint/context/current-feature.md` - the one feature or fix being built
- `blueprint/design/design-system.md` - Figma tokens, breakpoints, and the section
  inventory, written by `/figma`

Reuse relevant context already loaded in the session. Skills load these files on
demand.

## Project configuration

`blueprint/config.json` is the user-owned, machine-readable workflow policy.
Workflow skills read the relevant settings before acting. A missing file means
built-in defaults. An invalid file falls back to defaults for read-only status
reporting, but commands that change files stop and point to `/status`.

Configuration can make review or verification stricter and can tune branch
names. It never grants permission to commit, merge, push, deploy, publish, send,
delete data, waive a failing check, or accept a finding.

`stack.fields` (`acf-pro`, `scf`, or `native`) and `stack.styling` (`css` or `tailwind`)
select the recipes. A missing `stack` means `acf-pro` and `css`. `/onboard` sets
them; changing them after sections exist is a migration, not a setting.

`qualityGates.regular` controls which checks run without being asked: `audit` (default
`when-sensitive`), `check` (default `manual`), and `tryGuide` (default
`when-testable`). `git.landing` (`local-merge` or `pull-request`) controls how
`/complete` offers to land finished work. `workflow.stepReview` (`feature` or `every`)
and `workflow.checkpointCommits` (`disabled` or `enabled`) control review pauses during
`/implement`.

## Workflow

Build one feature or fix at a time, behind review gates. Skills live in
`<skill>/SKILL.md` under `.claude/skills/` for Claude Code and `.agents/skills/` for
Codex. They are AI chat commands, not terminal commands.

These docs write commands the Claude Code way, such as `/figma` and `/feature`.
In Codex, type `$figma` and `$feature` instead, and use the `$` form when telling
the user what to run next. Codex's own `/status` and similar commands are
unrelated.

```text
once per site:      /onboard  ->  /figma <url>  ->  approve the plan
for each feature:   /feature  ->  /implement  ->  /complete
```

- `/onboard` confirms LocalWP, the theme folder, and the Figma token, and asks for the
  field and styling choices.
- `/figma <url>` writes `blueprint/design/design-system.md` (tokens, breakpoints, fonts,
  section inventory, post type candidates) and reference screenshots, proposes the
  build plan, and writes the project overview once the plan is approved.
- `/feature` specs the next build-plan item. Feature 1 is normally the theme foundation:
  skeleton, tokens, header, footer, and page builder.
- `/implement` builds it with the recipes below, fills the page with the Figma content,
  and measures it against Figma at every breakpoint.
- `/complete` runs the final checks, archives the spec, and asks before it commits and
  merges.

### Commands when needed

- `/fix` - find the cause of a bug and spec the repair, a small unplanned change, or
  undoing a finished feature
- `/status` - where the project stands, what comes next, and whether the setup is healthy
- `/seed` - fill the local site with the Figma copy, images, menus, and settings from
  `blueprint/seed/*.json`, leaving edited content alone
- `/pixel-check` - compare a rendered page with its Figma frame at each breakpoint and
  report measured differences, read-only
- `/check` - prove the current spec against the running site; `/check guide` explains how
  to try it by hand
- `/audit` - review code for security, quality, performance, and tests, with WordPress
  escaping, nonce, sanitizing, and query checks; records findings in
  `blueprint/context/findings.md`
- `/seo-check` - check rendered pages against on-page SEO rules, read-only

### Recipes

`/feature` and `/implement` follow these for the matching steps. Follow them too when the
user asks for such a change directly in chat:

- `wp-theme` - the classic theme skeleton: `style.css`, `functions.php`, `inc/`, enqueue,
  fields setup, page builder loop, header, footer, base CSS
- `section` - one Figma section as a page builder layout: fields, template part, styles,
  and optional vanilla JS
- `acf` - ACF field groups as local JSON in `acf-json/` (`stack.fields: acf-pro` or `scf`)
- `fields` - plugin-free fields in `inc/fields/` (`stack.fields: native`)
- `cpt` - a Custom Post Type with its taxonomies, templates, and fields

Questions, ideas, and "how does this work" need no command. Answer them from the actual
code without changing files.

## Required tools

- **LocalWP** with the site running and `WP_DEBUG`, `WP_DEBUG_LOG`, and
  `WP_DEBUG_DISPLAY` set in `wp-config.php` for local development
- **ACF Pro** (`stack.fields: acf-pro`) or **Secure Custom Fields** (`scf`) installed
  and active on the local site, never both. ACF Free is not enough: it has no Flexible Content,
  Repeater, Clone, or options page
- **npm** only with `stack.styling: tailwind`
- **Figma personal access token** (one-time): figma.com > Settings > Security >
  Personal access tokens, scope **File content: read-only**. Put it in `.env` at
  the theme root as `FIGMA_TOKEN=...` (`.env` is git-ignored). After that, every
  skill takes plain Figma URLs. The helper is
  `node .claude/skills/figma/scripts/figma.mjs` (Node 18+, no dependencies);
  run it with `check` to test the token. The Figma account that owns the token
  needs view access to the file.
- **WP-CLI** for `/seed`, included in LocalWP's **Open site shell**
- **Browser automation** for `/pixel-check` and `/check`, such as the Playwright
  MCP server: `claude mcp add playwright -- npx @playwright/mcp@latest`
  in Claude Code, or `codex mcp add playwright -- npx @playwright/mcp@latest` in
  Codex
- **Network access** for the Figma helper and local site checks. Codex may block
  it in its sandbox; request approval rather than skipping the check
- **Node.js 18+** for the helper scripts
- **PHP CLI** on `PATH` for `php -l` (use LocalWP's **Open site shell** if the
  system has no PHP)

## Commands

Set by `/onboard` for the real site. Defaults:

- Local site: `http://<site>.local` (start it from the LocalWP app)
- Admin: `http://<site>.local/wp-admin`
- Debug log: `../../debug.log` (relative to the theme folder)
- Verify: `find . -name "*.php" -not -path "./vendor/*" -not -path "./node_modules/*" -print0 | xargs -0 -n1 php -l | grep -v "No syntax errors"; find acf-json -name "*.json" 2>/dev/null | while read -r f; do php -r "json_decode(file_get_contents('$f')); exit(json_last_error() ? 1 : 0);" || echo "Invalid JSON: $f"; done`
  (passes when it prints no error). With `stack.styling: tailwind`, `/onboard` adds
  `npm run build &&` to the front
- Package theme: zip the theme folder excluding `AGENTS.md`, `CLAUDE.md`,
  `.claude/`, `.agents/`, `blueprint/`, `.env`, `.git/`, and with Tailwind also
  `node_modules/`, `package.json`, `package-lock.json`, and `assets/css/src/`

There is no unit test runner. The only build step is the Tailwind CLI, when
`stack.styling` is `tailwind`. See the Testing section of
`blueprint/context/coding-standards.md` for the evidence each step needs.
