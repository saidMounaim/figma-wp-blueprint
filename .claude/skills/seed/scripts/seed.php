<?php
/**
 * Creates pages, posts, media, menus, and Theme Settings from a JSON file.
 *
 * wp eval-file seed.php <file.json>                          preview, writes nothing
 * wp eval-file seed.php <file.json> apply                    write
 * wp eval-file seed.php <file.json> apply force=page/home    also replace edited content
 */
defined( 'ABSPATH' ) || exit;

class Fwb_Seed {
	const HASH_META  = '_fwb_seed_hash';
	const MEDIA_META = '_fwb_seed_file';

	private $data;
	private $force;
	private $prefix = '';
	private $errors = array();
	private $media  = array();
	private $posts  = array();

	public function __construct( $data, $force ) {
		$this->data  = $data + array(
			'media'    => array(),
			'posts'    => array(),
			'menus'    => array(),
			'settings' => array(),
		);
		$this->force = $force;
		foreach ( get_defined_functions()['user'] as $function ) {
			if ( str_ends_with( $function, '_section_definitions' ) ) {
				$this->prefix = substr( $function, 0, -strlen( '_section_definitions' ) );
			}
		}
	}

	public static function is_local() {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return in_array( wp_get_environment_type(), array( 'local', 'development' ), true )
			|| preg_match( '/(^|\.)(local|test|localhost)$|^127\.0\.0\.1$/', $host );
	}

	/* Field schemas: name => array( type, key, choices, fields ) for either field system. */

	private function schema( $fields ) {
		$schema = array();
		foreach ( $fields as $name => $field ) {
			$name = $this->prefix ? $name : $field['name'];
			if ( '' === $name ) {
				continue;
			}
			$sub             = $this->prefix ? $field['fields'] ?? array() : $field['sub_fields'] ?? array();
			$schema[ $name ] = array(
				'type'    => $field['type'],
				'key'     => $field['key'] ?? $name,
				'choices' => $field['choices'] ?? array(),
				'fields'  => $sub ? $this->schema( $sub ) : array(),
			);
		}
		return $schema;
	}

	private function acf_group_fields( $screen ) {
		$fields = array();
		foreach ( function_exists( 'acf_get_field_groups' ) ? acf_get_field_groups( $screen ) : array() as $group ) {
			$fields = array_merge( $fields, acf_get_fields( $group ) ?: array() );
		}
		return $fields;
	}

	private function definition( $relative ) {
		return call_user_func( "{$this->prefix}_fields_definition", $relative )['fields'] ?? array();
	}

	private function sections_field() {
		foreach ( $this->acf_group_fields( array( 'post_type' => 'page' ) ) as $field ) {
			if ( 'page_sections' === $field['name'] ) {
				return $field;
			}
		}
		return array( 'layouts' => array() );
	}

	private function layouts() {
		$layouts = array();
		if ( $this->prefix ) {
			foreach ( call_user_func( "{$this->prefix}_section_definitions" ) as $name => $definition ) {
				$layouts[ $name ] = $this->schema( $definition['fields'] );
			}
			return $layouts;
		}
		foreach ( $this->sections_field()['layouts'] as $layout ) {
			$layouts[ $layout['name'] ] = $this->schema( $layout['sub_fields'] );
		}
		return $layouts;
	}

	private function post_schema( $type ) {
		$fields = $this->prefix ? $this->definition( "post-types/{$type}" ) : $this->acf_group_fields( array( 'post_type' => $type ) );
		$schema = $this->schema( $fields );
		unset( $schema['page_sections'] );
		return $schema;
	}

	private function settings_schema() {
		return $this->schema(
			$this->prefix ? $this->definition( 'theme-settings' ) : $this->acf_group_fields( array( 'options_page' => 'theme-settings' ) )
		);
	}

	/* Validation */

