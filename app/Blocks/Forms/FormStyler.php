<?php

namespace FlexifyBlocks\Blocks\Forms;

use FluentForm\App\Helpers\Helper;
use FluentForm\App\Modules\Acl\Acl;
use FluentForm\App\Modules\Form\FormFieldsParser;

defined( 'ABSPATH' ) || exit;

final class FormStyler {
	/** Attach only the enabled block's picker data. Form HTML is requested on selection. */
	public static function register_editor( string $slug, string $handle ): void {
		$contact = 'contact-form-7' === $slug;
		// Add preview text to the existing authenticated block renderer response only.
		add_filter( 'rest_request_after_callbacks', static function ( $response, $handler, $request ) use ( $slug, $contact ) {
			if ( '/wp/v2/block-renderer/flexify-blocks/' . $slug !== $request->get_route()
				|| 'edit' !== $request['context'] || ! ( $response instanceof \WP_REST_Response )
				|| empty( $response->data['rendered'] ) ) {
				return $response;
			}
			$id = $request['attributes']['formId'] ?? 0;
			if ( is_int( $id ) && $id > 0 ) {
				$response->data['flblMessages'] = self::preview_messages( $id, $contact );
			}
			return $response;
		}, 10, 3 );
		add_action( 'enqueue_block_editor_assets', static function () use ( $contact, $handle ) {
			$active = self::available( $contact );
			$plugin = $contact ? 'contact-form-7' : 'fluentform';
			$file   = $contact ? 'contact-form-7/wp-contact-form-7.php' : 'fluentform/fluentform.php';
			$url    = '';
			if ( ! $active && current_user_can( 'activate_plugins' ) ) {
				$url = admin_url( 'plugins.php' );
				if ( current_user_can( 'install_plugins' ) && ! file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
					$url = admin_url( "plugin-install.php?s=$plugin&tab=search" );
				}
			}
			wp_localize_script( $handle, $contact ? 'flblContactForms' : 'flblFluentForms', [
				'active' => $active,
				'forms'  => $active ? self::options( $contact ) : [],
				'url'    => $url,
			] );
		} );

		if ( $contact ) {
			add_action( 'enqueue_block_assets', static function () {
				if ( is_admin() && function_exists( 'wpcf7_plugin_url' ) && wpcf7_load_css() ) {
					wp_enqueue_style( 'contact-form-7', wpcf7_plugin_url( 'includes/css/styles.css' ), [], WPCF7_VERSION );
					if ( is_rtl() ) {
						wp_enqueue_style( 'contact-form-7-rtl', wpcf7_plugin_url( 'includes/css/styles-rtl.css' ), [ 'contact-form-7' ], WPCF7_VERSION );
					}
				}
			} );
		}
	}

	/** Never execute merge tags, shortcodes, redirects or submission callbacks for a preview. */
	private static function preview_messages( int $id, bool $contact ): array {
		$plain = static function ( $value ): string {
			return is_string( $value ) ? trim( wp_strip_all_tags( $value ) ) : '';
		};
		if ( $contact ) {
			if ( ! current_user_can( 'wpcf7_edit_contact_form', $id ) || ! function_exists( 'wpcf7_contact_form' ) ) {
				return [];
			}
			$form = wpcf7_contact_form( $id );
			return $form ? [
				'success'  => $plain( $form->message( 'mail_sent_ok', false ) ),
				'error'    => $plain( $form->message( 'validation_error', false ) ),
				'required' => $plain( $form->message( 'invalid_required', false ) ),
			] : [];
		}

		if ( ! is_callable( [ Acl::class, 'hasPermission' ] ) || ! Acl::hasPermission( 'fluentform_forms_manager', $id )
			|| ! is_callable( [ Helper::class, 'getFormMeta' ] ) || ! is_callable( [ FormFieldsParser::class, 'getInputs' ] ) ) {
			return [];
		}
		$settings = Helper::getFormMeta( $id, 'formSettings', [] );
		$confirmation = $settings['confirmation'] ?? [];
		$messages = [];
		if ( 'samePage' === ( $confirmation['redirectTo'] ?? '' ) ) {
			$text = $confirmation['messageToShow'] ?? '';
			if ( is_string( $text ) ) {
				$messages['successHtml'] = wp_kses( $text, array_fill_keys(
					[ 'p', 'br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li' ], []
				) );
			}
		}
		foreach ( FormFieldsParser::getInputs( $id, [ 'rules' ] ) as $name => $field ) {
			$rule = $field['rules']['required'] ?? [];
			if ( ! empty( $rule['value'] ) ) {
				$messages['fields'][ $name ] = $plain( $rule['message'] ?? '' );
			}
		}
		return $messages;
	}

	private static function available( bool $contact ): bool {
		return $contact
			? shortcode_exists( 'contact-form-7' ) && post_type_exists( 'wpcf7_contact_form' )
			: shortcode_exists( 'fluentform' ) && function_exists( 'wpFluent' );
	}

	private static function options( bool $contact ): array {
		$options = [];
		if ( $contact ) {
			$forms = get_posts( [
				'post_type'      => 'wpcf7_contact_form',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			] );
			foreach ( $forms as $form ) {
				$options[] = [ 'value' => $form->ID, 'label' => $form->post_title ];
			}
		} else {
			$forms = wpFluent()->table( 'fluentform_forms' )
				->select( [ 'id', 'title' ] )->where( 'status', 'published' )->orderBy( 'title' )->get();
			foreach ( $forms as $form ) {
				$options[] = [ 'value' => (int) $form->id, 'label' => $form->title ];
			}
		}
		return $options;
	}

	/** Use the provider's shortcode for both the core block renderer and the frontend. */
	public static function render( string $slug, array $attributes ): string {
		$id      = $attributes['formId'] ?? 0;
		$contact = 'contact-form-7' === $slug;
		if ( ! is_int( $id ) || $id < 1 || ! self::available( $contact ) ) {
			return '';
		}

		if ( $contact ) {
			if ( 'wpcf7_contact_form' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
				return '';
			}
			$html = do_shortcode( sprintf( '[contact-form-7 id="%d"]', $id ) );
		} else {
			$html = do_shortcode( sprintf( '[fluentform id="%d"]', $id ) );
		}
		if ( '' === trim( $html ) ) {
			return '';
		}

		$classes = [ 'flbl-form', sanitize_html_class( $attributes['blockID'] ?? '' ) ];
		foreach ( preg_split( '/\s+/', trim( $attributes['cssClasses'] ?? '' ) ) as $class ) {
			$classes[] = sanitize_html_class( $class );
		}
		foreach ( [
			'visiblityDesktop'  => 'hide-in-desktop',
			'visiblityTablet'   => 'hide-in-tablet',
			'visiblityMobile'   => 'hide-in-mobile',
			'backgroundOverlay' => 'flbl-has-overlay',
		] as $key => $class ) {
			if ( ! empty( $attributes[ $key ] ) ) {
				$classes[] = $class;
			}
		}
		if ( ! ( $attributes['showPlaceholder'] ?? true ) ) {
			$classes[] = 'flbl-hide-placeholder';
		}
		if ( ! ( $attributes['showErrorMessage'] ?? true ) ) {
			$classes[] = 'flbl-hide-error';
		}
		if ( ! $contact && ! ( $attributes['showLabels'] ?? true ) ) {
			$classes[] = 'flbl-hide-labels';
		}
		$wrapper = get_block_wrapper_attributes( [
			'class' => implode( ' ', array_filter( $classes ) ),
			'id'    => $attributes['cssId'] ?? '',
		] );
		return sprintf( '<div %s>%s</div>', $wrapper, $html );
	}
}
