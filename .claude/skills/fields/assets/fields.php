<?php
defined( 'ABSPATH' ) || exit;

/*
 * Native editable fields, no plugin. Definitions live in inc/fields/:
 *   sections/<layout>.php   page builder sections
 *   post-types/<cpt>.php    fields of one post type
 *   theme-settings.php      Theme Settings page
 * Each file returns array( 'label' => string, 'fields' => array( name => field ) ).
 */

const {PREFIX}_SECTIONS_META = '_{prefix}_sections';
const {PREFIX}_SETTINGS      = '{prefix}_settings';

function {prefix}_fields_definition( $relative ) {
	static $cache = array();
	if ( ! isset( $cache[ $relative ] ) ) {
		$path               = get_theme_file_path( "inc/fields/{$relative}.php" );
		$cache[ $relative ] = file_exists( $path ) ? require $path : array();
	}
	return $cache[ $relative ];
}

function {prefix}_section_definitions() {
	$definitions = array();
	foreach ( glob( get_theme_file_path( 'inc/fields/sections/*.php' ) ) ?: array() as $file ) {
		$layout                 = basename( $file, '.php' );
		$definitions[ $layout ] = {prefix}_fields_definition( "sections/{$layout}" );
	}
	return $definitions;
}

/* Reading */

function {prefix}_empty_value( $type ) {
	switch ( $type ) {
		case 'repeater':
		case 'gallery':
		case 'link':
			return array();
		case 'image':
			return 0;
		case 'toggle':
			return false;
		default:
			return '';
	}
}

/** Fill in fields added to a definition after the content was saved. */
function {prefix}_complete_values( $fields, $values ) {
	$complete = array();
	foreach ( $fields as $name => $field ) {
		$value = $values[ $name ] ?? {prefix}_empty_value( $field['type'] );
		if ( 'repeater' === $field['type'] ) {
			foreach ( $value as $index => $row ) {
				$value[ $index ] = {prefix}_complete_values( $field['fields'], $row );
			}
		}
		$complete[ $name ] = $value;
	}
	return $complete;
}

/** Page sections as a list of array( 'layout' => string, 'fields' => array ). */
function {prefix}_sections( $post_id = 0 ) {
	$definitions = {prefix}_section_definitions();
	$sections    = array();
	foreach ( get_post_meta( $post_id ?: get_the_ID(), {PREFIX}_SECTIONS_META, true ) ?: array() as $section ) {
		if ( isset( $definitions[ $section['layout'] ] ) ) {
			$section['fields'] = {prefix}_complete_values( $definitions[ $section['layout'] ]['fields'], $section['fields'] );
			$sections[]        = $section;
		}
	}
	return $sections;
}

/** One field of a post type defined in inc/fields/post-types/. */
function {prefix}_field( $name, $post_id = 0 ) {
	$post_id    = $post_id ?: get_the_ID();
	$definition = {prefix}_fields_definition( 'post-types/' . get_post_type( $post_id ) );
	if ( ! isset( $definition['fields'][ $name ] ) ) {
		return null;
	}
	$stored = metadata_exists( 'post', $post_id, "_{prefix}_{$name}" )
		? array( $name => get_post_meta( $post_id, "_{prefix}_{$name}", true ) )
		: array();
	return {prefix}_complete_values( array( $name => $definition['fields'][ $name ] ), $stored )[ $name ];
}

/** One Theme Settings field. */
function {prefix}_option( $name ) {
	$definition = {prefix}_fields_definition( 'theme-settings' );
	return {prefix}_complete_values( $definition['fields'] ?? array(), get_option( {PREFIX}_SETTINGS ) ?: array() )[ $name ] ?? null;
}

/* Sanitizing */

