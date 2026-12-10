<?php
/**
 * Plugin Name: WPZOOM Instagram Social Feed
 * Plugin URI: https://www.wpzoom.com/plugins/instagram-widget/
 * Description: Instagram feed plugin for WordPress - Display beautiful Instagram photos, videos & reels. Easy setup with Gutenberg block, widget, shortcode & Elementor.
 * Version: 2.6.2
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: WPZOOM
 * Author URI: https://www.wpzoom.com/
 * Text Domain: instagram-widget-by-wpzoom
 * Domain Path: /languages
 * License: GPLv2 or later
 */

/**
 * Exit if accessed directly.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WPZOOM_INSTAGRAM_VERSION' ) ) {
	define( 'WPZOOM_INSTAGRAM_VERSION', get_file_data( __FILE__, [ 'Version' ] )[0] ); // phpcs:ignore
}

// Define plugin path constant
if ( ! defined( 'WPZOOM_INSTAGRAM_PLUGIN_PATH' ) ) {
	define( 'WPZOOM_INSTAGRAM_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
}

// Define plugin URL constant
if ( ! defined( 'WPZOOM_INSTAGRAM_PLUGIN_URL' ) ) {
	define( 'WPZOOM_INSTAGRAM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}

require_once WPZOOM_INSTAGRAM_PLUGIN_PATH . 'includes/class-wpzoom-instagram-image-uploader.php';
require_once WPZOOM_INSTAGRAM_PLUGIN_PATH . 'includes/class-wpzoom-instagram-widget-settings.php';
require_once WPZOOM_INSTAGRAM_PLUGIN_PATH . 'includes/class-wpzoom-instagram-general-settings.php';
require_once WPZOOM_INSTAGRAM_PLUGIN_PATH . 'includes/class-wpzoom-instagram-widget-api.php';
require_once WPZOOM_INSTAGRAM_PLUGIN_PATH . 'includes/class-wpzoom-instagram-widget-display.php';
require_once WPZOOM_INSTAGRAM_PLUGIN_PATH . 'includes/class-wpzoom-instagram-widget.php';
require_once WPZOOM_INSTAGRAM_PLUGIN_PATH . 'includes/class-wpzoom-instagram-block.php';
require_once WPZOOM_INSTAGRAM_PLUGIN_PATH . 'includes/class-wpzoom-instagram-assets.php';
require_once WPZOOM_INSTAGRAM_PLUGIN_PATH . 'includes/class-wpzoom-instagram-widget-after-setup.php';
require_once WPZOOM_INSTAGRAM_PLUGIN_PATH . 'includes/class-wpzoom-instagram-email-notification.php';

// Installs, activates and links to the free WPZOOM AI Connect plugin (shared by WPZOOM products).
require_once WPZOOM_INSTAGRAM_PLUGIN_PATH . 'includes/class-wpzoom-ai-connect-installer.php';
// Abilities for AI assistants (WordPress 6.9+ Abilities API).
require_once WPZOOM_INSTAGRAM_PLUGIN_PATH . 'includes/class-wpzoom-instagram-abilities.php';

// WPZOOM Notice Center (submodule at includes/notice-center).
$wpz_notice_center_path = WPZOOM_INSTAGRAM_PLUGIN_PATH . 'includes/notice-center/';
$wpz_notice_center_url  = WPZOOM_INSTAGRAM_PLUGIN_URL . 'includes/notice-center/';
if ( is_admin() && ! class_exists( 'WPZOOM_Notice_Center' ) && file_exists( $wpz_notice_center_path . 'notice-center.php' ) ) {
	require_once $wpz_notice_center_path . 'notice-center.php';
	WPZOOM_Notice_Center::get_instance()->set_assets( array(
		'css_url' => $wpz_notice_center_url . 'assets/notice-center.css',
		'js_url'  => $wpz_notice_center_url . 'assets/notice-center.js',
	) );
}

add_filter( 'wpzoom_notice_center_strings', 'wpzoom_instagram_notice_center_strings' );
function wpzoom_instagram_notice_center_strings( $strings ) {
	return array_merge( (array) $strings, array(
		'title'          => __( 'WPZOOM Notice Center', 'instagram-widget-by-wpzoom' ),
		'subtitle'       => __( 'Stay updated with the latest from WPZOOM products and services!', 'instagram-widget-by-wpzoom' ),
		'dismiss'        => __( 'Dismiss this notice', 'instagram-widget-by-wpzoom' ),
		'dismiss_screen' => __( 'Dismiss this notice.', 'instagram-widget-by-wpzoom' ),
	) );
}

require_once WPZOOM_INSTAGRAM_PLUGIN_PATH . 'includes/class-wpzoom-instagram-review-notice.php';
require_once WPZOOM_INSTAGRAM_PLUGIN_PATH . 'includes/class-wpzoom-instagram-ai.php';
require_once WPZOOM_INSTAGRAM_PLUGIN_PATH . 'includes/class-wpzoom-instagram-ai-tip.php';

add_filter( 'script_loader_src', 'wpzoom_instagram_asset_cache_version', 10, 1 );
add_filter( 'style_loader_src', 'wpzoom_instagram_asset_cache_version', 10, 1 );
/**
 * Versions this plugin's built scripts and styles by their modification time, so browsers
 * never keep a stale copy of a file that changed without the plugin version changing.
 *
 * @param  string $src Asset URL.
 * @return string
 */
