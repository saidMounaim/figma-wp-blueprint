# Project overview

`blueprint/context/project-overview.md` is a compact summary of the two plans. The other
skills read it instead of the plans. `/figma` creates it when the user approves the plan,
and `/feature` refreshes it when a plan has changed. The user never has to ask for it.

## Is it current?

```bash
node -e 'const fs=require("fs"),h=require("crypto").createHash("sha256");h.update(fs.readFileSync("blueprint/project-plan.md"));h.update("\0");h.update(fs.readFileSync("blueprint/build-plan.md","utf8").replace(/^(\s*- )\[[xX]\]/gm,"$1[ ]"));console.log(h.digest("hex"))'
```

Compare the result with the `blueprint:source-hash` comment in the overview. The same
hash means it is current. Checking off a finished feature does not change the hash. A
missing comment or a different hash means write the overview again.

## 1. Check the plans

- When `project-plan.md` or `build-plan.md` is missing or still template text, stop and
  ask the user to fill it in, or to run `/figma <url>`. Never invent a feature list.
- When the build plan is still the example list but the project plan names real
  features, propose a list from them and wait for approval.
- Turn plain bullets, numbered lines, or loose feature lines into numbered checkboxes
  (`- [ ] 1. Home page`) without asking. Keep the wording, order, notes, nesting,
  existing numbers, and check marks. Never renumber, and never reuse a number found in
  `blueprint/history/`.
- Ask before adding, removing, splitting, merging, or reordering features.

## 2. Write the overview

Follow `project-overview-template.md`. Put the hash of the final saved plans in the
comment.

- Summarize; do not copy long passages. Stay below 20,000 bytes.
- Everything comes from the plans. Mark a gap `> TODO` instead of guessing, and never
  turn an unanswered question into a requirement.
- Name real fields for each section and post type where the plans or design map give
  them. Point to `blueprint/design/design-system.md` for tokens and node IDs.
- Write only this file. Do not create other context files.

## 3. Report

One line that the overview was written or refreshed, then any place where the two plans
disagree, so the user can decide.