function {prefix}_sanitize_field( $field, $value ) {
	$type = $field['type'];

	if ( 'repeater' === $type ) {
		$rows = array();
		foreach ( is_array( $value ) ? $value : array() as $row ) {
			$rows[] = {prefix}_sanitize_fields( $field['fields'], $row );
		}
		return $rows;
	}

	if ( 'gallery' === $type ) {
		return array_values( array_filter( array_map( 'absint', is_array( $value ) ? $value : explode( ',', $value ) ) ) );
	}

	if ( 'link' === $type ) {
		$url = is_array( $value ) ? esc_url_raw( $value['url'] ?? '' ) : '';
		if ( ! $url ) {
			return array();
		}
		return array(
			'url'    => $url,
			'title'  => sanitize_text_field( $value['title'] ?? '' ),
			'target' => empty( $value['target'] ) ? '' : '_blank',
		);
	}

	if ( is_array( $value ) ) {
		return {prefix}_empty_value( $type );
	}

	switch ( $type ) {
		case 'textarea':
			return sanitize_textarea_field( $value );
		case 'richtext':
			return wp_kses_post( $value );
		case 'image':
			return absint( $value );
		case 'url':
			return esc_url_raw( $value );
		case 'toggle':
			return (bool) $value;
		case 'select':
			return isset( $field['choices'][ $value ] ) ? $value : '';
		case 'date':
			return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
		default:
			return sanitize_text_field( $value );
	}
}

function {prefix}_sanitize_fields( $fields, $values ) {
	$clean = array();
	foreach ( $fields as $name => $field ) {
		$clean[ $name ] = {prefix}_sanitize_field( $field, is_array( $values ) ? $values[ $name ] ?? '' : '' );
	}
	return $clean;
}

function {prefix}_sanitize_sections( $sections ) {
	$definitions = {prefix}_section_definitions();
	$clean       = array();
	foreach ( is_array( $sections ) ? $sections : array() as $section ) {
		$layout = is_array( $section ) ? $section['layout'] ?? '' : '';
		if ( is_string( $layout ) && isset( $definitions[ $layout ] ) ) {
			$clean[] = array(
				'layout' => $layout,
				'fields' => {prefix}_sanitize_fields( $definitions[ $layout ]['fields'], $section['fields'] ?? array() ),
			);
		}
	}
	return $clean;
}

/* Admin inputs */

function {prefix}_render_fields( $fields, $name, $values ) {
	foreach ( {prefix}_complete_values( $fields, $values ) as $key => $value ) {
		{prefix}_render_field( $fields[ $key ], "{$name}[{$key}]", $value );
	}
}

