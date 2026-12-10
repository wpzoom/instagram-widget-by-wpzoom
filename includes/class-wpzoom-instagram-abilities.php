<?php
/**
 * Abilities (WordPress 6.9+ Abilities API) for WPZOOM Instagram Social Feed.
 *
 * AI assistants connected through any MCP connector that runs abilities (the free WPZOOM AI Connect plugin, the
 * WordPress MCP Adapter and others) can list the Instagram feeds, read a feed's settings, list the connected Instagram
 * accounts, and, when the site owner turns write access on in Instagram > Settings, change how a feed looks.
 *
 * Every ability needs manage_options, the capability the plugin's own screens use. The write ability is always
 * registered, so an assistant can find it, but refuses to run while write access is off and says where to turn it on.
 *
 * Never returned: access tokens, Facebook page IDs or anything else that would let someone act as the account.
 *
 * @package WPZOOM_Instagram_Widget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the plugin's abilities.
 */
class WPZOOM_Instagram_Abilities {

	/** The general settings option, which holds the write access switch under WRITE_KEY. */
	const OPTION = 'wpzoom-instagram-general-settings';

	/** Key of the write access switch in the general settings option: '1' on, '' or missing off. */
	const WRITE_KEY = 'ai-write';

	/** Capability every ability checks. */
	const CAPABILITY = 'manage_options';

	/** Prefix of the ability names. */
	const NS = 'wpzoom-instagram';

	/** Layout names and the numbers the plugin stores. */
	const LAYOUTS = array(
		'grid'      => 0,
		'fullwidth' => 1,
		'masonry'   => 2,
		'carousel'  => 3,
	);

	/**
	 * Hooks the registration, when the Abilities API exists.
	 */
	public static function init() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Whether write access is on.
	 *
	 * @return bool
	 */
	public static function write_enabled() {
		$settings = get_option( self::OPTION );
		return is_array( $settings ) && ! empty( $settings[ self::WRITE_KEY ] ) && wp_validate_boolean( $settings[ self::WRITE_KEY ] );
	}

	/**
	 * The shared "wpzoom" category, unless another WPZOOM product registered it first.
	 */
	public static function register_category() {
		if ( wp_has_ability_category( 'wpzoom' ) ) {
			return;
		}
		wp_register_ability_category(
			'wpzoom',
			array(
				'label'       => __( 'WPZOOM', 'instagram-widget-by-wpzoom' ),
				'description' => __( 'Understand and change WPZOOM themes and plugins on this site.', 'instagram-widget-by-wpzoom' ),
			)
		);
	}

	/* ---------- permissions ---------- */

	/**
	 * Permission for read abilities.
	 *
	 * @return bool
	 */
	public static function can_read() {
		return current_user_can( self::CAPABILITY );
	}

