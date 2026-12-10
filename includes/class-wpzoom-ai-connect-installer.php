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
 * - card(): the AI card a product shows on its AI screen: mark, title, prompts as chat messages, the button.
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

$GLOBALS['wpzoom_ai_connect_installers'][ __FILE__ ] = '1.1.1';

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

		const VERSION     = '1.1.1';
		const SLUG        = 'wpzoom-ai-connect';
		const FILE        = 'wpzoom-ai-connect/wpzoom-ai-connect.php';
		const AJAX_ACTION = 'wpzoom_ai_connect_install';
		/** The option AI Connect reads to know where it was installed from. Written once, never overwritten here. */
		const SOURCE_OPTION = 'wpzoom_ai_connect_source';

		/** Whether the script was printed on this page already. */
		private static $script_printed = false;

		/** The AI Connect mark (as on wordpress.org and wpzoom.com/plugins/ai-connect/). Static SVG, no text. */
		const MARK_SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1024 1024" width="44" height="44" aria-hidden="true" focusable="false"> <rect x="12" y="12" width="1000" height="1000" rx="212" fill="#ffffff" stroke="#d9dce0" stroke-width="24"/> <path transform="translate(212.4 330.5) scale(8.3)" fill="#2858d1" d="M5.1 8.3H0V0.8H20.7V8.3H14.3L22.2 33.9L34.3 5.6H38.7L50.8 33.9L58.2 8.3H51.5V0.8H72.2V8.3H67L53.9 50H49.2L36.2 20L23.1 50H18.4L5.1 8.3Z"/> <path transform="translate(800 228) scale(7.763) translate(-69.85 -39.5)" fill="#3496ff" stroke="#ffffff" stroke-width="3.34" stroke-linejoin="round" paint-order="stroke" d="M67.8041 54.0231C68.3961 54.4432 69.1045 54.6682 69.8304 54.6666C70.5583 54.67 71.2694 54.4425 71.8625 54.0212C72.4577 53.583 72.9084 52.9768 73.1566 52.2805L74.4709 48.2328C74.7893 47.279 75.3268 46.4111 76.0362 45.6983C76.743 44.9887 77.6064 44.4548 78.5569 44.1396L82.6733 42.8016C83.3541 42.5589 83.9421 42.1123 84.3583 41.5225C84.7758 40.9331 85 40.2286 85 39.5063C85 38.7839 84.7758 38.0794 84.3583 37.49C83.9084 36.8631 83.2698 36.398 82.5352 36.1638L78.4828 34.8494C77.5293 34.5336 76.6626 33.9996 75.9518 33.2899C75.241 32.5802 74.7056 31.7143 74.3883 30.7612L73.0487 26.6495C72.8095 25.9687 72.3646 25.3806 71.7749 24.9644C71.1807 24.5534 70.4754 24.3333 69.7529 24.3333C69.0305 24.3333 68.3252 24.5534 67.7309 24.9644C67.1244 25.3907 66.6694 25.999 66.4335 26.7017L65.0889 30.8371C64.7714 31.7624 64.2489 32.604 63.5602 33.2988C62.8716 33.9936 62.0348 34.5237 61.1123 34.8494L57.0027 36.1806C56.3152 36.4233 55.7221 36.8749 55.3042 37.4715C54.9907 37.9169 54.7855 38.4295 54.705 38.9683C54.6246 39.5071 54.6711 40.0573 54.8408 40.5749C55.0105 41.0926 55.2987 41.5635 55.6825 41.95C56.0663 42.3366 56.5351 42.6282 57.0515 42.8016L61.0972 44.1177C62.0533 44.4381 62.9216 44.977 63.6331 45.6916C64.3456 46.4019 64.8807 47.2702 65.195 48.226L66.5279 52.3226C66.766 53.0084 67.2122 53.6029 67.8041 54.0231Z"/> </svg>';
		/** Claude and ChatGPT marks, for the "works with" line. Static SVG, no text. */
		const CLAUDE_SVG  = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false" fill="#D97757"><path d="m4.7144 15.9555 4.7174-2.6471.079-.2307-.079-.1275h-.2307l-.7893-.0486-2.6956-.0729-2.3375-.0971-2.2646-.1214-.5707-.1215-.5343-.7042.0546-.3522.4797-.3218.686.0608 1.5179.1032 2.2767.1578 1.6514.0972 2.4468.255h.3886l.0546-.1579-.1336-.0971-.1032-.0972L6.973 9.8356l-2.55-1.6879-1.3356-.9714-.7225-.4918-.3643-.4614-.1578-1.0078.6557-.7225.8803.0607.2246.0607.8925.686 1.9064 1.4754 2.4893 1.8336.3643.3035.1457-.1032.0182-.0728-.164-.2733-1.3539-2.4467-1.445-2.4893-.6435-1.032-.17-.6194c-.0607-.255-.1032-.4674-.1032-.7285L6.287.1335 6.6997 0l.9957.1336.419.3642.6192 1.4147 1.0018 2.2282 1.5543 3.0296.4553.8985.2429.8318.091.255h.1579v-.1457l.1275-1.706.2368-2.0947.2307-2.6957.0789-.7589.3764-.9107.7468-.4918.5828.2793.4797.686-.0668.4433-.2853 1.8517-.5586 2.9021-.3643 1.9429h.2125l.2429-.2429.9835-1.3053 1.6514-2.0643.7286-.8196.85-.9046.5464-.4311h1.0321l.759 1.1293-.34 1.1657-1.0625 1.3478-.8804 1.1414-1.2628 1.7-.7893 1.36.0729.1093.1882-.0183 2.8535-.607 1.5421-.2794 1.8396-.3157.8318.3886.091.3946-.3278.8075-1.967.4857-2.3072.4614-3.4364.8136-.0425.0304.0486.0607 1.5482.1457.6618.0364h1.621l3.0175.2247.7892.522.4736.6376-.079.4857-1.2142.6193-1.6393-.3886-3.825-.9107-1.3113-.3279h-.1822v.1093l1.0929 1.0686 2.0035 1.8092 2.5075 2.3314.1275.5768-.3218.4554-.34-.0486-2.2039-1.6575-.85-.7468-1.9246-1.621h-.1275v.17l.4432.6496 2.3436 3.5214.1214 1.0807-.17.3521-.6071.2125-.6679-.1214-1.3721-1.9246L14.38 17.959l-1.1414-1.9428-.1397.079-.674 7.2552-.3156.3703-.7286.2793-.6071-.4614-.3218-.7468.3218-1.4753.3886-1.9246.3157-1.53.2853-1.9004.17-.6314-.0121-.0425-.1397.0182-1.4328 1.9672-2.1796 2.9446-1.7243 1.8456-.4128.164-.7164-.3704.0667-.6618.4008-.5889 2.386-3.0357 1.4389-1.882.929-1.0868-.0062-.1579h-.0546l-6.3385 4.1164-1.1293.1457-.4857-.4554.0608-.7467.2307-.2429 1.9064-1.3114Z"/></svg>';
		const CHATGPT_SVG = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false" fill="#000000"><path d="M22.2819 9.8211a5.9847 5.9847 0 0 0-.5157-4.9108 6.0462 6.0462 0 0 0-6.5098-2.9A6.0651 6.0651 0 0 0 4.9807 4.1818a5.9847 5.9847 0 0 0-3.9977 2.9 6.0462 6.0462 0 0 0 .7427 7.0966 5.98 5.98 0 0 0 .511 4.9107 6.051 6.051 0 0 0 6.5146 2.9001A5.9847 5.9847 0 0 0 13.2599 24a6.0557 6.0557 0 0 0 5.7718-4.2058 5.9894 5.9894 0 0 0 3.9977-2.9001 6.0557 6.0557 0 0 0-.7475-7.0729zm-9.022 12.6081a4.4755 4.4755 0 0 1-2.8764-1.0408l.1419-.0804 4.7783-2.7582a.7948.7948 0 0 0 .3927-.6813v-6.7369l2.02 1.1686a.071.071 0 0 1 .038.052v5.5826a4.504 4.504 0 0 1-4.4945 4.4944zm-9.6607-4.1254a4.4708 4.4708 0 0 1-.5346-3.0137l.142.0852 4.783 2.7582a.7712.7712 0 0 0 .7806 0l5.8428-3.3685v2.3324a.0804.0804 0 0 1-.0332.0615L9.74 19.9502a4.4992 4.4992 0 0 1-6.1408-1.6464zM2.3408 7.8956a4.485 4.485 0 0 1 2.3655-1.9728V11.6a.7664.7664 0 0 0 .3879.6765l5.8144 3.3543-2.0201 1.1685a.0757.0757 0 0 1-.071 0l-4.8303-2.7865A4.504 4.504 0 0 1 2.3408 7.872zm16.5963 3.8558L13.1038 8.364 15.1192 7.2a.0757.0757 0 0 1 .071 0l4.8303 2.7913a4.4944 4.4944 0 0 1-.6765 8.1042v-5.6772a.79.79 0 0 0-.407-.667zm2.0107-3.0231l-.142-.0852-4.7735-2.7818a.7759.7759 0 0 0-.7854 0L9.409 9.2297V6.8974a.0662.0662 0 0 1 .0284-.0615l4.8303-2.7866a4.4992 4.4992 0 0 1 6.6802 4.66zM8.3065 12.863l-2.02-1.1638a.0804.0804 0 0 1-.038-.0567V6.0742a4.4992 4.4992 0 0 1 7.3757-3.4537l-.142.0805L8.704 5.459a.7948.7948 0 0 0-.3927.6813zm1.0976-2.3654l2.602-1.4998 2.6069 1.4998v2.9994l-2.5974 1.4997-2.6067-1.4997Z"/></svg>';

		/** Whether the card's styles were printed on this page already. */
		private static $style_printed = false;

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
				'works_with',         // card() only: "Works with" (before the Claude and ChatGPT marks).
				'learn_more',         // card() only: "Learn more about WPZOOM AI Connect".
				'unsupported',        // card() only: "AI features need WordPress 6.9 or newer.".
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

		/**
		 * The AI card a product shows on its own AI screen or tab, in the look of wpzoom.com/plugins/ai-connect/: the AI
		 * Connect mark, a title and one sentence, the example prompts as chat messages, the button and the apps it works
		 * with. All text comes from the product (its own text domain); the card adds only static marks and styles.
		 *
		 * @param array $args {
		 *     @type string   $source   Product slug (install source and ?ref=).
		 *     @type string   $title    Heading, e.g. "Manage your forms with AI".
		 *     @type string   $text     One or two sentences under the heading.
		 *     @type string[] $prompts  Two or three example prompts.
		 *     @type array    $labels   Button labels from labels(), plus 'works_with', 'learn_more' and 'unsupported'.
		 *     @type string   $learn_more_url Defaults to the AI Connect page on wpzoom.com.
		 *     @type string   $after    Extra HTML printed at the end of the card (already escaped by the product), e.g.
		 *                              the write-access switch.
		 * }
		 */
		public static function card( $args ) {
			$args   = wp_parse_args(
				$args,
				array(
					'source'         => '',
					'title'          => '',
					'text'           => '',
					'prompts'        => array(),
					'labels'         => array(),
					'learn_more_url' => 'https://www.wpzoom.com/plugins/ai-connect/',
					'after'          => '',
				)
			);
			$labels = $args['labels'];
			$label  = static function ( $key ) use ( $labels ) {
				return isset( $labels[ $key ] ) ? (string) $labels[ $key ] : '';
			};
			self::print_style();
			$svg = array(
				'svg'  => array( 'xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'fill' => true, 'aria-hidden' => true, 'focusable' => true ),
				'rect' => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true ),
				'path' => array( 'd' => true, 'fill' => true, 'transform' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linejoin' => true, 'paint-order' => true ),
			);
			?>
			<div class="wpzoom-aic-card">
				<div class="wpzoom-aic-card__head">
					<span class="wpzoom-aic-card__mark"><?php echo wp_kses( self::MARK_SVG, $svg ); ?></span>
					<div>
						<h2 class="wpzoom-aic-card__title"><?php echo esc_html( $args['title'] ); ?></h2>
						<p class="wpzoom-aic-card__text"><?php echo esc_html( $args['text'] ); ?></p>
					</div>
				</div>
				<?php if ( $args['prompts'] ) : ?>
					<div class="wpzoom-aic-card__chat">
						<?php foreach ( (array) $args['prompts'] as $prompt ) : ?>
							<p class="wpzoom-aic-card__msg"><span class="wpzoom-aic-card__pill">WPZOOM</span> <?php echo esc_html( $prompt ); ?></p>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
				<div class="wpzoom-aic-card__foot">
					<div class="wpzoom-aic-card__actions">
						<?php
						if ( 'unsupported' === self::state() ) {
							echo '<span class="wpzoom-aic-card__note">' . esc_html( $label( 'unsupported' ) ) . '</span>';
						} else {
							self::button(
								array(
									'source'       => $args['source'],
									'class'        => 'button button-primary wpzoom-aic-card__button',
									'labels'       => $labels,
									'status_class' => 'wpzoom-aic-card__status',
								)
							);
						}
						?>
						<a class="wpzoom-aic-card__more" href="<?php echo esc_url( $args['learn_more_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $label( 'learn_more' ) ); ?></a>
					</div>
					<p class="wpzoom-aic-card__apps"><?php echo esc_html( $label( 'works_with' ) ); ?>
						<span><?php echo wp_kses( self::CLAUDE_SVG, $svg ); ?> Claude</span>
						<span><?php echo wp_kses( self::CHATGPT_SVG, $svg ); ?> ChatGPT</span>
					</p>
				</div>
				<?php
				if ( '' !== $args['after'] ) {
					echo '<div class="wpzoom-aic-card__after">' . $args['after'] . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the product.
				}
				?>
			</div>
			<?php
		}

		/**
		 * The card's styles, once per page. Scoped to .wpzoom-aic-card, plain CSS, no external files.
		 */
		private static function print_style() {
			if ( self::$style_printed ) {
				return;
			}
			self::$style_printed = true;
			echo '<style id="wpzoom-aic-card-css">'
				. '.wpzoom-aic-card{box-sizing:border-box;max-width:760px;margin:16px 0;padding:28px 32px;background:#fff;border:1px solid #e4e4e7;border-radius:12px;color:#3f3f46;font-size:14px;line-height:1.6}'
				. '.wpzoom-aic-card *{box-sizing:border-box}'
				. '.wpzoom-aic-card__head{display:flex;gap:16px;align-items:flex-start}'
				. '.wpzoom-aic-card__mark{flex:none;line-height:0}'
				. '.wpzoom-aic-card h2.wpzoom-aic-card__title{margin:0 0 4px!important;padding:0!important;font-size:20px!important;font-weight:600!important;line-height:1.3!important;color:#09090b!important;text-transform:none!important;letter-spacing:0!important}'
				. '.wpzoom-aic-card h2.wpzoom-aic-card__title::before,.wpzoom-aic-card h2.wpzoom-aic-card__title::after{content:none!important;display:none!important}.wpzoom-aic-card h2.wpzoom-aic-card__title{border:0!important;background:none!important}'
				. '.wpzoom-aic-card p.wpzoom-aic-card__text{margin:0!important;font-size:14px!important;color:#52525b!important}'
				. '.wpzoom-aic-card__chat{display:flex;flex-direction:column;align-items:flex-end;gap:10px;margin:22px 0 0;padding:20px;background:#f4f4f5;border-radius:10px}'
				. '.wpzoom-aic-card p.wpzoom-aic-card__msg{max-width:88%;margin:0!important;padding:10px 14px!important;background:#27272a!important;color:#fff!important;border-radius:14px 14px 4px 14px;font-size:14px!important;line-height:1.5!important;text-align:left}'
				. '.wpzoom-aic-card span.wpzoom-aic-card__pill{display:inline-block;margin-right:4px;padding:1px 7px;border-radius:6px;background:#3f3f46!important;color:#93c5fd!important;font-size:12px!important;font-weight:600;letter-spacing:.01em}'
				. '.wpzoom-aic-card__foot{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px 24px;margin-top:22px}'
				. '.wpzoom-aic-card__actions{display:flex;flex-wrap:wrap;align-items:center;gap:8px 16px}'
				// The products' own admin styles restyle .button-primary; inside the card the card's look wins.
				. '.wpzoom-aic-card a.wpzoom-aic-card__button,.wpzoom-aic-card a.wpzoom-aic-card__button:focus{display:inline-block;min-height:38px;padding:4px 18px!important;font-size:14px!important;font-weight:600!important;line-height:28px!important;background:#09090b!important;border:1px solid #09090b!important;color:#fff!important;border-radius:8px!important;box-shadow:none!important;text-decoration:none!important;height:auto!important}'
				. '.wpzoom-aic-card a.wpzoom-aic-card__button:hover{background:#27272a!important;border-color:#27272a!important;color:#fff!important}'
				. '.wpzoom-aic-card .wpzoom-aic-card__button.is-busy{opacity:.7;pointer-events:none}'
				. '.wpzoom-aic-card__status{flex-basis:100%;font-size:13px;color:#52525b}.wpzoom-aic-card__status:empty{display:none}.wpzoom-aic-card__status.is-error{color:#b32d2e}'
				. '.wpzoom-aic-card a.wpzoom-aic-card__more{font-size:13px;color:#52525b!important;text-decoration:underline}'
				. '.wpzoom-aic-card__note{font-size:13px;color:#52525b}'
				. '.wpzoom-aic-card p.wpzoom-aic-card__apps{display:flex;flex-wrap:wrap;align-items:center;gap:6px 14px;margin:0!important;font-size:13px!important;color:#71717a!important}'
				. '.wpzoom-aic-card p.wpzoom-aic-card__apps span{display:inline-flex;align-items:center;gap:6px;color:#3f3f46!important;font-weight:500}'
				. '.wpzoom-aic-card__after{margin-top:22px;padding-top:20px;border-top:1px solid #f4f4f5}'
				. '@media (max-width:600px){.wpzoom-aic-card{padding:20px}.wpzoom-aic-card__msg{max-width:100%}}'
				. '</style>';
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