function wpzoom_instagram_asset_cache_version( $src ) {
	$base = WPZOOM_INSTAGRAM_PLUGIN_URL . 'dist/';

	if ( ! is_string( $src ) || 0 !== strpos( $src, $base ) ) {
		return $src;
	}

	$file = WPZOOM_INSTAGRAM_PLUGIN_PATH . 'dist/' . strtok( substr( $src, strlen( $base ) ), '?' );

	if ( 0 !== validate_file( substr( $file, strlen( WPZOOM_INSTAGRAM_PLUGIN_PATH ) ) ) || ! is_file( $file ) ) {
		return $src;
	}

	return add_query_arg( 'ver', WPZOOM_INSTAGRAM_VERSION . '-' . filemtime( $file ), $src );
}

add_action( 'admin_notices', 'wpzoom_instagram_pro_outdated_notice' );
/**
 * Asks for an update of the PRO add-on when the installed copy predates the features that moved into it.
 */
function wpzoom_instagram_pro_outdated_notice() {
	if ( ! defined( 'WPZOOM_INSTAGRAM_PRO_VERSION' ) || class_exists( '\\WPZOOM\\Instagram_Pro\\Moderation', false ) || ! current_user_can( 'update_plugins' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-warning"><p>%s</p></div>',
		wp_kses(
			sprintf(
				/* translators: %s: URL of the Plugins screen. */
				__( '<strong>WPZOOM Instagram PRO needs an update.</strong> Insights, the stories row and post moderation are now provided by the PRO plugin itself, and stay unavailable until it is updated. <a href="%s">Go to Plugins</a>', 'instagram-widget-by-wpzoom' ),
				esc_url( admin_url( 'plugins.php' ) )
			),
			array(
				'strong' => array(),
				'a'      => array( 'href' => array() ),
			)
		)
	);
}

add_action( 'widgets_init', 'zoom_instagram_widget_register' );
function zoom_instagram_widget_register() {
	register_widget( 'Wpzoom_Instagram_Widget' );
}

/* Display a notice that can be dismissed */

// add_action( 'admin_notices', 'wpzoom_instagram_admin_notice' );

function wpzoom_instagram_admin_notice() {
	global $current_user, $pagenow;

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$options = WPZOOM_Instagram_Widget_Settings::get_instance()->get_settings();

	if ( ! isset( $options['basic-access-token'] ) || empty( $options['basic-access-token'] ) ) {
		$hide_notices_url = wpzoom_instagram_get_notice_dismiss_url();

		$notice_message  = '<strong>' . __( 'Please configure Instagram Widget', 'instagram-widget-by-wpzoom' ) . '</strong><br/>';
		$notice_message .= sprintf( __( 'If you have just installed or updated this plugin, please go to the %1$s and %2$s it with your Instagram account.', 'instagram-widget-by-wpzoom' ), '<a href="edit.php?post_type=wpz-insta_user">' . __( 'Settings page', 'instagram-widget-by-wpzoom' ) . '</a>', '<strong>' . __( 'connect', 'instagram-widget-by-wpzoom' ) . '</strong>' ) . '&nbsp;';
		$notice_message .= __( 'You have to generate Instagram Access Token to allow widget to display your media.', 'instagram-widget-by-wpzoom' );
		$notice_message .= '<a style="text-decoration: none" class="notice-dismiss" href="' . $hide_notices_url . '"></a>';

		$options['admin-notice-message'] = $notice_message;

		update_option( WPZOOM_Instagram_Widget_Settings::get_instance()->get_option_name(), $options );
	}

	/* Check that the user hasn't already clicked to ignore the message */
	$user_id = $current_user->ID;
	if ( ! get_user_meta( $user_id, 'wpzoom_instagram_admin_notice', true ) ) {
		if ( isset( $options['admin-notice-message'] ) && ! empty( $options['admin-notice-message'] ) ) {
			echo '<div class="notice-warning notice" style="position:relative"><p>';
			echo wp_kses_post( $options['admin-notice-message'] );
			echo '</p></div>';
		}
	}

	if ( 'options-general.php' === $pagenow && ( isset( $_GET['page'] ) && 'wpzoom-instagram-widget' === $_GET['page'] ) ) {
		if ( isset( $options['refresh-access-token'] ) && ! empty( $options['refresh-access-token'] ) ) {
			// Inform user in settings page when Access Token was refreshed.
			add_settings_error(
				'wpzoom-instagram-refresh-access-token',
				esc_attr( 'wpzoom-instagram-widget-refresh-access-token' ),
				$options['refresh-access-token'],
				'info'
			);

			$options['refresh-access-token'] = '';

			update_option( WPZOOM_Instagram_Widget_Settings::get_instance()->get_option_name(), $options );
		}
	}
}

// add_action( 'admin_init', 'wpzoom_instagram_ignore_admin_notice' );

function wpzoom_instagram_ignore_admin_notice() {
	global $current_user;
	$user_id = $current_user->ID;
	/* If user clicks to ignore the notice, add that to their user meta */
	if ( isset( $_GET['wpzoom_instagram_ignore_admin_notice'] ) && '0' == $_GET['wpzoom_instagram_ignore_admin_notice'] ) {
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( $_GET['_wpnonce'], 'wpzoom_instagram_dismiss_notice' ) ) {
			return;
		}
		add_user_meta( $user_id, 'wpzoom_instagram_admin_notice', 'true', true );
	}
}