function {prefix}_render_field( $field, $name, $value ) {
	$type  = $field['type'];
	$id    = 'field-' . preg_replace( '/[^\w-]+/', '-', $name );
	$group = in_array( $type, array( 'repeater', 'image', 'gallery', 'link' ), true );

	printf( '<div class="fields-field" %s>', $group ? 'role="group" aria-labelledby="' . esc_attr( "{$id}-label" ) . '"' : '' );
	printf(
		$group ? '<span class="fields-label" id="%s-label">%s</span>' : '<label class="fields-label" for="%s">%s</label>',
		esc_attr( $id ),
		esc_html( $field['label'] )
	);
	if ( ! empty( $field['instructions'] ) ) {
		printf( '<p class="description">%s</p>', esc_html( $field['instructions'] ) );
	}

	switch ( $type ) {
		case 'repeater':
			{prefix}_render_repeater( $field, $name, $value );
			break;
		case 'image':
		case 'gallery':
			{prefix}_render_media( $name, (array) $value, 'gallery' === $type );
			break;
		case 'link':
			printf(
				'<input type="text" class="widefat" name="%1$s[url]" value="%2$s" placeholder="%3$s" aria-label="%3$s">',
				esc_attr( $name ),
				esc_attr( $value['url'] ?? '' ),
				esc_attr__( 'URL', '{text-domain}' )
			);
			printf(
				'<input type="text" class="widefat" name="%1$s[title]" value="%2$s" placeholder="%3$s" aria-label="%3$s">',
				esc_attr( $name ),
				esc_attr( $value['title'] ?? '' ),
				esc_attr__( 'Link text', '{text-domain}' )
			);
			printf(
				'<label><input type="checkbox" name="%s[target]" value="1" %s> %s</label>',
				esc_attr( $name ),
				checked( ! empty( $value['target'] ), true, false ),
				esc_html__( 'Open in a new tab', '{text-domain}' )
			);
			break;
		case 'textarea':
		case 'richtext':
			printf(
				'<textarea class="widefat" rows="5" id="%s" name="%s" %s>%s</textarea>',
				esc_attr( $id ),
				esc_attr( $name ),
				'richtext' === $type ? 'data-fields-editor' : '',
				esc_textarea( $value )
			);
			break;
		case 'select':
			printf( '<select id="%s" name="%s"><option value=""></option>', esc_attr( $id ), esc_attr( $name ) );
			foreach ( $field['choices'] as $choice => $label ) {
				printf( '<option value="%s" %s>%s</option>', esc_attr( $choice ), selected( $value, (string) $choice, false ), esc_html( $label ) );
			}
			echo '</select>';
			break;
		case 'toggle':
			printf( '<input type="checkbox" id="%s" name="%s" value="1" %s>', esc_attr( $id ), esc_attr( $name ), checked( $value, true, false ) );
			break;
		default:
			printf(
				'<input type="%s" class="widefat" id="%s" name="%s" value="%s">',
				'date' === $type ? 'date' : 'text',
				esc_attr( $id ),
				esc_attr( $name ),
				esc_attr( $value )
			);
	}

	echo '</div>';
}

function {prefix}_render_media( $name, $ids, $multiple ) {
	$ids = array_filter( $ids );
	printf( '<div class="fields-media" data-fields-media="%s">', $multiple ? 'multiple' : 'single' );
	printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( implode( ',', $ids ) ) );
	echo '<div class="fields-preview" data-fields-preview>';
	foreach ( $ids as $id ) {
		echo wp_get_attachment_image( $id, 'thumbnail' );
	}
	echo '</div>';
	printf( '<button type="button" class="button" data-fields-pick>%s</button> ', esc_html__( 'Choose', '{text-domain}' ) );
	printf( '<button type="button" class="button-link-delete" data-fields-clear>%s</button>', esc_html__( 'Clear', '{text-domain}' ) );
	echo '</div>';
}

function {prefix}_render_item( $label, $content ) {
	echo '<div class="fields-item" data-fields-item><div class="fields-tools">';
	foreach ( array(
		'up'     => __( 'Move up', '{text-domain}' ),
		'down'   => __( 'Move down', '{text-domain}' ),
		'remove' => __( 'Remove', '{text-domain}' ),
	) as $action => $text ) {
		printf( '<button type="button" class="button-link" data-fields-action="%s">%s</button>', esc_attr( $action ), esc_html( $text ) );
	}
	printf( '</div><details open><summary>%s</summary>', esc_html( $label ) );
	$content();
	echo '</details></div>';
}

function {prefix}_render_repeater( $field, $name, $rows ) {
	$label = $field['item_label'] ?? __( 'Item', '{text-domain}' );
	$item  = function ( $index, $row ) use ( $field, $name, $label ) {
		{prefix}_render_item(
			$label,
			function () use ( $field, $name, $index, $row ) {
				{prefix}_render_fields( $field['fields'], "{$name}[{$index}]", $row );
			}
		);
	};

	echo '<div data-fields-group="__row__"><div data-fields-list>';
	foreach ( $rows as $index => $row ) {
		$item( $index, $row );
	}
	echo '</div><template data-fields-template>';
	$item( '__row__', array() );
	printf( '</template><button type="button" class="button" data-fields-add>%s</button></div>', esc_html__( 'Add', '{text-domain}' ) );
}

