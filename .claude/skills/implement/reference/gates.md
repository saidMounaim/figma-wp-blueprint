# Quality gates

Settings are in `qualityGates.regular` in `blueprint/config.json`. They decide what runs
without being asked. An explicit command always runs, whatever the setting.

| Gate | Default | Other values | Runs |
| --- | --- | --- | --- |
| `check` | `manual` | `when-behavioral`, `always` | `.claude/skills/check/SKILL.md`, verification mode |
| `audit` | `when-sensitive` | `manual`, `always` | `.claude/skills/audit/SKILL.md`, scope `current` |
| `tryGuide` | `when-testable` | `manual`, `when-user-facing`, `always` | `.claude/skills/check/SKILL.md`, guide mode |

- **when-behavioral** - a done-when needs observed behavior: a click, form, request,
  download, or a flow across pages.
- **when-sensitive** - the work touches forms, AJAX or REST handlers, uploads, user or
  personal data, login or capabilities, payments, secrets, direct database access, or
  deletes something, or it is unusually broad.
- **when-user-facing** - the work changes something a visitor or editor sees or uses.
- **when-testable** - guide mode finds one safe, direct way to see the result.
- **manual** - only when the user asks.

Projects from version 1 may still have `independentReview`. When it is `when-sensitive`
or `always` and `audit` is `manual`, use its value for `audit`, so sensitive work keeps
its review.

Run them in this order: Verify, check, audit, try guide. Reuse a result from this work
item unless product code changed after it. A gate that cannot run is a blocker, not a
pass. The try guide is for the user and never counts as evidence.

A P0 or P1 finding that is `open` or `fixed` blocks `/complete` under every setting.
