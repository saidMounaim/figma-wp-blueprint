# Tailwind CSS mode

Used when `stack.styling` is `tailwind`. This file replaces the CSS parts of the
pure CSS recipes: `variables.css`, `base.css`, `css/sections/`, and
`css/components/` do not exist. Everything else (PHP, fields, JS, escaping,
accessibility, tolerances) is unchanged.

Uses Tailwind CSS v4 through its CLI. There is no `tailwind.config.js`: the
configuration is CSS. Check https://tailwindcss.com/docs when unsure of a v4 name.

## Files

```text
package.json  package-lock.json   committed, not deployed
assets/css/src/tokens.css         @theme tokens, copied from blueprint/design/tokens.css
assets/css/src/theme.css          entry file: imports, base rules, few shared classes
assets/css/theme.css              compiled and minified, committed and deployed
```

The compiled file is committed so the theme works on any host without Node. Never
edit it by hand.

## Setup

`package.json`:

```json
{
  "private": true,
  "scripts": {
    "dev": "tailwindcss -i assets/css/src/theme.css -o assets/css/theme.css --watch",
    "build": "tailwindcss -i assets/css/src/theme.css -o assets/css/theme.css --minify"
  }
}
```

Then, once the spec that includes it is approved:

```bash
npm install --save-dev tailwindcss@^4 @tailwindcss/cli@^4
```

`node_modules/` is git-ignored. Add `npm run build &&` to the front of the `Verify`
command in `AGENTS.md`, and exclude `node_modules/`, `package.json`,
`package-lock.json`, and `assets/css/src/` from the packaged theme.

## assets/css/src/tokens.css

`/figma` writes `blueprint/design/tokens.css` in this form. The names decide which
utilities exist: `--color-primary` gives `bg-primary` and `text-primary`,
`--text-h1` gives `text-h1`.

```css
@theme {
	--breakpoint-*: initial;
	--breakpoint-md: 768px;
	--breakpoint-lg: 1440px;

	--color-*: initial;
	--color-white: #ffffff;
	--color-primary: #1a4dff;
	--color-text: #101418;
	--color-surface: #f5f6f8;

	--font-*: initial;
	--font-heading: "Archivo", sans-serif;
	--font-body: "Inter", sans-serif;

	--text-*: initial;
	--text-h1: clamp(2.25rem, 1.6667rem + 2.4889vw, 3.5rem);
	--text-h1--line-height: 1.1;
	--text-h1--letter-spacing: -0.02em;
	--text-body: 1rem;
	--text-body--line-height: 1.6;

	--radius-*: initial;
	--radius-lg: 1rem;

	--shadow-*: initial;
	--shadow-card: 0 8px 24px rgb(16 20 24 / 0.08);
}
```

- `initial` clears Tailwind's defaults, so a color, size, or breakpoint that is not
  in the design does not compile.
- Name breakpoints for the designed frames wider than the smallest one. The
  smallest frame is the unprefixed base. Use one unit (px) for all of them.
- Spacing keeps Tailwind's scale, where 1 step is 4px: Figma 24px is `gap-6`,
  30px is `gap-7.5`.

## assets/css/src/theme.css

```css
@import "tailwindcss" source(none);
@import "./tokens.css";

@source "../../../*.php";
@source "../../../inc/**/*.php";
@source "../../../template-parts/**/*.php";
@source "../../js/**/*.js";

@layer base {
	body {
		font-family: var(--font-body);
		font-size: var(--text-body);
		line-height: var(--text-body--line-height);
		color: var(--color-text);
	}

	:focus-visible {
		outline: 2px solid var(--color-primary);
		outline-offset: 2px;
	}

	@media (prefers-reduced-motion: reduce) {
		*,
		::before,
		::after {
			animation-duration: 0.01ms;
			transition-duration: 0.01ms;
		}
	}
}

@utility site-container {
	width: 100%;
	max-width: 1280px;
	margin-inline: auto;
	padding-inline: 20px;
}

@layer components {
	.rich-text > * + * {
		margin-block-start: 1em;
	}

	.rich-text a {
		text-decoration: underline;
	}
}
```

`source(none)` with explicit `@source` lines stops Tailwind from picking up class
names in `blueprint/` and the skill files. `@font-face` rules go in this file too.

## inc/enqueue.php

Replace the style part of `{prefix}_enqueue_assets()` with one line:

```php
{prefix}_enqueue_style( '{prefix}-theme', 'assets/css/theme.css' );
```

## Writing templates

```php
<section class="bg-surface py-12 lg:py-24" data-section="hero">
	<div class="site-container grid items-center gap-8 lg:grid-cols-2">
		<h1 class="font-heading text-h1 font-bold"><?php echo esc_html( $heading ); ?></h1>
		<div class="rich-text mt-6"><?php echo wp_kses_post( $text ); ?></div>
	</div>
</section>
```

- Mobile-first: unprefixed classes match the smallest Figma frame.
- Tokens first. Use an arbitrary value (`max-w-[37.5rem]`) only for a measurement
  that belongs to one section. If it repeats, add a token.
- Write class names in full. Tailwind reads files as text, so
  `"bg-{$style}"` never compiles. Map values instead:
  `array( 'light' => 'bg-surface', 'dark' => 'bg-primary' )[ $style ]`.
- Repeated markup becomes a PHP component in `template-parts/components/` (button,
  card), not an `@apply` class.
- Markup you do not write needs help: `rich-text` for editor HTML, and parent
  variants for `wp_nav_menu`, such as `[&_a]:py-2` on the menu.
- JS toggles state through ARIA, styled with variants: `aria-expanded:rotate-180`,
  `group-aria-expanded:block`. A class that only JS adds must appear in full in the
  JS file.
- Keep `data-section="<layout-kebab>"` on every section root. It is the hook for
  section JS and for `/pixel-check`, which has no BEM class to select.

## Traps

- Tailwind utilities live in cascade layers, and any unlayered CSS beats them. That
  includes plugin stylesheets and WordPress core block styles. When a utility seems
  ignored, look for an unlayered rule before adding `!`.
- WordPress prints a `sticky` class on sticky posts through `post_class()`, which is
  also a Tailwind utility. On templates that call `post_class()`, check sticky posts.
- A class added to a template does nothing until the CSS is rebuilt. Run
  `npm run build` before `/pixel-check` and before finishing a step.