	private function check_values( $schema, $values, $where ) {
		if ( ! is_array( $values ) ) {
			$this->errors[] = "{$where}: expected an object of fields";
			return;
		}
		foreach ( $values as $name => $value ) {
			$path = "{$where}.{$name}";
			if ( ! isset( $schema[ $name ] ) ) {
				$this->errors[] = "{$path}: no such field. Available: " . implode( ', ', array_keys( $schema ) );
				continue;
			}
			$field   = $schema[ $name ];
			$is_list = is_array( $value ) && array_is_list( $value );
			if ( 'repeater' === $field['type'] ) {
				if ( ! $is_list ) {
					$this->errors[] = "{$path}: a repeater needs a list";
					continue;
				}
				foreach ( $value as $index => $row ) {
					$this->check_values( $field['fields'], $row, "{$path}[{$index}]" );
				}
			} elseif ( 'group' === $field['type'] ) {
				$this->check_values( $field['fields'], $value, $path );
			} elseif ( 'link' === $field['type'] && ! isset( $value['url'], $value['title'] ) ) {
				$this->errors[] = "{$path}: a link needs url and title";
			} elseif ( 'gallery' === $field['type'] && ! $is_list ) {
				$this->errors[] = "{$path}: a gallery needs a list of @media references";
			} elseif ( 'image' === $field['type'] && ! ( is_string( $value ) && str_starts_with( $value, '@media:' ) ) ) {
				$this->errors[] = "{$path}: an image needs a @media reference";
			} elseif ( 'select' === $field['type'] && ! is_array( $value ) && ! isset( $field['choices'][ $value ] ) ) {
				$this->errors[] = "{$path}: not one of the choices: " . implode( ', ', array_keys( $field['choices'] ) );
			}
		}
	}