function {prefix}_render_sections( $post ) {
	$definitions = {prefix}_section_definitions();
	$item        = function ( $index, $layout, $values ) use ( $definitions ) {
		{prefix}_render_item(
			$definitions[ $layout ]['label'],
			function () use ( $definitions, $index, $layout, $values ) {
				$name = "{prefix}_sections[{$index}]";
				printf( '<input type="hidden" name="%s[layout]" value="%s">', esc_attr( $name ), esc_attr( $layout ) );
				{prefix}_render_fields( $definitions[ $layout ]['fields'], "{$name}[fields]", $values );
			}
		);
	};

	wp_nonce_field( '{prefix}_save_fields', '{prefix}_fields_nonce' );
	echo '<div data-fields-group="__section__"><div data-fields-list>';
	foreach ( {prefix}_sections( $post->ID ) as $index => $section ) {
		$item( $index, $section['layout'], $section['fields'] );
	}
	echo '</div>';
	foreach ( $definitions as $layout => $definition ) {
		printf( '<template data-fields-template="%s">', esc_attr( $layout ) );
		$item( '__section__', $layout, array() );
		echo '</template>';
	}
	printf( '<select data-fields-choice aria-label="%s">', esc_attr__( 'Section type', '{text-domain}' ) );
	foreach ( $definitions as $layout => $definition ) {
		printf( '<option value="%s">%s</option>', esc_attr( $layout ), esc_html( $definition['label'] ) );
	}
	printf( '</select> <button type="button" class="button button-primary" data-fields-add>%s</button></div>', esc_html__( 'Add section', '{text-domain}' ) );
	{prefix}_render_end_marker();
}

function {prefix}_render_post_type_fields( $post ) {
	$fields = {prefix}_fields_definition( "post-types/{$post->post_type}" )['fields'];
	$values = array();
	foreach ( $fields as $name => $field ) {
		$values[ $name ] = {prefix}_field( $name, $post->ID );
	}
	wp_nonce_field( '{prefix}_save_fields', '{prefix}_fields_nonce' );
	{prefix}_render_fields( $fields, '{prefix}_fields', $values );
	{prefix}_render_end_marker();
}

// PHP drops inputs past max_input_vars. A missing marker means a truncated form.
function {prefix}_render_end_marker() {
	echo '<input type="hidden" name="{prefix}_fields_end" value="1">';
}

/* Registration and saving */

function {prefix}_register_sections_meta() {
	register_post_meta(
		'page',
		{PREFIX}_SECTIONS_META,
		array(
			'type'              => 'array',
			'single'            => true,
			'show_in_rest'      => false,
			'revisions_enabled' => true,
			'auth_callback'     => '__return_false',
		)
	);
	remove_post_type_support( 'page', 'editor' );
}
add_action( 'init', '{prefix}_register_sections_meta' );

function {prefix}_add_meta_boxes( $post_type ) {
	if ( 'page' === $post_type ) {
		add_meta_box( '{prefix}-sections', __( 'Sections', '{text-domain}' ), '{prefix}_render_sections', 'page', 'normal', 'high' );
	}
	$definition = {prefix}_fields_definition( "post-types/{$post_type}" );
	if ( $definition ) {
		add_meta_box( '{prefix}-fields', $definition['label'], '{prefix}_render_post_type_fields', $post_type, 'normal', 'high' );
	}
}
add_action( 'add_meta_boxes', '{prefix}_add_meta_boxes' );

