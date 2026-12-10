<?php
/**
 * WPZOOM AI Connect installer: offer the free WPZOOM AI Connect plugin from inside another WPZOOM product.
 *
 * The same file is copied into every WPZOOM theme and plugin that offers AI Connect. The master copy lives in the
 * wpzoom-ai-connect repository (shared/). Change it there, raise VERSION, and copy it out again.
 *
 * Several products may ship a copy on one site. Every copy registers itself when it is included; on `init` the copy
 * with the highest version declares the class, and the others do nothing. A copy included during `init` waits for
 * `wp_loaded`; one included after that declares the class at once. A product never calls the class before `init`.
 *
 * What it does:
 * - state(): whether AI Connect can run here (WordPress 6.9+, the Abilities API), and whether it is missing,
 *   installed but inactive, or active.
 * - print_script(): the click handler, for screens that add buttons over AJAX after the page loaded.
 * - button(): one link that installs and activates AI Connect in one click, activates it, or opens its screen, shown
 *   only to a user who may do that step. Without JavaScript the link goes to WordPress's own screens instead.
 * - One admin-ajax action, `wpzoom_ai_connect_install`: nonce, capability checks, Plugin_Upgrader from
 *   wordpress.org, activate_plugin() on this site only.
 * - Records which product the install came from in the local option `wpzoom_ai_connect_source`, and nothing else.
 *   Nothing is sent anywhere; the only network request is the download from wordpress.org the user asked for.
 *
 * The class prints no text of its own: every label comes from the product, in the product's text domain, so the
 * winning copy never shows another product's untranslated strings.
 *
 * Usage, from admin screen code that runs after `init`:
 *
 *     require_once __DIR__ . '/class-wpzoom-ai-connect-installer.php'; // in the main plugin file or functions.php
 *
 *     if ( class_exists( 'WPZOOM_AI_Connect_Installer' ) && WPZOOM_AI_Connect_Installer::can_act() ) {
 *         WPZOOM_AI_Connect_Installer::button( array(
 *             'source' => 'wpzoom-forms',
 *             'class'  => 'button button-primary',
 *             'labels' => my_plugin_ai_connect_labels(), // see labels() below for the keys
 *         ) );
 *     }
 *
 * @package WPZOOM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$GLOBALS['wpzoom_ai_connect_installers'][ __FILE__ ] = '1.0.0';

if ( ! function_exists( 'wpzoom_ai_connect_installer_load' ) ) {
	/**
	 * Declares the class from the newest registered copy of this file. Runs once.
	 */
	function wpzoom_ai_connect_installer_load() {
		if ( class_exists( 'WPZOOM_AI_Connect_Installer', false ) || empty( $GLOBALS['wpzoom_ai_connect_installers'] ) ) {
			return;
		}
		$copies = $GLOBALS['wpzoom_ai_connect_installers'];
		uasort( $copies, 'version_compare' );
		end( $copies );
		define( 'WPZOOM_AI_CONNECT_INSTALLER_FILE', key( $copies ) );
		include WPZOOM_AI_CONNECT_INSTALLER_FILE; // phpcs:ignore WPThemeReview.CoreFunctionality.FileInclude.FileIncludeFound -- this file, a second time, to declare the class.
		if ( class_exists( 'WPZOOM_AI_Connect_Installer', false ) ) {
			WPZOOM_AI_Connect_Installer::init();
		}
	}

	if ( did_action( 'wp_loaded' ) ) {
		wpzoom_ai_connect_installer_load(); // Included late: declare the class now.
	} elseif ( did_action( 'init' ) ) {
		add_action( 'wp_loaded', 'wpzoom_ai_connect_installer_load', 0 );
	} else {
		add_action( 'init', 'wpzoom_ai_connect_installer_load', 0 );
	}
}