	private function check_references( $value, $where ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$this->check_references( $item, "{$where}.{$key}" );
			}
			return;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^@(media|url|id):(.+)$/', $value, $match ) ) {
			return;
		}
		$known = 'media' === $match[1]
			? isset( $this->data['media'][ $match[2] ] )
			: isset( $this->posts[ $match[2] ] ) || $this->find_post( $match[2] );
		if ( ! $known ) {
			$this->errors[] = "{$where}: {$value} is not in this file or on the site";
		}
	}

	private function media_path( $item ) {
		$root = realpath( get_theme_file_path() );
		$path = realpath( "{$root}/" . ( $item['file'] ?? '' ) );
		return $path && is_file( $path ) && str_starts_with( $path, $root . DIRECTORY_SEPARATOR ) ? $path : '';
	}

	public function validate() {
		foreach ( $this->data['media'] as $key => $item ) {
			$path = $this->media_path( $item );
			if ( ! $path ) {
				$this->errors[] = "media.{$key}: file not found inside the theme folder";
			} elseif ( ! wp_check_filetype( $path )['type'] ) {
				$this->errors[] = "media.{$key}: WordPress does not allow this file type";
			}
		}

		$layouts = $this->layouts();
		foreach ( $this->data['posts'] as $index => $post ) {
			$type = $post['type'] ?? '';
			$slug = $post['slug'] ?? '';
			if ( ! post_type_exists( $type ) || '' === $slug || sanitize_title( $slug ) !== $slug || empty( $post['title'] ) ) {
				$this->errors[] = "posts[{$index}]: needs a registered type, a valid slug, and a title";
				continue;
			}
			$ref = "{$type}/{$slug}";
			if ( isset( $this->posts[ $ref ] ) ) {
				$this->errors[] = "{$ref}: listed twice";
			}
			$this->posts[ $ref ] = $post;

			$this->check_values( $this->post_schema( $type ), $post['fields'] ?? array(), $ref );
			foreach ( $post['sections'] ?? array() as $number => $section ) {
				$layout = $section['layout'] ?? '';
				$where  = "{$ref} section " . ( $number + 1 ) . " ({$layout})";
				if ( 'page' !== $type ) {
					$this->errors[] = "{$where}: only pages have sections";
				} elseif ( ! isset( $layouts[ $layout ] ) ) {
					$this->errors[] = "{$where}: no such layout. Available: " . implode( ', ', array_keys( $layouts ) );
				} else {
					$this->check_values( $layouts[ $layout ], $section['fields'] ?? array(), $where );
				}
			}
			foreach ( array_keys( $post['terms'] ?? array() ) as $taxonomy ) {
				if ( ! is_object_in_taxonomy( $type, $taxonomy ) ) {
					$this->errors[] = "{$ref}: {$taxonomy} is not a taxonomy of {$type}";
				}
			}
		}

		foreach ( $this->posts as $ref => $post ) {
			$this->check_references( $post, $ref );
		}
		$this->check_values( $this->settings_schema(), $this->data['settings'], 'settings' );
		$this->check_references( $this->data['settings'], 'settings' );

		foreach ( $this->data['menus'] as $location => $items ) {
			if ( ! isset( get_registered_nav_menus()[ $location ] ) ) {
				$this->errors[] = "menus.{$location}: no such menu location";
			}
			$this->check_menu( $items, "menus.{$location}" );
		}
		return $this->errors;
	}

	private function check_menu( $items, $where ) {
		foreach ( $items as $index => $item ) {
			if ( empty( $item['title'] ) || ( empty( $item['post'] ) && empty( $item['url'] ) ) ) {
				$this->errors[] = "{$where}[{$index}]: needs a title and a post or url";
			}
			if ( ! empty( $item['post'] ) ) {
				$this->check_references( "@id:{$item['post']}", "{$where}[{$index}]" );
			}
			$this->check_menu( $item['children'] ?? array(), "{$where}[{$index}].children" );
		}
	}

	/* Deciding what is safe to write */

	private function find_post( $ref ) {
		list( $type, $slug ) = array_pad( explode( '/', $ref, 2 ), 2, '' );
		$found               = get_posts(
			array(
				'post_type'        => $type,
				'name'             => $slug,
				'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);
		return $found[0] ?? 0;
	}

	private function content_hash( $post_id ) {
		clean_post_cache( $post_id );
		$post  = get_post( $post_id );
		$metas = array_filter(
			get_post_meta( $post_id ),
			fn( $key ) => ! preg_match( '/^_(edit|fwb|wp|encloseme|pingme)/', $key ),
			ARRAY_FILTER_USE_KEY
		);
		ksort( $metas );
		return md5( wp_json_encode( array( $post->post_title, $post->post_content, $post->post_excerpt, $metas ) ) );
	}

	private function post_action( $ref ) {
		$id = $this->find_post( $ref );
		if ( ! $id ) {
			return 'create';
		}
		if ( in_array( $ref, $this->force, true ) ) {
			return 'replace';
		}
		$hash = get_post_meta( $id, self::HASH_META, true );
		if ( ! $hash ) {
			return 'skip: exists and was not created by /seed';
		}
		return $hash === $this->content_hash( $id ) ? 'update' : 'skip: edited since the last seed';
	}

	private function setting_action( $name ) {
		$empty = ! ( $this->prefix ? call_user_func( "{$this->prefix}_option", $name ) : get_field( $name, 'option', false ) );
		return $empty || in_array( 'settings', $this->force, true ) ? 'write' : 'skip: already has a value';
	}

	private function front_page_action( $ref ) {
		$current = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		return ! $current || $this->find_post( $ref ) === $current ? 'write' : 'skip: another front page is set';
	}

	public function plan() {
		$plan = array();
		foreach ( $this->posts as $ref => $post ) {
			$plan[ $ref ] = $this->post_action( $ref );
			if ( ! empty( $post['front_page'] ) ) {
				$plan[ "front page: {$ref}" ] = $this->front_page_action( $ref );
			}
		}
		foreach ( array_keys( $this->data['settings'] ) as $name ) {
			$plan[ "settings.{$name}" ] = $this->setting_action( $name );
		}
		foreach ( array_keys( $this->data['menus'] ) as $location ) {
			$plan[ "menu: {$location}" ] = empty( get_nav_menu_locations()[ $location ] ) ? 'create' : 'skip: a menu is assigned';
		}
		return $plan;
	}

	/* Writing */

	private function import_media( $key ) {
		if ( isset( $this->media[ $key ] ) ) {
			return $this->media[ $key ];
		}
		$item  = $this->data['media'][ $key ];
		$path  = $this->media_path( $item );
		$hash  = md5_file( $path );
		$found = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => self::MEDIA_META,
				'meta_value'     => $hash,
			)
		);
		if ( $found ) {
			$this->media[ $key ] = $found[0];
			return $found[0];
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$copy = wp_tempnam( $path );
		copy( $path, $copy );
		$name = sanitize_title( $key ) . '.' . pathinfo( $path, PATHINFO_EXTENSION );
		$id   = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $copy,
			),
			0,
			$item['title'] ?? null
		);
		if ( is_wp_error( $id ) ) {
			throw new RuntimeException( "media.{$key}: " . $id->get_error_message() );
		}
		update_post_meta( $id, self::MEDIA_META, $hash );
		update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( $item['alt'] ?? '' ) ) );
		$this->media[ $key ] = $id;
		return $id;
	}

	private function resolve( $value ) {
		if ( is_array( $value ) ) {
			$value = array_map( array( $this, 'resolve' ), $value );
			return isset( $value['url'], $value['title'] ) ? $value + array( 'target' => '' ) : $value;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^@(media|url|id):(.+)$/', $value, $match ) ) {
			return $value;
		}
		if ( 'media' === $match[1] ) {
			return $this->import_media( $match[2] );
		}
		$id = $this->find_post( $match[2] );
		return 'url' === $match[1] ? get_permalink( $id ) : $id;
	}

	private function save_post( $ref, $post ) {
		$id     = $this->find_post( $ref );
		$admins = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		$values = array(
			'post_type'    => $post['type'],
			'post_name'    => $post['slug'],
			'post_title'   => $post['title'],
			'post_content' => $post['content'] ?? '',
			'post_excerpt' => $post['excerpt'] ?? '',
		);
		$values += $id
			? array( 'ID' => $id )
			: array(
				'post_status' => $post['status'] ?? 'publish',
				'post_author' => $admins[0] ?? 0,
			);
		$saved = wp_insert_post( wp_slash( $id ? $values + get_post( $id, ARRAY_A ) : $values ), true );
		if ( is_wp_error( $saved ) ) {
			throw new RuntimeException( "{$ref}: " . $saved->get_error_message() );
		}
		update_post_meta( $saved, self::HASH_META, $this->content_hash( $saved ) );
		return $saved;
	}

	private function save_fields( $id, $post ) {
		$fields   = $this->resolve( $post['fields'] ?? array() );
		$sections = $this->resolve( $post['sections'] ?? array() );

		if ( $this->prefix ) {
			if ( isset( $post['sections'] ) ) {
				$clean = call_user_func( "{$this->prefix}_sanitize_sections", $sections );
				update_post_meta( $id, "_{$this->prefix}_sections", wp_slash( $clean ) );
			}
			$definition = array_intersect_key( $this->definition( "post-types/{$post['type']}" ), $fields );
			foreach ( call_user_func( "{$this->prefix}_sanitize_fields", $definition, $fields ) as $name => $value ) {
				update_post_meta( $id, "_{$this->prefix}_{$name}", wp_slash( $value ) );
			}
		} else {
			if ( isset( $post['sections'] ) ) {
				$rows = array_map(
					fn( $section ) => array( 'acf_fc_layout' => $section['layout'] ) + ( $section['fields'] ?? array() ),
					$sections
				);
				update_field( $this->sections_field()['key'], wp_slash( $rows ), $id );
			}
			$schema = $this->post_schema( $post['type'] );
			foreach ( $fields as $name => $value ) {
				update_field( $schema[ $name ]['key'], wp_slash( $value ), $id );
			}
		}

		if ( ! empty( $post['thumbnail'] ) ) {
			set_post_thumbnail( $id, $this->resolve( $post['thumbnail'] ) );
		}
		foreach ( $post['terms'] ?? array() as $taxonomy => $terms ) {
			$result = wp_set_object_terms( $id, $terms, $taxonomy );
			if ( is_wp_error( $result ) ) {
				throw new RuntimeException( "{$taxonomy}: " . $result->get_error_message() );
			}
		}
		update_post_meta( $id, self::HASH_META, $this->content_hash( $id ) );
	}

	private function save_settings( $names ) {
		$values = $this->resolve( array_intersect_key( $this->data['settings'], array_flip( $names ) ) );
		if ( $this->prefix ) {
			$definition = array_intersect_key( $this->definition( 'theme-settings' ), $values );
			$option     = "{$this->prefix}_settings";
			$clean      = call_user_func( "{$this->prefix}_sanitize_fields", $definition, $values );
			update_option( $option, array_merge( get_option( $option ) ?: array(), $clean ) );
			return;
		}
		$schema = $this->settings_schema();
		foreach ( $values as $name => $value ) {
			update_field( $schema[ $name ]['key'], wp_slash( $value ), 'option' );
		}
	}

	private function add_menu_items( $menu_id, $items, $parent = 0 ) {
		foreach ( $items as $item ) {
			$args = array(
				'menu-item-title'     => $item['title'],
				'menu-item-status'    => 'publish',
				'menu-item-parent-id' => $parent,
			);
			if ( ! empty( $item['post'] ) ) {
				$args += array(
					'menu-item-type'      => 'post_type',
					'menu-item-object'    => strtok( $item['post'], '/' ),
					'menu-item-object-id' => $this->find_post( $item['post'] ),
				);
			} else {
				$args += array(
					'menu-item-type' => 'custom',
					'menu-item-url'  => $item['url'],
				);
			}
			$id = wp_update_nav_menu_item( $menu_id, 0, wp_slash( $args ) );
			if ( is_wp_error( $id ) ) {
				throw new RuntimeException( 'Menu item: ' . $id->get_error_message() );
			}
			$this->add_menu_items( $menu_id, $item['children'] ?? array(), $id );
		}
	}

	private function save_menu( $location, $items ) {
		$label = get_registered_nav_menus()[ $location ];
		$menu  = wp_create_nav_menu( wp_slash( $label ) );
		if ( is_wp_error( $menu ) ) {
			throw new RuntimeException( "menus.{$location}: " . $menu->get_error_message() );
		}
		$this->add_menu_items( $menu, $items );
		set_theme_mod( 'nav_menu_locations', array( $location => $menu ) + get_nav_menu_locations() );
	}

	public function apply( $plan ) {
		$writes = array_filter( $plan, fn( $action ) => ! str_starts_with( $action, 'skip' ) );
		$ids    = array();
		// All posts first, so links between them resolve.
		foreach ( array_intersect_key( $this->posts, $writes ) as $ref => $post ) {
			$ids[ $ref ] = $this->save_post( $ref, $post );
		}
		foreach ( $ids as $ref => $id ) {
			$this->save_fields( $id, $this->posts[ $ref ] );
		}
		foreach ( array_keys( $this->posts ) as $ref ) {
			if ( isset( $writes[ "front page: {$ref}" ] ) ) {
				update_option( 'page_on_front', $this->find_post( $ref ) );
				update_option( 'show_on_front', 'page' );
			}
		}
		$settings = array_filter( array_keys( $this->data['settings'] ), fn( $name ) => isset( $writes[ "settings.{$name}" ] ) );
		if ( $settings ) {
			$this->save_settings( $settings );
		}
		foreach ( $this->data['menus'] as $location => $items ) {
			if ( isset( $writes[ "menu: {$location}" ] ) ) {
				$this->save_menu( $location, $items );
			}
		}
		foreach ( array_keys( $ids ) as $ref ) {
			WP_CLI::log( "  {$ref} -> " . get_permalink( $this->find_post( $ref ) ) );
		}
	}
}

