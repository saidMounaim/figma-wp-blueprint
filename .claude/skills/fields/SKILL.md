---
name: fields
description: Create or change editable fields without ACF, using the theme's own native field files in inc/fields - page builder sections, Theme Settings, and CPT fields. Use when a build step or request needs fields and stack.fields in blueprint/config.json is native.
user-invocable: false
---

# fields - editable content without ACF

**Context reuse:** Reuse any required file already loaded in project instructions or the current session. Read it again only if absent, changed, or exact current bytes or line references are needed.

A recipe skill, the counterpart of `acf`. Inside an active spec, `/implement`
uses it for steps that add or change fields. Run directly, it makes the
requested field change as small direct work and says that no spec is logging it.

Read `stack.fields` in `blueprint/config.json` first. Continue only when it is
`native`. When it is `acf-pro`, `scf`, or missing, use `../acf/SKILL.md` instead.

## Input

What to create or change, for example:

- section hero - the fields of a page builder section
- add "subtitle" text to hero
- settings footer socials - fields on the Theme Settings page
- cpt project - the fields of a post type

## Steps

1. Read `reference/native-fields.md` for the definition format and field types.
2. Pick the file by purpose:
   - section content -> `inc/fields/sections/<layout-kebab>.php`. The file name is
     the layout name, and the section appears in the page builder automatically.
   - header, footer, global data -> `inc/fields/theme-settings.php`
   - CPT data -> `inc/fields/post-types/<cpt>.php`
3. Derive fields from the Figma node (`figma.mjs node <url>`, text and image
   fills) or the section inventory in `blueprint/design/design-system.md`: every
   piece of content an editor should change becomes a field. Fixed decoration
   stays in the template.
4. Renaming or removing a field, or renaming a section file, orphans saved
   content, and the next save of that page deletes it. On a site with content,
   stop and ask first. Prefer adding over renaming.
5. Update the template reads to match, escaping by field type.
6. Verify: run the `Verify` command, then open the edit screen (ask the user, or
   use browser automation), save a value, and reload to confirm it was kept.

## Rules

- `inc/fields.php` is the shared engine, copied by the `wp-theme` recipe from this skill's
  `assets/`. Do not edit it to fit one section. A missing field type is its own
  reviewed step: empty value, sanitizing, and input together.
- Field names are English snake_case. Labels are in the client's language and
  wrapped in `__()`.
- Never save a field outside the engine: it owns the nonce, capability, and
  per-type sanitizing.
- Repeaters do not nest. When a design needs a list inside a list, use a CPT or a
  textarea with one item per line, and say so in the spec.