function wpzoom_instagram_get_notice_dismiss_url() {
	/**
	 * Fixed dismiss url
	 *
	 * @since 1.7.5
	 */
	$base_url = wpzoom_instagram_get_current_admin_url() ? wpzoom_instagram_get_current_admin_url() : admin_url( 'edit.php?post_type=wpz-insta_user' );
	$hide_notices_url = html_entity_decode( // to convert &amp;s to normal &, otherwise produces invalid link.
		wp_nonce_url(
			add_query_arg(
				array(
					'wpzoom_instagram_ignore_admin_notice' => '0',
				),
				$base_url
			),
			'wpzoom_instagram_dismiss_notice'
		)
	);

	return $hide_notices_url;
}

function wpzoom_instagram_get_default_settings() {
	return array(
		'access-token'             => '',
		'basic-access-token'       => '',
		'request-type'             => 'with-basic-access-token',
		'username'                 => '',
		'transient-lifetime-value' => 1,
		'transient-lifetime-type'  => 'days',
		'is-forced-timeout'        => '',
		'request-timeout-value'    => 15,
		'user-info-avatar'         => '',
		'user-info-fullname'       => '',
		'user-info-biography'      => '',
		'load-css-js'              => '',
	);
}

add_action(
	'init',
	function () {
		$option_name = 'wpzoom-instagram-transition-between-4_7-4_8-versions';
		if ( empty( get_option( $option_name ) ) ) {
			update_option( $option_name, true );
			delete_transient( 'zoom_instagram_is_configured' );
		}

		Wpzoom_Instagram_Widget_Display::getInstance()->init();
	}
);

/**
 * Get current admin page URL.
 *
 * Returns an empty string if it cannot generate a URL.
 *
 * @internal
 * @since 1.7.5
 * @return string
 */
function wpzoom_instagram_get_current_admin_url() {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	$uri = preg_replace( '|^.*/wp-admin/|i', '', $uri );

	if ( ! $uri ) {
		return '';
	}

	return remove_query_arg( array( '_wpnonce', 'wpzoom_instagram_ignore_admin_notice' ), admin_url( $uri ) );
}

/**
 * Load textdomain
 *
 * @since 1.7.7
 */
function wpzoom_instagram_load_plugin_textdomain() {
	load_plugin_textdomain( 'instagram-widget-by-wpzoom', false, basename( dirname( __FILE__ ) ) . '/languages/' );
}
add_action( 'init', 'wpzoom_instagram_load_plugin_textdomain' );

register_deactivation_hook( __FILE__, 'wpzoom_instagram_plugin_deactivation' );

function wpzoom_instagram_plugin_deactivation() {
	wp_clear_scheduled_hook( 'wpzoom_instagram_widget_cron_hook' );
}

/**
 * Check if the Elementor Page Builder is enabled load the widget
 */
add_action( 'plugins_loaded', function() {
	if ( defined( 'ELEMENTOR_VERSION' ) && is_callable( 'Elementor\Plugin::instance' ) ) {
		require_once WPZOOM_INSTAGRAM_PLUGIN_PATH . 'elementor/class-wpzoom-instagram-elementor.php';
	}
} );