if ( defined( 'WPZOOM_AI_CONNECT_INSTALLER_FILE' ) && __FILE__ === WPZOOM_AI_CONNECT_INSTALLER_FILE && ! class_exists( 'WPZOOM_AI_Connect_Installer', false ) ) :

	/**
	 * Installs, activates and links to WPZOOM AI Connect.
	 */
	class WPZOOM_AI_Connect_Installer {

		const VERSION     = '1.0.0';
		const SLUG        = 'wpzoom-ai-connect';
		const FILE        = 'wpzoom-ai-connect/wpzoom-ai-connect.php';
		const AJAX_ACTION = 'wpzoom_ai_connect_install';
		/** The option AI Connect reads to know where it was installed from. Written once, never overwritten here. */
		const SOURCE_OPTION = 'wpzoom_ai_connect_source';

		/** Whether the script was printed on this page already. */
		private static $script_printed = false;

		/**
		 * Hooks the AJAX action.
		 */
		public static function init() {
			add_action( 'wp_ajax_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_install' ) );
		}

		/* ---------- state ---------- */

		/**
		 * Loads wp-admin/includes/plugin.php when it is not loaded yet.
		 */
		private static function load_plugin_functions() {
			if ( ! function_exists( 'is_plugin_active' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
		}

		/**
		 * Where AI Connect stands on this site.
		 *
		 * @return string 'unsupported' (WordPress older than 6.9), 'missing', 'inactive' or 'active'.
		 */
		public static function state() {
			if ( ! function_exists( 'wp_register_ability' ) ) {
				return 'unsupported';
			}
			self::load_plugin_functions();
			if ( is_plugin_active( self::FILE ) ) {
				return 'active';
			}
			return file_exists( WP_PLUGIN_DIR . '/' . self::FILE ) ? 'inactive' : 'missing';
		}

		/**
		 * Whether the current user can take the next step: open AI Connect, activate it or install it.
		 *
		 * @return bool
		 */
		public static function can_act() {
			switch ( self::state() ) {
				case 'active':
					return current_user_can( 'manage_options' );
				case 'inactive':
					return current_user_can( 'activate_plugin', self::FILE );
				case 'missing':
					return current_user_can( 'install_plugins' ) && current_user_can( 'activate_plugins' );
			}
			return false;
		}

		/**
		 * AI Connect's own screen, with the product the user came from.
		 *
		 * @param string $source Product slug, e.g. "wpzoom-forms".
		 * @param array  $args   More query arguments.
		 * @return string
		 */
		public static function url( $source = '', $args = array() ) {
			$query = array( 'page' => self::SLUG );
			if ( '' !== self::clean_source( $source ) ) {
				$query['ref'] = self::clean_source( $source );
			}
			return add_query_arg( array_merge( $query, $args ), admin_url( 'admin.php' ) );
		}

		/**
		 * The plain link for the current state: WordPress's own install screen, the activate link, or AI Connect.
		 * Used when JavaScript does not run and as the fallback when the one-click install fails.
		 *
		 * @param string $source Product slug.
		 * @return string
		 */
		public static function fallback_url( $source = '' ) {
			switch ( self::state() ) {
				case 'active':
					return self::url( $source );
				case 'inactive':
					return wp_nonce_url( self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( self::FILE ) ), 'activate-plugin_' . self::FILE );
			}
			// On multisite, plugins are installed from Network Admin.
			$install = 'update.php?action=install-plugin&plugin=' . self::SLUG;
			return wp_nonce_url( is_multisite() ? network_admin_url( $install ) : self_admin_url( $install ), 'install-plugin_' . self::SLUG );
		}

		/**
		 * A product slug as AI Connect stores it: lowercase letters, digits and dashes, at most 40 characters.
		 *
		 * @param string $source Raw slug.
		 * @return string
		 */
		public static function clean_source( $source ) {
			return substr( preg_replace( '/[^a-z0-9-]/', '', strtolower( (string) $source ) ), 0, 40 );
		}

		/* ---------- the button ---------- */

		/**
		 * The label keys a product passes to button(). Each value is a translated string in the product's text domain.
		 *
		 * @return string[]
		 */
		public static function labels() {
			return array(
				'install',            // "Install AI Connect": the button while AI Connect is missing.
				'activate',           // "Activate AI Connect": installed but inactive.
				'open',               // "Connect your AI": active; opens AI Connect's screen.
				'installing',         // "Installing…".
				'activating',         // "Activating…".
				'done',               // "Done. Opening AI Connect…" (or, with 'redirect' false, "AI Connect is ready.").
				'failed',             // "That did not work:" followed by the reason.
				'fallback',           // "Install it from WordPress instead".
				'error_unsupported',  // "WPZOOM AI Connect needs WordPress 6.9 or newer.".
				'error_install',      // "You are not allowed to install plugins on this site.".
				'error_activate',     // "You are not allowed to activate plugins on this site.".
				'error_files',        // "WordPress could not write the plugin files here.".
			);
		}

		/**
		 * Prints the button for the current state, or nothing when the current user can't take the next step.
		 *
		 * @param array $args {
		 *     @type string $source   Product slug recorded as the install source and passed as ?ref=.
		 *     @type string $class    CSS classes of the link.
		 *     @type array  $labels   Translated labels, keys from labels().
		 *     @type bool   $redirect After install, go to AI Connect's welcome screen (default) or stay on the page and
		 *                            turn the button into the 'open' link. Either way a `wpzoom-ai-connect-ready` event
		 *                            fires on the button.
		 *     @type string $status_class CSS classes of the status line under the button.
		 * }
		 * @return bool Whether a button was printed.
		 */
		public static function button( $args ) {
			$args = wp_parse_args(
				$args,
				array(
					'source'       => '',
					'class'        => 'button button-primary',
					'labels'       => array(),
					'redirect'     => true,
					'status_class' => 'wpzoom-aic-status',
				)
			);
			if ( ! self::can_act() ) {
				return false;
			}
			$state  = self::state();
			$labels = $args['labels'];
			$label  = 'active' === $state ? 'open' : ( 'inactive' === $state ? 'activate' : 'install' );
			$data   = array(
				'source'   => self::clean_source( $args['source'] ),
				'state'    => $state,
				'redirect' => (bool) $args['redirect'],
				'open'     => self::url( $args['source'] ),
				'fallback' => self::fallback_url( $args['source'] ),
				'labels'   => array_intersect_key( $labels, array_flip( self::labels() ) ),
			);
			printf(
				'<a href="%1$s" class="%2$s" data-wpzoom-aic="%3$s">%4$s</a><span class="%5$s" role="status" aria-live="polite"></span>',
				esc_url( 'active' === $state ? $data['open'] : $data['fallback'] ),
				esc_attr( $args['class'] ),
				esc_attr( wp_json_encode( $data ) ),
				esc_html( isset( $labels[ $label ] ) ? $labels[ $label ] : '' ),
				esc_attr( $args['status_class'] )
			);
			if ( 'active' !== $state ) {
				self::print_script();
			}
			return true;
		}

		/**
		 * The click handler, once per page. Plain JavaScript, no dependencies. button() calls it; a screen that adds
		 * buttons later (over AJAX) calls it while the page renders, so those buttons work too.
		 */
		public static function print_script() {
			if ( self::$script_printed ) {
				return;
			}
			self::$script_printed = true;
			$config = array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::AJAX_ACTION,
				'nonce'   => wp_create_nonce( self::AJAX_ACTION ),
			);
			$js     = 'window.wpzoomAIConnectInstaller=' . wp_json_encode( $config ) . ';'
				. '(function(){if(window.wpzoomAIConnectInstallerBound){return;}window.wpzoomAIConnectInstallerBound=true;'
				. 'document.addEventListener("click",function(e){var b=e.target.closest?e.target.closest("[data-wpzoom-aic]"):null;if(!b){return;}'
				. 'var o;try{o=JSON.parse(b.getAttribute("data-wpzoom-aic"));}catch(x){return;}if(o.state==="active"){return;}'
				. 'e.preventDefault();if(b.getAttribute("aria-disabled")==="true"){return;}'
				. 'var c=window.wpzoomAIConnectInstaller,L=o.labels||{},s=b.nextElementSibling,label=b.textContent;'
				. 'function say(t,err){if(!s){return;}s.textContent=t;s.classList.toggle("is-error",!!err);}'
				. 'b.setAttribute("aria-disabled","true");b.classList.add("is-busy");say(o.state==="missing"?L.installing:L.activating);'
				. 'var d=new FormData();d.append("action",c.action);d.append("_ajax_nonce",c.nonce);d.append("source",o.source||"");'
				. 'fetch(c.ajaxUrl,{method:"POST",credentials:"same-origin",body:d}).then(function(r){return r.json();}).then(function(r){'
				. 'if(!r||!r.success){var code=r&&r.data&&r.data.code,msg=r&&r.data&&r.data.message;throw new Error((code&&L["error_"+code])||msg||"");}'
				. 'o.state="active";b.setAttribute("data-wpzoom-aic",JSON.stringify(o));b.classList.remove("is-busy");b.removeAttribute("aria-disabled");'
				. 'b.dispatchEvent(new CustomEvent("wpzoom-ai-connect-ready",{bubbles:true,detail:{url:r.data.redirect}}));'
				. 'say(L.done||"");if(o.redirect){window.location.href=r.data.redirect;return;}b.href=r.data.redirect;b.textContent=L.open||label;'
				. '}).catch(function(err){b.removeAttribute("aria-disabled");b.classList.remove("is-busy");b.textContent=label;'
				. 'say((L.failed||"")+" "+(err&&err.message?err.message:"")+" ",true);if(s&&o.fallback){var a=document.createElement("a");a.href=o.fallback;a.textContent=L.fallback||o.fallback;s.appendChild(a);}});'
				. '});})();';
			if ( did_action( 'admin_print_footer_scripts' ) || doing_action( 'admin_print_footer_scripts' ) ) {
				wp_print_inline_script_tag( $js );
			} else {
				add_action(
					'admin_print_footer_scripts',
					function () use ( $js ) {
						wp_print_inline_script_tag( $js );
					}
				);
			}
		}

		/* ---------- one-click install ---------- */

		/**
		 * Sends an error the button maps to the product's own label.
		 *
		 * @param string $code    One of: unsupported, install, activate, files, other.
		 * @param string $message A message already translated by WordPress, for codes without a product label.
		 */
		private static function fail( $code, $message = '' ) {
			wp_send_json_error(
				array(
					'code'    => $code,
					'message' => wp_strip_all_tags( $message ),
				)
			);
		}

		/**
		 * admin-ajax: installs AI Connect from wordpress.org if it is missing, activates it on this site, records the
		 * source product, and returns AI Connect's welcome screen.
		 */
		public static function ajax_install() {
			check_ajax_referer( self::AJAX_ACTION );
			if ( ! function_exists( 'wp_register_ability' ) ) {
				self::fail( 'unsupported' );
			}
			self::load_plugin_functions();
			$source = isset( $_POST['source'] ) ? self::clean_source( sanitize_key( wp_unslash( $_POST['source'] ) ) ) : '';

			if ( 'missing' === self::state() ) {
				if ( ! current_user_can( 'install_plugins' ) ) {
					self::fail( 'install' );
				}
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
				require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

				$api = plugins_api(
					'plugin_information',
					array(
						'slug'   => self::SLUG,
						'fields' => array( 'sections' => false ),
					)
				);
				if ( is_wp_error( $api ) ) {
					self::fail( 'other', $api->get_error_message() );
				}
				$skin     = new WP_Ajax_Upgrader_Skin();
				$upgrader = new Plugin_Upgrader( $skin );
				$result   = $upgrader->install( $api->download_link );
				if ( is_wp_error( $result ) ) {
					self::fail( 'other', $result->get_error_message() );
				}
				if ( is_wp_error( $skin->result ) ) {
					self::fail( 'other', $skin->result->get_error_message() );
				}
				if ( $skin->get_errors()->has_errors() ) {
					self::fail( 'other', $skin->get_error_messages() );
				}
				if ( ! $result ) {
					// WordPress needs FTP details to write files, which only its own install screen can ask for.
					self::fail( 'files' );
				}
				wp_clean_plugins_cache();
			}

			if ( ! current_user_can( 'activate_plugin', self::FILE ) ) {
				self::fail( 'activate' );
			}
			if ( '' !== $source && false === get_option( self::SOURCE_OPTION, false ) ) {
				add_option( self::SOURCE_OPTION, $source, '', false );
			}
			if ( ! is_plugin_active( self::FILE ) ) {
				$activated = activate_plugin( self::FILE );
				if ( is_wp_error( $activated ) ) {
					self::fail( 'other', $activated->get_error_message() );
				}
			}
			// AI Connect would open its welcome screen on the next page load; the button goes there itself.
			delete_transient( 'wpzoom_ai_connect_activated' );
			wp_send_json_success( array( 'redirect' => self::url( $source, array( 'welcome' => 1 ) ) ) );
		}
	}

endif;
