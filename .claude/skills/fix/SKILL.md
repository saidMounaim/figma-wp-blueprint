---
name: fix
description: Find the cause of a bug and write a current-feature.md spec for the repair, or spec a small unplanned change or the undo of a completed feature, then stop before implementation. Use for /fix, something broken, an error or regression, small changes outside the build plan, or undoing finished work.
disable-model-invocation: true
---

# fix - find the cause, then spec the repair

**Context reuse:** Reuse any required file already loaded in project instructions or the current session. Read it again only if absent, changed, or exact current bytes or line references are needed.

    /fix  ->  /implement  ->  /complete
    (cause    (build it,      (log to blueprint/history/fixes/
     + spec)   reviewed)       + commit)

A fix is a bug, a small change, or an undo that is not a build-plan item. This skill
diagnoses and writes the spec. It never edits theme code.

## Input

- a symptom or change: `/fix "mobile menu does not close"`
- a finding: `/fix F-03` takes the problem from `blueprint/context/findings.md`
- an undo: `/fix "undo feature 4"`

With no useful description, ask for the expected behavior, the actual behavior, and
where it happens.

**When a spec is already active,** never overwrite `current-feature.md`. Diagnose the
problem, report the cause, and hand it to `/implement` as an extra step of the active
spec, or tell the user to finish that work first.

## Step 1 - find the cause

Skip this step for a plain change request or when the cause is already proven.

1. **Reproduce it** with the smallest page load, command, or interaction. Capture the
   exact error, `debug.log` entry, console message, or failed request. If the site is
   not running, ask the user to start it in LocalWP.
2. **Trace it** from the symptom to the code responsible, using the stack trace, the
   template and its fields, `git diff`, and `git log`. Test the cheapest competing
   explanation first.
3. **Confirm it.** The cause is confirmed when the evidence connects the trigger, the
   responsible code, and the failure. Otherwise call it likely, and name the proof
   that is missing.

While diagnosing, do not edit files to add logs, install anything, change
configuration or content, or clean up the working tree. If the problem cannot be
reproduced, say what you tried and ask for what is missing instead of writing a
speculative repair.

## Step 2 - write the fix spec

Use `blueprint/context/coding-standards.md` and the parts of
`blueprint/context/project-overview.md` that matter. Write
`blueprint/context/current-feature.md`, shorter than a feature spec:

- **Heading** - exactly `# Fix: <title>`
- `**Type:** Fix`
- `**Status:** not started`
- `**Branch:**` - the configured fix prefix plus the title in lowercase kebab-case
- `**Fixes:** <finding id>` - only for a ledger finding
- **The problem** - what is wrong, where, and the evidence for the cause
- **The fix** - the root-cause repair and what it must not break. No new abstraction,
  plugin, or setting unless the defect needs it. A missing nonce, capability,
  escaping, or sanitizing check is a root-cause repair.
- **Build steps** - usually one checklist item, each ending with an observable
  *Done when*
- **Verify** - what to load, click, or run to confirm it

Then stop. Ask the user to review the spec and run `/implement`.

## Undoing a completed feature

Git already has everything needed, so an undo is a fix spec with these extras:

1. Find the feature's commit: the one that added its archive,
   `git log --diff-filter=A --format=%H -- blueprint/history/features/<file>.md`. Stop
   and ask when there is not exactly one, or when it is a merge commit.
2. Check what later commits changed in the same files, and whether later sections or
   templates use its fields, components, or post type. Report the risk. Never undo a
   second feature silently.
3. Say what happens to saved content. Removing a field, layout, or post type leaves its
   data in the database but hides it from editors. Never delete content.
4. Add `**Undoes:** feature <id>` and the full commit SHA to the spec. The first build
   step reverses only the theme files, so the plans, history, and active spec stay:

   ```bash
   git diff --binary <sha>^ <sha> -- . ':!blueprint' ':!.claude' ':!.agents' ':!AGENTS.md' ':!CLAUDE.md' | git apply -R --3way
   ```

   A conflict means later work changed the same lines: resolve it as its own reviewed
   step. `/complete` unchecks the plan item.

Never use `git reset --hard`, force-push, or rewrite history.

## Rules

- Do not add fixes to `build-plan.md`. If it is really a new feature, use `/feature`.
- Label uncertainty honestly. Do not turn one bug into an audit or a refactor.
- Format as described in `blueprint/context/ai-interaction.md`.