function {prefix}_save_post_fields( $post_id, $post ) {
	$nonce = sanitize_text_field( wp_unslash( $_POST['{prefix}_fields_nonce'] ?? '' ) );
	if (
		! wp_verify_nonce( $nonce, '{prefix}_save_fields' )
		|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
		|| (int) ( $_POST['post_ID'] ?? 0 ) !== $post_id
		|| ! current_user_can( 'edit_post', $post_id )
	) {
		return;
	}
	if ( ! isset( $_POST['{prefix}_fields_end'] ) ) {
		wp_die( esc_html__( 'Fields were not saved: the form is larger than the PHP max_input_vars limit. Raise the limit, go back, and save again.', '{text-domain}' ), '', array( 'back_link' => true ) );
	}

	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field type.
	if ( 'page' === $post->post_type ) {
		$sections = {prefix}_sanitize_sections( wp_unslash( $_POST['{prefix}_sections'] ?? array() ) );
		update_post_meta( $post_id, {PREFIX}_SECTIONS_META, wp_slash( $sections ) );
	}

	$definition = {prefix}_fields_definition( "post-types/{$post->post_type}" );
	if ( $definition ) {
		$values = {prefix}_sanitize_fields( $definition['fields'], wp_unslash( $_POST['{prefix}_fields'] ?? array() ) );
		foreach ( $values as $name => $value ) {
			update_post_meta( $post_id, "_{prefix}_{$name}", wp_slash( $value ) );
		}
	}
	// phpcs:enable
}
add_action( 'save_post', '{prefix}_save_post_fields', 10, 2 );

function {prefix}_register_settings() {
	register_setting(
		{PREFIX}_SETTINGS,
		{PREFIX}_SETTINGS,
		array( 'sanitize_callback' => '{prefix}_sanitize_settings' )
	);
}
add_action( 'admin_init', '{prefix}_register_settings' );

function {prefix}_sanitize_settings( $values ) {
	// options.php has already verified the nonce and the capability.
	if ( isset( $_POST['option_page'] ) && {PREFIX}_SETTINGS === $_POST['option_page'] && ! isset( $_POST['{prefix}_fields_end'] ) ) {
		add_settings_error( {PREFIX}_SETTINGS, 'truncated', __( 'Settings were not saved: the form is larger than the PHP max_input_vars limit.', '{text-domain}' ) );
		return get_option( {PREFIX}_SETTINGS );
	}
	return {prefix}_sanitize_fields( {prefix}_fields_definition( 'theme-settings' )['fields'] ?? array(), $values );
}

function {prefix}_settings_capability() {
	return 'edit_theme_options';
}
add_filter( 'option_page_capability_{prefix}_settings', '{prefix}_settings_capability' );

function {prefix}_settings_menu() {
	add_menu_page( __( 'Theme Settings', '{text-domain}' ), __( 'Theme Settings', '{text-domain}' ), {prefix}_settings_capability(), 'theme-settings', '{prefix}_render_settings_page' );
}
add_action( 'admin_menu', '{prefix}_settings_menu' );

function {prefix}_render_settings_page() {
	$fields = {prefix}_fields_definition( 'theme-settings' )['fields'] ?? array();
	echo '<div class="wrap"><h1>' . esc_html( get_admin_page_title() ) . '</h1>';
	settings_errors();
	echo '<form method="post" action="options.php">';
	settings_fields( {PREFIX}_SETTINGS );
	{prefix}_render_fields( $fields, {PREFIX}_SETTINGS, get_option( {PREFIX}_SETTINGS ) ?: array() );
	{prefix}_render_end_marker();
	submit_button();
	echo '</form></div>';
}

function {prefix}_enqueue_field_assets( $hook ) {
	if ( ! in_array( $hook, array( 'post.php', 'post-new.php', 'toplevel_page_theme-settings' ), true ) ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_editor();
	foreach ( array( 'css', 'js' ) as $type ) {
		$file    = "assets/admin/fields.{$type}";
		$version = (string) filemtime( get_theme_file_path( $file ) );
		if ( 'css' === $type ) {
			wp_enqueue_style( '{prefix}-fields', get_theme_file_uri( $file ), array(), $version );
		} else {
			wp_enqueue_script( '{prefix}-fields', get_theme_file_uri( $file ), array( 'media-editor', 'editor' ), $version, true );
		}
	}
}
add_action( 'admin_enqueue_scripts', '{prefix}_enqueue_field_assets' );
