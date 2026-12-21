# Native fields

Used when `stack.fields` is `native`. The engine gives pages a section builder,
post types their own fields, and the site a Theme Settings page, with no plugin.

## Files

| Copy from `.claude/skills/fields/assets/` | To |
| --- | --- |
| `fields.php` | `inc/fields.php` |
| `fields.js`, `fields.css` | `assets/admin/fields.js`, `assets/admin/fields.css` |

Replace `{prefix}`, `{PREFIX}` (the prefix in uppercase), and `{text-domain}` in
`inc/fields.php`. In `functions.php` load `fields` where the template lists `acf`.
Do not create `inc/acf.php` or `acf-json/`, and leave `{prefix}_option()` out of
`inc/helpers.php`, because the engine defines it.

Load order matters: definitions are read when a template or admin screen needs
them, so `functions.php` never requires files in `inc/fields/` itself.

## Section: inc/fields/sections/hero.php

```php
<?php
defined( 'ABSPATH' ) || exit;

return array(
	'label'  => __( 'Hero', '{text-domain}' ),
	'fields' => array(
		'eyebrow' => array(
			'type'  => 'text',
			'label' => __( 'Eyebrow', '{text-domain}' ),
		),
		'heading' => array(
			'type'         => 'text',
			'label'        => __( 'Heading', '{text-domain}' ),
			'instructions' => __( 'The section is hidden when this is empty.', '{text-domain}' ),
		),
		'text'    => array(
			'type'  => 'richtext',
			'label' => __( 'Text', '{text-domain}' ),
		),
		'image'   => array(
			'type'  => 'image',
			'label' => __( 'Image', '{text-domain}' ),
		),
		'button'  => array(
			'type'  => 'link',
			'label' => __( 'Button', '{text-domain}' ),
		),
		'items'   => array(
			'type'       => 'repeater',
			'label'      => __( 'Items', '{text-domain}' ),
			'item_label' => __( 'Item', '{text-domain}' ),
			'fields'     => array(
				'title' => array(
					'type'  => 'text',
					'label' => __( 'Title', '{text-domain}' ),
				),
			),
		),
	),
);
```

`inc/fields/theme-settings.php` and `inc/fields/post-types/<cpt>.php` return the
same shape.

## template-parts/flexible-content.php

```php
<?php
defined( 'ABSPATH' ) || exit;

foreach ( {prefix}_sections() as $index => $section ) {
	get_template_part(
		"template-parts/sections/{$section['layout']}",
		null,
		array(
			'index'  => $index + 1,
			'fields' => $section['fields'],
		)
	);
}
```

## Reading fields in a section

Only the top of the template part differs from the ACF version. Every defined
field is always present, so no `isset` checks are needed.

```php
<?php
defined( 'ABSPATH' ) || exit;

$fields  = $args['fields'];
$heading = $fields['heading'];
$button  = $fields['button'];

if ( ! $heading ) {
	return;
}
```

| Type | Value | Empty | Output |
| --- | --- | --- | --- |
| `text` | string | `''` | `esc_html( $value )` |
| `textarea` | string | `''` | `nl2br( esc_html( $value ) )` |
| `richtext` | HTML string | `''` | `wp_kses_post( wpautop( $value ) )` |
| `image` | attachment ID | `0` | `wp_get_attachment_image( $value, 'large' )` |
| `gallery` | list of IDs | `array()` | loop, as `image` |
| `link` | `url`, `title`, `target` | `array()` | the `button` component, same shape as an ACF link |
| `url` | string | `''` | `esc_url( $value )` |
| `date` | `YYYY-MM-DD` | `''` | `wp_date( get_option( 'date_format' ), strtotime( "{$value} 12:00" ) )` |
| `select` | a key of `choices` | `''` | `esc_attr( $value )` |
| `toggle` | truthy or falsy | `false` | condition only, never compare with `===` |
| `repeater` | list of rows | `array()` | `foreach ( $fields['items'] as $item )`, then `$item['title']` |

- Theme Settings: `{prefix}_option( 'footer_text' )`
- CPT field: `{prefix}_field( 'client' )`, or `{prefix}_field( 'client', $post_id )`
- CPT fields are stored as `_{prefix}_<name>` meta, one per field, so `WP_Query`
  can filter and sort by them (dates sort correctly as text).

## Limits to tell the user

- Preview on a published page shows the saved sections, not unsaved changes. Use a
  draft to preview new content.
- Repeaters do not nest, and there is no conditional logic or relationship field.
  A project that needs many of these is better served by `scf` or `acf-pro`.
- Switching a site with content between an ACF plugin and native fields needs a content
  migration. Choose before building the first section.
