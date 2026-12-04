'use strict';

jQuery( function( $ ) {
    var $imageMediaControlTarget = $();

    $.fn.imageMediaControl = function () {

        this.each(function () {
            var $this = $(this);

            var mediaControl = {
                // Initializes a new media manager or returns an existing frame.
                // @see wp.media.featuredImage.frame()
                frame: function () {
                    if (this._frame)
                        return this._frame;

                    this._frame = wp.media({
                        title: $this.data('title'),
                        library: {
                            type: $this.data('type')
                        },
                        button: {
                            text: $this.data('button')
                        },
                        multiple: false,
                        selection: []
                    });

                    this._frame.on('open', this.updateFrame).state('library').on('select', this.select);

                    return this._frame;
                },
                select: function () {
                    var $attachmentInput = $this.find('.attachment-input').add( $imageMediaControlTarget.find('input#wpz-insta_account-photo') );
                    var selection = this.get('selection');
                    var attachmentId = selection.pluck('id');

                    $attachmentInput.val( '' + attachmentId).trigger('change');
					
					var selectionData = selection.first().toJSON();
					var thumbnail_url = selectionData.sizes.thumbnail?.url ?? selectionData.sizes.full.url;


                    $imageMediaControlTarget.find('img.wpz-insta_profile-photo').attr( 'src', '' + thumbnail_url );
                },

                updateFrame: function () {
                },

                init: function () {

                    var $fileWrapper = $this.find('.file-wrapper');
                    var $attachmentInput = $this.find('.attachment-input, #wpz-insta_account-photo');
                    var $addButton = $this.find('.add-media, #wpz-insta_edit-account-photo');
                    var $removeButton = $this.find('.remove-avatar, #wpz-insta_reset-account-photo');

                    $addButton.on('click', function (e) {
                        e.preventDefault();
                        $imageMediaControlTarget = $(this).closest('.wpz-insta_account-photo-wrapper');
                        mediaControl.frame().open();
                    });

                    $removeButton.on('click', function (e) {
                        e.preventDefault();

                        $('#the-list input.wpz-insta_profile-photo-input').val('-1').trigger('change');
                        $('#the-list img.wpz-insta_profile-photo').attr('src', zoom_instagram_widget_admin.default_user_thumbnail);
                    });

                    $attachmentInput.on('change', function (e) {
                        e.preventDefault();

                        var attachmentId = $this.find('.attachment-input').val();
                        if (!!attachmentId) {
                            $addButton.text($this.data('button-replace-text'));
                            $removeButton.show();
                            var attachment = wp.media.attachment(attachmentId);
                            attachment.fetch().then(function (fetched) {
                                $fileWrapper.fadeOut(400, function () {
                                    var imgSrc = fetched.url;

                                    if (_.findKey(fetched, 'thumbnail')) {
                                        imgSrc = fetched.sizes.thumbnail.url;
                                    }

                                    $(this).html('<img width="150" height="150" src="' + imgSrc + '"/>').fadeIn(400);
                                });
                            });
                        } else {
                            $fileWrapper.hide();
                            $removeButton.hide();
                            $addButton.text($this.data('button-add-text'));
                        }
                    }).trigger('change');
                }
            };

            mediaControl.frame().on('open', function () {
                var $attachmentInput = $this.find('.attachment-input, #wpz-insta_account-photo');
                var frame = mediaControl.frame();
                var selection = frame.state().get('selection'),
                    attachmentId = $attachmentInput.val(),
                    attachment = wp.media.attachment(attachmentId);

                frame.reset();

                if (attachment.id) {
                    selection.add(attachment);
                }
            });
            mediaControl.init();
        });
    }

	$('.zoom-instagram-user-avatar-media-uploader, .inline-edit-wpz-insta_user .wpz-insta_quick-edit-columns .wpz-insta_two-columns').imageMediaControl();

	$('#wpzoom_instagram_clear_data').on( 'click', function( e ){
		e.preventDefault();
		var data = {
			action: 'wpzoom_instagram_clear_data',
			nonce: $(this).data( 'nonce' )
		};
		var $this = $(this);

		if ( window.confirm( "Are you sure?" ) ) {

			$this.text('Removing data...');

			$.post( zoom_instagram_widget_admin.ajax_url, data, function(response){
				if ( response.success ) {
					$this.text('Done!');
					$this.prop('disabled', true);
					$this.next().html(response.data.message);
				}
			});
		}
	});

	// Cached images → WebP/JPEG: regenerate feed sizes in batches with progress.
	$('#wpzoom_instagram_webp_regenerate').on( 'click', function( e ){
		e.preventDefault();
		var $btn = $(this), $status = $('#wpzoom_instagram_webp_regenerate_status');
		if ( $btn.prop('disabled') || $btn.hasClass('busy') ) { return; }
		if ( ! window.confirm( 'Regenerate the feed sizes of every cached Instagram image now? This can take a few minutes on large sites.' ) ) { return; }
		$btn.addClass('busy');
		var label = $btn.text();
		function step( offset ) {
			$.post( zoom_instagram_widget_admin.ajax_url, { action: 'wpzoom_instagram_webp_regenerate', nonce: $btn.data('nonce'), offset: offset } )
				.done( function( response ) {
					if ( ! response || ! response.success ) {
						$status.text( ( response && response.data && response.data.message ) || 'Regeneration failed.' );
						$btn.removeClass('busy').text( label );
						return;
					}
					var d = response.data;
					$btn.text( 'Regenerating… ' + d.next + ' / ' + d.total );
					if ( d.done ) {
						$status.text( 'Done — ' + d.total + ' images regenerated' + ( d.failed ? ' (' + d.failed + ' skipped)' : '' ) + '. Feed caches cleared.' );
						$btn.removeClass('busy').text( label );
						return;
					}
					step( d.next );
				} )
				.fail( function() {
					$status.text( 'Regeneration failed — please try again.' );
					$btn.removeClass('busy').text( label );
				} );
		}
		$status.text('');
		step( 0 );
	});

	$(window).on('beforeunload', function (e) {
		if ( ! $.isEmptyObject( formChangedValues ) && ! formSubmitted ) {
			e.preventDefault();
		}
	});

	$('#the-list').on('click', '#wpz-insta_reconnect', function (e) {
		e.preventDefault();
        if( $(this).attr('href').length > 0 ) {
            window.wpzInstaAuthenticateInstagram( $(this).attr('href') );
        }
	});

    $('.wpzoom-instagram-widget-settings-request-type-wrapper').find('input[type=radio]').on('change', function (e) {
        e.preventDefault();

        var activeClass = $(this).val();

        var allDivs = ['with-access-token', 'with-basic-access-token', 'without-access-token'];

        var inactiveDivs = allDivs.filter(function(item){
            return item !== activeClass;
        });

        var $formTable = $(this).closest('.form-table');
        $formTable.find('.wpzoom-instagram-widget-' + activeClass + '-group').show();

        inactiveDivs.forEach(function(inactive){
            $formTable.find('.wpzoom-instagram-widget-' + inactive + '-group').hide();

        });
    });

    $('.wpzoom-instagram-widget-settings-request-type-wrapper').find('input[type=radio]:checked').change();

	setTimeout(
		() => {
			if ( 'hash' in window.location && '' != ('' + window.location.hash).trim() ) {
				let $elem = $('.edit-php.post-type-wpz-insta_user #the-list').find( ('' + window.location.hash).trim() );

				if ( $elem.length > 0 ) {
					$elem.find('button.editinline').trigger('click');
				}
			}
		},
		100
	);    

	
    if ( window.opener && window.location.hash.length > 1 || isLikelyPopup( 700, 960, 750, 1200 ) && window.location.hash.length > 1 ) {
            if ( window.opener &&  typeof window.opener.wpzInstaHandleReturnedToken === 'function' ) {
                window.opener.wpzInstaHandleReturnedToken( window.location );
                window.close();
            } else {
                var getToken = getAccessTokenFromURL( window.location );
                var notice = $('#wpz-insta_modal-dialog-connection-failed');
                $('#wpz_generated_token').text( getToken );
                notice.addClass('open');
                $('#wpfooter').show();
            }
		if( window.location.hash.includes( 'access_graph_token' ) ) {
			window.opener.wpzInstaHandleReturnedGraphToken( window.location );
            window.close();
		}
	}

    function getAccessTokenFromURL() {
        // Get the full URL from window.location.href
        const url = window.location.href;
    
        // Check if the URL contains a hash and if it includes 'access_token'
        const hash = url.split('#')[1];  // Get everything after the '#'
        if (hash && hash.includes('access_token=')) {
            // Extract the query parameters in the hash
            const params = new URLSearchParams(hash);
            // Get the value of 'access_token'
            const accessToken = params.get('access_token');
            return accessToken;
        }
        return null; // Return null if no access_token is found
    }


	$( '#screen-meta #wpz-insta_account-photo-hide, #screen-meta #wpz-insta_account-bio-hide, #screen-meta #wpz-insta_account-token-hide, #screen-meta #wpz-insta_actions-hide' ).closest( 'label' ).remove();

	$('#titlediv').remove();

	if ( $('#title').length > 0 ) {
		$('#title').attr( 'size', $('#title').val().trim().length + 3 );
		$('#title').on( 'input', function(){ $(this).attr( 'size', $(this).val().trim().length + 3 ); } );
	}

	if ( $( '.wpz-insta_feed-edit-nav' ).length > 0 ) {
		if ( window.location.hash ) {
			setTab( window.location.hash );
		}
		$( '.wpz-insta_feed-edit-nav a' ).on( 'click', function() { setTab( $( this ).attr( 'href' ) ) } );
	}

	$('#wpz-insta_connect-personal, #wpz-insta_connect-business, .wpz-insta_tabs-config-connect-add').each(function() {
        // Get the current href attribute
        var currentHref = $(this).attr('href');

		// Check if the href attribute exists
        if ( currentHref ) {

			// Construct the new URL part
			var newUrlPart = btoa(encodeURIComponent( zoom_instagram_widget_admin.feeds_url ) );

			// Replace RETURN_URL in the href with the new encoded URL part
			var newHref = currentHref.replace('RETURN_URL', newUrlPart);

			// Set the new href attribute on the current element
			$(this).attr('href', newHref);
		}

    });

	$( '.wpz-insta-wrap .account-options .account-option-button' ).on( 'click', function( e ) {
		e.preventDefault();

		if ( ! $( this ).is( '.disabled' ) ) {
			if ( $( this ).is( '#wpz-insta_connect-personal' ) || $( this ).is( '#wpz-insta_connect-business' ) ) {
				window.wpzInstaAuthenticateInstagram( $( this ).attr( 'href' ) );
			} else if ( $( this ).is( '#wpz-insta_account-token-button' ) ) {
				window.wpzInstaHandleReturnedGraphToken( $( '#wpz-insta_account-token-input' ).val().trim().replace( /[^a-z0-9-_.]+/gi, '' ), true );
			} else if ( $( this ).is( '#wpz-insta-biz_account-token-button' ) ) {
				window.wpzInstaHandleReturnedToken( $( '#wpz-insta_biz_account-token-input' ).val().trim().replace( /[^a-z0-9-_.]+/gi, '' ), true );
			}
		}
	} );

	$( '#wpz-insta_account-token-input' ).on( 'input', function() {
		$( '#wpz-insta_account-token-button' ).toggleClass( 'disabled', ( $( '#wpz-insta_account-token-input' ).val().trim().length <= 0 ) );
	} );

	$( '#wpz-insta_biz_account-token-input' ).on( 'input', function() {
		$( '#wpz-insta-biz_account-token-button' ).toggleClass( 'disabled', ( $( '#wpz-insta_biz_account-token-input' ).val().trim().length <= 0 ) );
	} );

	$( '.wpz-insta_sidebar-section-layout input[name="_wpz-insta_layout"]' ).on( 'change', function() {
		const $colNumOption    = $( this ).closest( '.wpz-insta_sidebar-section-layout' ).find( 'input[name="_wpz-insta_col-num"]' ).closest( '.wpz-insta_table-row' ),
		      $perPageOption   = $( this ).closest( '.wpz-insta_sidebar-section-layout' ).find( 'input[name="_wpz-insta_perpage-num"]' ).closest( '.wpz-insta_table-row' ),
		      $featOption      = $( this ).closest( '.wpz-insta_sidebar-section-layout' ).find( '.wpz-insta_table-row-featured-layout' ),
		      $featOptionWrap  = $featOption.closest( '.wpz-insta_feed-only-pro' ),
		      $parentLeftSect  = $( this ).closest( '.wpz-insta_sidebar-left-section' ),
		      $proFieldset     = $parentLeftSect.find( '.wpz-insta_sidebar-section-feed .wpz-insta_show-on-hover fieldset.wpz-insta_feed-only-pro.wpz-insta_pro-only' ),
		      $loadMoreOptions = $parentLeftSect.find( '.wpz-insta_sidebar-section-load-more' ),
		      $toggleItems     = $colNumOption.add( $proFieldset ).add( $loadMoreOptions );

		$toggleItems.toggleClass( 'hidden', $( this ).val() == '1' || $( this ).val() == '3' );

		$( '.wpz-insta-admin .wpz-insta_widget-preview .wpz-insta_widget-preview-view' ).toggleClass( 'layout-fullwidth', $( this ).val() == '1' );

		$featOption.toggleClass( 'hidden', $( this ).val() != '0' );
		$perPageOption.toggleClass( 'hidden', $( this ).val() != '3' );
	} );

	$( '.wpz-insta_sidebar-section-layout input[name="_wpz-insta_col-num"]' ).on( 'input', function() {
		if ( $( '.wpz-insta_sidebar-section-layout input[name="_wpz-insta_layout"]:checked' ).val() == '0' ) {
			const colNum               = parseInt( $( this ).closest( '.wpz-insta_sidebar-section-layout' ).find( 'input[name="_wpz-insta_col-num"]' ).val() ),
			      $featuredLayouts     = $( this ).closest( '.wpz-insta_table' ).find( 'label.featured-layout' ),
			      $featuredLayoutsWrap = $featuredLayouts.closest( '.wpz-insta_table-row' );

			if ( colNum < 3 || colNum > 6 ) {
				$featuredLayoutsWrap.addClass( 'hidden' );
			} else {
				$featuredLayoutsWrap.removeClass( 'hidden' );
				$featuredLayouts.addClass( 'hidden' );
				$featuredLayouts.each( function() {
					if ( $( this ).is( '.featured-layout-columns_' + colNum ) ) {
						$( this ).removeClass( 'hidden' );
					}
				} );
			}
		}
	} );

	$( '.wpz-insta_sidebar-section-layout input[name="_wpz-insta_col-num_responsive-enabled"]' ).on( 'change', function() {
		$( this ).closest( '.wpz-insta_responsive-table-row' ).toggleClass( 'wpz-insta_responsive-enabled', $( this ).is( ':checked' ) );
	} );

	$( '.wpz-insta_sidebar-section-layout input[name="_wpz-insta_perpage-num_responsive-enabled"]' ).on( 'change', function() {
		$( this ).closest( '.wpz-insta_responsive-table-row' ).toggleClass( 'wpz-insta_responsive-enabled', $( this ).is( ':checked' ) );
	} );

	$( '#_wpz-insta_featured-layout-enable' ).on( 'change', function() {
		$( this ).closest( '.wpz-insta_table-row' ).find( '.wpz-insta_image-select' ).toggleClass( 'hidden', ! $( this ).is( ':checked' ) );
	} );

	$( '#wpz-insta_modal-dialog' ).find( '.wpz-insta_modal-dialog_ok-button, .wpz-insta_modal-dialog_close-button' ).on( 'click', function( e ) {
		e.preventDefault();

		let $dialog = $('#wpz-insta_modal-dialog');

		window.wpzInstaCloseConnectDoneDialog( $dialog.hasClass('success'), $dialog.hasClass('update') );
	} );

	$( '#wpz-insta_modal_graph-dialog' ).find( '.wpz-insta_modal-dialog_ok-button, .wpz-insta_modal-dialog_close-button' ).on( 'click', function( e ) {
		e.preventDefault();
		let $dialog = $('#wpz-insta_modal_graph-dialog');
		$dialog.removeClass('open');
	} );

	$( '#wpz-insta_modal-dialog-connection-failed' ).find( '.wpz-insta_modal-dialog_ok-button, .wpz-insta_modal-dialog_close-button' ).on( 'click', function( e ) {
		e.preventDefault();
		let $dialog = $('#wpz-insta_modal-dialog-connection-failed');
        window.close();
		$dialog.removeClass('open');
	} );

	$( '#wpz-insta_feed-user-select-btn' ).on( 'click', function( e ) {
		e.preventDefault();

		$( '#wpz-insta_tabs-config-cnnct' )
			.removeClass( 'active' )
			.addClass( 'active' )
			.prev( '.wpz-insta_sidebar' )
				.removeClass( 'active' );

		$( '#wpz-insta_tabs-config-cnnct' ).closest( '.wpz-insta_tabs-content' ).find( '> .wpz-insta_sidebar').addClass( 'hide' );
	} );

	$( '#wpz-insta_feed-user-remove-btn' ).on( 'click', function( e ) {
		e.preventDefault();

		let $btn    = $( '#wpz-insta_feed-user-select-btn' ),
		    $select = $btn.closest( '.wpz-insta_feed-user-select' ),
		    $info   = $select.find( '.wpz-insta_feed-user-select-info' );

		$( '#wpz-insta_user-id' ).val( '-1' ).trigger( 'change' );
		$( '#wpz-insta_user-token' ).val( '-1' ).trigger( 'change' );

		$( '#wpz-insta_user-token, #wpz-insta_check-new-posts-interval-number, #wpz-insta_enable-request-timeout' )
			.closest( '.wpz-insta_sidebar-section' )
				.removeClass( 'active' );

		$( '#wpz-insta_widget-preview-links' ).addClass( 'disabled' );
		$( '.wpz-insta_widget-preview-refresh' ).addClass( 'disabled' ).prop( 'disabled', true );

		$select.removeClass( 'is-set' );
		$info.find( '.wpz-insta_feed-user-select-info-name' ).html( 'None' );
		$info.find( '.wpz-insta_feed-user-select-info-type' ).html( 'None' );
		$select.closest( '.wrap' ).find( '.wpz-insta_settings-header .wpz-insta_feed-edit-nav li:not(:first-child)' ).addClass( 'disable' );
	} );

	$( '#wpz-insta_tabs-config-cnnct .wpz-insta_tabs-config-connect-accounts li' ).on( 'click', function( e ) {
		e.preventDefault();

		let $btn    = $( '#wpz-insta_feed-user-select-btn' ),
		    $select = $btn.closest( '.wpz-insta_feed-user-select' ),
		    $info   = $select.find( '.wpz-insta_feed-user-select-info' );

		$( '#wpz-insta_user-id' ).val( $( this ).data( 'user-id' ) ).trigger( 'change' );
		$( '#wpz-insta_user-token' ).val( $( this ).data( 'user-token' ) ).trigger( 'change' );
		
		$( '#wpz-insta_user-token, #wpz-insta_check-new-posts-interval-number, #wpz-insta_enable-request-timeout' )
			.closest( '.wpz-insta_sidebar-section' )
				.addClass( 'active' );

		$select.addClass( 'is-set' );
		$info.find( '.wpz-insta_feed-user-select-info-name' ).html( $( this ).data( 'user-name' ) );
		$info.find( '.wpz-insta_feed-user-select-info-type' ).html( $( this ).data( 'user-type' ) );
		$select.closest( '.wrap' ).find( '.wpz-insta_settings-header .wpz-insta_feed-edit-nav li' ).removeClass( 'disable' );
		$select.find( '.wpz-insta_feed-user-select-edit-link' ).attr( 'href', zoom_instagram_widget_admin.edit_user_url + $( this ).data( 'user-id' ) );
		
		$( '#wpz-insta_widget-preview-links' ).removeClass( 'disabled' );
		$( '.wpz-insta_widget-preview-refresh' ).removeClass( 'disabled' ).prop( 'disabled', false );

		// Toggle Stories checkbox based on whether the account has a Facebook Page connection
		let hasPageId = $( this ).data( 'has-page-id' ) === 1 || $( this ).data( 'has-page-id' ) === '1';
		let $storiesRow = $( 'input[name="_wpz-insta_show-stories"]' ).not( '[type="hidden"]' ).closest( '.wpz-insta_table-row' );
		let $storiesCheckbox = $storiesRow.find( 'input[type="checkbox"]' );

		if ( hasPageId ) {
			$storiesRow.removeClass( 'wpz-insta_disabled' );
			$storiesCheckbox.prop( 'disabled', false );
		} else {
			$storiesRow.addClass( 'wpz-insta_disabled' );
			$storiesCheckbox.prop( 'disabled', true ).prop( 'checked', false );
		}
		$( document ).trigger( 'wpz-insta:feed-settings-sync' );

		$( '#wpz-insta_tabs-config-cnnct' )
			.removeClass( 'active' )
			.prev( '.wpz-insta_sidebar' )
				.addClass( 'active' );

		$( '#wpz-insta_tabs-config-cnnct' ).closest( '.wpz-insta_tabs-content' ).find( '> .wpz-insta_sidebar').removeClass( 'hide' );
	} );

	let formFields = {};
	let formInitialValues = {};
	let formChangedValues = {};

	// Lets extensions that keep their own pending changes take part in the "unsaved changes" state.
	window.wpzInstaFeedEditor = {
		markChanged: function( key, changed ) {
			if ( changed ) {
				formChangedValues[ key ] = true;
			} else {
				delete formChangedValues[ key ];
			}

			$( 'input#publish' ).toggleClass( 'disabled', $.isEmptyObject( formChangedValues ) );
		}
	};
	let formSubmitted = false;

	// Helper function to get current checkbox array values
	function getCheckboxArrayValue( name ) {
		const checkedValues = [];
		$( 'input[name="' + name + '"]' ).each( function() {
			if ( $(this).is(':checked') ) {
				checkedValues.push( $(this).val() );
			}
		} );
		return checkedValues.sort().join(','); // Sort for consistent comparison
	}

	// Include all named fields (including .preview-exclude) so Save button enables on change; preview-exclude only affects iframe URL
	$( 'form#post .wpz-insta_tabs-content > .wpz-insta_sidebar > .wpz-insta_sidebar-left' ).find( 'input, textarea, select' ).add( 'form#post #title' ).filter( "[name][name!='']" ).each( function( index ) {
		const fieldName = $.trim( $(this).attr('name') );
		
		if ( $(this).is(':radio') ) {
			if ( $(this).is(':checked') ) {
				formFields[ fieldName ] = $(this);
			}
		} else if ( fieldName.endsWith('[]') ) {
			// Handle checkbox arrays - store all checkboxes with this name
			const baseName = fieldName.replace('[]', '');
			if ( ! formFields[ baseName ] ) {
				formFields[ baseName ] = [];
			}
			formFields[ baseName ].push( $(this) );
		} else {
			formFields[ fieldName ] = $(this);
		}
	} );

	$.each( formFields, function( i, val ) {
		if ( Array.isArray( val ) ) {
			// Handle checkbox arrays - get comma-separated list of checked values
			formInitialValues[i] = getCheckboxArrayValue( i + '[]' );
		} else {
			formInitialValues[i] = val.is(':checkbox') ? ( val.is(':checked') ? '1' : '0' ) : $.trim( '' + val.val() );
		}
	} );

	$( 'form#post' ).on( 'submit', () => formSubmitted = true );

	$( 'form#post #title, form#post .wpz-insta_tabs-content > .wpz-insta_sidebar > .wpz-insta_sidebar-left' ).on(
		'input change',
		debounce(
			( e ) => {
				const $target = $( e.target );
				const key = $target.attr('name');

				// Skip elements without a name attribute
				if ( ! key ) {
					return;
				}

				let trackingKey = key;
				let currentValue;

				if ( key.endsWith('[]') ) {
					// Handle checkbox arrays
					trackingKey = key.replace('[]', '');
					currentValue = getCheckboxArrayValue( key );
				} else {
					// Handle regular fields
					currentValue = $target.is(':checkbox') ? ( $target.is(':checked') ? '1' : '0' ) : $.trim( '' + $target.val() );
				}

				if ( trackingKey in formInitialValues && currentValue != formInitialValues[trackingKey] ) {
					if ( ! ( trackingKey in formChangedValues ) ) {
						formChangedValues[trackingKey] = true;
					}
				} else {
					if ( trackingKey in formChangedValues ) {
						delete formChangedValues[trackingKey];
					}
				}

				$( 'input#publish' ).toggleClass( 'disabled', $.isEmptyObject( formChangedValues ) );

				// Update preview: postMessage for design settings (no reload), reload only for server-dependent fields
				if ( key === 'post_title' || $target.is( '.preview-exclude' ) ) return;
				var needsReload = wpzInstaPreviewReloadKeys.indexOf( key ) !== -1 || ( key && key.indexOf( '_wpz-insta_allowed-post-types' ) === 0 );
				if ( needsReload ) {
					window.wpzInstaReloadPreview();
				} else {
					wpzInstaSendPreviewUpdate();
				}
			},
			300
		)
	);

	$( function() {
		// Only set iframe src from JS if PHP did not already set it (initial load uses PHP-built URL).
		var $previewIframe = $( '#wpz-insta_widget-preview-view iframe' );
		if ( ! $previewIframe.attr( 'src' ) || $previewIframe.attr( 'src' ) === '' ) {
			window.wpzInstaReloadPreview();
		}
	} );

	$( '#wpz-insta_widget-preview-links .wpz-insta_widget-preview-header-link' ).on( 'click', function () {
		if ( ! $( this ).hasClass( 'active' ) ) {
			$( this ).addClass( 'active' ).siblings( '.wpz-insta_widget-preview-header-link' ).removeClass( 'active' );

			$( this ).closest( '.wpz-insta_widget-preview' ).find( '.wpz-insta_widget-preview-view' )
				.removeClass( 'wpz-insta_widget-preview-size-desktop wpz-insta_widget-preview-size-tablet wpz-insta_widget-preview-size-mobile' )
				.addClass(
					$( this ).hasClass( 'wpz-insta_widget-preview-header-links-tablet' )
						? 'wpz-insta_widget-preview-size-tablet'
						: ( $( this ).hasClass( 'wpz-insta_widget-preview-header-links-mobile' )
							? 'wpz-insta_widget-preview-size-mobile'
							: 'wpz-insta_widget-preview-size-desktop' )
				);
		}
	} );

	$( '#wpz-insta_widget-preview-view' ).on( 'transitionend', function () {
		let $iframe = $(this).find('iframe');
		$iframe.height( parseInt( $iframe.contents().find('body').prop('scrollHeight') ) + 20 );
	} );

	$( '#wpz-insta_widget-preview-view iframe' ).on( 'load', function() {
		$(this).removeClass( 'wpz-insta_preview-hidden' );
		$(this).closest( '.wpz-insta_sidebar-right' ).addClass( 'hide-loading' );
		// Sync current form state to preview via postMessage (so unsaved design changes apply without another reload)
		wpzInstaSendPreviewUpdate();
		// Re-send the current tab, in case it was clicked before the iframe loaded
		const iframe = this;
		if ( iframe.contentWindow ) {
			const activeTab = $( '.wpz-insta_feed-edit-nav li.active a' ).attr( 'href' );
			if ( activeTab ) {
				const tabId = ( activeTab + '' ).replace( /^#/, '' );
				iframe.contentWindow.postMessage( { action: 'wpz-insta-tab-change', tab: tabId }, '*' );
			}
		}
	} );

	$( '.wpz-insta_color-picker' ).wpColorPicker( {
		change: function ( event, ui ) {
			let changeEvent = $.Event( 'change' );
			changeEvent.target = event.target;

			$( event.target ).closest( 'form#post' ).find( '.wpz-insta_tabs-content > .wpz-insta_sidebar > .wpz-insta_sidebar-left' ).triggerHandler( changeEvent );
		}
	} );

	$( '.wpzinsta-pointer' ).each( function () {
		$(this).parent().addBack().one( 'click', function ( e ) {
			e.stopPropagation();

			let $target = $(this);

			if ( $(this).is( 'li' ) ) {
				$target = $(this).find( '.wpzinsta-pointer' );
			}

			$target.remove();
		} );
	} );

	$( '#post-body-content .wpz-insta_sidebar .wpz-insta_sidebar-left .wpz-insta_sidebar-left-section' ).on( 'scroll', function () {
		$(this).find( '.wp-picker-holder' ).each( function () {
			let $parent = $(this).closest('.wp-picker-container');
			let parentOffset = $parent.offset();
			$(this).offset( { top: ( parentOffset.top + $parent.outerHeight() ), left: parentOffset.left } );
		} );
	} ).triggerHandler( 'scroll' );

	$(window).on( 'scroll', function () {
		$( '#post-body-content .wpz-insta_sidebar .wpz-insta_sidebar-left .wpz-insta_sidebar-left-section' ).each( function () {
			$(this).triggerHandler( 'scroll' );
		} );
	} );

	if ( $( '#post-body-content .wpz-insta_sidebar .wpz-insta_sidebar-left .wpz-insta_sidebar-left-section .wpz-insta_color-picker' ).length > 0 ) {
		let observer = new IntersectionObserver( ( es, os ) => es.forEach( en => en.target.blur() ), { root: null, threshold: .1 } );
		observer.observe( $( '#post-body-content .wpz-insta_sidebar .wpz-insta_sidebar-left .wpz-insta_sidebar-left-section .wpz-insta_color-picker' )[0] );
	}

	$( '#wpz-insta_shortcode' ).on( 'focus', function ( e ) {
		e.preventDefault();
		$( this ).select();
	} );

	var wpzInstaShortcodeCopyTimer;

	$( '#wpz-insta_shortcode-copy-btn' ).on(
		'click',
		debounce(
			() => {
				window.wpzInstaCopyToClipboard( $( '#wpz-insta_shortcode' ).val() )
					.then( function() {
						$( '#wpz-insta_shortcode-copy-btn' ).addClass( 'success' );

						clearTimeout( wpzInstaShortcodeCopyTimer );
						setTimeout(
							() => {
								$( '#wpz-insta_shortcode-copy-btn' ).removeClass( 'success' );
							},
							3000
						);
					} );
			},
			300
		)
	);

	$('.wpz-insta_actions-menu_copy-shortcode').on(
		'click',
		function ( e ) {
			e.preventDefault();

			let id = $(this).closest( 'tr' ).attr( 'id' ).replace( 'post-', '' );

			window.wpzInstaCopyToClipboard( '[instagram feed="' + id + '"]' )
				.then( () => {
					window.wpzInstaShowDialog(
						zoom_instagram_widget_admin.i18n_shortcode_success_title,
						zoom_instagram_widget_admin.i18n_shortcode_success_content,
						'success update'
					);
				} );
		}
	);

	$('.wpz-insta_actions-menu_delete').on(
		'click',
		function ( e ) {
			e.preventDefault();

			let isFeed = $(this).hasClass('wpz-insta_actions-menu_delete-feed'),
			    href = $(this).find('a').attr('href');

			window.wpzInstaShowConfirmDialog(
				zoom_instagram_widget_admin[ 'i18n_delete_' + ( isFeed ? 'feed' : 'user' ) + '_confirm_title' ],
				zoom_instagram_widget_admin[ 'i18n_delete_' + ( isFeed ? 'feed' : 'user' ) + '_confirm_content' ],
				zoom_instagram_widget_admin[ 'i18n_delete_confirm_button_ok' ],
				zoom_instagram_widget_admin[ 'i18n_delete_confirm_button_cancel' ]
			).then( ( result ) => {
				if ( result === true ) {
					window.location = href;
				}

				window.wpzInstaCloseDialog();
			} );
		}
	)

	function setTab( id ) {
		if ( id ) {
			const $target = $( '.wpz-insta_feed-edit-nav a[href="' + id + '"]' ),
			      $tabs   = $target.closest( 'form' ).find( '.wpz-insta_tabs-content .wpz-insta_sidebar-left-section' );

			$target.closest( '.wpz-insta_feed-edit-nav' ).find( 'li' ).removeClass( 'active' );
			$target.closest( 'li' ).addClass( 'active' );

			$tabs.removeClass( 'active' );
			$tabs.filter( '[data-id="' + id + '"]' ).addClass( 'active' );

			// Notify the iframe of the tab change so it can adapt without a reload
			const iframe = document.querySelector( '#wpz-insta_widget-preview-view iframe' );
			if ( iframe && iframe.contentWindow ) {
				const tabId = ( id + '' ).replace( /^#/, '' );
				iframe.contentWindow.postMessage( { action: 'wpz-insta-tab-change', tab: tabId }, '*' );
			}
		}
	}

	window.wpzInstaAuthenticateInstagram = function ( url, callback ) {
		let popupWidth = 700,
		    popupHeight = 750,
		    popupTop = ( window.screen.height - popupHeight ) / 2,
		    popupLeft = ( window.screen.width - popupWidth ) / 2;

		window.open( url, '', 'width=' + popupWidth + ',height=' + popupHeight + ',left=' + popupLeft + ',top=' + popupTop );
	};
    
    // Helper function to check if the current window is a popup
    function isLikelyPopup(minWidth, maxWidth, minHeight, maxHeight) {
        const windowWidth = window.outerWidth;
        const windowHeight = window.outerHeight;
    
        // Check if the window is smaller than the full screen
        const isSmallerThanScreen = windowWidth < window.screen.width && windowHeight < window.screen.height;
    
        // Check if the window size falls within the expected range
        const withinWidthRange = windowWidth >= minWidth && windowWidth <= maxWidth;
        const withinHeightRange = windowHeight >= minHeight && windowHeight <= maxHeight;
    
        return isSmallerThanScreen && withinWidthRange && withinHeightRange;
    }

	window.wpzInstaParseQuery = function ( queryString ) {
		var query = {};
		var pairs = ( queryString[0] === '?' || queryString[0] === '#' ? queryString.substr(1) : queryString ).split( '&' );

		for ( var i = 0; i < pairs.length; i++ ) {
			var pair = pairs[i].split( '=' );
			query[ decodeURIComponent( pair[0] ) ] = decodeURIComponent( pair[1] || '' );
		}

		return query;
	};

	// Function to handle the returned token from graph API
	window.wpzInstaHandleReturnedGraphToken = function ( url, rawToken = false ) {
		if ( url ) {
			const parsedHash = ! rawToken && 'hash' in url && '' != ('' + url.hash).trim() ? window.wpzInstaParseQuery( '' + url.hash ) : {};
		
			if ( ( ! rawToken && ! $.isEmptyObject( parsedHash ) ) || ( rawToken && '' != ('' + url).trim() ) ) {
				const token = rawToken ? ('' + url).trim() : ( 'access_graph_token' in parsedHash ? ('' + parsedHash.access_graph_token).trim() : '-1' );
		
				if ( '' != token && '-1' != token ) {
					const args = {
						action: 'wpz-insta_connect_business-user',
						nonce: zoom_instagram_widget_admin.nonce,
						token: token,
					};
		
					if ( ! rawToken ) {
						const parsedQuery = 'search' in url && '' != ('' + url.search).trim() ? window.wpzInstaParseQuery( '' + url.search ) : {};
						args.post_id = ! $.isEmptyObject( parsedQuery ) && 'post' in parsedQuery ? parseInt( parsedQuery.post ) : 0;
					}
		
					// The list of accounts takes a few seconds to arrive: say so until it does.
					window.wpzInstaShowLoadingDialog( zoom_instagram_widget_admin.i18n_accounts_loading_title );

					$.ajax( { url: ajaxurl, method: 'POST', data: args, timeout: 60000 } )
						.done( function ( data, status, code ) {
							var getBusinessUsers = $( $.parseHTML( ( '' + data ).trim() ) ),
							    $accounts = getBusinessUsers.filter( '.wpz-insta_connect-business-accounts' );

							if ( $accounts.find( '.wpz-insta_business-accounts-link' ).length > 0 ) {
								window.wpzInstaCloseDialog();

								$( '#wpz-insta_modal_graph-dialog' ).find( '.wpz-insta_modal-dialog_content' ).html( getBusinessUsers );
								$( '#wpz-insta_modal_graph-dialog' ).removeClass().addClass( 'open success' );
								$( '.wpz-insta_business-accounts-link').on('click', function (e) {
									e.preventDefault();
									$(this).toggleClass('selected');
									$( '#wpz-insta-graph-connect-account').removeClass('disabled');
								} );
							} else if ( $accounts.length > 0 ) {
								// The request worked, but this login has no Instagram account behind a Facebook Page.
								window.wpzInstaShowDialog(
									zoom_instagram_widget_admin.i18n_accounts_empty_title,
									zoom_instagram_widget_admin.i18n_accounts_empty_content,
									'fail'
								);
							} else {
								// The reason the API gave, if any (plain text), else a generic message.
								var reason = getBusinessUsers.filter( '.wpz-insta_connect-business-error' ).text().trim();

								window.wpzInstaShowDialog(
									zoom_instagram_widget_admin.i18n_accounts_fail_title,
									'' != reason ? $( '<div>' ).text( reason ).html() : zoom_instagram_widget_admin.i18n_accounts_fail_content,
									'fail'
								);
							}
						} )
						.fail( function () {
							window.wpzInstaShowDialog(
								zoom_instagram_widget_admin.i18n_accounts_fail_title,
								zoom_instagram_widget_admin.i18n_accounts_fail_content,
								'fail'
							);
						}
					);
				}
			}
		}
	}

	// Set the selected API
	$('#wpz-insta-select-api').on('change', function (e) {
		var selected = $(this).val();
        $(this).parent().find( '#wpz-insta_reconnect' ).attr('href', selected );
	} );

    $('#wpz-add_manual_token').on( 'click', function (e) { 
        e.preventDefault();
        $('#wpz-insta-token_label').toggle();
    } );

	// Function to connect the selected business account
	$('#wpz-insta-graph-connect-account').on('click', function (e) {
		e.preventDefault();

        let selected_accounts = [],
		    post_id = $('.wpz-insta_business-accounts-link').parent().data('post-id');

        $('.wpz-insta_business-accounts-link').each(function() {
            if( $(this).hasClass('selected') ) {
                selected_accounts.push( $(this).data('account-info') );
            }
        });

        if( selected_accounts.length > 0 ) {
			const args = {	
				action: 'wpz-insta_connect_business-account',
				nonce: zoom_instagram_widget_admin.nonce,
				account_info: JSON.stringify( selected_accounts ),
				post_id: post_id,
			};

			$.post( ajaxurl, args )
			.done( function ( data, status, code ) {				
				if ( 'success' == status ) {
					$( '#wpz-insta_modal_graph-dialog' ).removeClass('open');
				}
				window.location.replace( zoom_instagram_widget_admin.feeds_url );
			} )
			.fail( function ( data, status, code ) {
				console.log( data );
			} );
		}
	} );

	window.wpzInstaShowConnectDoneDialog = function ( success, update = false ) {
		window.wpzInstaShowDialog(
			( success
				? ( update
					? zoom_instagram_widget_admin.i18n_reconnect_success_title
					: zoom_instagram_widget_admin.i18n_connect_success_title )
				: zoom_instagram_widget_admin.i18n_connect_fail_title
			),
			( success
				? ( update
					? zoom_instagram_widget_admin.i18n_reconnect_success_content
					: zoom_instagram_widget_admin.i18n_connect_success_content )
				: zoom_instagram_widget_admin.i18n_connect_fail_content ),
			( ( success ? 'success' : 'fail' ) + ( update ? ' update' : '' ) )
		);
	};

	window.wpzInstaShowDialog = function ( title = '[DIALOG TITLE]', content = '[DIALOG CONTENT]', wrapperClass = 'success' ) {
		let $dialog = $( '#wpz-insta_modal-dialog' ),
		    $title = $dialog.find( '.wpz-insta_modal-dialog_header-title' ),
		    $content = $dialog.find( '.wpz-insta_modal-dialog_content' ),
		    $buttonOk = $dialog.find( '.wpz-insta_modal-dialog_footer .wpz-insta_modal-dialog_ok-button' ),
		    $buttonCancel = $dialog.find( '.wpz-insta_modal-dialog_footer .wpz-insta_modal-dialog_cancel-button' );

		$title.html( '' + title );
		$content.html( '' + content );
		$buttonCancel.addClass( 'hidden' );
		$dialog.removeClass().addClass( 'open ' + wrapperClass );
	};

	// A dialog with nothing but a spinner and a line of text, for the wait on a request.
	// Whatever dialog is shown next (wpzInstaShowDialog and friends) replaces it.
	window.wpzInstaShowLoadingDialog = function ( title = '' ) {
		window.wpzInstaShowDialog( title, '', 'loading' );
	};

	window.wpzInstaShowConfirmDialog = function ( title = '[DIALOG TITLE]', content = '[DIALOG CONTENT]', okButtonLabel = '[OK]', cancelButtonLabel = '[CANCEL]' ) {
		return new Promise( function ( resolve, reject ) {
			let $dialog = $( '#wpz-insta_modal-dialog' ),
			    $title = $dialog.find( '.wpz-insta_modal-dialog_header-title' ),
			    $content = $dialog.find( '.wpz-insta_modal-dialog_content' ),
			    $buttonOk = $dialog.find( '.wpz-insta_modal-dialog_footer .wpz-insta_modal-dialog_ok-button' ),
			    $buttonCancel = $dialog.find( '.wpz-insta_modal-dialog_footer .wpz-insta_modal-dialog_cancel-button' );

			$title.html( '' + title );
			$content.html( '' + content );
			$buttonOk.removeClass( 'hidden' ).html( '' + okButtonLabel );
			$buttonOk.on( 'click', () => resolve( true ) );
			$buttonCancel.removeClass( 'hidden' ).html( '' + cancelButtonLabel );
			$buttonCancel.on( 'click', () => resolve( false ) );
			$dialog.removeClass().addClass( 'open confirm' );
		} );
	};

	window.wpzInstaCloseConnectDoneDialog = function ( success, update = false ) {
		window.wpzInstaCloseDialog();

		if ( success && ! update ) {
			window.location.replace( zoom_instagram_widget_admin.feeds_url );
		}
	};

	window.wpzInstaCloseDialog = function () {
		$( '#wpz-insta_modal-dialog' ).removeClass( 'open' );
	};

	function debounce( func, timeout = 300 ) {
		let timer;

		return ( ...args ) => {
		  clearTimeout( timer );
		  timer = setTimeout( () => { func.apply( this, args ); }, timeout );
		};
	}

	window.wpzInstaCopyToClipboard = function ( textToCopy ) {
		if ( navigator.clipboard && window.isSecureContext ) {
			return navigator.clipboard.writeText( textToCopy );
		} else {
			let textArea = document.createElement( 'textarea' );
			textArea.value = textToCopy;
			textArea.style.position = 'fixed';
			textArea.style.left = '-999999px';
			textArea.style.top = '-999999px';
			document.body.appendChild( textArea );
			textArea.focus();
			textArea.select();
			return new Promise( ( res, rej ) => {
				document.execCommand( 'copy' ) ? res() : rej();
				textArea.remove();
			} );
		}
	};

	if ( 'inlineEditPost' in window ) {
		$( '.inline-edit-save' ).find( '.button-primary' ).addClass( 'disabled' );

		let origInlineEditPost = window.inlineEditPost.edit;

		window.inlineEditPost.edit = function ( id ) {
			origInlineEditPost.apply( this, arguments );

			if ( typeof( id ) === 'object' ) {
				id = window.inlineEditPost.getId( id );
			}

			let fields = [ '_wpz-insta_account-type', '_wpz-insta_token', '_wpz-insta_token_expire', '_thumbnail_id', 'wpz-insta_profile-photo', '_wpz-insta_user_name', '_wpz-insta_user-bio', '_wpz-insta_api-url' ],
			    rowData = $( '#inline_' + id ),
			    editRow = $( '#edit-' + id ),
			    reconnectBtn = $( '#wpz-insta_reconnect', editRow ),
			    val, field;

			for ( let i = 0; i < fields.length; i++ ) {
				field = fields[ i ];
				val = $( '.' + field, rowData );
				val = val.text();

				if ( 'wpz-insta_profile-photo' == field ) {
					$( 'img.' + field ).attr( 'src', val );
				} else if ( '_wpz-insta_token' == field ) {
					$( '#wpz-insta_token', editRow ).val( val );
				} else if( '_wpz-insta_token_expire' == field ) {
					$( '#wpz-insta_token-expire-time', editRow ).html( val );
				} else if( '_wpz-insta_api-url' == field ) {
					$( '#wpz-insta_reconnect', editRow ).attr( 'href', val );
				} else {
					$( ':input[name="' + field + '"]', editRow ).val( val );
				}

				$( ':input[name="' + field + '"]', editRow ).on( 'change paste keyup', function() {
					$( '.inline-edit-save', editRow ).find( '.button-primary' ).removeClass( 'disabled' );
				});
			}

			// Update the RETURN_URL in the values of the options
			$('#wpz-insta-select-api option', editRow ).each(function() {
				var newUrlPart = btoa(encodeURIComponent( zoom_instagram_widget_admin.post_edit_url + id ) );
				let currentValue = $(this).val();
				if (currentValue.includes('RETURN_URL')) {
					// Replace 'RETURN_URL' with the new return URL
					let updatedValue = currentValue.replace('RETURN_URL', encodeURIComponent(newUrlPart));
					$(this).val(updatedValue);
				}
			});

			reconnectBtn.attr( {
				'href': reconnectBtn.attr( 'href' ).replace( 'RETURN_URL', btoa( encodeURIComponent( zoom_instagram_widget_admin.post_edit_url + id ) ) ),
				'data-user-id': id
			} );

		};
	}

	window.wpzInstaHandleReturnedToken = function ( url, rawToken = false ) {

		if ( url ) {
			const parsedHash = ! rawToken && 'hash' in url && '' != ('' + url.hash).trim() ? window.wpzInstaParseQuery( '' + url.hash ) : {};

			if ( ( ! rawToken && ! $.isEmptyObject( parsedHash ) ) || ( rawToken && '' != ('' + url).trim() ) ) {
				const token = rawToken ? ('' + url).trim() : ( 'access_token' in parsedHash ? ('' + parsedHash.access_token).trim() : '-1' );

				if ( '' != token && '-1' != token ) {
					const args = {
						action: 'wpz-insta_connect-user',
						nonce: zoom_instagram_widget_admin.nonce,
						token: token,
					};

					if ( ! rawToken ) {
						const parsedQuery = 'search' in url && '' != ('' + url.search).trim() ? window.wpzInstaParseQuery( '' + url.search ) : {};
						args.post_id = ! $.isEmptyObject( parsedQuery ) && 'post' in parsedQuery ? parseInt( parsedQuery.post ) : 0;
					}

					// Connecting takes a few seconds: say so until the result dialog replaces this one.
					window.wpzInstaShowLoadingDialog( zoom_instagram_widget_admin.i18n_connect_loading_title );

					$.post( ajaxurl, args )
						.done( function ( response ) {
							$( '.inline-edit-wpz-insta_user #wpz-insta_token' ).val(token);

							let date = new Date();
							date.setDate( date.getDate() + 60 );
							$('#the-list #wpz-insta_token-expire-time').html(
								date.toLocaleDateString(
									'en-US',
									{
										weekday: 'long',
										day:     'numeric',
										month:   'long',
										year:    'numeric',
									}
								)
							);

							window.wpzInstaShowConnectDoneDialog(
								response.success,
								( 'data' in response && 'update' in response.data && response.data.update )
							);
						} )
						.fail( function () {
							window.wpzInstaShowConnectDoneDialog( false );
						} 
					);
				}
			}
		}
	};

	// Fields that require a full iframe reload (server-side: different data). All others are applied via postMessage.
	var wpzInstaPreviewReloadKeys = [
		'_wpz-insta_user-id', '_wpz-insta_user-ids', '_wpz-insta_item-num', '_wpz-insta_allowed-post-types-submitted',
		'_wpz-insta_layout', '_wpz-insta_image-size',
		// These change the HTML structure (PHP conditionally renders elements), so a full reload is needed
		'_wpz-insta_show-overlay', '_wpz-insta_hover-link', '_wpz-insta_show-likes', '_wpz-insta_show-comments',
		'_wpz-insta_show-media-type-icons', '_wpz-insta_hover-media-type-icons', '_wpz-insta_hover-date',
		'_wpz-insta_show-view-button', '_wpz-insta_show-load-more', '_wpz-insta_show-stories'
	// Extensions can list further settings whose change needs a reload.
	].concat( Array.isArray( window.wpzInstaExtraPreviewReloadKeys ) ? window.wpzInstaExtraPreviewReloadKeys : [] );

	function wpzInstaCollectPreviewState() {
		var $form = $( 'form#post .wpz-insta_tabs-content > .wpz-insta_sidebar > .wpz-insta_sidebar-left' );
		var state = {};
		$( 'form#post #title' ).add( $form.find( 'input, textarea, select' ).not( '.preview-exclude' ) ).each( function() {
			var $el = $( this );
			var name = $el.attr( 'name' );
			if ( ! name || name === 'post_ID' ) return;
			var key = name.replace( /^_wpz-insta_/, '' ).replace( /\[\]$/, '' );
			var val;
			if ( $el.is( ':radio, :checkbox' ) ) {
				if ( name.indexOf( '[]' ) !== -1 ) {
					val = $( 'form#post' ).find( 'input[name="' + name + '"]:checked' ).map( function() { return $( this ).val(); } ).get().join( ',' );
				} else if ( $el.is( ':radio' ) ) {
					// Radio group: use the checked value so layout/featured-layout etc. are correct
					var $checked = $( 'form#post' ).find( 'input[name="' + name + '"]:checked' );
					val = $checked.length ? ( $checked.val() || '0' ) : '0';
				} else {
					val = $el.is( ':checked' ) ? ( $el.val() || '1' ) : '0';
				}
			} else {
				val = $el.val();
			}
			state[ key ] = val;
		} );
		return state;
	}

	function wpzInstaSendPreviewUpdate() {
		var iframe = document.querySelector( '#wpz-insta_widget-preview-view iframe' );
		if ( ! iframe || ! iframe.contentWindow ) return;
		var state = wpzInstaCollectPreviewState();
		iframe.contentWindow.postMessage( { action: 'wpz-insta-preview-update', data: state }, '*' );
	}

	/**
	 * Build the preview iframe URL (optionally with refresh param to bypass cache).
	 *
	 * @param {boolean} [withRefresh=false] If true, add wpz-insta-preview-refresh=1 to fetch fresh data from Instagram.
	 * @returns {string} Preview URL.
	 */
	function wpzInstaBuildPreviewUrl( withRefresh ) {
		var url = zoom_instagram_widget_admin.preview_url;
		var postId = $( 'form#post input[name="post_ID"]' ).val();
		if ( postId ) {
			url += '&wpz-insta-feed-id=' + encodeURIComponent( postId );
		}
		var activeTab = $( '.wpz-insta_feed-edit-nav li.active a' ).attr( 'href' );
		if ( activeTab ) {
			url += '&wpz-insta-tab=' + encodeURIComponent( ( activeTab + '' ).replace( /^#/, '' ) );
		}
		// Pass all reload-key values as URL params so PHP preview_frame() can overlay them on saved settings.
		wpzInstaPreviewReloadKeys.forEach( function( key ) {
			var $el = $( 'form#post [name="' + key + '"]' );
			if ( ! $el.length ) return;
			// When a hidden+checkbox pair shares the same name, prefer the checkbox element
			var $cb = $el.filter( ':checkbox' );
			if ( $cb.length ) $el = $cb;
			var val;
			if ( $el.is( ':checkbox' ) ) {
				val = $el.is( ':checked' ) ? '1' : '0';
			} else {
				val = $.trim( '' + $el.val() );
			}
			if ( val != null && val !== '' ) {
				url += '&' + encodeURIComponent( key ) + '=' + encodeURIComponent( val );
			}
		} );
		// Also pass allowed post types (checkbox array, not in reload keys)
		var allowedTypes = $( 'form#post input[name="_wpz-insta_allowed-post-types[]"]:checked' ).map( function() { return $( this ).val(); } ).get().join( ',' );
		if ( allowedTypes ) {
			url += '&_wpz-insta_allowed-post-types=' + encodeURIComponent( allowedTypes );
		}
		if ( withRefresh ) {
			url += '&wpz-insta-preview-refresh=1';
		}
		return url;
	}

	window.wpzInstaReloadPreview = function ( withRefresh ) {
		var url = wpzInstaBuildPreviewUrl( !! withRefresh );
		$( '#wpz-insta_widget-preview-view' ).closest( '.wpz-insta_sidebar-right' ).removeClass( 'hide-loading' );
		$( '#wpz-insta_widget-preview-view iframe' ).addClass( 'wpz-insta_preview-hidden' ).attr( 'src', url );
	};

	$( '.wpz-insta_widget-preview-refresh' ).on( 'click', function () {
		window.wpzInstaReloadPreview( true );
	} );

	window.wpzInstaUpdatePreviewHeight = function () {
		const $frame = $( '#wpz-insta_widget-preview-view iframe' );

		$frame.height( parseInt( $frame.contents().find( 'body' ).prop( 'scrollHeight' ) ) );
	};
} );
