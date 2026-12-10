<?php
/**
 * "Manage your Instagram feeds with AI": a section of the plugin's Settings screen.
 *
 * Example prompts that the plugin's abilities (class-wpzoom-instagram-abilities.php) can carry out, the button that
 * installs, activates or opens the free WPZOOM AI Connect plugin (the shared WPZOOM_AI_Connect_Installer class), and
 * the switch that gives AI assistants write access, saved with the other general settings. Nothing is installed
 * until the user clicks the button, and the button only shows to users who may take that step.
 *
 * @package WPZOOM_Instagram_Widget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The AI section of Instagram > Settings.
 */
class WPZOOM_Instagram_AI {

	/** Settings page the section is added to. */
	const PAGE = 'wpzoom-instagram-general-settings';
	/** Screen id of Instagram > Settings. */
	const SCREEN = 'wpz-insta_feed_page_wpz-insta_settings';
	/** Anchor of the section. */
	const ANCHOR = 'wpz-insta-ai';
	/** Product slug AI Connect records as the install source. */
	const SOURCE = 'instagram-widget';

	/**
	 * Hooks.
	 */
	public static function init() {
		// After WPZOOM_Instagram_General_Settings::option_panel_init(), so the section comes last.
		add_action( 'admin_init', array( __CLASS__, 'add_section' ), 20 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'styles' ), 110 );
	}

	/**
	 * Instagram > Settings, at the AI section.
	 *
	 * @return string
	 */
	public static function url() {
		return admin_url( 'edit.php?post_type=wpz-insta_feed&page=wpz-insta_settings#' . self::ANCHOR );
	}

	/**
	 * Where AI Connect stands: 'unsupported', 'missing', 'inactive' or 'active'.
	 *
	 * @return string
	 */
	public static function state() {
		if ( class_exists( 'WPZOOM_AI_Connect_Installer' ) ) {
			return WPZOOM_AI_Connect_Installer::state();
		}
		return function_exists( 'wp_register_ability' ) ? 'missing' : 'unsupported';
	}

	/**
	 * Labels for the shared installer button, in this plugin's text domain.
	 *
	 * @return array
	 */
	public static function labels() {
		return array(
			'install'           => __( 'Install AI Connect', 'instagram-widget-by-wpzoom' ),
			'activate'          => __( 'Activate AI Connect', 'instagram-widget-by-wpzoom' ),
			'open'              => __( 'Connect your AI', 'instagram-widget-by-wpzoom' ),
			'installing'        => __( 'Installing AI Connect…', 'instagram-widget-by-wpzoom' ),
			'activating'        => __( 'Activating…', 'instagram-widget-by-wpzoom' ),
			'done'              => __( 'Done. Opening AI Connect…', 'instagram-widget-by-wpzoom' ),
			'failed'            => __( 'That did not work:', 'instagram-widget-by-wpzoom' ),
			'fallback'          => __( 'Install it from WordPress instead', 'instagram-widget-by-wpzoom' ),
			'error_unsupported' => __( 'WPZOOM AI Connect needs WordPress 6.9 or newer.', 'instagram-widget-by-wpzoom' ),
			'error_install'     => __( 'You are not allowed to install plugins on this site.', 'instagram-widget-by-wpzoom' ),
			'error_activate'    => __( 'You are not allowed to activate plugins on this site.', 'instagram-widget-by-wpzoom' ),
			'error_files'       => __( 'WordPress could not write the plugin files here.', 'instagram-widget-by-wpzoom' ),
		);
	}

	/**
	 * Example requests the abilities can carry out.
	 *
	 * @return string[]
	 */
	public static function prompts() {
		return array(
			__( 'Show my Instagram feed as a carousel with 12 posts', 'instagram-widget-by-wpzoom' ),
			__( 'Use 4 columns on desktop and 2 on phones, and hide the Load More button', 'instagram-widget-by-wpzoom' ),
			__( 'Which Instagram accounts are connected, and when do their connections expire?', 'instagram-widget-by-wpzoom' ),
		);
	}

	/**
	 * The section and, where abilities can run, the write access field.
	 */
	public static function add_section() {
		add_settings_section(
			'wpzoom_instagram_ai_section',
			'',
			array( __CLASS__, 'render_section' ),
			self::PAGE
		);
		if ( 'unsupported' !== self::state() ) {
			add_settings_field(
				'wpzoom_instagram_general_settings_ai_write',
				esc_html__( 'Write access', 'instagram-widget-by-wpzoom' ),
				array( __CLASS__, 'render_write_field' ),
				self::PAGE,
				'wpzoom_instagram_ai_section'
			);
		}
	}

	/**
	 * Heading, sentence, prompts, button and link.
	 */
	public static function render_section() {
		$state = self::state();
		?>
		<br/>
		<hr/>
		<div id="<?php echo esc_attr( self::ANCHOR ); ?>" class="wpz-insta-ai">
			<h2 class="section-title"><?php esc_html_e( 'Manage your Instagram feeds with AI', 'instagram-widget-by-wpzoom' ); ?></h2>
			<p><?php esc_html_e( 'Connect Claude, ChatGPT or another AI assistant to this site with the free WPZOOM AI Connect plugin, then ask in plain words. It asks before it changes anything.', 'instagram-widget-by-wpzoom' ); ?></p>
			<?php if ( 'unsupported' === $state ) : ?>
				<p class="description"><?php esc_html_e( 'AI features need WordPress 6.9 or newer.', 'instagram-widget-by-wpzoom' ); ?></p>
			<?php else : ?>
				<p><strong><?php esc_html_e( 'For example:', 'instagram-widget-by-wpzoom' ); ?></strong></p>
				<ul class="wpz-insta-ai__prompts">
					<?php foreach ( self::prompts() as $prompt ) : ?>
						<li>“<?php echo esc_html( $prompt ); ?>”</li>
					<?php endforeach; ?>
				</ul>
				<p class="wpz-insta-ai__actions">
					<?php
					if ( class_exists( 'WPZOOM_AI_Connect_Installer' ) ) {
						WPZOOM_AI_Connect_Installer::button(
							array(
								'source'       => self::SOURCE,
								'class'        => 'button button-primary',
								'labels'       => self::labels(),
								'status_class' => 'wpz-insta-ai__status',
							)
						);
					}
					?>
					<a href="https://www.wpzoom.com/plugins/ai-connect/" target="_blank" rel="noopener"><?php esc_html_e( 'Learn more', 'instagram-widget-by-wpzoom' ); ?></a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The write access checkbox, stored in the general settings option like the screen's other checkboxes.
	 */
	public static function render_write_field() {
		?>
		<input class="regular-text code"
			id="wpzoom-instagram-widget-settings_ai-write"
			name="<?php echo esc_attr( WPZOOM_Instagram_Abilities::OPTION . '[' . WPZOOM_Instagram_Abilities::WRITE_KEY . ']' ); ?>"
			<?php checked( WPZOOM_Instagram_Abilities::write_enabled() ); ?>
			value="1"
			type="checkbox">
		<label for="wpzoom-instagram-widget-settings_ai-write"><?php esc_html_e( 'Let AI assistants change how your feeds look', 'instagram-widget-by-wpzoom' ); ?></label>
		<p class="description"><?php esc_html_e( 'When this is off, AI assistants can only read your feeds and connected accounts. Access tokens are never shared. Only administrators can use these abilities.', 'instagram-widget-by-wpzoom' ); ?></p>
		<?php
	}

	/**
	 * A few rules for the section, on the Settings screen only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function styles( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::SCREEN !== $screen->id ) {
			return;
		}
		$css = '.wpz-insta-ai{max-width:720px}'
			. '.wpz-insta-ai__prompts{margin:0 0 16px;padding:0;list-style:none}'
			. '.wpz-insta-ai__prompts li{margin:0 0 8px;padding:8px 12px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px}'
			. '.wpz-insta-ai__actions{display:flex;flex-wrap:wrap;align-items:center;gap:8px 16px}'
			. '.wpz-insta-ai__status{flex-basis:100%;order:3}'
			. '.wpz-insta-ai__status:empty{display:none}'
			. '.wpz-insta-ai__status.is-error{color:#b32d2e}'
			. '.wpz-insta-ai .button.is-busy{opacity:.7;pointer-events:none}';
		wp_register_style( 'wpz-insta-ai', false, array(), WPZOOM_INSTAGRAM_VERSION );
		wp_enqueue_style( 'wpz-insta-ai' );
		wp_add_inline_style( 'wpz-insta-ai', $css );
	}
}

WPZOOM_Instagram_AI::init();