( function ( $args ) {
	if ( ! Fwb_Seed::is_local() ) {
		WP_CLI::error( 'Refusing to run: ' . home_url() . ' does not look like a local site.' );
	}
	$file = array_shift( $args );
	$data = $file && is_file( $file ) ? json_decode( file_get_contents( $file ), true ) : null;
	if ( ! is_array( $data ) ) {
		WP_CLI::error( 'Pass a valid JSON file: ' . ( $file ? "{$file}: " . json_last_error_msg() : 'none given' ) );
	}

	$apply = false;
	$force = array();
	foreach ( $args as $arg ) {
		if ( 'apply' === $arg ) {
			$apply = true;
		} elseif ( str_starts_with( $arg, 'force=' ) ) {
			$force = explode( ',', substr( $arg, 6 ) );
		} else {
			WP_CLI::error( "Unknown argument: {$arg}" );
		}
	}

	$seed   = new Fwb_Seed( $data, $force );
	$errors = $seed->validate();
	if ( $errors ) {
		WP_CLI::log( implode( "\n", $errors ) );
		WP_CLI::error( count( $errors ) . ' problems found. Nothing was written.' );
	}

	$plan = $seed->plan();
	foreach ( $plan as $what => $action ) {
		WP_CLI::log( "{$what}: {$action}" );
	}
	if ( ! $apply ) {
		WP_CLI::success( 'Preview only. Nothing was written.' );
		return;
	}
	try {
		$seed->apply( $plan );
	} catch ( RuntimeException $e ) {
		WP_CLI::error( 'Stopped part way: ' . $e->getMessage() );
	}
	WP_CLI::success( 'Seeded.' );
} )( $args );