	/**
	 * Permission for the write ability: the capability, and write access turned on.
	 *
	 * @return bool|WP_Error
	 */
	public static function can_write() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return false;
		}
		if ( ! self::write_enabled() ) {
			return new WP_Error(
				'wpzoom_instagram_write_off',
				__( 'Write access for AI assistants is off. The site owner can turn it on in Instagram > Settings, under "Manage your Instagram feeds with AI".', 'instagram-widget-by-wpzoom' )
			);
		}
		return true;
	}

	/* ---------- registration ---------- */

	/**
	 * Ability meta: annotations and MCP visibility.
	 *
	 * @param bool $readonly   Changes nothing.
	 * @param bool $idempotent Same input, same result.
	 * @return array
	 */
	private static function meta( $readonly, $idempotent ) {
		return array(
			'show_in_rest' => true,
			'annotations'  => array(
				'readonly'    => $readonly,
				'destructive' => false,
				'idempotent'  => $idempotent,
			),
			'mcp'          => array( 'public' => true ),
		);
	}

	/**
	 * The feed settings the write ability may change, as a JSON schema per setting.
	 *
	 * @return array
	 */
	private static function display_schema() {
		$bool  = array( 'type' => 'boolean' );
		$color = array(
			'type'        => 'string',
			'description' => __( 'Hex color such as #ffffff, or an empty string for the default.', 'instagram-widget-by-wpzoom' ),
		);
		$cols  = array(
			'type'    => 'integer',
			'minimum' => 1,
			'maximum' => 12,
		);
		return array(
			'layout'                         => array(
				'type' => 'string',
				'enum' => array_keys( self::LAYOUTS ),
			),
			'item-num'                       => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'maximum'     => 100,
				'description' => __( 'Number of posts shown.', 'instagram-widget-by-wpzoom' ),
			),
			'col-num'                        => array_merge( $cols, array( 'description' => __( 'Columns on desktop (grid and masonry).', 'instagram-widget-by-wpzoom' ) ) ),
			'col-num_tablet'                 => $cols,
			'col-num_mobile'                 => $cols,
			'col-num_responsive-enabled'     => array_merge( $bool, array( 'description' => __( 'Use the tablet and mobile column numbers.', 'instagram-widget-by-wpzoom' ) ) ),
			'perpage-num'                    => array_merge( $cols, array( 'description' => __( 'Posts per slide on desktop (carousel).', 'instagram-widget-by-wpzoom' ) ) ),
			'perpage-num_tablet'             => $cols,
			'perpage-num_mobile'             => $cols,
			'perpage-num_responsive-enabled' => $bool,
			'spacing-between'                => array(
				'type'        => 'number',
				'minimum'     => 0,
				'maximum'     => 100,
				'description' => __( 'Space between posts, in pixels.', 'instagram-widget-by-wpzoom' ),
			),
			'image-aspect-ratio'             => array(
				'type' => 'string',
				'enum' => array( 'square', 'portrait' ),
			),
			'image-size'                     => array(
				'type' => 'string',
				'enum' => array( 'thumbnail', 'low_resolution', 'standard_resolution', 'default_algorithm' ),
			),
			'allowed-post-types'             => array(
				'type'     => 'array',
				'items'    => array(
					'type' => 'string',
					'enum' => array( 'IMAGE', 'VIDEO', 'CAROUSEL_ALBUM' ),
				),
				'minItems' => 1,
			),
			'show-account-name'              => $bool,
			'show-account-username'          => $bool,
			'show-account-image'             => $bool,
			'show-account-bio'               => $bool,
			'show-account-stats'             => $bool,
			'show-account-badge'             => $bool,
			'show-view-button'               => $bool,
			'view-button-text'               => array( 'type' => 'string' ),
			'view-button-bg-color'           => $color,
			'show-load-more'                 => $bool,
			'load-more-text'                 => array( 'type' => 'string' ),
			'load-more-color'                => $color,
			'bg-color'                       => $color,
			'border-radius'                  => array(
				'type'    => 'number',
				'minimum' => 0,
				'maximum' => 100,
			),
			'show-overlay'                   => $bool,
			'show-media-type-icons'          => $bool,
			'hover-link'                     => $bool,
			'hover-date'                     => $bool,
			'lightbox'                       => $bool,
			'lazy-load'                      => $bool,
			'show-likes'                     => $bool,
			'show-comments'                  => $bool,
		);
	}

	/**
	 * Registers the abilities.
	 */
	public static function register() {
		$object = array(
			'type'                 => 'object',
			'additionalProperties' => true,
		);
		$no_input = array(
			'type'                 => 'object',
			'properties'           => array(),
			'additionalProperties' => false,
			'default'              => array(),
		);

		wp_register_ability(
			self::NS . '/list-feeds',
			array(
				'label'               => __( 'List Instagram feeds', 'instagram-widget-by-wpzoom' ),
				'description'         => __( 'Lists the Instagram feeds made with WPZOOM Instagram Social Feed: id, title, shortcode to place it, the Instagram account it shows, layout and number of posts. Use the id with wpzoom-instagram/get-feed and wpzoom-instagram/update-feed-display.', 'instagram-widget-by-wpzoom' ),
				'category'            => 'wpzoom',
				'input_schema'        => $no_input,
				'output_schema'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'feeds' => array( 'type' => 'array' ),
					),
					'additionalProperties' => true,
				),
				'execute_callback'    => array( __CLASS__, 'list_feeds' ),
				'permission_callback' => array( __CLASS__, 'can_read' ),
				'meta'                => self::meta( true, true ),
			)
		);

		wp_register_ability(
			self::NS . '/get-feed',
			array(
				'label'               => __( 'Get an Instagram feed', 'instagram-widget-by-wpzoom' ),
				'description'         => __( 'Returns one Instagram feed with all its settings (layout, number of posts, columns, header, buttons, colors, lightbox and more) and their current values. Layout is returned as a name: grid, fullwidth, masonry or carousel.', 'instagram-widget-by-wpzoom' ),
				'category'            => 'wpzoom',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'feed_id' => array(
							'type'        => 'integer',
							'description' => __( 'Feed id from wpzoom-instagram/list-feeds.', 'instagram-widget-by-wpzoom' ),
						),
					),
					'required'             => array( 'feed_id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => $object,
				'execute_callback'    => array( __CLASS__, 'get_feed' ),
				'permission_callback' => array( __CLASS__, 'can_read' ),
				'meta'                => self::meta( true, true ),
			)
		);

		wp_register_ability(
			self::NS . '/list-sources',
			array(
				'label'               => __( 'List connected Instagram accounts', 'instagram-widget-by-wpzoom' ),
				'description'         => __( 'Lists the Instagram accounts connected to WPZOOM Instagram Social Feed: id, name, username, account and connection type, whether the connection works or has expired, when it expires, and which feeds use it. Access tokens are never returned. Reconnecting an account is done by the site owner in Instagram > Accounts.', 'instagram-widget-by-wpzoom' ),
				'category'            => 'wpzoom',
				'input_schema'        => $no_input,
				'output_schema'       => array(
					'type'                 => 'object',
					'properties'           => array(
						'sources' => array( 'type' => 'array' ),
					),
					'additionalProperties' => true,
				),
				'execute_callback'    => array( __CLASS__, 'list_sources' ),
				'permission_callback' => array( __CLASS__, 'can_read' ),
				'meta'                => self::meta( true, true ),
			)
		);

		wp_register_ability(
			self::NS . '/update-feed-display',
			array(
				'label'               => __( 'Update how an Instagram feed looks', 'instagram-widget-by-wpzoom' ),
				'description'         => __( 'Changes display settings of one Instagram feed: layout (grid, fullwidth, masonry, carousel), number of posts, columns per device, posts per carousel slide, spacing, image ratio and size, which post types show, the header (name, username, picture, bio, stats), the View on Instagram and Load More buttons and their text and colors, background color, overlay, lightbox and more. Only the settings you send change. Live on the site at once, so confirm with the user first. Needs write access (Instagram > Settings).', 'instagram-widget-by-wpzoom' ),
				'category'            => 'wpzoom',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'feed_id'  => array(
							'type'        => 'integer',
							'description' => __( 'Feed id from wpzoom-instagram/list-feeds.', 'instagram-widget-by-wpzoom' ),
						),
						'settings' => array(
							'type'                 => 'object',
							'description'          => __( 'Setting name => new value.', 'instagram-widget-by-wpzoom' ),
							'properties'           => self::display_schema(),
							'additionalProperties' => false,
							'minProperties'        => 1,
						),
					),
					'required'             => array( 'feed_id', 'settings' ),
					'additionalProperties' => false,
				),
				'output_schema'       => $object,
				'execute_callback'    => array( __CLASS__, 'update_feed_display' ),
				'permission_callback' => array( __CLASS__, 'can_write' ),
				'meta'                => self::meta( false, true ),
			)
		);
	}

	/* ---------- helpers ---------- */

	/**
	 * A feed post, or an error.
	 *
	 * @param mixed $feed_id Feed id.
	 * @return WP_Post|WP_Error
	 */
	private static function feed( $feed_id ) {
		$post = get_post( (int) $feed_id );
		if ( ! $post || 'wpz-insta_feed' !== $post->post_type || 'trash' === $post->post_status ) {
			return new WP_Error( 'wpzoom_instagram_no_feed', __( 'No Instagram feed with that id. List them with wpzoom-instagram/list-feeds.', 'instagram-widget-by-wpzoom' ) );
		}
		return $post;
	}

	/**
	 * The ids of the accounts a feed shows (one, or several with PRO's multi-account feeds).
	 *
	 * @param int $feed_id Feed id.
	 * @return int[]
	 */
	private static function feed_source_ids( $feed_id ) {
		$ids = array( (int) WPZOOM_Instagram_Widget_Settings::get_feed_setting_value( $feed_id, 'user-id' ) );
		$more = (string) WPZOOM_Instagram_Widget_Settings::get_feed_setting_value( $feed_id, 'user-ids' );
		if ( '' !== $more ) {
			$ids = array_merge( $ids, array_map( 'intval', explode( ',', $more ) ) );
		}
		return array_values( array_unique( array_filter( $ids, static function ( $id ) {
			return $id > 0;
		} ) ) );
	}

	/**
	 * A feed's display settings in the shape update-feed-display takes.
	 *
	 * @param int $feed_id Feed id.
	 * @return array
	 */
	private static function display_values( $feed_id ) {
		$values = array();
		foreach ( array_keys( self::display_schema() ) as $key ) {
			$value = WPZOOM_Instagram_Widget_Settings::get_feed_setting_value( $feed_id, $key );
			if ( 'layout' === $key ) {
				$value = (string) array_search( (int) $value, self::LAYOUTS, true );
			} elseif ( 'allowed-post-types' === $key ) {
				$value = array_values( array_filter( explode( ',', (string) $value ) ) );
			}
			$values[ $key ] = $value;
		}
		return $values;
	}

	/* ---------- callbacks ---------- */

	/**
	 * Execute callback of list-feeds.
	 *
	 * @return array
	 */
	public static function list_feeds() {
		$feeds = array();
		$posts = get_posts(
			array(
				'post_type'      => 'wpz-insta_feed',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => 200,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		foreach ( $posts as $post ) {
			$sources = array();
			foreach ( self::feed_source_ids( $post->ID ) as $source_id ) {
				$sources[] = array(
					'id'       => $source_id,
					'username' => (string) get_post_meta( $source_id, '_wpz-insta_user_name', true ),
				);
			}
			$layout  = (int) WPZOOM_Instagram_Widget_Settings::get_feed_setting_value( $post->ID, 'layout' );
			$feeds[] = array(
				'id'        => $post->ID,
				'title'     => get_the_title( $post ),
				'status'    => $post->post_status,
				'shortcode' => '[instagram feed="' . $post->ID . '"]',
				'sources'   => $sources,
				'layout'    => (string) array_search( $layout, self::LAYOUTS, true ),
				'item-num'  => (int) WPZOOM_Instagram_Widget_Settings::get_feed_setting_value( $post->ID, 'item-num' ),
				'edit_url'  => admin_url( 'post.php?post=' . $post->ID . '&action=edit' ),
			);
		}
		return array( 'feeds' => $feeds );
	}

	/**
	 * Execute callback of get-feed.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function get_feed( $input ) {
		$post = self::feed( isset( $input['feed_id'] ) ? $input['feed_id'] : 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$settings = WPZOOM_Instagram_Widget_Settings::get_all_feed_settings_values( $post->ID );
		if ( isset( $settings['layout'] ) ) {
			$settings['layout'] = (string) array_search( (int) $settings['layout'], self::LAYOUTS, true );
		}
		return array(
			'id'                => $post->ID,
			'title'             => get_the_title( $post ),
			'status'            => $post->post_status,
			'shortcode'         => '[instagram feed="' . $post->ID . '"]',
			'source_ids'        => self::feed_source_ids( $post->ID ),
			'settings'          => $settings,
			'editable_settings' => array_keys( self::display_schema() ),
			'edit_url'          => admin_url( 'post.php?post=' . $post->ID . '&action=edit' ),
		);
	}

	/**
	 * Execute callback of list-sources. Tokens and page ids stay out of the result.
	 *
	 * @return array
	 */
	public static function list_sources() {
		$feeds_of = array();
		foreach ( get_posts( array( 'post_type' => 'wpz-insta_feed', 'post_status' => 'any', 'posts_per_page' => 200, 'fields' => 'ids' ) ) as $feed_id ) {
			foreach ( self::feed_source_ids( (int) $feed_id ) as $source_id ) {
				$feeds_of[ $source_id ][] = (int) $feed_id;
			}
		}

		$sources = array();
		$posts   = get_posts(
			array(
				'post_type'      => 'wpz-insta_user',
				'post_status'    => 'any',
				'posts_per_page' => 200,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		foreach ( $posts as $post ) {
			$has_token = '' !== (string) get_post_meta( $post->ID, '_wpz-insta_token', true );
			$expires   = (int) get_post_meta( $post->ID, '_wpz-insta_token_expire', true );
			if ( ! $has_token ) {
				$status = 'not_connected';
			} elseif ( $expires > 0 && $expires < time() ) {
				$status = 'expired';
			} else {
				$status = 'connected';
			}
			$sources[] = array(
				'id'              => $post->ID,
				'name'            => get_the_title( $post ),
				'username'        => (string) get_post_meta( $post->ID, '_wpz-insta_user_name', true ),
				'account_type'    => (string) get_post_meta( $post->ID, '_wpz-insta_account-type', true ),
				'connection_type' => (string) get_post_meta( $post->ID, '_wpz-insta_connection-type', true ),
				'status'          => $status,
				'expires'         => $expires > 0 ? gmdate( 'c', $expires ) : null,
				'feeds'           => isset( $feeds_of[ $post->ID ] ) ? $feeds_of[ $post->ID ] : array(),
			);
		}
		return array(
			'sources'      => $sources,
			'accounts_url' => admin_url( 'edit.php?post_type=wpz-insta_user' ),
		);
	}

	/**
	 * Execute callback of update-feed-display. Stores each value the way the feed editor does.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function update_feed_display( $input ) {
		$post = self::feed( isset( $input['feed_id'] ) ? $input['feed_id'] : 0 );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$changes = isset( $input['settings'] ) && is_array( $input['settings'] ) ? $input['settings'] : array();
		$schema  = self::display_schema();
		$changes = array_intersect_key( $changes, $schema );
		if ( ! $changes ) {
			return new WP_Error( 'wpzoom_instagram_nothing', __( 'Send at least one setting in "settings".', 'instagram-widget-by-wpzoom' ) );
		}

		// Validate everything before writing anything.
		$store = array();
		foreach ( $changes as $key => $value ) {
			if ( 'layout' === $key ) {
				$store[ $key ] = self::LAYOUTS[ $value ];
			} elseif ( 'allowed-post-types' === $key ) {
				$store[ $key ] = implode( ',', array_values( array_unique( (array) $value ) ) );
			} elseif ( false !== strpos( $key, 'color' ) ) {
				$color = '' === $value ? '' : sanitize_hex_color( $value );
				if ( null === $color ) {
					/* translators: %s: setting name. */
					return new WP_Error( 'wpzoom_instagram_color', sprintf( __( '%s must be a hex color such as #ffffff, or an empty string.', 'instagram-widget-by-wpzoom' ), $key ) );
				}
				$store[ $key ] = $color;
			} elseif ( 'boolean' === $schema[ $key ]['type'] ) {
				$store[ $key ] = $value ? '1' : '0';
			} elseif ( 'integer' === $schema[ $key ]['type'] ) {
				$store[ $key ] = (int) $value;
			} elseif ( 'number' === $schema[ $key ]['type'] ) {
				$store[ $key ] = (string) (float) $value;
			} else {
				$store[ $key ] = sanitize_textarea_field( (string) $value );
			}
		}

		$before = self::display_values( $post->ID );
		foreach ( $store as $key => $value ) {
			update_post_meta( $post->ID, '_wpz-insta_' . $key, $value );
		}
		if ( isset( $store['allowed-post-types'] ) ) {
			delete_post_meta( $post->ID, '_wpz-insta_hide-video-thumbs' );
		}
		// The number of posts and the post types are part of the cached Instagram data; refetch it.
		if ( ( isset( $store['item-num'] ) && (int) $before['item-num'] !== $store['item-num'] ) || ( isset( $store['allowed-post-types'] ) && implode( ',', $before['allowed-post-types'] ) !== $store['allowed-post-types'] ) ) {
			WPZOOM_Instagram_Widget_Settings::clear_all_feed_caches();
		}
		$after = self::display_values( $post->ID );

		$updated = array();
		foreach ( array_keys( $store ) as $key ) {
			$updated[] = array(
				'setting' => $key,
				'before'  => $before[ $key ],
				'after'   => $after[ $key ],
			);
		}
		return array(
			'feed_id'  => $post->ID,
			'updated'  => $updated,
			'edit_url' => admin_url( 'post.php?post=' . $post->ID . '&action=edit' ),
		);
	}
}

WPZOOM_Instagram_Abilities::init();
