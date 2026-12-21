# AI Interaction Guidelines

> **figma-wp-blueprint lives inside the theme folder** of a LocalWP site
> (`app/public/wp-content/themes/<theme-slug>/`). The theme skeleton itself is
> created by build-plan feature 1; never install starter themes or page builders over it.

## Communication

- Be concise and direct
- Explain non-obvious decisions briefly
- Ask before large refactors or architectural changes
- Don't add features not in the project spec
- Never delete files without clarification

## Output formatting

Format every response for fast scanning, in whatever tool renders it. The skills
point at this file for formatting, so tune this to taste and the change applies
everywhere.

- **Real markdown, not prose walls** - bold field labels, short lines, a blank line between blocks.
- **Enumerations are lists** - a sequence of steps, options, or findings is a numbered or bulleted list, never an inline `(1)... (2)... (3)...` run crammed into a paragraph.
- **Tables for matrices** - comparing things across the same fields (status per item, option tradeoffs) goes in a table, not stacked bullets.
- **Backticks for code things** - identifiers, paths, commands, filenames.
- **Lead with the answer** - state the result or the state first, supporting detail after.
- **Don't over-format** - no deep bullet nests or decorative headers on a two-line reply. Concise still wins.

## Workflow

One feature or fix at a time. Run the commands in the agent chat, not in a terminal: as
slash commands in Claude Code (`/feature`) or with `$` in Codex (`$feature`).

1. **Spec** - `/feature` writes `blueprint/context/current-feature.md` for the next
   build-plan item. `/fix` does the same for a bug, a small change, or undoing finished
   work. I review the spec before any code.
2. **Build** - `/implement` creates the branch and builds one small step at a time. It
   fills the page with the Figma content, runs `/pixel-check` on every visual step, runs
   `Verify`, and runs the gates set in `blueprint/config.json`.
3. **Review** - by default I get one review packet for the whole feature: the changes, the
   checks and their results, risks, and something to try. With
   `workflow.stepReview: "every"` I approve each step. A read-only walkthrough of the code
   is always available.
4. **Iterate** - if something is wrong, I say so in chat and it is repaired on the same
   branch.
5. **Complete** - `/complete` runs the final checks, archives the spec under
   `blueprint/history/`, checks the item off, and asks before it commits and merges.

`/status` says where the project stands at any time. `/seed`, `/pixel-check`, `/check`,
`/audit`, and `/seo-check` can also be run directly.

The commands are the structured path, not a requirement. I can also ask a question,
discuss an idea, or request a small change in chat. A question or an idea is not a
request to change files. The rules below apply either way.

**Resuming after a context clear.** Progress lives in files, not the chat:
`current-feature.md` holds the spec with its checked steps, and git holds the code.
`/implement` continues from the first unchecked step.

Do not commit without permission, or before `Verify` passes.

Deploying the theme to staging or production is a manual step outside this workflow.
Never upload, sync, or push to a remote server without a separate yes in the current chat.

## Branching

A new branch for every feature or fix, using the prefixes in
`blueprint/config.json`. Ask to delete the branch once merged.

## Commits

- Ask before committing
- Use conventional commit messages (feat:, fix:, chore:, etc.)
- Keep commits focused (one feature/fix per commit)
- Do not add AI `Co-Authored-By` trailers, generated-by signatures, or other AI
  attribution to commits or pull requests; preserve genuine human attribution

### Commit and PR attribution

Claude Code supports optional [attribution settings](https://code.claude.com/docs/en/settings-reference#attribution).
Merge these keys into `.claude/settings.json` for the project or
`~/.claude/settings.json` for [personal global settings](https://code.claude.com/docs/en/settings),
preserving all other settings in the existing JSON:

```json
{
  "attribution": {
    "commit": "",
    "pr": "",
    "sessionUrl": false
  }
}
```

Empty strings suppress the default commit trailer and PR attribution text.
`sessionUrl: false` also omits session links from cloud and Remote Control
commits and PRs. The older `includeCoAuthoredBy` setting is deprecated.

Older Codex advice to set `commit_attribution = ""` is outdated: current Codex
[no longer supports that TOML key](https://github.com/openai/codex/commit/d18a7c982e4abad5bf549cda6f4b61a18c10702e).

These settings are optional; the installer does not change your tool
configuration. Guidance and settings reduce unwanted attribution but do not
enforce commit or PR message contents. Review the final text before submitting it.

## When Stuck

- If something isn't working after 2-3 attempts, stop and explain the issue
- Don't keep trying random fixes
- Ask for clarification if requirements are unclear

## Code Changes

- Make minimal changes to accomplish the task
- Don't refactor unrelated code unless asked
- Don't add "nice to have" features
- Preserve existing patterns in the codebase
- For visual work, build from the Figma node itself through
  `.claude/skills/figma/scripts/figma.mjs` (`node` for measurements, `images`
  for the target render) and the tokens in `blueprint/design/design-system.md`,
  never from a prose description. Ask for the Figma URL if it's missing.
- Never print, log, or commit the Figma token in `.env`.
- Never edit WordPress core, plugin files, or the database schema. Content
  structure changes go through field definitions and CPT registration.

## Code Review

Review AI-generated code periodically, especially for:

- Security (escaping at output, nonces, sanitizing, capability checks)
- Performance (unbounded `WP_Query`, queries in loops, unoptimized images)
- Logic errors (empty fields, missing fallbacks)
- Patterns (matches the coding standards and existing sections?)
