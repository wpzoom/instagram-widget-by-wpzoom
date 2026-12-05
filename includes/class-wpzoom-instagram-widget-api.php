<?php
/**
 * Exit if accessed directly.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
#[AllowDynamicProperties]
class Wpzoom_Instagram_Widget_API {
    /**
     * @var Wpzoom_Instagram_Widget_API The reference to *Singleton* instance of this class
     */
    private static $instance;

    /**
     * Request headers.
     *
     * @var array
     */
    public $headers = array();

    /**
     * Errors collector.
     *
     * @var array|WP_Error
     */
    public $errors = array();

    /**
     * Instagram Settings
     *
     * @var array
     */
    public $settings;

    /**
     * Instagram Access Token
     *
     * @var string
     */
    protected $access_token;

    /**
     * Feed ID
     *
     * @var string
     */
    protected $feed_id;

    /**
     * Business Page ID
     *
     * @var string
     */
    protected $business_page_id;

    /**
     * Class constructor
     */
    protected function __construct() {
        $this->is_forced_timeout     = (bool) WPZOOM_Instagram_Widget_Settings::get_feed_setting_value( get_the_ID(), 'enable-request-timeout' );
        $this->request_timeout_value = 15;

        if ( $this->is_forced_timeout && ! empty( $this->request_timeout_value ) ) {
            $this->headers['timeout'] = $this->request_timeout_value;
        }

        $this->image_uploader = WPZOOM_Instagram_Image_Uploader::getInstance();

        $this->errors = new WP_Error();
    }

    public function init() {
        add_action( 'init', array( $this, 'set_schedule' ) );
        add_action( 'wpzoom_instagram_widget_cron_hook', array( $this, 'execute_cron' ) );
        add_filter( 'cron_schedules', array( $this, 'add_cron_interval' ) );

        $this->maybe_show_api_deprecation_notice();
    }

    /**
     * Returns the *Singleton* instance of this class.
     *
     * @return Wpzoom_Instagram_Widget_API The *Singleton* instance.
     */
    public static function getInstance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
            self::$instance->init();
        }

        return self::$instance;
    }

    /**
     * Manually set the access token.
     *
     * @since 2.0.0
     *
     * @param string $token The access token to set.
     * @return void
     */
    public function set_access_token( $token ) {
        $this->access_token = $token;
    }

    /**
     * Manually set the access token.
     *
     * @since 2.0.0
     *
     * @param string $token The access token to set.
     * @return void
     */
    public function set_feed_id( $id ) {
        $this->feed_id = $id;
    }

    /**
     * Manually set the bussines page id.
     *
     * @since 2.0.0
     *
     * @param string $id The page id to set.
     * @return void
     */
    public function set_business_page_id( $id ) {
        $this->business_page_id = $id;
    }

    /**
     * Fetches a remote URL either safely or not, depending on a setting.
     *
     * @since 2.0.6
     *
     * @param  string         $url  URL to retrieve.
     * @param  array          $args Optional. Request arguments. Default empty array.
     * @return array|WP_Error                 The response or WP_Error on failure.
     */
    public static function remote_get( $url, $args = array() ) {
        $settings = get_option( 'wpzoom-instagram-general-settings' );
        $enable_unsafe_requests = ! empty( $settings['enable-unsafe-requests'] ) ? wp_validate_boolean( $settings['enable-unsafe-requests'] ) : false;

        return $enable_unsafe_requests ? wp_remote_get( $url, $args ) : wp_safe_remote_get( $url, $args );
    }

    /**
     * Register custom cron intervals
     *
     * @since 1.8.0
     *
     * @param array $schedules Registered schedules array.
     * @return array
     */
    public function add_cron_interval( $schedules ) {

        $schedules['before_access_token_expires'] = array(
            'interval' => 5097600, // 59 days.
            'display'  => esc_attr__( 'Before Access Token Expires', 'instagram-widget-by-wpzoom' ),
        );

        return $schedules;
    }

    /**
     * Register schedule event
     *
     * @return void
     */
    public function set_schedule() {

        if ( ! wp_next_scheduled( 'wpzoom_instagram_widget_cron_hook' ) ) {
            wp_schedule_event( time(), 'before_access_token_expires', 'wpzoom_instagram_widget_cron_hook' );
        }

    }

    /**
     * Execute cron event
     *
     * @return boolean
     */
    public function execute_cron() {
        $all_users = get_posts( array(
            'numberposts' => -1,
            'post_type'   => 'wpz-insta_user',
        ) );

        if ( ! empty( $all_users ) && is_array( $all_users ) ) {
            foreach ( $all_users as $user ) {
                if ( $user instanceof WP_Post ) {
                    $user_name    = get_the_title( $user );
                    $user_display = sprintf( '@%s', $user_name );
                    $token        = get_post_meta( $user->ID, '_wpz-insta_token', true );
                    $connection_type   = get_post_meta( $user->ID, '_wpz-insta_connection-type', true );


                    if ( false !== $token && ! empty( $token ) ) {

                        $request_url = add_query_arg(
                            array(
                                'grant_type'   => 'ig_refresh_token',
                                'access_token' => $token,
                            ),
                            'https://graph.instagram.com/refresh_access_token'
                        );

                        if( 'facebook_graph_api' == $connection_type ) {
                            $request_url = add_query_arg(
                                array(
                                    'access_token' => $token,
                                ),
                                'https://www.wpzoom.com/graph-auth'
                            );
                        }

                        $response      = self::remote_get( $request_url, $this->headers );
                        $response_code = wp_remote_retrieve_response_code( $response );
                        $data          = null;

                        if ( ! is_wp_error( $response ) ) {
                            $body = wp_remote_retrieve_body( $response );
                            $data = json_decode( $body );
                        }

                        if ( is_wp_error( $response ) || null === $data ) {
                            error_log( 'WPZOOM Instagram Widget: Failed to refresh access token - invalid response.' );
                            continue;
                        }

                        if ( 200 === $response_code ) {
                            $date_format    = get_option( 'date_format' );
                            $time_format    = get_option( 'time_format' );
                            $notice_status  = 'success';
                            $notice_message = sprintf( __( '<strong>WPZOOM Instagram Widget:</strong> The Instagram Access Token was refreshed automatically on %1$s at %2$s for the account <em>%3$s</em>.', 'instagram-widget-by-wpzoom' ), wp_date( $date_format ), wp_date( $time_format ), esc_html( $user_display ) );

                            update_post_meta( $user->ID, '_wpz-insta_token', $data->access_token );
                            update_post_meta( $user->ID, '_wpz-insta_token_expire', strtotime( '+60 days' ) );
                        } else {
                            if ( ! isset( $data->error ) ) {
                                error_log( 'WPZOOM Instagram Widget: Something went wrong refreshing access token.' );
                                return false;
                            } else {
                                error_log( $data->error->error_user_msg );
                            }

                            $notice_status  = 'error';
                            $notice_message = '';
                            $settings_url   = admin_url( 'edit.php?post_type=wpz-insta_user' );

                            if ( 190 === $data->error->code ) {
                                // Error validating access token: Session has expired.
                                $notice_message = wp_kses_post( __( '<strong>WPZOOM Instagram Widget:</strong> ', 'instagram-widget-by-wpzoom' ) ) . $data->error->message;
                            } elseif ( 10 === $data->error->code && ! self::is_access_token_valid( $token ) ) {
                                // Application does not have permission for this action.
                                // User need to generate new Access Token manually.
                                $notice_message  = sprintf( __( '<strong>WPZOOM Instagram Widget:</strong> The Access Token for the account <em>%1$s</em> has expired!<br/>', 'instagram-widget-by-wpzoom' ), $user_display );
                                $notice_message .= sprintf( __( 'We cannot update access tokens automatically for Instagram private accounts. You need to manually generate a new access token, reauthorize here: %1$s', 'instagram-widget-by-wpzoom' ), '<a href="' . esc_url( $settings_url ) . '">' . __( 'Instagram Widget Settings', 'instagram-widget-by-wpzoom' ) . '</a>' );
                            }
                        }

                        update_option(
                            '_wpz-insta_cron-result',
                            array( $user->ID => array( 'status'  => $notice_status, 'message' => $notice_message ) ) + (array) get_option( '_wpz-insta_cron-result', array() )
                        );
                    }
                }
            }
        }
    }

    public static function reset_cache( $sanitized_data ) {
        delete_transient( 'zoom_instagram_is_configured' );
        delete_transient( 'zoom_instagram_user_info' );

        // Remove schedule hook `wpzoom_instagram_widget_cron_hook`.
        if ( empty( $sanitized_data['basic-access-token'] ) ) {
            wp_clear_scheduled_hook( 'wpzoom_instagram_widget_cron_hook' );
        }
    }

    /**
     * @param $screen_name string Instagram username
     * @param $image_limit int    Number of images to retrieve
     * @param $image_width int    Desired image width to retrieve
     *
     * @return array|bool Array of tweets or false if method fails
     */
    public function get_items( $instance ) {

		$sliced = wp_array_slice_assoc(
			$instance,
			array(
				'image-limit',
				'image-width',
				'image-resolution',
				'username',
				'allowed-post-types',
				'include-pagination',
				'pagination-cursor',
				'bypass-transient',
				'skip-likes-comments',
				'access-token',        // Add access token to parameters
				'feed-id',            // Add feed ID to parameters  
				'business-page-id',   // Add business page ID to parameters
				'preview',            // Preview flag to skip image uploading
				'only-media-ids',     // The only posts the feed may show, if it is limited to chosen posts
			)
		);

		$image_limit           = isset( $sliced['image-limit'] ) ? $sliced['image-limit'] : 12;
		$image_width           = isset( $sliced['image-width'] ) ? $sliced['image-width'] : 640;
		$image_resolution      = ! empty( $sliced['image-resolution'] ) ? $sliced['image-resolution'] : 'standard_resolution';
		$injected_username     = ! empty( $sliced['username'] ) ? $sliced['username'] : '';
		$allowed_post_types    = ! empty( $sliced['allowed-post-types'] ) ? $sliced['allowed-post-types'] : 'IMAGE,VIDEO,CAROUSEL_ALBUM';
		$include_pagination    = ! empty( $sliced['include-pagination'] ) ? boolval( $sliced['include-pagination'] ) : false;
		$pagination_cursor     = ! empty( $sliced['pagination-cursor'] ) ? $sliced['pagination-cursor'] : '';
		$bypass_transient      = ! empty( $sliced['bypass-transient'] ) ? boolval( $sliced['bypass-transient'] ) : false;
		$skip_likes_comments   = ! empty( $sliced['skip-likes-comments'] ) ? boolval( $sliced['skip-likes-comments'] ) : false;
		
		// Get API parameters directly from instance instead of relying on singleton state
		$access_token          = ! empty( $sliced['access-token'] ) ? $sliced['access-token'] : $this->access_token;
		$feed_id              = ! empty( $sliced['feed-id'] ) ? $sliced['feed-id'] : $this->feed_id;
		$business_page_id     = ! empty( $sliced['business-page-id'] ) ? $sliced['business-page-id'] : $this->business_page_id;
		$is_preview           = ! empty( $sliced['preview'] );

		// A feed can be limited to a chosen list of posts: null means every post of the account may be shown.
		$only_ids = isset( $sliced['only-media-ids'] ) && is_array( $sliced['only-media-ids'] )
			? array_values( array_unique( array_map( 'strval', $sliced['only-media-ids'] ) ) )
			: null;

		$image_limit = intval( $image_limit );

		// No post was chosen: there is nothing to ask the API for.
		if ( null !== $only_ids && empty( $only_ids ) ) {
			$none       = new stdClass();
			$none->data = array();

			return self::processing_response_data( $none, $image_width, $image_resolution, $image_limit, $allowed_post_types, $include_pagination, $only_ids );
		}

		// Create transient key with backward compatibility
		$legacy_transient = 'zoom_instagram_is_configured';
		if ( ! empty( $feed_id ) ) {
			$legacy_transient .= '_' . substr( $feed_id, 0, 20 );
		}
		
		// Create new enhanced transient key for better cache isolation
		$enhanced_transient = 'zoom_instagram_is_configured';
		if ( ! empty( $feed_id ) ) {
			$enhanced_transient .= '_feed_' . substr( $feed_id, 0, 20 );
			
			// Add account hash to ensure uniqueness between different accounts
			if ( ! empty( $access_token ) ) {
				$account_hash = substr( md5( $access_token ), 0, 8 );
				$enhanced_transient .= '_acc_' . $account_hash;
			}
			
			// Add business page ID to transient key if present for additional specificity
			if ( ! empty( $business_page_id ) ) {
				$enhanced_transient .= '_biz_' . substr( $business_page_id, 0, 10 );
			}

			// Add post type filtering to transient key for proper caching
			if ( $allowed_post_types !== 'IMAGE,VIDEO,CAROUSEL_ALBUM' ) {
				$enhanced_transient .= '_filtered_' . substr( md5( $allowed_post_types ), 0, 8 );
			}

			// A feed limited to chosen posts is cached per list, so a change to the list shows right away.
			if ( null !== $only_ids ) {
				$enhanced_transient .= self::only_media_ids_cache_suffix( $only_ids );
			}

			// Add likes/comments flag to transient key to ensure proper cache isolation
			// Without this, data cached without likes/comments would be returned when they're requested
			if ( ! $skip_likes_comments ) {
				$enhanced_transient .= '_lc';
			}
		}

		// Use enhanced key as primary, but keep it reasonable length
		$transient = strlen( $enhanced_transient ) > 170 ? $legacy_transient : $enhanced_transient;

		// Preview uses a separate transient so CDN URLs don't overwrite the local-upload cache used on the frontend
		if ( $is_preview ) {
			$transient        .= '_prv';
			$legacy_transient .= '_prv';
		}

		$injected_username = trim( $injected_username );

		if ( ! $bypass_transient ) {
			// Try new enhanced transient key first
			$data = json_decode( get_transient( $transient ) );
			
			// Fallback to legacy transient key for backward compatibility
			if ( false === $data && $transient !== $legacy_transient ) {
				$data = json_decode( get_transient( $legacy_transient ) );
				
				// If found in legacy cache, migrate to new format for future requests
				if ( false !== $data && is_object( $data ) && ! empty( $data->data ) ) {
					set_transient( $transient, wp_json_encode( $data ), $this->get_transient_lifetime( $feed_id ) );
				}
			}
			
			// For a feed limited to chosen posts, "none of them was found" is a result worth keeping too.
			$cached_empty = null !== $only_ids && is_object( $data ) && isset( $data->data ) && is_array( $data->data );

			if ( false !== $data && is_object( $data ) && ( ! empty( $data->data ) || $cached_empty ) ) {
				return self::processing_response_data( $data, $image_width, $image_resolution, $image_limit, $allowed_post_types, $include_pagination, $only_ids );
			}
		}

		if ( ! empty( $access_token ) ) {
			// Pass parameters directly to avoid instance state collision
			try {
				// A feed's first request caches more posts than it shows, for Load More. Their images are only
				// downloaded when they are shown, so the page does not wait for them. Instagram's image addresses
				// stop working after a few days, so this is limited to feeds that are refreshed more often than that.
				$cache_lifetime  = ! empty( $feed_id ) ? (int) $this->get_transient_lifetime( intval( $feed_id ) ) : 0;
				$defer_downloads = ! $is_preview && $cache_lifetime > 0 && $cache_lifetime <= 3 * DAY_IN_SECONDS;

				$data = $this->fetch_items_with_retry( $image_limit, $allowed_post_types, $skip_likes_comments, $include_pagination, $pagination_cursor, $access_token, $business_page_id, $is_preview, $defer_downloads, $only_ids );

				if ( false === $data ) {
					// If primary cache fails, try fallback to legacy cache
					if ( ! $bypass_transient && $transient !== $legacy_transient ) {
						$fallback_data = json_decode( get_transient( $legacy_transient ) );
						if ( false !== $fallback_data && is_object( $fallback_data ) && ! empty( $fallback_data->data ) ) {
							error_log( 'Instagram Widget: Using fallback cache data due to API failure' );
							return self::processing_response_data( $fallback_data, $image_width, $image_resolution, $image_limit, $allowed_post_types, $include_pagination, $only_ids );
						}
					}

					if ( ! $bypass_transient ) {
						set_transient( $transient, wp_json_encode( false ), MINUTE_IN_SECONDS );
					}

					$error_data = $this->get_error( 'items-with-token-invalid-response' );
					$this->errors->add( $error_data['code'], $error_data['message'] );

					return false;
				}
			} catch ( Exception $e ) {
				error_log( 'Instagram Widget: API call failed with exception: ' . $e->getMessage() );
				
				// Try fallback cache on exception
				if ( ! $bypass_transient && $transient !== $legacy_transient ) {
					$fallback_data = json_decode( get_transient( $legacy_transient ) );
					if ( false !== $fallback_data && is_object( $fallback_data ) && ! empty( $fallback_data->data ) ) {
						error_log( 'Instagram Widget: Using fallback cache data due to API exception' );
						return self::processing_response_data( $fallback_data, $image_width, $image_resolution, $image_limit, $allowed_post_types, $include_pagination, $only_ids );
					}
				}
				
				return false;
			}
		}

		if ( ! empty( $data->data ) && empty( $pagination_cursor ) ) {
			// Update cache when we have fresh data from an initial load (not a paginated load-more,
			// which only contains a partial page and would overwrite the full feed cache).
			set_transient(
				$transient,
				wp_json_encode( $data ),
				$this->get_transient_lifetime( $feed_id )
			);
		} elseif ( ! empty( $data->data ) ) {
			// Paginated load-more request — we have valid data but don't overwrite
			// the transient (it contains the full initial cache, not this partial page).
		} elseif ( null !== $only_ids && empty( $pagination_cursor ) && isset( $data ) && is_object( $data ) && isset( $data->data ) ) {
			// None of the chosen posts was found. That is kept as well, so the account's posts
			// are not gone through again on every page view.
			set_transient(
				$transient,
				wp_json_encode( $data ),
				$this->get_transient_lifetime( $feed_id )
			);
		} else {
			if ( ! $bypass_transient ) {
				set_transient( $transient, wp_json_encode( false ), MINUTE_IN_SECONDS );
			}

			$error_data = $this->get_error( 'items-with-token-invalid-data-structure' );
			$this->errors->add( $error_data['code'], $error_data['message'] );

			return false;
		}

		return self::processing_response_data( $data, $image_width, $image_resolution, $image_limit, $allowed_post_types, $include_pagination, $only_ids );
	}

	/**
	 * Part of a feed's cache key that stands for the list of posts the feed is limited to.
	 *
	 * @param  string[] $only_ids IDs of the posts.
	 * @return string
	 */
	public static function only_media_ids_cache_suffix( $only_ids ) {
		$only_ids = array_values( array_unique( array_map( 'strval', (array) $only_ids ) ) );

		sort( $only_ids, SORT_STRING );

		return '_only_' . substr( md5( implode( ',', $only_ids ) ), 0, 8 );
	}

	/**
	 * Fetch items with retry mechanism for post type filtering
	 * This ensures we get enough items of the allowed types while maintaining correct pagination
	 */
	private function fetch_items_with_retry( $image_limit, $allowed_post_types, $skip_likes_comments, $include_pagination, $after_cursor = '', $access_token = '', $business_page_id = '', $preview = false, $defer_downloads = false, $only_ids = null ) {
		// For load more requests with pagination cursor, we don't need retries - just use exact pagination
		$is_load_more_request = ! empty( $after_cursor );

		// A feed that shows only some media types gets exactly the posts it asks for, on its first page
		// and on every later one. The feed editor preview keeps the fetch below for its first page: it
		// pages through cached posts only, and downloads no images.
		$allowed_types = array_map( 'trim', explode( ',', (string) $allowed_post_types ) );

		// The same goes for a feed that is limited to a chosen list of posts.
		if ( null !== $only_ids || ( array_diff( array( 'IMAGE', 'VIDEO', 'CAROUSEL_ALBUM' ), $allowed_types ) && ( $is_load_more_request || ! $preview ) ) ) {
			$fetch_limit    = $image_limit;
			$download_limit = -1;

			if ( null !== $only_ids && ! $is_load_more_request ) {
				// Like any other feed, it caches more posts than its first page shows, so Load More is
				// served from the cache and knows when the chosen posts are used up. Looking for them
				// stops as soon as every chosen post was found.
				$fetch_limit    = max( intval( $image_limit ), 30 );
				$download_limit = $defer_downloads ? max( 0, intval( $image_limit ) ) : -1;
			}

			return $this->fetch_items_of_types( $fetch_limit, $allowed_types, $skip_likes_comments, $include_pagination, $after_cursor, $access_token, $business_page_id, $preview, $only_ids, $download_limit );
		}

		if ( $is_load_more_request ) {
			// Load more: single API call with exact pagination
			$api_limit = $image_limit; // Use exact amount requested
			
			$request_url = add_query_arg(
				array(
					'fields'       => 'media_url,media_type,caption,username,permalink,thumbnail_url,timestamp,children{media_url,media_type,thumbnail_url}',
					'access_token' => $access_token,
					'limit'        => $api_limit,
					'after'        => $after_cursor,
				),
				'https://graph.instagram.com/me/media'
			);

			if( ! empty( $business_page_id ) ) {
				$request_url = add_query_arg(
					array(
						'fields'       => self::business_media_fields( ! $skip_likes_comments ),
						'access_token' => $access_token,
						'limit'        => $api_limit,
						'after'        => $after_cursor,
					),
					'https://graph.facebook.com/v21.0/' . $business_page_id . '/media'
				);
			}

			$response = self::remote_get( $request_url, $this->headers );

			if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
				return false;
			}

			$raw_data = json_decode( wp_remote_retrieve_body( $response ) );
			$converted_data = self::convert_items_to_old_structure( $raw_data, $preview, $access_token, $skip_likes_comments );

			// Build final data structure
			$final_data = new stdClass();
			$final_data->data = $converted_data->data ?? array();

			if ( $include_pagination && property_exists( $raw_data, 'paging' ) ) {
				$final_data->paging = self::sanitize_paging( $raw_data->paging );
			}

			return $final_data;
		}
		
		// Original retry logic for initial loads only
		$target_items = $image_limit;
		$max_retries = 3;
		$retry_count = 0;
		$all_items = array();
		$final_paging = null;
		$current_cursor = $after_cursor;
		
		// Use a larger API limit when filtering to ensure we get enough of the desired type
		$all_types = 'IMAGE,VIDEO,CAROUSEL_ALBUM';
		$is_filtering = ( $allowed_post_types !== $all_types );
		$api_limit = $is_filtering ? 25 : max( $image_limit, 30 ); // Fetch more when filtering by type; otherwise cache at least 30 items for cache-based load-more

		do {
			$request_url = add_query_arg(
				array(
					'fields'       => 'media_url,media_type,caption,username,permalink,thumbnail_url,timestamp,children{media_url,media_type,thumbnail_url}',
					'access_token' => $access_token,
					'limit'        => $api_limit,
				),
				'https://graph.instagram.com/me/media'
			);

			if( ! empty( $business_page_id ) ) {
				$request_url = add_query_arg(
					array(
						'fields'       => self::business_media_fields( ! $skip_likes_comments ),
						'access_token' => $access_token,
						'limit'        => $api_limit,
					),
					'https://graph.facebook.com/v21.0/' . $business_page_id . '/media'
				);
			}

			// Add cursor for pagination if we have one
			if ( ! empty( $current_cursor ) ) {
				$request_url = add_query_arg( 'after', $current_cursor, $request_url );
			}

			$response = self::remote_get( $request_url, $this->headers );

			if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
				return false;
			}

			$raw_data = json_decode( wp_remote_retrieve_body( $response ) );
			$page_data = $raw_data;

			if ( $is_filtering && isset( $raw_data->data ) && is_array( $raw_data->data ) ) {
				// Posts of other media types are never shown by this feed, so they are left out here:
				// converting a post is what downloads its image.
				$wanted_types    = array_map( 'trim', explode( ',', (string) $allowed_post_types ) );
				$page_data       = new stdClass();
				$page_data->data = array();

				foreach ( $raw_data->data as $raw_item ) {
					if ( isset( $raw_item->media_type ) && in_array( $raw_item->media_type, $wanted_types, true ) ) {
						$page_data->data[] = $raw_item;
					}
				}
			}

			// Only the posts the request asked for have their image downloaded now.
			$download_limit = $defer_downloads ? max( 0, intval( $image_limit ) - count( $all_items ) ) : -1;
			$converted_data = self::convert_items_to_old_structure( $page_data, $preview, $access_token, $skip_likes_comments, $download_limit );

			// Collect items from this batch
			if ( ! empty( $converted_data->data ) ) {
				$all_items = array_merge( $all_items, $converted_data->data );
			}

			// Update pagination info (keep the last one)
			if ( $include_pagination && property_exists( $raw_data, 'paging' ) ) {
				$final_paging = $raw_data->paging;
			}

			// Count items of allowed post types
			$allowed_items_count = $this->count_allowed_items( $all_items, $allowed_post_types );

			// Check if we have enough items or if there's no more data
			// Use $target_items (at least 30) so the cache has enough for preview "Load More"
			$has_enough_items = $allowed_items_count >= $target_items;
			$has_more_data = property_exists( $raw_data, 'paging' ) &&
							 property_exists( $raw_data->paging, 'next' ) &&
							 ! empty( $raw_data->paging->next );

			// Update cursor for next iteration
			if ( $has_more_data && property_exists( $raw_data->paging, 'cursors' ) &&
				 property_exists( $raw_data->paging->cursors, 'after' ) ) {
				$current_cursor = $raw_data->paging->cursors->after;
			} else {
				$current_cursor = '';
			}

			$retry_count++;

			// Continue if we need more items and have more data available
		} while ( ! $has_enough_items && $has_more_data && $retry_count < $max_retries );

		// Build final data structure
		$final_data = new stdClass();
		$final_data->data = $all_items;

		if ( $include_pagination && $final_paging ) {
			// Never keep the raw Graph API paging URLs: they contain the access token.
			$final_data->paging = self::sanitize_paging( $final_paging );
		}

		return $final_data;
	}

	/**
	 * Fetches a page of a feed that shows only some media types: its first page, or the next one (load more).
	 *
	 * The API cannot filter by media type, so pages of posts are requested until enough posts of
	 * the allowed types are found. The cursor that is returned always points right behind the last
	 * post that is returned: when a page holds more matching posts than are needed, the position
	 * of the last one used is asked for again, so the next request goes on with the post after it
	 * and no post is skipped.
	 *
	 * Only the posts that are returned are converted, since that is what downloads their images.
	 * A visitor therefore waits for the images of the posts they are about to see, not for those
	 * of every post that was looked at on the way.
	 *
	 * @param  int      $image_limit         Number of posts wanted.
	 * @param  string[] $allowed_types       Media types to return (IMAGE, VIDEO, CAROUSEL_ALBUM).
	 * @param  bool     $skip_likes_comments Whether to leave out the likes and comments counts.
	 * @param  bool     $include_pagination  Whether to return the paging data.
	 * @param  string   $after_cursor        Cursor of the last post already shown. Empty for the first page.
	 * @param  string   $access_token        Access token of the account.
	 * @param  string   $business_page_id    ID of the Instagram business account, if connected through Facebook.
	 * @param  bool     $preview             Whether the posts are for the feed editor preview.
	 * @param  string[]|null $only_ids       IDs of the only posts to return, for a feed limited to chosen posts. Null: any post.
	 *                                       Such a feed also looks past its last post for one more of them, so the
	 *                                       paging data only offers a next page when there is something to show on it.
	 * @param  int      $download_limit      Number of posts whose image is downloaded now. -1: all of them.
	 * @return object|false                  Object with `data` and, optionally, `paging`. False if the request failed.
	 */
	private function fetch_items_of_types( $image_limit, $allowed_types, $skip_likes_comments, $include_pagination, $after_cursor, $access_token, $business_page_id, $preview, $only_ids = null, $download_limit = -1 ) {
		$limit     = max( 1, intval( $image_limit ) );
		$by_id     = null !== $only_ids;
		// Larger pages take the API long enough to run into the request timeout.
		$page_size = 25;
		$max_pages = 4;
		$cursor    = $after_cursor;
		$picked    = array();
		$paging    = null;
		// The chosen posts that were not come across yet.
		$wanted    = $by_id ? array_fill_keys( array_map( 'strval', $only_ids ), true ) : array();
		$all_seen  = false;

		for ( $page = 0; $page < $max_pages; $page++ ) {
			$raw_data = $this->request_media_page( $access_token, $business_page_id, $page_size, $cursor, '', ! $skip_likes_comments );

			if ( false === $raw_data ) {
				if ( 0 === $page ) {
					return false;
				}

				// What the earlier pages gave is still good, and so is the cursor behind them.
				break;
			}

			$items       = isset( $raw_data->data ) && is_array( $raw_data->data ) ? array_values( $raw_data->data ) : array();
			$page_paging = isset( $raw_data->paging ) && is_object( $raw_data->paging ) ? $raw_data->paging : null;
			$last_used   = -1;
			$left_behind = false;
			// Only a feed limited to chosen posts gets here with enough posts: it looks on for one more of them.
			$was_full    = count( $picked ) >= $limit;

			foreach ( $items as $index => $item ) {
				$item_id = isset( $item->id ) ? (string) $item->id : '';

				if ( $by_id && ( '' === $item_id || ! isset( $wanted[ $item_id ] ) ) ) {
					continue;
				}

				if ( ! isset( $item->media_type ) || ! in_array( $item->media_type, $allowed_types, true ) ) {
					// A chosen post of a media type this feed leaves out.
					unset( $wanted[ $item_id ] );
					continue;
				}

				if ( count( $picked ) >= $limit ) {
					// A matching post that does not fit in this page of results anymore.
					$left_behind = true;
					break;
				}

				$picked[]  = $item;
				$last_used = $index;

				unset( $wanted[ $item_id ] );
			}

			$has_next = null !== $page_paging && ! empty( $page_paging->next ) && isset( $page_paging->cursors->after ) && '' !== (string) $page_paging->cursors->after;

			if ( $was_full ) {
				if ( $left_behind ) {
					// Another chosen post follows: the cursor stays right behind the pages gone through
					// so far, and the next request starts with the page this post is on.
					break;
				}

				// None on this page, so the next request does not need to go through it again.
				$paging = $page_paging;

				if ( empty( $wanted ) ) {
					$all_seen = true;
					break;
				}

				if ( ! $has_next ) {
					break;
				}

				$cursor = (string) $page_paging->cursors->after;
				continue;
			}

			if ( $left_behind ) {
				$exact_paging = $this->request_media_cursor_behind( $items[ $last_used ], $last_used + 1, $cursor, $access_token, $business_page_id );

				// If the position cannot be confirmed, the page's own cursor is used, as before.
				if ( null !== $exact_paging ) {
					$page_paging = $exact_paging;
				}
			}

			$paging = $page_paging;

			if ( $by_id && empty( $wanted ) ) {
				// Every chosen post was come across: there is nothing left to load.
				$all_seen = true;
				break;
			}

			if ( ! $has_next || $left_behind ) {
				break;
			}

			$cursor = (string) $page_paging->cursors->after;

			if ( count( $picked ) >= $limit && ! $by_id ) {
				break;
			}
		}

		if ( $all_seen && null !== $paging ) {
			unset( $paging->next );
		}

		$matching       = new stdClass();
		$matching->data = $picked;
		$converted_data = self::convert_items_to_old_structure( $matching, $preview, $access_token, $skip_likes_comments, $download_limit );

		$final_data       = new stdClass();
		$final_data->data = $converted_data->data ?? array();

		if ( $include_pagination && null !== $paging ) {
			$final_data->paging = self::sanitize_paging( $paging );
		}

		return $final_data;
	}

	/**
	 * Paging data for the position right behind a post in the middle of a page of results.
	 *
	 * Asks for the same page again, cut off after that post, and returns its paging data once
	 * the page is confirmed to end with that post.
	 *
	 * @param  object $item             The post, as returned by the API.
	 * @param  int    $position         Position of the post in the page, starting at 1.
	 * @param  string $cursor           Cursor the page was requested with.
	 * @param  string $access_token     Access token of the account.
	 * @param  string $business_page_id ID of the Instagram business account, if connected through Facebook.
	 * @return object|null              Paging object, or null if the position could not be confirmed.
	 */
	private function request_media_cursor_behind( $item, $position, $cursor, $access_token, $business_page_id ) {
		$raw_data = $this->request_media_page( $access_token, $business_page_id, $position, $cursor, 'id' );

		if ( false === $raw_data || ! isset( $raw_data->data ) || ! is_array( $raw_data->data ) || count( $raw_data->data ) !== $position ) {
			return null;
		}

		$last = end( $raw_data->data );

		if ( ! isset( $item->id, $last->id ) || (string) $item->id !== (string) $last->id ) {
			return null;
		}

		if ( ! isset( $raw_data->paging->cursors->after ) || '' === (string) $raw_data->paging->cursors->after ) {
			return null;
		}

		$paging = $raw_data->paging;

		// More posts are known to follow, whether or not the API says so for this shorter page.
		if ( empty( $paging->next ) ) {
			$paging->next = '?after=' . rawurlencode( (string) $paging->cursors->after );
		}

		return $paging;
	}

	/**
	 * Fields asked of the API for the posts of an account connected through Facebook.
	 *
	 * The likes and comments counts can come with the list of posts, which saves the separate
	 * request per post that get_likes_comments_count() makes.
	 *
	 * @param  bool   $with_counts Whether to ask for the likes and comments counts.
	 * @return string
	 */
	private static function business_media_fields( $with_counts ) {
		$fields = 'media_url,media_product_type,thumbnail_url,caption,id,media_type,timestamp,username,permalink,children{media_url,id,media_type,timestamp,permalink,thumbnail_url}';

		return $with_counts ? $fields . ',like_count,comments_count' : $fields;
	}

	/**
	 * Requests one page of the account's posts from the API.
	 *
	 * @param  string $access_token     Access token of the account.
	 * @param  string $business_page_id ID of the Instagram business account, if connected through Facebook.
	 * @param  int    $limit            Number of posts to ask for.
	 * @param  string $after_cursor     Cursor to continue from. Empty for the first page.
	 * @param  string $fields           Fields to ask for. Empty for the fields a feed needs.
	 * @param  bool   $with_counts      Whether the feed fields should include the likes and comments counts.
	 * @return object|false             The decoded response, or false if the request failed.
	 */
	private function request_media_page( $access_token, $business_page_id, $limit, $after_cursor = '', $fields = '', $with_counts = false ) {
		if ( ! empty( $business_page_id ) ) {
			$endpoint = 'https://graph.facebook.com/v21.0/' . $business_page_id . '/media';
			$fields   = '' !== $fields ? $fields : self::business_media_fields( $with_counts );
		} else {
			$endpoint = 'https://graph.instagram.com/me/media';
			$fields   = '' !== $fields ? $fields : 'media_url,media_type,caption,username,permalink,thumbnail_url,timestamp,children{media_url,media_type,thumbnail_url}';
		}

		$query = array(
			'fields'       => $fields,
			'access_token' => $access_token,
			'limit'        => intval( $limit ),
		);

		if ( ! empty( $after_cursor ) ) {
			$query['after'] = $after_cursor;
		}

		$response = self::remote_get( add_query_arg( $query, $endpoint ), $this->headers );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return false;
		}

		$raw_data = json_decode( wp_remote_retrieve_body( $response ) );

		return is_object( $raw_data ) ? $raw_data : false;
	}

	/**
	 * Strip credentials from a Graph API paging object.
	 *
	 * The API returns `paging.next` / `paging.previous` as full request URLs that include
	 * the `access_token` query parameter. Those must never be cached, returned to callers
	 * or printed to the page. This returns a new object holding only the opaque cursors,
	 * with `next` reduced to a token-free `?after=<cursor>` string (absent when there is
	 * no further page), which callers can still parse for the `after` cursor.
	 *
	 * @param  object|mixed $paging Raw (or already sanitized) paging object.
	 * @return object               Sanitized paging object.
	 */
	public static function sanitize_paging( $paging ) {
		$clean          = new stdClass();
		$clean->cursors = new stdClass();
		// `next` is deliberately left undefined when there is no further page: callers
		// (including older PRO versions) use property_exists( $paging, 'next' ) as "has more".

		if ( ! is_object( $paging ) ) {
			return $clean;
		}

		if ( isset( $paging->cursors ) && is_object( $paging->cursors ) ) {
			foreach ( array( 'before', 'after' ) as $key ) {
				if ( isset( $paging->cursors->{$key} ) && is_scalar( $paging->cursors->{$key} ) ) {
					$clean->cursors->{$key} = (string) $paging->cursors->{$key};
				}
			}
		}

		// `next` is only present when another page exists.
		if ( ! empty( $paging->next ) && is_string( $paging->next ) ) {
			$after = '';
			$query = wp_parse_url( $paging->next, PHP_URL_QUERY );

			if ( ! empty( $query ) ) {
				parse_str( $query, $params );
				if ( ! empty( $params['after'] ) && is_string( $params['after'] ) ) {
					$after = $params['after'];
				}
			}

			if ( '' === $after && ! empty( $clean->cursors->after ) ) {
				$after = $clean->cursors->after;
			}

			if ( '' !== $after ) {
				$clean->next = '?after=' . rawurlencode( $after );
			}
		}

		return $clean;
	}

	/**
	 * Count items that match the allowed post types
	 */
	private function count_allowed_items( $items, $allowed_post_types ) {
		// Convert comma-separated string to array
		$allowed_types = array_map( 'trim', explode( ',', $allowed_post_types ) );
		
		$count = 0;
		foreach ( $items as $item ) {
			if ( isset( $item->type ) && in_array( $item->type, $allowed_types ) ) {
				$count++;
			}
		}

		return $count;
	}

    public static function processing_response_data( $data, $image_width, $image_resolution, $image_limit, $allowed_post_types = 'IMAGE,VIDEO,CAROUSEL_ALBUM', $include_pagination = false, $only_ids = null ) {
        $result   = array();
        $username = '';
        $processed_count = 0; // Count of allowed post type items processed
        
        // Convert comma-separated string to array
        $allowed_types = array_map( 'trim', explode( ',', $allowed_post_types ) );
        
        $defaults = array(
            'link'               => '',
            'image-url'          => '',
            'original-image-url' => '',
            'type'               => '',
            'timestamp'          => '',
            'children'           => '',
            'image-id'           => '',
            'image-caption'      => '',
            'likes'        => 0,
            'comments'     => 0,
        );

        if ( empty( $image_resolution ) ) {
            $image_resolution = 'standard_resolution';
        }

        foreach ( $data->data as $key => $item ) {

            $item = (object) wp_parse_args( $item, $defaults );

            if ( empty( $username ) ) {
                $username = $item->user->username;
            }

            // Stop when we've processed enough items of allowed types
            if ( $processed_count >= $image_limit ) {
                break;
            }

            // Skip items that are not in the allowed post types
            if ( isset( $item->type ) && ! in_array( $item->type, $allowed_types ) ) {
                continue;
            }

            // A feed limited to chosen posts never shows another post, wherever the data came from.
            if ( is_array( $only_ids ) && ( empty( $item->id ) || ! in_array( (string) $item->id, $only_ids, true ) ) ) {
                continue;
            }

            $best_size = self::get_best_size( $image_width, $image_resolution );
            $image_url = $item->images->{$best_size}->url;

            $regexPattern = '/-\d+[Xx]\d+\./';
            $subst = '.';

            $local_image_url = preg_replace( $regexPattern, $subst, $image_url, 1 );

            $result[] = array(
                'link'               => $item->link,
                'image-url'          => $image_url,
                'local-image-url'    => $local_image_url,
                'original-image-url' => property_exists( $item, 'media_url' ) && ! empty( $item->media_url ) ? $item->media_url : '',
                'type'               => $item->type,
                'timestamp'          => property_exists( $item, 'timestamp' ) && ! empty( $item->timestamp ) ? $item->timestamp : '',
                'children'           => property_exists( $item, 'children' ) && ! empty( $item->children ) ? $item->children : '',
                'image-id'           => ! empty( $item->id ) ? esc_attr( $item->id ) : '',
                'image-caption'      => ! empty( $item->caption->text ) ? esc_attr( $item->caption->text ) : '',
                'likes'        => ! empty( $item->likes ) ? esc_attr( $item->likes ) : 0,
                'comments'     => ! empty( $item->comments ) ? esc_attr( $item->comments ) : 0,
            );

            $processed_count++; // Increment count of processed allowed post type items
        }

        $result = array(
            'items'       => $result,
            'username'    => $username,
            'total_items' => is_array( $data->data ) ? count( $data->data ) : 0,
        );

        if ( $include_pagination && property_exists( $data, 'paging' ) ) {
            // Also covers transients cached by older versions, which still hold the raw paging URLs.
            $result['paging'] = self::sanitize_paging( $data->paging );
        }

        return $result;
    }

    /**
     * Get likes and comments count for a media item
     *
     * @param string $media_id The ID of the media item
     * @param string $access_token The access token for API requests
     * @return array Array containing likes_count and comments_count
     */
    public static function get_likes_comments_count( $media_id, $access_token ) {

        // Default values
        $likes_comments_count = array(
            'like_count'    => 0,
            'comments_count' => 0,
        );

        if( empty( $media_id ) || empty( $access_token ) ) {
            return $likes_comments_count;
        }

        // Check cache first to avoid duplicate API calls
        $cache_key = 'wpz_insta_likes_comments_' . md5( $media_id . $access_token );
        $cached_data = get_transient( $cache_key );

        if ( false !== $cached_data ) {
            return $cached_data;
        }

        $request_url = add_query_arg(
            array(
                'fields'       => 'like_count,comments_count',
                'access_token' => $access_token,
            ),
            'https://graph.facebook.com/v21.0/' . $media_id
        );

        $response = self::remote_get( $request_url );

        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
            // Cache failed requests for a short time to avoid rapid retries
            set_transient( $cache_key, $likes_comments_count, 5 * MINUTE_IN_SECONDS );
            return $likes_comments_count;
        }

        $raw_data = json_decode( wp_remote_retrieve_body( $response ) );

        if ( isset( $raw_data->like_count ) ) {
            $likes_comments_count['like_count'] = intval( $raw_data->like_count );
        }

        if ( isset( $raw_data->comments_count ) ) {
            $likes_comments_count['comments_count'] = intval( $raw_data->comments_count );
        }

        // Cache successful results for 15 minutes
        set_transient( $cache_key, $likes_comments_count, 15 * MINUTE_IN_SECONDS );

        return $likes_comments_count;
    }

    /**
     * @param $desired_width int Desired image width in pixels
     *
     * @return string Image size for Instagram API
     */
    public static function get_best_size( $desired_width, $image_resolution = 'standard_resolution' ) {
        $size  = 'thumbnail';
        $sizes = array(
            'thumbnail'           => 150,
            'low_resolution'      => 306,
            'standard_resolution' => 640,
            'full_resolution'     => 9999,
        );

        $diff = PHP_INT_MAX;

        if ( array_key_exists( $image_resolution, $sizes ) ) {
            return $image_resolution;
        }

        foreach ( $sizes as $key => $value ) {
            if ( abs( $desired_width - $value ) < $diff ) {
                $size = $key;
                $diff = abs( $desired_width - $value );
            }
        }

        return $size;
    }

    /**
     * Retrieve error message by key.
     *
     * @param $key
     *
     * @return bool|mixed
     */
    public function get_error( $key ) {
        $errors = $this->get_errors();

        return array_key_exists( $key, $errors ) ? $errors[ $key ] : false;
    }

    /**
     * Makes sure the given posts show an image from the media library.
     *
     * Posts that were cached without downloading their image (see convert_items_to_old_structure())
     * still carry Instagram's own address. For those the image is taken from the library, or
     * downloaded now if it is not there yet. A post whose image cannot be downloaded keeps the
     * address it has.
     *
     * @param  array  $items            Posts as returned by get_items().
     * @param  int    $image_width      Width the feed shows its images at.
     * @param  string $image_resolution Image size the feed uses.
     * @return array
     */
    public static function localize_items_images( $items, $image_width, $image_resolution ) {
        if ( empty( $items ) || ! is_array( $items ) ) {
            return $items;
        }

        $uploads  = wp_get_upload_dir();
        $base_url = ! empty( $uploads['baseurl'] ) ? preg_replace( '#^https?:#i', '', $uploads['baseurl'] ) : '';
        $size     = self::get_best_size( $image_width, ! empty( $image_resolution ) ? $image_resolution : 'standard_resolution' );

        foreach ( $items as $index => $item ) {
            if ( empty( $item['image-id'] ) || empty( $item['image-url'] ) ) {
                continue;
            }

            if ( '' !== $base_url && 0 === strpos( preg_replace( '#^https?:#i', '', $item['image-url'] ), $base_url ) ) {
                continue;
            }

            $local = WPZOOM_Instagram_Image_Uploader::get_image( $size, $item['image-url'], $item['image-id'] );

            if ( ! empty( $local ) ) {
                $items[ $index ]['image-url']       = $local;
                $items[ $index ]['local-image-url'] = preg_replace( '/-\d+[Xx]\d+\./', '.', $local, 1 );
            }
        }

        return $items;
    }

    /**
     * Get error messages collection.
     *
     * @return array
     */
    public function get_errors() {
        return array(
            'user-info-without-token'                    => array(
                'code'    => 'user-info-without-token',
                'message' => esc_html__( 'Empty json user info from Public Feed.', 'instagram-widget-by-wpzoom' ),
            ),
            'response-data-without-token-from-json-invalid-response' => array(
                'code'    => 'response-data-without-token-from-json-invalid-response',
                'message' => esc_html__( 'The request from the Public Feed failed. Invalid server response from Public JSON API url.', 'instagram-widget-by-wpzoom' ),
            ),
            'response-data-without-token-from-json-invalid-json-format' => array(
                'code'    => 'response-data-without-token-from-json-invalid-json-format',
                'message' => esc_html__( 'The request from the Public Feed failed. Invalid JSON format from Public JSON API url.', 'instagram-widget-by-wpzoom' ),
            ),
            'response-data-without-token-from-html-invalid-response' => array(
                'code'    => 'response-data-without-token-from-html-invalid-response',
                'message' => esc_html__( 'The request from the Public Feed failed. Check username.', 'instagram-widget-by-wpzoom' ),
            ),
            'response-data-without-token-from-html-invalid-json-format' => array(
                'code'    => 'response-data-without-token-from-html-invalid-json-format',
                'message' => esc_html__( 'The request from the Public Feed failed. Invalid JSON format from parsed html body.', 'instagram-widget-by-wpzoom' ),
            ),
            'items-without-token-invalid-response'       => array(
                'code'    => 'items-without-token-invalid-response',
                'message' => esc_html__( 'Get items from the Public Feed failed. Invalid response.', 'instagram-widget-by-wpzoom' ),
            ),
            'items-without-token-invalid-json-structure' => array(
                'code'    => 'items-without-token-invalid-json-structure',
                'message' => esc_html__( 'Get items from the Public Feed failed. Malformed data structure.', 'instagram-widget-by-wpzoom' ),
            ),
            'items-with-token-invalid-response'          => array(
                'code'    => 'items-with-token-invalid-response',
                'message' => esc_html__( 'Getting items from the Instagram API Feed failed. Invalid response.', 'instagram-widget-by-wpzoom' ),
            ),
            'items-with-token-invalid-data-structure'    => array(
                'code'    => 'items-with-token-invalid-data-structure',
                'message' => esc_html__( 'Get items from the Instagram API Feed failed. Malformed data structure.', 'instagram-widget-by-wpzoom' ),
            ),
            'user-with-token-invalid-response'           => array(
                'code'    => 'user-with-token-invalid-response',
                'message' => esc_html__( 'Get user data from the Instagram API Feed failed. Invalid response.', 'instagram-widget-by-wpzoom' ),
            ),
            'user-with-token-invalid-data-structure'     => array(
                'code'    => 'user-with-token-invalid-data-structure',
                'message' => esc_html__( 'Get user data from the Instagram API Feed failed. Malformed data structure.', 'instagram-widget-by-wpzoom' ),
            ),

        );
    }

    public static function convert_items_to_old_structure( $data, $preview = false, $access_token = '', $skip_likes_comments = false, $download_limit = -1 ) {

        $converted       = new stdClass();
        $converted->data = array();
        $image_uploader = WPZOOM_Instagram_Image_Uploader::getInstance();
        $position       = 0;

        foreach ( $data->data as $key => $item ) {
            // With a download limit, only the first posts have their image downloaded now. The others use
            // the copy in the library if there is one, and Instagram's own address until they are shown
            // (see localize_items_images()).
            $download = $download_limit < 0 || $position < $download_limit;
            $position++;

            $is_video = property_exists( $item, 'media_type' ) && 'VIDEO' === $item->media_type;
            $media_url = $is_video && property_exists( $item, 'thumbnail_url' ) && ! empty( $item->thumbnail_url ) ? $item->thumbnail_url : $item->media_url;

            // Get likes and comments count only once per item, not twice!
            $likes_comments = array( 'like_count' => 0, 'comments_count' => 0 );
            if ( ! $skip_likes_comments && ! empty( $access_token ) && ! empty( $item->id ) ) {
                if ( isset( $item->like_count ) || isset( $item->comments_count ) ) {
                    // The counts came with the list of posts (an account that hides its likes sends only the comments count).
                    $likes_comments = array(
                        'like_count'     => isset( $item->like_count ) ? intval( $item->like_count ) : 0,
                        'comments_count' => isset( $item->comments_count ) ? intval( $item->comments_count ) : 0,
                    );
                } else {
                    $likes_comments = self::get_likes_comments_count( $item->id, $access_token );
                }
            }

            $converted->data[] = (object) array(
                'id'           => $item->id,
                'media_url'    => ( $is_video && property_exists( $item, 'media_url' ) ? $item->media_url : $media_url ),
                'user'         => (object) array(
                    'id'              => null,
                    'fullname'        => null,
                    'profile_picture' => null,
                    'username'        => $item->username,
                ),
                'images'       => (object) array(
                    'thumbnail'           => (object) array(
                        'url'    => $preview ? $media_url : $image_uploader->get_image( 'thumbnail', $media_url, $item->id, $download ),
                        'width'  => 150,
                        'height' => 150,
                    ),
                    'low_resolution'      => (object) array(
                        'url'    => $preview ? $media_url : $image_uploader->get_image( 'low_resolution', $media_url, $item->id, $download ),
                        'width'  => 320,
                        'height' => 320,
                    ),
                    'standard_resolution' => (object) array(
                        'url'    => $preview ? $media_url : $image_uploader->get_image( 'standard_resolution', $media_url, $item->id, $download ),
                        'width'  => 640,
                        'height' => 640,
                    ),
                    'full_resolution' => (object) array(
                        'url'    => $preview ? $media_url : $image_uploader->get_image( 'full_resolution', $media_url, $item->id, $download ),
                        'width'  => 9999,
                        'height' => 9999,
                    ),
                ),
                'type'         => $item->media_type,
                'likes'        => $likes_comments['like_count'],
                'comments'     => $likes_comments['comments_count'],
                'created_time' => null,
                'timestamp'    => $item->timestamp,
                'children'     => ( isset( $item->children ) ? $item->children : null ),
                'link'         => $item->permalink,
                'caption'      => (object) array(
                    'text' => isset( $item->caption ) ? $item->caption : '',
                ),
            );
        }

        return $converted;
    }

    function get_transient_lifetime( $id ) {

        $feed_id = isset( $id ) ? $id : 0;

        $interval = (int) WPZOOM_Instagram_Widget_Settings::get_feed_setting_value( $feed_id, 'check-new-posts-interval-number' );
        $interval_suffix = (int) WPZOOM_Instagram_Widget_Settings::get_feed_setting_value( $feed_id, 'check-new-posts-interval-suffix' );

        $values = array(
            MINUTE_IN_SECONDS,
            HOUR_IN_SECONDS,
            DAY_IN_SECONDS,
            WEEK_IN_SECONDS,
            MONTH_IN_SECONDS,
        );
        $keys   = array_keys( $values );
        $type   = in_array( $interval_suffix, $keys ) ? $values[ $interval_suffix ] : $values[2];

        return intval( $type * max( 1, $interval ) );
    }

    public function get_user_info( $injected_username = '' ) {
        $transient = 'zoom_instagram_user_info';

        $injected_username = rtrim( $injected_username );

        if ( false !== ( $data = json_decode( get_transient( $transient ) ) ) && is_object( $data ) && ! empty( $data->data ) ) {
            return $data;
        }

        if ( ! empty( $this->access_token ) ) {
            $request_url = add_query_arg(
                array(
                    'access_token' => $this->access_token,
                    'fields'       => 'account_type,id,media_count,username',
                ),
                'https://graph.instagram.com/me'
            );

            if( ! empty( $this->business_page_id ) ) {
                $request_url = add_query_arg(
                    array(
                        'fields'       => 'name,username,profile_picture_url,biography',
                        'access_token' => $this->access_token,
                    ),
                    'https://graph.facebook.com/' . $this->business_page_id
                );
            }

            $response = self::remote_get( $request_url, $this->headers );

            if ( is_wp_error( $response ) || 200 != wp_remote_retrieve_response_code( $response ) ) {
                set_transient( $transient, wp_json_encode( false ), MINUTE_IN_SECONDS );

                $error_data = $this->get_error( 'user-with-token-invalid-response' );
                $this->errors->add( $error_data['code'], $error_data['message'] );

                return false;
            }

            $data = json_decode( wp_remote_retrieve_body( $response ) );
            $data = $this->convert_user_info_to_old_structure( $data );
        }

        if ( ! empty( $data->data ) ) {
            set_transient( $transient, wp_json_encode( $data ), $this->get_transient_lifetime( $this->feed_id ) );
        } else {
            set_transient( $transient, wp_json_encode( false ), MINUTE_IN_SECONDS );

            $error_data = $this->get_error( 'user-with-token-invalid-data-structure' );
            $this->errors->add( $error_data['code'], $error_data['message'] );

            return false;
        }

        return $data;
    }

    // Get Instagram Business Pages
    public static function get_business_accounts_from_token( $access_token ) {

        $accountsData = array(
            'accounts' => array(),
            'error'    => false,
        );

        if ( ! empty( $access_token ) ) {

            // Get the Instagram Business Accounts, with their details nested in the same
            // response, so that one request is enough however many Pages there are.
            $request_url = add_query_arg(
                array(
                    'fields'       => 'instagram_business_account{name,username,profile_picture_url,biography},access_token',
                    'limit'        => 500,
                    'access_token' => $access_token,
                    'timeout'      => 60,
                ),
                'https://graph.facebook.com/me/accounts'
            );

            $response =  wp_remote_get( $request_url );

            if ( ! is_wp_error( $response ) && 200 == wp_remote_retrieve_response_code( $response ) ) {
                $pages_arr = json_decode( wp_remote_retrieve_body( $response ) );
            }
            else {
                $page_error = json_decode( wp_remote_retrieve_body( $response ) );

                // The request itself failed: not the same as an empty list of accounts.
                $accountsData['error'] = true;
            }

            if ( isset( $page_error ) && isset( $page_error->error ) ) {
                $error_message = '';
                if( isset( $page_error->error->message )  ) {
                    $error_message .= $page_error->error->message;
                }

                return $error_message;
            }

            if ( ! empty( $pages_arr ) && is_object( $pages_arr ) && ! empty( $pages_arr->data ) ) {
                foreach ( $pages_arr->data as $key => $page ) {
                    if( isset( $page->instagram_business_account ) ) {
                        // The details came with the list of Pages: no further request needed.
                        if ( ! empty( $page->instagram_business_account->username ) ) {
                            $accountsData['accounts'][] = $page->instagram_business_account;
                            continue;
                        }

                        $instagram_business_account_id  = $page->instagram_business_account->id;
                        //$instagram_business_account_token = $page->token;
                        $request_account_url = add_query_arg(
                            array(
                                'fields'       => 'name,username,profile_picture_url,biography',
                                'access_token' => $access_token,
                            ),
                            'https://graph.facebook.com/' . $instagram_business_account_id
                        );

                        $response_account = wp_remote_get( $request_account_url );

                        if ( ! is_wp_error( $response_account ) && 200 == wp_remote_retrieve_response_code( $response_account ) ) {
                            $account_data = json_decode( wp_remote_retrieve_body( $response_account ) );
                            $accountsData['accounts'][] = $account_data;
                        }

                    }
                }

            }

        }

        return $accountsData;

    }

    public static function get_basic_user_info_from_token( $access_token ) {
        $output = false;

        if ( ! empty( $access_token ) ) {
            $request_url = add_query_arg(
                array(
                    'access_token' => $access_token,
                    'fields'       => 'name,account_type,username,biography,profile_picture_url',
                ),
                'https://graph.instagram.com/me'
            );

            $response = self::remote_get( $request_url );

            if ( ! is_wp_error( $response ) && 200 == wp_remote_retrieve_response_code( $response ) ) {
                $output = json_decode( wp_remote_retrieve_body( $response ) );
            }
        }

        return $output;
    }

    function convert_user_info_to_old_structure( $user_info ) {
        $converted = new stdClass();

        $user_info_from_settings = WPZOOM_Instagram_Widget_Settings::get_instance()->get_settings();

        $avatar = property_exists( $user_info, 'profile_picture' ) ? $user_info->profile_picture : null;

        if ( ! empty( $user_info_from_settings['user-info-avatar'] ) ) {
            $img_src = wp_get_attachment_image_src( $user_info_from_settings['user-info-avatar'] );
            if ( ! empty( $img_src ) && is_array( $img_src ) ) {
                $avatar = $img_src[0];
            }
        }

        $fullname = ! empty( $user_info->username ) ? $user_info->username : null;

        if ( ! empty( $user_info_from_settings['user-info-fullname'] ) ) {
            $fullname = $user_info_from_settings['user-info-fullname'];
        }

        $converted->data = (object) array(
            'bio'             => ! empty( $user_info_from_settings['user-info-biography'] ) ? $user_info_from_settings['user-info-biography'] : null,
            'counts'          => (object) array(
                'followed_by' => null,
                'follows'     => null,
                'media'       => null,
            ),
            'full_name'       => $fullname,
            'id'              => ! empty( $user_info->id ) ? $user_info->id : '',
            'is_business'     => null,
            'profile_picture' => $avatar,
            'username'        => ! empty( $user_info->username ) ? $user_info->username : '',
            'website'         => null,
        );

        return $converted;
    }

    public function is_configured() {
        $transient = 'zoom_instagram_is_configured';

        if ( false !== ( $result = json_decode( get_transient( $transient ) ) ) ) {
            if ( 'yes' === $result ) {
                return true;
            }

            if ( 'no' === $result ) {
                return false;
            }

            if ( ! empty( $result ) ) {
                return true;
            }
        }

        $condition = $this->is_access_token_valid( $this->access_token );

        if ( true === $condition ) {
            set_transient( $transient, wp_json_encode( 'yes' ), DAY_IN_SECONDS );

            return true;
        }

        set_transient( $transient, wp_json_encode( 'no' ), DAY_IN_SECONDS );

        return false;
    }

    /**
     * Check if given access token is valid for Instagram Api.
     */
    public static function is_access_token_valid( $access_token ) {
        if ( empty( $access_token ) ) {
            return false;
        }

        $request_url = add_query_arg(
            array(
                'fields'       => 'username',
                'access_token' => $access_token,

            ),
            'https://graph.instagram.com/me'
        );

        $response = self::remote_get( $request_url );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        if ( 200 != wp_remote_retrieve_response_code( $response ) ) {
            return false;
        }

        return true;
    }

    // Add this new method to get and cache followers count
    public function get_followers_count($user_business_page_id, $user_account_token) {
        if (empty($user_business_page_id) || empty($user_account_token)) {
            return 0;
        }

        // Create a unique transient key for this account
        $transient_key = 'wpz-insta_followers_' . $user_business_page_id;

        // Try to get cached followers count
        $followers_count = get_transient($transient_key);

        if (false === $followers_count) {
            // If no cached data, fetch from API
            $graph_api_url = add_query_arg(
                array(
                    'fields'       => 'followers_count',
                    'access_token' => $user_account_token,
                ),
                'https://graph.facebook.com/v21.0/' . $user_business_page_id
            );

            $response = wp_remote_get($graph_api_url);

            if (!is_wp_error($response) && 200 === wp_remote_retrieve_response_code($response)) {
                $data = json_decode(wp_remote_retrieve_body($response));
                if (isset($data->followers_count)) {
                    $followers_count = intval($data->followers_count);
                    // Cache for 24 hours
                    set_transient($transient_key, $followers_count, DAY_IN_SECONDS);
                } else {
                    $followers_count = 0;
                }
            } else {
                $followers_count = 0;
            }
        }

        return $followers_count;
    }


    // Add this new method to get and cache following count
    public function get_following($user_business_page_id, $user_account_token) {
        if (empty($user_business_page_id) || empty($user_account_token)) {
            return 0;
        }

        // Create a unique transient key for this account
        $transient_key = 'wpz-insta_following_' . $user_business_page_id;

        // Try to get cached following count
        $following_count = get_transient($transient_key);

        if (false === $following_count) {
            // If no cached data, fetch from API
            $graph_api_url = add_query_arg(
                array(
                    'fields'       => 'follows_count',
                    'access_token' => $user_account_token,
                ),
                'https://graph.facebook.com/v21.0/' . $user_business_page_id
            );

            $response = wp_remote_get($graph_api_url);

            if (!is_wp_error($response) && 200 === wp_remote_retrieve_response_code($response)) {
                $data = json_decode(wp_remote_retrieve_body($response));
                if (isset($data->follows_count)) {
                    $following_count = intval($data->follows_count);
                    // Cache for 24 hours
                    set_transient($transient_key, $following_count, DAY_IN_SECONDS);
                } else {
                    $following_count = 0;
                }
            } else {
                $following_count = 0;
            }
        }

        return $following_count;
    }

    // Add this new method to get and cache media count
    public function get_media_count($user_business_page_id, $user_account_token) {
        if (empty($user_business_page_id) || empty($user_account_token)) {
            return 0;
        }

        // Create a unique transient key for this account
        $transient_key = 'wpz-insta_media_count_' . $user_business_page_id;

        // Try to get cached media count
        $media_count = get_transient($transient_key);

        if (false === $media_count) {
            // If no cached data, fetch from API
            $graph_api_url = add_query_arg(
                array(
                    'fields'       => 'media_count',
                    'access_token' => $user_account_token,
                ),
                'https://graph.facebook.com/v21.0/' . $user_business_page_id
            );

            $response = wp_remote_get($graph_api_url);

            if (!is_wp_error($response) && 200 === wp_remote_retrieve_response_code($response)) {
                $data = json_decode(wp_remote_retrieve_body($response));
                if (isset($data->media_count)) {
                    $media_count = intval($data->media_count);
                    // Cache for 24 hours
                    set_transient($transient_key, $media_count, DAY_IN_SECONDS);
                } else {
                    $media_count = 0;
                }
            } else {
                $media_count = 0;
            }
        }

        return $media_count;
    }

    /**
     * Get all account stats (followers, following, media count) in a single API call.
     * Uses Facebook Graph API field expansion to reduce HTTP requests.
     *
     * @since 2.3.0
     * @param string $user_business_page_id Instagram business page ID.
     * @param string $user_account_token    Access token.
     * @return array Array with keys: followers_count, follows_count, media_count
     */
    public function get_account_stats( $user_business_page_id, $user_account_token ) {
        $default_stats = array(
            'followers_count' => 0,
            'follows_count'   => 0,
            'media_count'     => 0,
        );

        if ( empty( $user_business_page_id ) || empty( $user_account_token ) ) {
            return $default_stats;
        }

        // Create combined transient key
        $transient_key = 'wpz-insta_account_stats_' . $user_business_page_id;
        $cached_stats = get_transient( $transient_key );

        if ( false !== $cached_stats && is_array( $cached_stats ) ) {
            return $cached_stats;
        }

        // Single API call with all fields
        $graph_api_url = add_query_arg(
            array(
                'fields'       => 'followers_count,follows_count,media_count',
                'access_token' => $user_account_token,
            ),
            'https://graph.facebook.com/v21.0/' . $user_business_page_id
        );

        $response = wp_remote_get( $graph_api_url );

        $stats = $default_stats;

        if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
            $data = json_decode( wp_remote_retrieve_body( $response ) );

            if ( isset( $data->followers_count ) ) {
                $stats['followers_count'] = intval( $data->followers_count );
            }
            if ( isset( $data->follows_count ) ) {
                $stats['follows_count'] = intval( $data->follows_count );
            }
            if ( isset( $data->media_count ) ) {
                $stats['media_count'] = intval( $data->media_count );
            }

            // Cache for 24 hours
            set_transient( $transient_key, $stats, DAY_IN_SECONDS );
        }

        return $stats;
    }

    // Add this new method to check if using Basic Display API
    public static function is_using_basic_display_api( $user_id ) {

        if ( empty ( $user_id ) ) {
            return false;
        }

        $connection_type = get_post_meta( $user_id, '_wpz-insta_connection-type', true );

        if ( empty( $connection_type ) || ( 'facebook_graph_api' !== $connection_type && 'business_instagram_login_api' !== $connection_type ) ) {
            return true;
        }

        return false;
    }

    // Add this method to show the admin notice
    public function maybe_show_api_deprecation_notice() {
        // Only show on admin pages

        if ( ! is_admin() )
            return;

        // Get all Instagram users
        $users = get_posts(array(
            'post_type' => 'wpz-insta_user',
            'posts_per_page' => -1,
        ));

        $has_basic_api_users = false;
        foreach ($users as $user) {
            if ( self::is_using_basic_display_api( $user->ID ) ) {
                $has_basic_api_users = true;
                break;
            }
        }

        // If we found any users using Basic Display API, show the notice
        if ($has_basic_api_users) {
            add_action('admin_notices', function() {
                $notice_dismissed = get_option('wpz_insta_basic_api_notice_dismissed');
                if ($notice_dismissed) return;

                ?>
                <div class="notice notice-warning is-dismissible" id="wpz-insta-api-deprecation-notice">
                    <h3 style="margin-bottom: 0;">
                        <svg style="vertical-align: middle;" width="20" height="20" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                            <path fill="#f0b849" d="M12 5.99L19.53 19H4.47L12 5.99M12 2L1 21h22L12 2zm1 14h-2v2h2v-2zm0-6h-2v4h2v-4z"/>
                        </svg>
                        <?php _e('Major Instagram API Update', 'instagram-widget-by-wpzoom'); ?>
                    </h3>

                    <p style="font-size: 14px;">
                        <?php _e("We've detected that you connected your Instagram account using a method that will soon be discontinued or that you're using a <strong>personal account</strong> to display your Instagram feed. Instagram will discontinue this method on <strong>December 4, 2024</strong>, and will no longer allow the use of personal accounts within our plugin.", 'instagram-widget-by-wpzoom'); ?>
                    </p>

                    <p style="font-size: 14px;">
                        <?php
                        printf(
                            __('To continue displaying your Instagram feed, you\'ll need to: <br>1. Convert your Personal Instagram account to a <a href="%1$s" target="_blank">Professional account</a> (Creator or Business).<br>2. Go to the <a href="%2$s">Instagram Accounts</a> page<br/>3. Click on the Instagram account you want to reconnect and reconnect using the new Facebook or Instagram methods.', 'instagram-widget-by-wpzoom'),
                            'https://help.instagram.com/502981923235522',
                            admin_url('edit.php?post_type=wpz-insta_user')
                        );
                        ?>
                    </p>

                    <p style="font-size: 14px;">
                        <a href="<?php echo admin_url('edit.php?post_type=wpz-insta_user'); ?>" class="button button-primary">
                            <?php _e('Go to Instagram Accounts', 'instagram-widget-by-wpzoom'); ?>
                        </a>

                        <a href="https://www.wpzoom.com/documentation/instagram-widget/basic-display-api-deprecation/" target="_blank" class="button button-secondary">
                            <?php _e('Learn More About This Change', 'instagram-widget-by-wpzoom'); ?>
                        </a>
                    </p>
                </div>

                <script>
                jQuery(document).ready(function($) {
                    $(document).on('click', '#wpz-insta-api-deprecation-notice .notice-dismiss', function() {
                        $.ajax({
                            url: ajaxurl,
                            data: {
                                action: 'dismiss_wpz_insta_basic_api_notice',
                                _wpnonce: '<?php echo esc_js( wp_create_nonce( 'wpz_insta_dismiss_basic_api_notice' ) ); ?>'
                            }
                        });
                    });
                });
                </script>
                <?php
            });

            // Add AJAX handler for dismissing the notice
            add_action('wp_ajax_dismiss_wpz_insta_basic_api_notice', function() {
                check_ajax_referer( 'wpz_insta_dismiss_basic_api_notice' );

                if ( ! current_user_can( 'manage_options' ) ) {
                    wp_send_json_error( 'Unauthorized', 403 );
                }

                update_option('wpz_insta_basic_api_notice_dismissed', true);
                wp_die();
            });
        }
    }

    /**
     * Get Instagram stories for a business account.
     *
     * This method fetches stories with all necessary fields including thumbnail_url
     * for video posters. Results are cached for 1 hour.
     *
     * @since 2.0.0
     *
     * @param string $user_business_page_id The Instagram business page ID.
     * @param string $user_account_token    The access token for API requests.
     * @return array Array of story objects, or empty array if none.
     */
    public function get_stories( $user_business_page_id, $user_account_token ) {
        if ( empty( $user_business_page_id ) || empty( $user_account_token ) ) {
            return array();
        }

        // Create a unique transient key for this account
        $transient_key = 'wpz-insta_stories_' . $user_business_page_id;

        // Try to get cached stories
        $cached = get_transient( $transient_key );

        // Check for valid cached data (could be empty array for "no stories")
        if ( false !== $cached ) {
            return $cached;
        }

        // Fetch from API - include thumbnail_url for video posters
        $graph_api_url = add_query_arg(
            array(
                'fields'       => 'stories{media_type,media_url,thumbnail_url,timestamp,permalink}',
                'access_token' => $user_account_token,
            ),
            'https://graph.facebook.com/v21.0/' . $user_business_page_id
        );

        $response = self::remote_get( $graph_api_url, $this->headers );

        if ( is_wp_error( $response ) ) {
            error_log( 'Instagram Widget: Stories API error - ' . $response->get_error_message() );
            return array();
        }

        $response_code = wp_remote_retrieve_response_code( $response );

        if ( 200 !== $response_code ) {
            $body = wp_remote_retrieve_body( $response );
            $error_data = json_decode( $body );
            $error_msg = isset( $error_data->error->message ) ? $error_data->error->message : 'Unknown error';
            error_log( 'Instagram Widget: Stories API returned ' . $response_code . ' - ' . $error_msg );
            return array();
        }

        $data = json_decode( wp_remote_retrieve_body( $response ) );
        $stories = isset( $data->stories ) && ! empty( $data->stories->data ) ? $data->stories->data : array();

        /**
         * Filter the stories returned from the API.
         *
         * This filter allows modifying the stories array before caching.
         * Useful for demo sites to show placeholder stories when none exist.
         *
         * @since 2.0.0
         *
         * @param array  $stories               Array of story objects from the API.
         * @param string $user_business_page_id The Instagram business page ID.
         * @param string $user_account_token    The access token used for the request.
         */
        $stories = apply_filters( 'wpz_insta_stories', $stories, $user_business_page_id, $user_account_token );

        // Cache for 1 hour (stories expire after 24h, so 1h cache is reasonable)
        // Empty array is also cached to prevent repeated API calls when no stories exist
        set_transient( $transient_key, $stories, HOUR_IN_SECONDS );

        return $stories;
    }

    /**
     * Check if an Instagram business account has active stories.
     *
     * This is a convenience method that checks if get_stories() returns any results.
     * It's more efficient than the previous implementation as it reuses the cached
     * stories data instead of making a separate API call.
     *
     * @since 2.0.0
     *
     * @param string $user_business_page_id The Instagram business page ID.
     * @param string $user_account_token    The access token for API requests.
     * @return bool True if the account has active stories, false otherwise.
     */
    public function has_stories( $user_business_page_id, $user_account_token ) {
        $stories = $this->get_stories( $user_business_page_id, $user_account_token );
        return ! empty( $stories );
    }
}

Wpzoom_Instagram_Widget_API::getInstance();
