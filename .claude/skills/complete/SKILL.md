---
name: complete
description: Complete a finished feature or fix by running the final checks, archiving its spec, updating the build plan, creating the work commit, and requesting approval to land it locally or by pull request. Use for /complete or requests to finish, wrap up, merge, or close the current work item.
disable-model-invocation: true
---

# complete - check, archive, commit, land

**Context reuse:** Reuse any required file already loaded in project instructions or the current session. Read it again only if absent, changed, or exact current bytes or line references are needed.

    /feature or /fix  ->  /implement  ->  [complete]  ->  next item

Every commit, merge, push, and pull request needs the user's yes in this chat.
Configuration, `/complete` itself, and "looks good" are not that yes.

## Step 1 - can it be completed?

Read `blueprint/config.json` (invalid -> stop and point to `/status`),
`blueprint/context/current-feature.md`, `blueprint/context/findings.md`, and git status.

**Resume an interrupted run.** Look for this work item's archive in
`blueprint/history/` before starting. When the spec is already reset, identify it from
the current branch and uncommitted or latest archive. Continue from what is done:

| State | Continue at |
| --- | --- |
| No archive for this spec | the checks below |
| Archive exists, uncommitted | the first unfinished part of Step 2 |
| Work commit exists, not on the default branch | Step 4 |
| Landed, work branch still exists | the branch cleanup in Step 4 |

When the state is unclear, or the archive and the active spec are different work, stop
and show what you found. Never overwrite an archive or guess.

**Checks.** Stop and name the blocker when any of these fails:

- the spec is real, every build step is checked, and the current branch is the spec's
  `**Branch:**`, not the default branch
- every changed file belongs to this work (`findings.md` changes are expected)
- the `Verify` command from `AGENTS.md` passes now; run it
- the gates in `../implement/reference/gates.md` are satisfied; run any that are missing
- visual done-whens have a `/pixel-check` pass at every designed breakpoint, or
  differences the user accepted, and `debug.log` has no new entries from the theme
- with `verification.uiEvidence: "required"`, UI done-whens have browser evidence:
  a screenshot, and no console or network errors
- with `verification.logicTests: "required"`, logic changes have passing tests
- no P0 or P1 finding is `open` or `fixed`. Repair an open one as an extra
  `/implement` step, then run `/audit current` to close it. Only the user can accept a
  finding.

Never write "passed" without naming the command, page, or screenshot that shows it. Then
set the spec's `**Status:**` to `verified`.

## Step 2 - archive the work

In this order, so an interruption never loses the spec:

1. **Archive.** Copy the full spec to its new file, then add a `## Findings` section with
   every `closed`, `accepted`, and `invalid` entry, and the `## Try it now` section when
   one was generated.
   - Feature: `blueprint/history/features/NN-name.md`, with the two-digit plan number and
     the title in kebab-case (`04-services-page.md`, `04a-hero.md`). When that feature was
     built before, was undone, and is being completed again, use `NN-name--build-2.md`,
     then `--build-3`.
   - Fix: `blueprint/history/fixes/name.md`. Add the date when the name is taken.
   - Older specs with `**Type:** Rollback`: `blueprint/history/rollbacks/YYYY-MM-DD-name.md`.
2. **Build plan.** Check off the feature, and its parent once every sub-item is checked.
   For a spec with `**Undoes:**` or `**Type:** Rollback`, uncheck the target and add a
   short note with the date and archive path. Ordinary fixes change nothing here.
3. **Findings.** Read the archive back, then remove only the archived entries from
   `findings.md`. Keep `open`, `fixed`, and `unverified` ones with their IDs. When none
   are left, reset the file to the Findings stub below.
4. **Spec.** Reset `current-feature.md` to the Current Feature stub below, last.

Never delete `blueprint/design/`, `blueprint/reference/`, or `blueprint/seed/`.

Findings stub, exactly:

    # Findings

    > **Generated file.** The findings ledger: review findings raised by `/audit`
    > against the work in progress, each with a durable ID, severity (P0-P3), and
    > status. `/implement` marks repaired findings `fixed`, a later `/audit` pass
    > moves them to `closed`, and `/complete` refuses to land while any P0 or P1
    > finding is `open` or `fixed`, then archives resolved findings with the work
    > and resets this file.

    _No findings recorded. `/audit` appends findings here when it finds them._

Current Feature stub, exactly:

    # Current Feature

    > **Generated file.** Holds the one feature or fix being built in this checkout. Run
    > `/feature <number-or-name>` to spec a build-plan feature, or `/fix "<problem>"` for a
    > bug, a small change, or undoing a finished feature. Build one thing at a time;
    > `/complete` archives it under `blueprint/history/` and resets this file.

    _Nothing in progress. Run `/feature` or `/fix` to start._

## Step 3 - commit

Show the changed files, a short diff summary, and one conventional commit message
(`feat: services page`, `fix: mobile menu focus`, `revert: testimonials`). After the
user approves, stage exactly those files and commit.

## Step 4 - land

**`git.landing: "local-merge"`** (default)

1. After approval, switch to the default branch and squash-merge the work branch as one
   commit with the same message. If the default branch moved since the work started, say
   so first and rerun `Verify` after the merge.
2. Confirm nothing was lost: `git diff <default> <work-branch>` is empty, or shows only
   the commits the default branch gained.
3. Offer to delete the local work branch. A squash merge needs `git branch -D`, so do it
   only after the check above and an explicit yes.
4. Ask separately before pushing the default branch. With no remote, say so.

**`git.landing: "pull-request"`**

1. Confirm the remote, its default branch, and a signed-in hosting CLI such as `gh`.
   When one is missing, stop. Do not merge locally instead.
2. Show the branch, base, title, and body, and ask once for the push and the pull
   request together. Say that it should be squash-merged.
3. Push the work branch, open the pull request, and report its URL and check status.
   Never merge it, turn on auto-merge, or push the default branch.
4. When `/complete` runs again after the merge, confirm the pull request is merged, then
   offer to update the default branch and delete the local work branch.

## Finish

Report what landed, include the `## Try it now` section when there is one, and name the
next plan item with `/feature`.

## Rules

- One work item is one commit on the default branch, whatever checkpoints it had.
- Archives are permanent. Never edit, rename, or delete an earlier one.
- Do not add AI attribution to commits or pull requests.
- Format as described in `blueprint/context/ai-interaction.md`.
