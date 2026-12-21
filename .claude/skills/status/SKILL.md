---
name: status
description: Show where the project stands and what to run next, and check that the setup is healthy - build-plan progress, active steps, findings, git state, configuration, installed skills, and planning files. Use for /status, what comes next, resuming after a break, setup problems, or when something feels wrong.
disable-model-invocation: true
---

# status - where you are, what is next, what is broken

**Context reuse:** Reuse any required file already loaded in project instructions or the current session. Read it again only if absent, changed, or exact current bytes or line references are needed.

Read-only. It answers two questions from files and git, never from chat memory:
*where am I?* and *is the setup healthy?* A fresh session can run it and know as
much as the last one did.

## Always check

Read these and distill them. Do not paste file contents.

1. **Files** - `AGENTS.md`, `blueprint/config.json`, `blueprint/project-plan.md`,
   `blueprint/build-plan.md`, `blueprint/context/` (`coding-standards.md`,
   `ai-interaction.md`, `current-feature.md`, `project-overview.md`), and at least one
   skills folder (`.claude/skills/` for Claude Code, `.agents/skills/` for Codex).
   Files that are git-ignored but present are fine.
2. **Configuration** - a missing file means defaults: `acf-pro`, `css`, and the values
   in `../implement/reference/gates.md`. Invalid JSON, an unknown key, or an
   unsupported value is a blocker, because the other skills must not guess. These
   retired keys from version 1 are allowed and can be deleted:
   `review`, `git.rollbackBranchPrefix`, `qualityGates.regular.independentReview`.
3. **Setup** - `<theme-slug>` still in `coding-standards.md` means `/onboard` has not
   finished. `blueprint/design/design-system.md` missing means `/figma <url>` has not run.
4. **Build plan** - checked and unchecked leaf items, and the next unchecked one.
5. **Overview** - missing, stale, or current, using the fingerprint check in
   `../feature/reference/overview.md`. Stale is information, not a problem:
   `/feature` refreshes it.
6. **Current work** - `current-feature.md` is the empty stub, or a spec: its type, name,
   status, checked steps, and first unchecked step.
7. **Findings** - open and fixed counts from `blueprint/context/findings.md`. Name every
   P0 or P1 that is `open` or `fixed`; those block `/complete`. No file means none.
8. **Git** - branch, changed-file count, last commit, ahead of upstream or not.

Flag drift: an active spec on the default branch, a branch that does not match the
spec's `**Branch:**`, theme changes with no active spec, all steps checked but not
completed, or an archive in `blueprint/history/` for a spec that is still active
(an interrupted `/complete`; run it again).

## Check when setup is incomplete or the user reports a problem

- Figma token: `node .claude/skills/figma/scripts/figma.mjs check`. `.env` must be in
  `.gitignore`.
- PHP CLI: `php -v`. npm: `npm -v`, only with `tailwind`.
- The fields plugin folder matches `stack.fields`. ACF Pro and Secure Custom Fields
  must not both be active.
- The theme matches the stack: no `inc/acf.php` with `native`, and
  `assets/css/src/theme.css` exists with `tailwind` once the theme foundation is built.
- `AGENTS.md` has a Commands section with the real local URL and a `Verify` command.
- The local URL loads, and recent entries in `wp-content/debug.log`.
- Browser automation is available for `/pixel-check` and `/check`.
- `CLAUDE.md` imports only `AGENTS.md`. Other direct imports load files into every
  session for nothing; name the lines to remove.
- `AGENTS.md` still lists commands with no skill folder: it is from an older version.
  Point to "Updating an existing project" in the figma-wp-blueprint README.

## Output

A short summary, then one next action. Leave out lines with nothing to say:

    Building: feature 4 - Services page, step 2 of 3 done
    Plan: 3 of 9 complete
    Stack: scf, tailwind
    Findings: 1 open P2 (F-04)
    Git: feature/services-page, 3 uncommitted files
    Watch: debug.log has 2 new notices from inc/enqueue.php

    Next: /implement for step 3 - Pricing section

Pick the first that applies:

1. Workflow files or skills missing -> `npx figma-wp-blueprint init` (never overwrites)
2. Invalid configuration -> name the key and the allowed values
3. No git repository, or onboarding unfinished -> `/onboard`
4. Interrupted `/complete` -> `/complete`
5. Active spec with unchecked steps, or an open P0 or P1 -> `/implement`
6. A P0 or P1 is `fixed` and awaits re-review -> `/audit`
7. Active spec with every step checked -> `/complete`
8. No active spec and an open P0 or P1 -> `/fix <finding id>`
9. Design map missing -> `/figma <url>`
10. Plans still template text -> fill them in, or `/figma <url>` to draft them
11. Unchecked plan items -> `/feature`, naming the item
12. Everything checked -> a final `/pixel-check`, `/seo-check all`, and `/audit full`,
    then package the theme. `/feature "new capability"` adds to the plan.

## Rules

- Never write a file, commit, install, build, or switch branches.
- Name an exact command, not "continue the workflow".
- Say plainly what is missing or could not be checked.
- Format as described in `blueprint/context/ai-interaction.md`.
